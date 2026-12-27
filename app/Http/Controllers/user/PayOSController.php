<?php

namespace App\Http\Controllers\user;

use App\Http\Controllers\Controller;
use App\Models\DonHang;
use App\Services\CheckoutService;
use App\Services\OrderStatusService;
use App\Services\PayOSService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PayOS\Exceptions\WebhookException;
use PayOS\Models\V2\PaymentRequests\PaymentLink;
use PayOS\Models\V2\PaymentRequests\PaymentLinkStatus;
use PayOS\Models\V2\PaymentRequests\Transaction;
use PayOS\Models\Webhooks\WebhookData;

class PayOSController extends Controller
{
    public function continuePayment(Request $request, int $id, PayOSService $payOS): RedirectResponse
    {
        $nguoiDungID = $request->session()->get('NguoiDungID');
        if (!$nguoiDungID) {
            return redirect()->route('login');
        }

        $order = DonHang::query()
            ->where('DonHangID', $id)
            ->where('NguoiDungID', $nguoiDungID)
            ->firstOrFail();

        $deadline = $order->payOSPaymentDeadline();
        $isOpenOrder = in_array($order->TrangThai, [
            'MoiTao',
            'ChoXacNhan',
            'Chờ xác nhận',
        ], true);
        $canPay = in_array($order->TrangThaiThanhToan, [
            ...DonHang::UNPAID_STATUSES,
            DonHang::PARTIALLY_PAID,
        ], true);

        if (
            strtolower(trim((string) $order->PhuongThucThanhToan)) !== 'payos' ||
            !$isOpenOrder ||
            !$canPay ||
            !$deadline ||
            $deadline->lessThanOrEqualTo(now())
        ) {
            return redirect()->route('order.index')
                ->with('error', 'Đơn hàng đã hết thời hạn hoặc không còn chờ thanh toán.');
        }

        $orderCode = filter_var(
            $order->MaThanhToan,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($orderCode === false) {
            return redirect()->route('order.index')
                ->with('error', 'Không thể xác định link thanh toán của đơn hàng.');
        }

        try {
            $paymentLink = $payOS->getPaymentLink($orderCode);
        } catch (\Throwable $e) {
            report($e);

            // Lúc đặt hàng PayOS bị lỗi nên đơn chưa có link: tạo link mới.
            // Nếu link đã có, PayOS từ chối mã đơn trùng nên không tạo thành hai link.
            $paymentUrl = app(CheckoutService::class)->createPaymentUrl($order);

            return $paymentUrl
                ? redirect()->away($paymentUrl)
                : redirect()->route('order.index')
                    ->with('error', 'Chưa thể xác minh link thanh toán. Vui lòng thử lại.');
        }

        if (
            $paymentLink->orderCode !== $orderCode ||
            $paymentLink->amount !== (int) $order->TongTien ||
            $paymentLink->id === '' ||
            $paymentLink->amountPaid < 0 ||
            $paymentLink->amountRemaining < 0 ||
            $paymentLink->amountPaid + $paymentLink->amountRemaining !== $paymentLink->amount
        ) {
            return redirect()->route('order.index')
                ->with('error', 'Thông tin link thanh toán không khớp với đơn hàng.');
        }

        if (
            $paymentLink->status === PaymentLinkStatus::PAID &&
            $paymentLink->amountPaid === $paymentLink->amount &&
            $paymentLink->amountRemaining === 0
        ) {
            return redirect()->route('payos.return', ['orderCode' => $orderCode]);
        }

        if (
            ! in_array($paymentLink->status, [
                PaymentLinkStatus::PENDING,
                PaymentLinkStatus::UNDERPAID,
            ], true) ||
            $paymentLink->amountRemaining === 0
        ) {
            return redirect()->route('order.index')
                ->with('error', 'Link PayOS không còn có thể tiếp tục thanh toán.');
        }

        return redirect()->away(PayOSService::checkoutUrlFor($paymentLink));
    }

    public function result(Request $request): RedirectResponse
    {
        $nguoiDungID = $request->session()->get('NguoiDungID');
        if (!$nguoiDungID) {
            return $this->redirectLegacyCallback($request, 'return') ?? redirect()->route('login');
        }

        $maThanhToan = filter_var($request->query('orderCode'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        abort_if($maThanhToan === false, 400);

        $donHang = DonHang::query()
            ->where('MaThanhToan', (string) $maThanhToan)
            ->where('PhuongThucThanhToan', 'payos')
            ->where('NguoiDungID', $nguoiDungID)
            ->firstOrFail();

        $status = null;
        try {
            $status = $this->syncPayment(app(PayOSService::class)->getPaymentLink($maThanhToan), $donHang);
        } catch (\Throwable $e) {
            report($e);
        }

        $redirect = redirect()->route('order.index');
        if ($status === 'DaThanhToan') {
            return $redirect->with('success', 'Đã xác nhận thanh toán cho đơn ' . $donHang->MaDonHang . '.');
        }

        return $redirect->with('error', $status === DonHang::PARTIALLY_PAID
            ? 'Đơn ' . $donHang->MaDonHang . ' mới nhận một phần tiền.'
            : 'Chưa xác nhận được thanh toán cho đơn ' . $donHang->MaDonHang . '.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        $nguoiDungID = $request->session()->get('NguoiDungID');
        if (!$nguoiDungID) {
            return $this->redirectLegacyCallback($request, 'cancel') ?? redirect()->route('login');
        }

        $cancelRequested = filter_var(
            $request->query('cancel'),
            FILTER_VALIDATE_BOOLEAN
        ) || strtoupper(trim((string) $request->query('status'))) === 'CANCELLED';
        if (!$cancelRequested) {
            return redirect()->route('order.index')
                ->with('error', 'Không nhận được xác nhận hủy từ PayOS. Đơn hàng vẫn được giữ nguyên.');
        }

        $maThanhToan = filter_var(
            $request->query('orderCode'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        abort_if($maThanhToan === false, 400);

        $donHang = DonHang::query()
            ->where('MaThanhToan', (string) $maThanhToan)
            ->where('PhuongThucThanhToan', 'payos')
            ->where('NguoiDungID', $nguoiDungID)
            ->firstOrFail();

        try {
            $paymentLink = app(PayOSService::class)->getPaymentLink($maThanhToan);
            if ($paymentLink->orderCode !== $maThanhToan || $paymentLink->amount !== (int) $donHang->TongTien) {
                return redirect()->route('order.index')
                    ->with('error', 'Thông tin link thanh toán không khớp với đơn hàng.');
            }
            $paymentStatus = $this->syncPayment($paymentLink, $donHang);
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('order.index')
                ->with('error', 'Chưa thể xác minh trạng thái PayOS. Đơn hàng vẫn được giữ nguyên.');
        }

        if ($paymentStatus === 'DaThanhToan') {
            return redirect()->route('order.index')
                ->with('success', 'Đơn ' . $donHang->MaDonHang . ' đã được thanh toán thành công.');
        }

        if ($paymentStatus === DonHang::PARTIALLY_PAID) {
            return redirect()->route('order.index')
                ->with('error', 'Đơn hàng đã nhận một phần tiền nên chưa thể hủy.');
        }

        // Query callback chỉ mở popup nếu payOS chưa đóng link.
        if (!in_array($paymentLink->status, [PaymentLinkStatus::CANCELLED, PaymentLinkStatus::EXPIRED], true)) {
            return redirect()->route('order.index', ['payment' => $donHang->DonHangID]);
        }

        $cancelled = app(OrderStatusService::class)->change(
            (int) $donHang->DonHangID,
            'DaHuy',
            'khach_hang',
            'Khách hủy thanh toán trên PayOS',
            (int) $nguoiDungID
        );

        if ($cancelled) {
            return redirect()->route('order.index')
                ->with('success', 'Đơn hàng chưa thanh toán đã được hủy.');
        }

        $donHang->refresh();
        if (
            $donHang->TrangThai === 'DaHuy' &&
            $donHang->TrangThaiThanhToan === DonHang::CANCELLED_PAYMENT
        ) {
            return redirect()->route('order.index')
                ->with('success', 'Đơn hàng chưa thanh toán đã được hủy.');
        }

        return redirect()->route('order.index')
            ->with('error', 'PayOS chưa xác nhận có thể hủy đơn. Đơn hàng vẫn được giữ nguyên.');
    }

    private function redirectLegacyCallback(Request $request, string $action): ?RedirectResponse
    {
        $appUrl = rtrim(config('app.url'), '/');
        $appHost = parse_url($appUrl, PHP_URL_HOST);
        $host = $request->getHost();
        $localHosts = ['localhost', '127.0.0.1'];

        if ($host === $appHost || !in_array($host, $localHosts, true) || !in_array($appHost, $localHosts, true)) {
            return null;
        }

        return redirect()->away($appUrl . '/payos/' . $action . '?' . http_build_query($request->query()));
    }

    public function webhook(Request $request): Response
    {
        // Dùng JSON gốc để giữ nguyên dữ liệu ký.
        $payload = json_decode($request->getContent(), true);
        abort_unless(is_array($payload), 400);

        $payOS = app(PayOSService::class);
        try {
            $data = $payOS->verifyWebhook($payload);
        } catch (WebhookException) {
            abort(400, 'Webhook không hợp lệ.');
        }

        // Xác nhận mẫu đăng ký webhook của payOS.
        if ($data->orderCode === 123 && $data->reference === 'TF230204212323'
            && $data->paymentLinkId === '124c33293c43417ab7879e14c8d9eb18') {
            return response()->noContent();
        }

        if ($data->code === '00' && $data->currency === 'VND' && $data->amount > 0) {
            $donHang = DonHang::query()
                ->where('MaThanhToan', (string) $data->orderCode)
                ->where('PhuongThucThanhToan', 'payos')
                ->first();

            if ($donHang) {
                $this->syncPayment($payOS->getPaymentLink($data->orderCode), $donHang, $data);
            }
        }

        return response()->noContent();
    }

    private function syncPayment(PaymentLink $payment, DonHang $donHang, ?WebhookData $webhook = null): ?string
    {
        if ((string) $payment->orderCode !== $donHang->MaThanhToan
            || $payment->amount !== (int) $donHang->TongTien) {
            return null;
        }

        $paid = $payment->status === PaymentLinkStatus::PAID
            && $payment->amountPaid === $payment->amount && $payment->amountRemaining === 0;
        $partial = $payment->amountPaid > 0 && $payment->amountPaid < $payment->amount
            && $payment->amountRemaining === $payment->amount - $payment->amountPaid;
        if (!$paid && !$partial) {
            return null;
        }

        $transactions = collect($payment->transactions)->filter(
            fn (Transaction $transaction) => $transaction->amount > 0 && $transaction->reference !== ''
        );

        if ($webhook && ($payment->id !== $webhook->paymentLinkId || !$transactions->contains(
            fn (Transaction $transaction) => $transaction->reference === $webhook->reference
                && $transaction->amount === $webhook->amount
        ))) {
            return null;
        }

        $transaction = $transactions->sortByDesc('transactionDateTime')->first();
        if (!$transaction) {
            return null;
        }

        $status = $paid ? 'DaThanhToan' : DonHang::PARTIALLY_PAID;
        $updates = ['TrangThaiThanhToan' => $status];
        if ($paid) {
            $updates['MaGiaoDich'] = $transaction->reference;
            $updates['ThoiGianThanhToan'] = Carbon::parse($transaction->transactionDateTime, 'Asia/Ho_Chi_Minh')
                ->setTimezone(config('app.timezone'));
        }

        return DB::transaction(function () use ($donHang, $payment, $updates, $status, $paid): ?string {
            $lockedOrder = DonHang::query()
                ->where('MaThanhToan', (string) $payment->orderCode)
                ->where('PhuongThucThanhToan', 'payos')
                ->where('NguoiDungID', $donHang->NguoiDungID)
                ->where('TongTien', $payment->amount)
                ->lockForUpdate()
                ->find($donHang->getKey());

            if (!$lockedOrder) {
                return null;
            }

            $currentStatus = $lockedOrder->TrangThaiThanhToan;
            if (in_array($currentStatus, DonHang::PAID_STATUSES, true)) {
                return $paid ? $status : null;
            }

            if (!in_array($currentStatus, [...DonHang::UNPAID_STATUSES, DonHang::PARTIALLY_PAID], true)) {
                return null;
            }

            if ($paid && !app(OrderStatusService::class)->deductPaidPayOSStock($lockedOrder)) {
                throw new \RuntimeException('Không thể đối chiếu tồn kho cho đơn payOS ' . $lockedOrder->MaDonHang . '.');
            }

            if (!$lockedOrder->update($updates)) {
                throw new \RuntimeException('Không thể lưu trạng thái thanh toán cho đơn ' . $lockedOrder->MaDonHang . '.');
            }

            // Chỉ lần ghi nhận thanh toán đủ đầu tiên đăng ký gửi email.
            if ($paid) {
                DB::afterCommit(fn () => $this->sendPaymentConfirmation($lockedOrder));
            }

            return $status;
        });
    }

    private function sendPaymentConfirmation(DonHang $donHang): void
    {
        try {
            $email = $donHang->nguoiDung()->value('Email');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                return;
            }

            $thoiGianThanhToan = Carbon::parse($donHang->ThoiGianThanhToan)
                ->tz('Asia/Ho_Chi_Minh')->format('H:i:s d/m/Y');

            Mail::send('user.products.payment-confirmation', compact('donHang', 'thoiGianThanhToan'), function ($message) use ($email, $donHang) {
                $message->to($email)->subject('Dollie - Xác nhận thanh toán đơn ' . $donHang->MaDonHang);
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
