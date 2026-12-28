<?php

namespace App\Services;

use App\Models\DonHang;
use App\Models\NguoiDung;
use App\Models\YeuCauDoiTra;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateAdminOrder
{
    public function __construct(private readonly ReturnWorkflow $workflow)
    {
    }

    public function create(array $data, int $adminId): array
    {
        $exchange = ($data['LoaiDonHang'] ?? null) === DonHang::TYPE_EXCHANGE;
        $address = $exchange ? '' : trim($data['DiaChi']) . ', ' . $data['ThanhPho'];

        if (Str::length($address) > 225) {
            throw ValidationException::withMessages([
                'DiaChi' => 'Địa chỉ đầy đủ không được vượt quá 225 ký tự.',
            ]);
        }
        //Tính phí vận chuyển: miễn phí cho đơn đổi hàng hoặc COD tại TP.HCM, còn lại 35k.
        $city = Str::lower(Str::ascii(trim($data['ThanhPho'] ?? '')));
        $shippingFee = $exchange || $city === 'thanh pho ho chi minh' ? 0 : 35000;
        $originalId = $exchange ? $this->workflow->originalId((int) $data['YeuCauDoiTraID']) : null;// Lấy ID đơn gốc từ yêu cầu đổi hàng nếu là đơn thay thế.

        return DB::transaction(function () use ($data, $adminId, $address, $shippingFee, $exchange, $originalId): array {
            $refund = null;
            $returned = collect();
            if ($exchange) {
                [$original, $refund, $returned] = $this->lockExchange($data, $originalId);
                $data['NguoiDungID'] = $original->NguoiDungID;
                $data['TenNguoiNhan'] = $original->TenNguoiNhan;
                $data['SoDienThoaiNguoiNhan'] = $original->SoDienThoaiNguoiNhan;
                $address = $original->DiaChiNhanHang;
            }
            //Kiểm tra tài khoản khách hàng có hay chưa, để tạo đơn cho khách hàng đã đăng ký. 
            //Nếu không có thì bỏ qua, để Admin nhập thông tin người nhận.
            $customerId = $data['NguoiDungID'] ?? null;
            if ($customerId !== null) {
                $customer = NguoiDung::where('NguoiDungID', $customerId)
                    ->where('VaiTro', 'KhachHang')
                    ->where('TrangThai', 'HoatDong')
                    ->lockForUpdate()
                    ->first();

                if (!$customer) {
                    throw ValidationException::withMessages([
                        'NguoiDungID' => 'Tài khoản khách hàng không hợp lệ.',
                    ]);
                }
            }
            //Gọi hàm reserveItems để kiểm tra tồn kho và tạm giữ biến thể, tính tổng tiền sản phẩm
            [$details, $subtotal] = $this->reserveItems($data['items'], $returned, $exchange);
            $total = $exchange ? 0 : $subtotal + $shippingFee;

            if ($total > 999999999999) {
                throw ValidationException::withMessages([
                    'items' => 'Tổng tiền vượt giới hạn cho phép.',
                ]);
            }
            // Lưu đơn hàng và chi tiết đơn hàng
            $id = DB::table('donhang')->insertGetId([
                'NguoiDungID' => $customerId,
                'NguoiTaoDonID' => $adminId,
                'MaDonHang' => '',
                'TongTien' => $total,
                'TenNguoiNhan' => trim($data['TenNguoiNhan']),
                'SoDienThoaiNguoiNhan' => $data['SoDienThoaiNguoiNhan'],
                'DiaChiNhanHang' => $address,
                'TrangThai' => 'Chờ xác nhận',
                'PhuongThucThanhToan' => $exchange ? DonHang::TYPE_EXCHANGE : 'cod',
                'TrangThaiThanhToan' => $exchange ? DonHang::NO_PAYMENT_REQUIRED : 'Chưa thanh toán',
                'MaGiamGiaID' => null,
                'SoTienGiam' => 0,
                'NgayTao' => now(),
                'NgayCapNhat' => now(),
            ] + DonHang::shippingAttributes($shippingFee)
                + ($exchange ? ['LoaiDonHang' => DonHang::TYPE_EXCHANGE, 'YeuCauDoiTraID' => $refund->getKey()] : []));

            $code = 'DH' . str_pad((string) $id, 3, '0', STR_PAD_LEFT);
            DB::table('donhang')->where('DonHangID', $id)->update(['MaDonHang' => $code]);

            foreach ($details as &$detail) {
                $detail['DonHangID'] = $id;
            }
            unset($detail);

            DB::table('chitietdonhang')->insert($details);

            // Ghi nhật ký cùng giao dịch với đơn, chi tiết và số lượng tạm giữ.
            if ($exchange || SystemLogService::supportsDetails()) {
                $savedOrder = DonHang::query()->findOrFail($id);
                if (!SystemLogService::ghiNhatKy(
                    $exchange ? 'DoiTra' : 'DonHang',
                    $exchange ? 'TaoDonThayThe' : 'TaoDonHang',
                    $exchange ? $this->workflow->code($refund) : $code,
                    $exchange ? "Tạo đơn thay thế $code không phát sinh thanh toán." : "Tạo đơn hàng $code.",
                    $adminId,
                    $id,
                    'donhang',
                    null,
                    $savedOrder->getAttributes()
                )) {
                    throw new \RuntimeException('Không thể ghi nhật ký tạo đơn hàng.');
                }
            }

            return [
                'DonHangID' => $id,
                'MaDonHang' => $code,
                'subtotal' => $exchange ? 0 : $subtotal,
                'shippingFee' => $shippingFee,
                'total' => $total,
            ];
        }, 3);
    }
        //Kiểm trả điều kiện tạo đơn thay thế, khóa đơn gốc và yêu cầu đổi trả, kiểm tra số lượng hàng thực nhận.
    private function lockExchange(array $data, int $originalId): array
    {
        // Khóa đơn gốc trước rồi khóa yêu cầu để tuần tự hóa các lần tạo đơn thay thế.
        [$original, $refund] = $this->workflow->lockContext((int) $data['YeuCauDoiTraID'], $originalId);
        if ($original->isExchange()
            || !$original->NguoiDungID
            || (int) $original->NguoiDungID !== (int) $refund->NguoiDungID
            || $refund->LoaiYeuCau !== 'DoiHang'
            || YeuCauDoiTra::canonicalStatus($refund->TrangThai) !== YeuCauDoiTra::STATUS_RECEIVED
            || $refund->donThayTheHieuLuc()->lockForUpdate()->first()) {
            $this->workflow->invalid('Yêu cầu chưa đủ điều kiện hoặc đã có đơn thay thế.');
        }

        $returned = $this->workflow->receivedLines($refund, true);
        $this->workflow->verifyReceived($original, $refund, $returned, true);

        $selected = collect($data['items'])
            ->mapWithKeys(fn ($item) => [(int) $item['BienTheID'] => (int) $item['SoLuong']])
            ->sortKeys()
            ->all();
        if ($selected !== $this->workflow->exchangeQuantities($returned)) {
            $this->workflow->invalid('Đơn thay thế phải đúng từng biến thể và số lượng hàng thực nhận.');
        }

        return [$original, $refund, $returned];
    }

    private function reserveItems(array $selection, Collection $returned, bool $exchange): array
    {
        $items = collect($selection)->sortBy('BienTheID');

        // Giữ khóa biến thể tới khi lưu đơn để kiểm tra và tạm giữ cùng một lượng tồn.
        $variants = DB::table('bienthe')->whereIn('BienTheID', $items->pluck('BienTheID'))
            ->orderBy('BienTheID')->lockForUpdate()->get()->keyBy('BienTheID');
        if ($exchange && $returned->contains(function ($line) use ($variants) {
            $item = $line->chiTietDonHang;
            return (int) $variants->get($item->BienTheID)?->SanPhamID !== (int) $item->SanPhamID;
        })) {
            $this->workflow->invalid('Biến thể thay thế phải thuộc đúng sản phẩm trong đơn gốc.');
        }

        $products = DB::table('sanpham')->whereIn('SanPhamID', $variants->pluck('SanPhamID')->unique())
            ->orderBy('SanPhamID')->lockForUpdate()->get()->keyBy('SanPhamID');

        $details = [];
        $subtotal = 0;
        foreach ($items as $item) {
            $variant = $variants->get((int) $item['BienTheID']);
            if (!$variant) {
                throw ValidationException::withMessages(['items' => 'Không tìm thấy biến thể sản phẩm.']);
            }

            $product = $products->get($variant->SanPhamID);
            if (!$product || $product->TrangThai !== 'HoatDong' || $variant->GiaBienThe <= 0) {
                throw ValidationException::withMessages([
                    'items' => 'Có sản phẩm không còn mở bán hoặc giá không hợp lệ.',
                ]);
            }

            $quantity = (int) $item['SoLuong'];
            $available = (int) $variant->SoLuong - (int) $variant->SoLuongTamGiu;
            if ($quantity > $available) {
                throw ValidationException::withMessages([
                    'items' => $product->TenSanPham . ' không đủ tồn kho khả dụng.',
                ]);
            }

            $image = DB::table('hinhanhsanpham')
                ->where('SanPhamID', $product->SanPhamID)
                ->where('AnhDaiDien', 1)
                ->orderBy('HinhAnhSanPhamID')
                ->value('DuongDanAnh');
            if (!$image) {
                throw ValidationException::withMessages([
                    'items' => $product->TenSanPham . ' chưa có ảnh đại diện.',
                ]);
            }

            $price = (int) $variant->GiaBienThe;
            $subtotal += $price * $quantity;
            $details[] = [
                'BienTheID' => $variant->BienTheID,
                'SanPhamID' => $product->SanPhamID,
                'TenSanPham' => $product->TenSanPham,
                'MauSac' => $variant->MauSac,
                'KichThuoc' => $variant->KichThuoc,
                'HinhAnh' => $image,
                'SoLuong' => $quantity,
                'GiaTaiThoiDiemMua' => $exchange ? 0 : $price,
            ];

            DB::table('bienthe')->where('BienTheID', $variant->BienTheID)
                ->update(['SoLuongTamGiu' => (int) $variant->SoLuongTamGiu + $quantity]);
        }

        return [$details, $subtotal];
    }
}
