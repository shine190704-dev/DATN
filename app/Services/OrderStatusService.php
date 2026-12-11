<?php

namespace App\Services;

use App\Models\BienThe;
use App\Models\ChiTietDonHang;
use App\Models\DonHang;
use App\Models\LichSuDonHang;
use App\Models\NguoiDung;
use App\Models\SanPham;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PayOS\Models\V2\PaymentRequests\PaymentLink;
use PayOS\Models\V2\PaymentRequests\PaymentLinkStatus;

class OrderStatusService
{
    private const SYSTEM_EMAIL = 'order-auto-completion@internal.invalid';
    private const SYSTEM_ROLE = 'HeThong';
    private const SYSTEM_STATUS = 'VoHieuHoa';
    private const AUTO_COMPLETION_NOTE = 'Tự động hoàn thành sau 7 ngày khách chưa xác nhận nhận hàng.';
    private const AUTO_PAYOS_EXPIRATION_NOTE = 'Tự động hủy đơn PayOS hết hạn; link đã đóng và chưa nhận tiền.';

    private const UNPAID_STATUSES = [
        'ChuaThanhToan',
        'Chưa thanh toán',
        'unpaid',
    ];

    private const PAID_STATUSES = [
        'DaThanhToan',
        'Đã thanh toán',
        'paid',
    ];

    public function autoCompleteDeliveredOrders(): int
    {
        $cutoff = now()->subDays(7);
        $orderIDs = DB::table('donhang as dh')
            ->whereIn('dh.TrangThai', ['DaGiao', 'Đã giao'])
            ->whereExists(function ($query) use ($cutoff): void {
                $query->selectRaw('1')
                    ->from('lichsudonhang as lsh')
                    ->join('nguoidung as nd', 'nd.NguoiDungID', '=', 'lsh.NguoiThayDoiID')
                    ->whereColumn('lsh.DonHangID', 'dh.DonHangID')
                    ->whereIn('lsh.TrangThaiMoi', ['DaGiao', 'Đã giao'])
                    ->whereIn('nd.VaiTro', ['Admin', 'NhanVien'])
                    ->where('lsh.NgayCapNhat', '<=', $cutoff);
            })
            ->orderBy('dh.DonHangID')
            ->pluck('dh.DonHangID');

        if ($orderIDs->isEmpty()) {
            return 0;
        }

        $systemUserID = $this->ensureSystemUser();
        $completed = 0;

        foreach ($orderIDs as $orderID) {
            if ($this->change(
                (int) $orderID,
                'HoanThanh',
                'system',
                self::AUTO_COMPLETION_NOTE,
                $systemUserID
            )) {
                $completed++;
            }
        }

        return $completed;
    }

    public function autoCancelExpiredPayOSOrders(): int
    {
        $now = now();
        $fallbackDeadline = $now->copy()->subMinutes(15);
        $orderIDs = DonHang::query()
            ->whereRaw("LOWER(TRIM(COALESCE(PhuongThucThanhToan, ''))) = ?", ['payos'])
            ->whereIn('TrangThai', ['MoiTao', 'ChoXacNhan', 'Chờ xác nhận'])
            ->whereIn('TrangThaiThanhToan', self::UNPAID_STATUSES)
            ->where(function ($query) use ($now, $fallbackDeadline): void {
                $query->where('ThoiHanThanhToan', '<=', $now)
                    ->orWhere(function ($query) use ($fallbackDeadline): void {
                        $query->whereNull('ThoiHanThanhToan')
                            ->whereNotNull('NgayTao')
                            ->where('NgayTao', '<=', $fallbackDeadline);
                    });
            })
            ->orderBy('DonHangID')
            ->pluck('DonHangID');

        if ($orderIDs->isEmpty()) {
            return 0;
        }

        $systemUserID = $this->ensureSystemUser();
        $cancelled = 0;

        foreach ($orderIDs as $orderID) {
            if ($this->change(
                (int) $orderID,
                'DaHuy',
                'system',
                self::AUTO_PAYOS_EXPIRATION_NOTE,
                $systemUserID
            )) {
                $cancelled++;
            }
        }

        return $cancelled;
    }

    public function change(
        int $donHangID,
        string $newStatus,
        string $actor,
        ?string $note = null,
        ?int $nguoiDungID = null
    ): bool {
        $targetStatus = $this->normalizeStatus($newStatus);

        if (
            $targetStatus === null ||
            ($note !== null && Str::length($note) > 100)
        ) {
            return false;
        }

        return DB::transaction(function () use (
            $donHangID,
            $targetStatus,
            $actor,
            $note,
            $nguoiDungID
        ): bool {
            $order = DonHang::query()
                ->where('DonHangID', $donHangID)
                ->lockForUpdate()
                ->first();

            if (! $order || $nguoiDungID === null) {
                return false;
            }

            $role = $this->normalizeActorRole($actor);

            if ($role === null) {
                return false;
            }

            $user = NguoiDung::query()
                ->where('NguoiDungID', $nguoiDungID)
                ->lockForUpdate()
                ->first();

            if (! $user) {
                return false;
            }

            if ($role === self::SYSTEM_ROLE) {
                if (
                    $actor !== 'system' ||
                    $user->VaiTro !== self::SYSTEM_ROLE ||
                    $user->TrangThai !== self::SYSTEM_STATUS ||
                    $user->Email !== self::SYSTEM_EMAIL
                ) {
                    return false;
                }
            } elseif (
                $user->TrangThai !== 'HoatDong' ||
                $user->VaiTro !== $role
            ) {
                return false;
            }

            if ($role === 'KhachHang' && (int) $order->NguoiDungID !== $nguoiDungID) {
                return false;
            }

            $currentStatus = $this->normalizeStatus((string) $order->TrangThai);

            if (
                $currentStatus === null ||
                ! $this->isAllowedTransition($currentStatus, $targetStatus, $role)
            ) {
                return false;
            }

            if (
                $role === self::SYSTEM_ROLE &&
                ! $this->isAllowedSystemTransition(
                    $order,
                    $currentStatus,
                    $targetStatus,
                    $donHangID
                )
            ) {
                return false;
            }

            $paymentMethod = strtolower(trim((string) $order->PhuongThucThanhToan));

            if (
                $targetStatus === 'DaXacNhan' &&
                $paymentMethod !== 'cod' &&
                ! $this->isPaid($order->TrangThaiThanhToan)
            ) {
                return false;
            }

            if (
                $targetStatus === 'DaHuy' &&
                $paymentMethod !== 'cod' &&
                $this->isPaid($order->TrangThaiThanhToan)
            ) {
                return false;
            }

            $items = ChiTietDonHang::query()
                ->where('DonHangID', $donHangID)
                ->orderBy('ChiTietDonHangID')
                ->lockForUpdate()
                ->get();

            if (
                in_array($targetStatus, ['DaXacNhan', 'DaHuy', 'HoanThanh'], true) &&
                $items->isEmpty()
            ) {
                return false;
            }

            $quantities = $this->resolveItemQuantities($items);

            if ($quantities === null) {
                return false;
            }

            if ($targetStatus === 'DaXacNhan' || $targetStatus === 'DaHuy') {
                $variants = $this->lockVariants($quantities['variants']);

                if (! $variants) {
                    return false;
                }

                foreach ($quantities['variants'] as $variantId => $quantity) {
                    $variant = $variants->get($variantId);

                    if (
                        ! $variant ||
                        (int) $variant->SoLuongTamGiu < $quantity ||
                        ($targetStatus === 'DaXacNhan' && (int) $variant->SoLuong < $quantity)
                    ) {
                        return false;
                    }
                }

                // Đối soát payOS khi đơn còn khóa, trước khi cập nhật tồn kho.
                if (
                    $paymentMethod === 'payos' &&
                    in_array($targetStatus, ['DaXacNhan', 'DaHuy'], true) &&
                    ! $this->allowsPayOSTransition($order, $targetStatus)
                ) {
                    return false;
                }

                foreach ($quantities['variants'] as $variantId => $quantity) {
                    $variant = $variants->get($variantId);
                    $variant->SoLuongTamGiu = (int) $variant->SoLuongTamGiu - $quantity;

                    if ($targetStatus === 'DaXacNhan') {
                        $variant->SoLuong = (int) $variant->SoLuong - $quantity;
                    }

                    $variant->save();
                }
            }

            if ($targetStatus === 'HoanThanh') {
                $products = $this->lockProducts($quantities['products']);

                if (! $products) {
                    return false;
                }

                foreach (array_keys($quantities['products']) as $productId) {
                    if (! $products->has($productId)) {
                        return false;
                    }
                }

                foreach ($quantities['products'] as $productId => $quantity) {
                    $product = $products->get($productId);
                    $product->DaBan = (int) $product->DaBan + $quantity;
                    $product->save();
                }
            }

            $oldStatus = (string) $order->TrangThai;
            $order->TrangThai = $targetStatus;
            $order->NgayCapNhat = now();

            if (
                $role === self::SYSTEM_ROLE &&
                $targetStatus === 'DaHuy' &&
                $paymentMethod === 'payos'
            ) {
                $order->TrangThaiThanhToan = DonHang::EXPIRED_PAYMENT;
            } elseif ($targetStatus === 'DaHuy' && $paymentMethod === 'payos') {
                $order->TrangThaiThanhToan = DonHang::CANCELLED_PAYMENT;
            }

            if (
                $targetStatus === 'HoanThanh' &&
                strtolower(trim((string) $order->PhuongThucThanhToan)) === 'cod' &&
                in_array($order->TrangThaiThanhToan, self::UNPAID_STATUSES, true)
            ) {
                $order->TrangThaiThanhToan = 'DaThanhToan';
                $order->ThoiGianThanhToan = now();
            }

            $order->save();

            LichSuDonHang::query()->insert([
                'TrangThaiCu' => $oldStatus,
                'TrangThaiMoi' => $targetStatus,
                'GhiChu' => $note,
                'NgayCapNhat' => now(),
                'DonHangID' => $donHangID,
                'NguoiThayDoiID' => $nguoiDungID,
            ]);

            // Ghi nhật ký hệ thống cho Admin và Nhân viên
        if (in_array($role, ['Admin', 'NhanVien'], true)) {

            $maDonHang = $order->MaDonHang ?: '#' . $donHangID;

         // Tự động tạo nội dung nhật ký
            $moTa = match ($targetStatus) {

             'DaXacNhan' =>
                  'Xác nhận đơn hàng ' . $maDonHang,

                'DangGiao' =>
                 'Chuyển đơn hàng ' . $maDonHang . ' sang đang giao',

             'DaGiao' =>
                 'Xác nhận đã giao đơn hàng ' . $maDonHang,

             'DaHuy' =>
                 'Hủy đơn hàng ' . $maDonHang,

             default =>
                 'Cập nhật trạng thái đơn hàng ' . $maDonHang,
            };

         // Bổ sung lý do hủy nếu có
         $ghiChu = trim($note ?? '');

            if (
             $targetStatus === 'DaHuy'
             && $ghiChu !== ''
             && !in_array(
                 mb_strtolower($ghiChu, 'UTF-8'),
                 ['không có', 'khong co'],
                 true
             )
         ) {
             $moTa .= '. Lý do: ' . $ghiChu;
            }

            // Gọi Service ghi nhật ký dùng chung
         SystemLogService::ghiNhatKy(
             'DonHang',
             $targetStatus,
                $maDonHang,
             $moTa,
             $nguoiDungID
            );
        }

        return true;

            return true;
        });
    }

    private function normalizeActorRole(string $actor): ?string
    {
        $roles = [
            'khach_hang' => 'KhachHang',
            'KhachHang' => 'KhachHang',
            'admin' => 'Admin',
            'Admin' => 'Admin',
            'nhan_vien' => 'NhanVien',
            'NhanVien' => 'NhanVien',
            'system' => self::SYSTEM_ROLE,
        ];

        return $roles[$actor] ?? null;
    }

    private function normalizeStatus(string $status): ?string
    {
        $statuses = [
            'MoiTao' => 'MoiTao',
            'ChoXacNhan' => 'MoiTao',
            'Chờ xác nhận' => 'MoiTao',
            'DaXacNhan' => 'DaXacNhan',
            'Đã xác nhận' => 'DaXacNhan',
            'DangGiao' => 'DangGiao',
            'DangGiaoHang' => 'DangGiao',
            'Đang giao hàng' => 'DangGiao',
            'DaGiao' => 'DaGiao',
            'Đã giao' => 'DaGiao',
            'HoanThanh' => 'HoanThanh',
            'Hoàn thành' => 'HoanThanh',
            'DaHuy' => 'DaHuy',
            'Đã hủy' => 'DaHuy',
        ];

        return $statuses[trim($status)] ?? null;
    }

    private function isAllowedTransition(string $current, string $target, string $role): bool
    {
        if ($current === $target) {
            return false;
        }

        if ($target === 'DaHuy') {
            return $current === 'MoiTao'
                && in_array($role, ['Admin', 'NhanVien', 'KhachHang', self::SYSTEM_ROLE], true);
        }

        if ($current === 'MoiTao' && $target === 'DaXacNhan') {
            return in_array($role, ['Admin', 'NhanVien'], true);
        }

        if ($current === 'DaXacNhan' && $target === 'DangGiao') {
            return in_array($role, ['Admin', 'NhanVien'], true);
        }

        if ($current === 'DangGiao' && $target === 'DaGiao') {
            return in_array($role, ['Admin', 'NhanVien'], true);
        }

        return $current === 'DaGiao'
            && $target === 'HoanThanh'
            && in_array($role, ['KhachHang', self::SYSTEM_ROLE], true);
    }

    private function ensureSystemUser(): int
    {
        return DB::transaction(function (): int {
            $user = NguoiDung::query()
                ->where('Email', self::SYSTEM_EMAIL)
                ->lockForUpdate()
                ->first();

            if ($user) {
                if (
                    $user->VaiTro !== self::SYSTEM_ROLE ||
                    $user->TrangThai !== self::SYSTEM_STATUS
                ) {
                    throw new \RuntimeException(
                        'Tài khoản ghi nhật ký tự động đơn hàng không hợp lệ hoặc chưa bị vô hiệu hóa.'
                    );
                }

                return (int) $user->NguoiDungID;
            }

            do {
                $phone = (string) random_int(1000000000, 9999999999);
            } while (NguoiDung::query()->where('SoDienThoai', $phone)->exists());

            $user = NguoiDung::query()->create([
                'Ho' => 'HeThong',
                'Ten' => 'TuDong',
                'Email' => self::SYSTEM_EMAIL,
                'SoDienThoai' => $phone,
                'MatKhau' => Hash::make(Str::random(64)),
                'VaiTro' => self::SYSTEM_ROLE,
                'TrangThai' => self::SYSTEM_STATUS,
                'NgayTao' => now(),
                'NgayCapNhat' => now(),
            ]);

            return (int) $user->NguoiDungID;
        }, 3);
    }

    private function isDeliveryConfirmationExpired(int $donHangID): bool
    {
        $deliveredAt = DB::table('lichsudonhang as lsh')
            ->join('nguoidung as nd', 'nd.NguoiDungID', '=', 'lsh.NguoiThayDoiID')
            ->where('lsh.DonHangID', $donHangID)
            ->whereIn('lsh.TrangThaiMoi', ['DaGiao', 'Đã giao'])
            ->whereIn('nd.VaiTro', ['Admin', 'NhanVien'])
            ->orderByDesc('lsh.NgayCapNhat')
            ->value('lsh.NgayCapNhat');

        return $deliveredAt !== null
            && Carbon::parse($deliveredAt)->lte(now()->subDays(7));
    }

    private function isAllowedSystemTransition(
        DonHang $order,
        string $currentStatus,
        string $targetStatus,
        int $donHangID
    ): bool {
        if (
            $currentStatus === 'DaGiao' &&
            $targetStatus === 'HoanThanh'
        ) {
            return $this->isDeliveryConfirmationExpired($donHangID);
        }

        return $currentStatus === 'MoiTao' &&
            $targetStatus === 'DaHuy' &&
            strtolower(trim((string) $order->PhuongThucThanhToan)) === 'payos' &&
            $this->isPayOSPaymentDeadlineExpired($order);
    }

    private function isPayOSPaymentDeadlineExpired(DonHang $order): bool
    {
        $deadline = $order->payOSPaymentDeadline();

        return $deadline !== null && $deadline->lessThanOrEqualTo(now());
    }

    private function isPaid(?string $paymentStatus): bool
    {
        return in_array($paymentStatus, self::PAID_STATUSES, true);
    }

    private function allowsPayOSTransition(DonHang $order, string $targetStatus): bool
    {
        $orderCode = filter_var($order->MaThanhToan, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $amount = (int) $order->TongTien;
        if ($orderCode === false || $amount <= 0 || ($targetStatus === 'DaHuy'
            && ! in_array($order->TrangThaiThanhToan, self::UNPAID_STATUSES, true))) {
            return false;
        }

        try {
            $payOS = app(PayOSService::class);
            $link = $payOS->getPaymentLink($orderCode);
            if ($link->id === '' || $link->orderCode !== $orderCode || $link->amount !== $amount) {
                return false;
            }

            if ($targetStatus === 'DaXacNhan') {
                return $link->status === PaymentLinkStatus::PAID
                    && $link->amountPaid === $amount && $link->amountRemaining === 0;
            }

            if (! $this->hasNoPayOSFunds($link)) {
                return false;
            }

            if (in_array($link->status, [
                PaymentLinkStatus::CANCELLED,
                PaymentLinkStatus::EXPIRED,
            ], true)) {
                return true;
            }

            if ($link->status !== PaymentLinkStatus::PENDING) {
                return false;
            }

            $closedLink = $payOS->cancelPaymentLink($link->id);

            return $closedLink->status === PaymentLinkStatus::CANCELLED
                && $closedLink->id === $link->id
                && $closedLink->orderCode === $orderCode
                && $closedLink->amount === $amount
                && $this->hasNoPayOSFunds($closedLink);
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }

    private function hasNoPayOSFunds(PaymentLink $link): bool
    {
        return $link->amountPaid === 0 && $link->amountRemaining === $link->amount && $link->transactions === [];
    }

    /**
     * @return array{variants: array<int, int>, products: array<int, int>}|null
     */
    private function resolveItemQuantities(Collection $items): ?array
    {
        $variantQuantities = [];
        $productQuantities = [];

        foreach ($items as $item) {
            $quantity = (int) $item->SoLuong;
            $productId = (int) $item->SanPhamID;

            if ($quantity <= 0 || $productId <= 0) {
                return null;
            }

            if ($item->BienTheID !== null) {
                $variant = BienThe::query()
                    ->where('BienTheID', $item->BienTheID)
                    ->first();

                if (! $variant || (int) $variant->SanPhamID !== $productId) {
                    return null;
                }

                $variantId = (int) $variant->BienTheID;
            } else {
                $matches = BienThe::query()
                    ->where('SanPhamID', $productId)
                    ->where('MauSac', $item->MauSac)
                    ->where('KichThuoc', $item->KichThuoc)
                    ->orderBy('BienTheID')
                    ->get(['BienTheID']);

                if ($matches->count() !== 1) {
                    return null;
                }

                $variantId = (int) $matches->first()->BienTheID;
            }

            $variantQuantities[$variantId] = ($variantQuantities[$variantId] ?? 0) + $quantity;
            $productQuantities[$productId] = ($productQuantities[$productId] ?? 0) + $quantity;
        }

        ksort($variantQuantities);
        ksort($productQuantities);

        return [
            'variants' => $variantQuantities,
            'products' => $productQuantities,
        ];
    }

    /**
     * @param  array<int, int>  $quantities
     * @return Collection<int, BienThe>
     */
    private function lockVariants(array $quantities): Collection
    {
        return BienThe::query()
            ->whereIn('BienTheID', array_keys($quantities))
            ->orderBy('BienTheID')
            ->lockForUpdate()
            ->get()
            ->keyBy('BienTheID');
    }

    /**
     * @param  array<int, int>  $quantities
     * @return Collection<int, SanPham>
     */
    private function lockProducts(array $quantities): Collection
    {
        return SanPham::query()
            ->whereIn('SanPhamID', array_keys($quantities))
            ->orderBy('SanPhamID')
            ->lockForUpdate()
            ->get()
            ->keyBy('SanPhamID');
    }
}
