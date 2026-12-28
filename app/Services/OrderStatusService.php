<?php

namespace App\Services;

use App\Models\CapMaGiamGia;
use App\Models\DonHang;
use App\Models\LichSuDonHang;
use App\Models\NguoiDung;
use App\Models\YeuCauDoiTra;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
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

    public function __construct(private StockService $stock) {}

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
            try {
                if ($this->change((int) $orderID, 'HoanThanh', 'system', self::AUTO_COMPLETION_NOTE, $systemUserID)) {
                    $completed++;
                }
            } catch (ValidationException $e) {
                report($e);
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
        //DUYỆT ĐƠN HÀNG gọi nó từ hàm updateStatus().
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

        $hint = DonHang::query()->find($donHangID);
        $replacement = $hint?->isExchange() ?? false;
        $workflow = app(ReturnWorkflow::class);
        $originalId = $replacement ? $workflow->originalId((int) $hint->YeuCauDoiTraID) : null;

        return DB::transaction(function () use (
            $donHangID,
            $targetStatus,
            $actor,
            $note,
            $nguoiDungID,
            $hint,
            $replacement,
            $workflow,
            $originalId
        ): bool {
            if ($replacement) {
                // Luôn khóa đơn gốc và yêu cầu trước khi khóa đơn thay thế.
                [$original, $refund] = $workflow->lockContext((int) $hint->YeuCauDoiTraID, $originalId);
            }
            $order = DonHang::query()
                ->where('DonHangID', $donHangID)
                ->lockForUpdate()
                ->first();

            if (! $order || $nguoiDungID === null) {
                return false;
            }
            if ($order->isExchange() !== $replacement || ($replacement && (
                (int) $order->YeuCauDoiTraID !== (int) $refund->getKey()
                || $refund->LoaiYeuCau !== 'DoiHang'
                || YeuCauDoiTra::canonicalStatus($refund->TrangThai) !== YeuCauDoiTra::STATUS_RECEIVED
                || $order->TrangThaiThanhToan !== DonHang::NO_PAYMENT_REQUIRED || (int) $order->TongTien !== 0
            ))) {
                return false;
            }

            // 1. Người thao tác phải đúng vai trò và có quyền với đơn này.
            $role = $this->normalizeActorRole($actor);
            if ($role === null || !$this->isActorAllowed($order, $actor, $role, $nguoiDungID)) {
                return false;
            }

            // 2. Trạng thái mới phải đi đúng thứ tự.
            $currentStatus = $this->normalizeStatus((string) $order->TrangThai);
            $paymentMethod = strtolower(trim((string) $order->PhuongThucThanhToan));
            if (!$this->canChangeStatus($order, $currentStatus, $targetStatus, $role, $paymentMethod, $replacement)) {
                return false;
            }

            // Hàng khách đã trả, chỉ có khi hoàn thành đơn đổi hàng.
            $returned = collect();
            if ($replacement && $targetStatus === 'HoanThanh') {
                $returned = $workflow->receivedLines($refund, true);
                $workflow->verifyReceived($original, $refund, $returned, true);
            }

            // 3. Cập nhật kho.
            $quantities = $this->stock->orderQuantities($donHangID);
            if ($quantities === null || (
                !$quantities['products'] && in_array($targetStatus, ['DaXacNhan', 'DangGiao', 'DaHuy', 'HoanThanh'], true)
            )) {
                return false;
            }

            $verifyPayment = $paymentMethod === 'payos'
                ? fn () => $this->allowsPayOSTransition($order, $targetStatus)
                : null;
            if (!$this->stock->updateForStatus( // gọi StockService kiểm tra kho.
                $donHangID,
                $currentStatus,
                $targetStatus,
                $paymentMethod,
                $replacement,
                $quantities['variants'],
                $verifyPayment
            )) {
                return false;
            }

            // 4. Đơn hoàn thành thì cập nhật số lượng đã bán.
            if ($targetStatus === 'HoanThanh') {
                if (LichSuDonHang::hasStatus($donHangID, ['HoanThanh', 'Hoàn thành'])) {
                    return false;
                }

                if ($replacement) {
                    // Cân đối số bán của hàng trả và hàng thay thế khi đơn hoàn tất.
                    if ((int) $returned->sum('SoLuongDaNhan') !== array_sum($quantities['products'])) {
                        $workflow->invalid('Số lượng giao thay thế không khớp số lượng thực nhận.');
                    }
                    $workflow->applySales($returned, $quantities['products'], $quantities['variants']);
                    $workflow->finish($refund);
                } elseif (!$this->stock->addSold($quantities['products'])) {
                    return false;
                }
            }

            // 5. Lưu trạng thái, lịch sử đơn và nhật ký.
            $before = $order->getAttributes();
            $this->saveStatus($order, $targetStatus, $role, $paymentMethod, $replacement, $note, $nguoiDungID);
            $this->logStaffAction($order, $targetStatus, $role, $before, $nguoiDungID);

            return true;
        });
    }

    // Đối chiếu vai trò với tài khoản đã khóa. Khách hàng chỉ đổi được đơn của mình.
    private function isActorAllowed(DonHang $order, string $actor, string $role, int $nguoiDungID): bool
    {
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

        // Khách hàng chỉ có thể đổi trạng thái đơn thuộc chính tài khoản của mình.
        if ($role === 'KhachHang' && (int) $order->NguoiDungID !== $nguoiDungID) {
            return false;
        }

        return true;
    }

    private function canChangeStatus(
        DonHang $order,
        ?string $currentStatus,
        string $targetStatus,
        string $role,
        string $paymentMethod,
        bool $replacement
    ): bool {
        if (
            $currentStatus === null ||
            ! $this->isAllowedTransition($currentStatus, $targetStatus, $role, $paymentMethod, $replacement)
        ) {
            return false;
        }

        if (
            $role === self::SYSTEM_ROLE &&
            ! $this->isAllowedSystemTransition(
                $order,
                $currentStatus,
                $targetStatus,
                (int) $order->DonHangID
            )
        ) {
            return false;
        }

        if (
            $targetStatus === 'DaXacNhan' &&
            !$replacement &&
            $paymentMethod !== 'cod' &&
            ! $this->isPaid($order->TrangThaiThanhToan)
        ) {
            return false;
        }

        if (
            $targetStatus === 'DaHuy' &&
            ($paymentMethod !== 'cod' || $currentStatus === 'DaXacNhan') &&
            $this->isPaid($order->TrangThaiThanhToan)
        ) {
            return false;
        }

        return true;
    }

    private function saveStatus(
        DonHang $order,
        string $targetStatus,
        string $role,
        string $paymentMethod,
        bool $replacement,
        ?string $note,
        int $nguoiDungID
    ): void {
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

        if (!$order->save()) {
            throw new \RuntimeException('Không thể cập nhật trạng thái đơn hàng.');
        }

        if ($targetStatus === 'DaHuy') {
            $this->releaseCoupon($order);
        }

        LichSuDonHang::query()->insert([
            'TrangThaiCu' => $oldStatus,
            'TrangThaiMoi' => $targetStatus,
            'GhiChu' => $note,
            'NgayCapNhat' => now(),
            'DonHangID' => $order->DonHangID,
            'NguoiThayDoiID' => $nguoiDungID,
        ]);

        if ($targetStatus === 'DaXacNhan' && $paymentMethod === 'cod' && !$replacement) {
            LichSuDonHang::query()->insert([
                'TrangThaiCu' => $oldStatus,
                'TrangThaiMoi' => StockService::COD_HELD_UNTIL_SHIPPING,
                'GhiChu' => 'Giữ hàng đến khi giao đơn vị vận chuyển.',
                'NgayCapNhat' => now(),
                'DonHangID' => $order->DonHangID,
                'NguoiThayDoiID' => $nguoiDungID,
            ]);
        }
    }

    // Chỉ ghi nhật ký hệ thống cho thao tác của Admin và Nhân viên.
    private function logStaffAction(DonHang $order, string $targetStatus, string $role, array $before, int $nguoiDungID): void
    {
        $donHangID = (int) $order->DonHangID;

        if (in_array($role, ['Admin', 'NhanVien'], true)) {
            $code = $order->MaDonHang ?: '#' . $donHangID;
            $description = match ($targetStatus) {
                'DaXacNhan' => "Xác nhận đơn hàng $code.",
                'DangGiao' => "Chuyển đơn hàng $code sang đang giao.",
                'DaGiao' => "Xác nhận đã giao đơn hàng $code.",
                'DaHuy' => "Hủy đơn hàng $code.",
                default => "Cập nhật trạng thái đơn hàng $code.",
            };

            if (!SystemLogService::ghiNhatKy('DonHang', $targetStatus, $code, $description, $nguoiDungID,
                $donHangID, 'donhang', $before, $order->getAttributes())) {
                throw new \RuntimeException('Không thể ghi nhật ký đơn hàng.');
            }
        }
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

    // Quyền chuyển trạng thái còn phụ thuộc trạng thái hiện tại, phương thức thanh toán và loại đơn.
    // Admin và Nhân viên xử lý các bước giao hàng. Khách hàng hoặc tác vụ hệ thống hoàn thành sau khi đã giao.
    private function isAllowedTransition(string $current, string $target, string $role, string $paymentMethod, bool $replacement): bool
    {
        if ($current === $target) {
            return false;
        }

        if ($target === 'DaHuy') {
            return ($current === 'MoiTao' && in_array($role, ['Admin', 'NhanVien', 'KhachHang', self::SYSTEM_ROLE], true))
                || ($current === 'DaXacNhan' && $paymentMethod === 'cod' && in_array($role, ['Admin', 'NhanVien', 'KhachHang'], true))
                || ($current === 'DaXacNhan' && $replacement && in_array($role, ['Admin', 'NhanVien'], true));
        }

        if ($current === 'MoiTao' && $target === 'DaXacNhan') {  //chỉ duyệt được đơn đang Chờ xác nhận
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

    // Gọi khi đơn đã được khóa và payOS xác nhận trả đủ.
    public function deductPaidPayOSStock(DonHang $order): bool
    {
        $status = $this->normalizeStatus((string) $order->TrangThai);
        if ($status !== 'MoiTao') {
            return in_array($status, ['DaXacNhan', 'DangGiao', 'DaGiao', 'HoanThanh'], true);
        }

        return $this->stock->deductPaidOrder($order);
    }

    // Đơn bị hủy thì trả lại mã giảm giá để khách dùng cho đơn khác.
    private function releaseCoupon(DonHang $order): void
    {
        if ($order->MaGiamGiaID) {
            CapMaGiamGia::query()
                ->where('NguoiDungID', $order->NguoiDungID)
                ->where('MaGiamGiaID', $order->MaGiamGiaID)
                ->update(['DaSuDung' => 0, 'NgaySuDung' => null]);
        }
    }
}
