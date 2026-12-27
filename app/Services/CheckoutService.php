<?php

namespace App\Services;

use App\Models\BienThe;
use App\Models\CapMaGiamGia;
use App\Models\ChiTietDonHang;
use App\Models\DiaChiNguoiDung;
use App\Models\DonHang;
use App\Models\MaGiamGia;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutService
{
    public function __construct(private CheckoutOrderLimit $orderLimit) {}

    // Lấy thông tin sản phẩm từ giỏ dạng [BienTheID => SoLuong]. "Mua ngay" là giỏ tạm chỉ có 1 món.
    public function getItems(array $cart): Collection
    {
        if (!$cart) {
            return collect();
        }

        $variants = BienThe::query()->from('BienThe')
            ->join('SanPham', 'BienThe.SanPhamID', '=', 'SanPham.SanPhamID')
            ->leftJoin('HinhAnhSanPham', function ($join) {
                $join->on('SanPham.SanPhamID', '=', 'HinhAnhSanPham.SanPhamID')
                    ->where('HinhAnhSanPham.AnhDaiDien', 1);
            })
            ->whereIn('BienThe.BienTheID', array_keys($cart))
            ->where('SanPham.TrangThai', 'HoatDong')
            ->select(
                'BienThe.BienTheID',
                'BienThe.SanPhamID',
                'SanPham.TenSanPham',
                'BienThe.MauSac',
                'BienThe.KichThuoc',
                'BienThe.GiaBienThe',
                'HinhAnhSanPham.DuongDanAnh as HinhAnh'
            )
            ->get()
            ->keyBy('BienTheID');

        $items = collect();

        foreach ($cart as $bienTheID => $soLuong) {
            $variant = $variants->get($bienTheID);

            // Bỏ qua sản phẩm đã ngừng bán.
            if ($variant) {
                $variant->SoLuong = (int) $soLuong;
                $items->push($variant);
            }
        }

        return $items;
    }
    /// tính tiền sản phẩm
    public function subtotal(Collection $items): float
    {
        return (float) $items->sum(fn ($item) => $item->GiaBienThe * $item->SoLuong);
    }

    // TP.HCM miễn phí, nơi khác 35.000đ.
    public function shippingFee(?string $city): int
    {
        return Str::lower(Str::ascii(trim($city ?? ''))) === 'thanh pho ho chi minh' ? 0 : 35000;
    }
    
    // Tính tiền giảm giá theo phần trăm. Không vượt quá tổng tiền sản phẩm.
    public function discount(MaGiamGia $coupon, float $subtotal): float
    {
        return round($subtotal * $coupon->GiaTriGiam / 100);
    }

    // xem mã có tồn tại, còn hạn, khách đã nhận, chưa dùng và đơn đủ tiền tối thiểu không
    public function checkCoupon(string $code, int $userId, float $subtotal, bool $lock = false): array
    {
        $today = today()->toDateString();

        $coupon = MaGiamGia::query()
            ->where('MaCode', strtoupper(trim($code)))
            ->where('TrangThai', 'HoatDong')
            ->whereDate('NgayBatDau', '<=', $today)
            ->whereDate('NgayHetHan', '>=', $today)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();

        if (!$coupon) {
            return [null, 'khong_hop_le'];
        }

        $owned = $this->ownedCoupon($coupon, $userId)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();

        $error = match (true) {
            !$owned => 'chua_nhan',
            (bool) $owned->DaSuDung => 'da_dung',
            $subtotal < $coupon->GiaTriDonHangToiThieu => 'chua_du_tien',
            default => null,
        };

        return [$coupon, $error];
    }

    // Tạo đơn hàng. Có lỗi ở bất kỳ bước nào thì toàn bộ thay đổi được hoàn tác.
    public function placeOrder(
        int $userId,
        DiaChiNguoiDung $address,
        Collection $items,
        string $paymentMethod,
        ?string $couponCode
    ): DonHang {
        $subtotal = $this->subtotal($items);

        // Kiểm tra mã trước để báo lỗi sớm, chưa khóa dữ liệu.
        if ($couponCode !== null) {
            [, $error] = $this->checkCoupon($couponCode, $userId, $subtotal);

            if ($error) {
                throw ValidationException::withMessages(['MaCode' => $this->couponMessage($error)]);
            }
        }

        return DB::transaction(function () use ($userId, $address, $items, $paymentMethod, $couponCode, $subtotal) {
            // 1. Khóa khách hàng và kiểm tra giới hạn số đơn đang chờ.
            $this->orderLimit->assertCanCreate($userId, $paymentMethod);

            // 2. Khóa mã giảm giá và kiểm tra lại, phòng khi mã vừa được dùng ở nơi khác.
            $coupon = $couponCode !== null ? $this->lockCoupon($couponCode, $userId, $subtotal) : null;

            // 3. Kiểm tra tồn kho và tạm giữ hàng.
            $this->reserveStock($items);

            // 4. Lưu đơn hàng và chi tiết đơn hàng.
            $order = $this->createOrder($userId, $address, $paymentMethod, $subtotal, $coupon);
            $this->createOrderDetails($order, $items);

            // 5. Đánh dấu mã giảm giá đã dùng.
            if ($coupon) {
                $owned = $this->ownedCoupon($coupon, $userId)->first();
                $owned->DaSuDung = 1;
                $owned->NgaySuDung = now();
                $owned->save();
            }

            return $order;
        });
    }

    // Tạo link PayOS. PayOS lỗi thì trả về null, đơn hàng vẫn được giữ.
    public function createPaymentUrl(DonHang $order): ?string
    {
        try {
            return app(PayOSService::class)->createPaymentLink(
                orderCode: (int) $order->MaThanhToan,
                amount: (int) $order->TongTien,
                description: 'Don hang',
                expiredAt: $order->payOSPaymentDeadline()->getTimestamp(),
            )->checkoutUrl;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private function ownedCoupon(MaGiamGia $coupon, int $userId)
    {
        return CapMaGiamGia::query()
            ->where('NguoiDungID', $userId)
            ->where('MaGiamGiaID', $coupon->MaGiamGiaID);
    }

    private function lockCoupon(string $code, int $userId, float $subtotal): MaGiamGia
    {
        [$coupon, $error] = $this->checkCoupon($code, $userId, $subtotal, lock: true);

        if ($error) {
            throw new \RuntimeException(in_array($error, ['chua_nhan', 'da_dung'], true)
                ? $this->couponMessage($error)
                : 'Mã khuyến mãi không còn hợp lệ. Vui lòng kiểm tra lại đơn hàng.');
        }

        return $coupon;
    }

    private function couponMessage(string $error): string
    {
        return match ($error) {
            'khong_hop_le' => 'Mã khuyến mãi không hợp lệ, chưa đến hạn hoặc đã hết hạn.',
            'chua_nhan' => 'Bạn chưa nhận mã khuyến mãi này.',
            'da_dung' => 'Mã khuyến mãi này đã được sử dụng.',
            'chua_du_tien' => 'Đơn hàng chưa đạt giá trị tối thiểu để sử dụng mã này.',
        };
    }

    // Chỉ tăng SoLuongTamGiu, chưa trừ SoLuong trong kho.
    private function reserveStock(Collection $items): void
    {
        // Khóa theo thứ tự mã để hai đơn cùng lúc không chờ lẫn nhau.
        foreach ($items->sortBy('BienTheID') as $item) {
            $variant = BienThe::query()->whereKey($item->BienTheID)->lockForUpdate()->first();

            if (!$variant) {
                throw new \RuntimeException("Không tìm thấy sản phẩm \"{$item->TenSanPham}\".");
            }

            $available = (int) $variant->SoLuong - (int) $variant->SoLuongTamGiu;

            if ($available < $item->SoLuong) {
                throw new \RuntimeException(
                    "Sản phẩm \"{$item->TenSanPham}\" không đủ số lượng để đặt. "
                    . "Số lượng có thể mua hiện tại: {$available}, số lượng cần mua: {$item->SoLuong}."
                );
            }

            $variant->SoLuongTamGiu = (int) $variant->SoLuongTamGiu + $item->SoLuong;

            if (!$variant->save()) {
                throw new \RuntimeException('Không thể tạm giữ tồn kho cho đơn hàng.');
            }
        }
    }
        //luu donhang và chitietdonhang
    private function createOrder(
        int $userId,
        DiaChiNguoiDung $address,
        string $paymentMethod,
        float $subtotal,
        ?MaGiamGia $coupon
    ): DonHang {
        $isPayOS = $paymentMethod === 'payos';
        $shippingFee = $this->shippingFee($address->ThanhPho);
        $discount = $coupon ? $this->discount($coupon, $subtotal) : 0;

        $id = DonHang::query()->insertGetId([
            'NguoiDungID' => $userId,
            'NguoiTaoDonID' => $userId,
            'MaDonHang' => '',
            'TongTien' => $subtotal + $shippingFee - $discount,
            'TenNguoiNhan' => $address->TenNguoiNhan,
            'SoDienThoaiNguoiNhan' => $address->SoDienThoai,
            'DiaChiNhanHang' => $address->DiaChi . ', ' . $address->ThanhPho,
            'TrangThai' => 'Chờ xác nhận',
            'PhuongThucThanhToan' => $paymentMethod,
            'ThoiHanThanhToan' => $isPayOS ? now()->addMinutes(15) : null,
            'MaGiamGiaID' => $coupon?->MaGiamGiaID,
            'SoTienGiam' => $discount,
            'TrangThaiThanhToan' => 'Chưa thanh toán',
            'NgayTao' => now(),
            'NgayCapNhat' => now(),
        ] + DonHang::shippingAttributes($shippingFee));

        // Mã đơn dựa vào ID nên phải lưu đơn trước, ví dụ ID 7 thành DH007.
        DonHang::query()->whereKey($id)->update([
            'MaDonHang' => 'DH' . str_pad((string) $id, 3, '0', STR_PAD_LEFT),
            'MaThanhToan' => $isPayOS ? (string) $id : null,
        ]);

        return DonHang::query()->findOrFail($id);
    }

    // Lưu lại tên và giá lúc mua, để sau này đổi giá thì đơn cũ không bị ảnh hưởng.
    private function createOrderDetails(DonHang $order, Collection $items): void
    {
        foreach ($items as $item) {
            ChiTietDonHang::query()->insert([
                'DonHangID' => $order->DonHangID,
                'BienTheID' => $item->BienTheID,
                'SanPhamID' => $item->SanPhamID,
                'TenSanPham' => $item->TenSanPham,
                'MauSac' => $item->MauSac,
                'KichThuoc' => $item->KichThuoc,
                'HinhAnh' => $item->HinhAnh,
                'SoLuong' => $item->SoLuong,
                'GiaTaiThoiDiemMua' => $item->GiaBienThe,
            ]);
        }
    }
}
