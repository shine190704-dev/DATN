<?php

namespace App\Services;

use App\Models\DonHang;
use App\Models\NguoiDung;
use App\Models\YeuCauDoiTra;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Tạo đơn bên admin, gồm 2 loại: đơn mua hộ khách (COD) và đơn đổi hàng (0đ).
class CreateAdminOrder
{
    public function __construct(private readonly ReturnWorkflow $workflow)
    {
    }

    // Tạo đơn: kiểm tra khách, giữ hàng, lưu đơn, ghi nhật ký. Lỗi ở bước nào thì hủy hết.
    public function create(array $data, int $adminId): array
    {
        $exchange = ($data['LoaiDonHang'] ?? null) === DonHang::TYPE_EXCHANGE;
        $address = $exchange ? '' : trim($data['DiaChi']) . ', ' . $data['ThanhPho'];

        if (Str::length($address) > 225) {
            throw ValidationException::withMessages([
                'DiaChi' => 'Địa chỉ đầy đủ không được vượt quá 225 ký tự.',
            ]);
        }
        // Phí ship: đơn đổi hàng và TP.HCM miễn phí, nơi khác 35.000đ
        $city = Str::lower(Str::ascii(trim($data['ThanhPho'] ?? '')));
        $shippingFee = $exchange || $city === 'thanh pho ho chi minh' ? 0 : 35000;
        $originalId = $exchange ? $this->workflow->originalId((int) $data['YeuCauDoiTraID']) : null;

        return DB::transaction(function () use ($data, $adminId, $address, $shippingFee, $exchange, $originalId): array {
            $refund = null;
            $returned = collect();
            // Đơn đổi hàng: lấy khách hàng và địa chỉ từ đơn gốc
            if ($exchange) {
                [$original, $refund, $returned] = $this->lockExchange($data, $originalId);
                $data['NguoiDungID'] = $original->NguoiDungID;
                $data['TenNguoiNhan'] = $original->TenNguoiNhan;
                $data['SoDienThoaiNguoiNhan'] = $original->SoDienThoaiNguoiNhan;
                $address = $original->DiaChiNhanHang;
            }
            // Có chọn tài khoản khách thì phải còn hoạt động. Khách không có tài khoản thì bỏ qua.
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
            // Kiểm tra kho, tạm giữ hàng và tính tiền
            [$details, $subtotal] = $this->reserveItems($data['items'], $returned, $exchange);
            $total = $exchange ? 0 : $subtotal + $shippingFee;

            if ($total > 999999999999) {
                throw ValidationException::withMessages([
                    'items' => 'Tổng tiền vượt giới hạn cho phép.',
                ]);
            }
            // Lưu đơn ở trạng thái Chờ xác nhận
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

            // Ghi nhật ký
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

    // Kiểm tra đơn đổi hàng: yêu cầu đã nhận hàng, chưa có đơn đổi, đúng sản phẩm và số lượng khách trả
    private function lockExchange(array $data, int $originalId): array
    {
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

    // Kiểm tra từng sản phẩm còn bán, còn hàng, rồi tạm giữ hàng và tính tiền
    private function reserveItems(array $selection, Collection $returned, bool $exchange): array
    {
        $items = collect($selection)->sortBy('BienTheID');

        // Khóa biến thể để hai đơn không giữ cùng một món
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
            // Số còn bán được = tồn kho - tạm giữ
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

            // TẠM GIỮ HÀNG: chỉ tăng số tạm giữ, chưa trừ tồn kho. Đến khi đang giao mới trừ kho.
            DB::table('bienthe')->where('BienTheID', $variant->BienTheID)
                ->update(['SoLuongTamGiu' => (int) $variant->SoLuongTamGiu + $quantity]);
        }

        return [$details, $subtotal];
    }
}
