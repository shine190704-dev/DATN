@extends('layouts.app')

@php
    $isPayOS = strtolower(trim((string) $donHang->PhuongThucThanhToan)) === 'payos';
    $paymentDeadline = $isPayOS ? \App\Models\DonHang::formatPaymentDeadline($donHang->ThoiHanThanhToan) : null;
    // Đơn PayOS chưa trả tiền thì không báo thành công, để khách không tưởng đã thanh toán.
    $isUnpaid = $isPayOS && in_array($donHang->TrangThaiThanhToan, \App\Models\DonHang::UNPAID_STATUSES, true);
    $canPay = $isUnpaid && $donHang->payOSPaymentDeadline()?->isFuture();
    $title = $isUnpaid ? 'Đơn hàng chưa thanh toán' : 'Đặt hàng thành công';
@endphp

@section('title', $title)

@section('content')

<main class="order-success-page">

    <div class="order-success-container">

        <div class="order-success-icon {{ $isUnpaid ? 'is-unpaid' : '' }}">
            {{ $isUnpaid ? '!' : '✓' }}
        </div>

        <h1 class="order-success-title">
            {{ $title }}{{ $isUnpaid ? '' : '!' }}
        </h1>

        <p class="order-success-desc">
            @if($canPay)
                Đơn đã được tạo nhưng chưa thanh toán. Vui lòng thanh toán trước {{ $paymentDeadline }}.
            @elseif($isUnpaid)
                Đơn hàng đã quá hạn thanh toán.
            @else
                Cảm ơn bạn đã mua hàng. Đơn hàng của bạn đang được xử lý.
            @endif
        </p>

        <div class="order-success-code">
            Mã đơn hàng: <strong>{{ $donHang->MaDonHang }}</strong>
        </div>

        <div class="order-success-info">

            <div class="order-success-row">
                <span>Người nhận:</span>
                <strong>{{ $donHang->TenNguoiNhan }}</strong>
            </div>

            <div class="order-success-row">
                <span>Số điện thoại:</span>
                <strong>{{ $donHang->SoDienThoaiNguoiNhan }}</strong>
            </div>

            <div class="order-success-row">
                <span>Địa chỉ giao hàng:</span>
                <strong>{{ $donHang->DiaChiNhanHang }}</strong>
            </div>

            <div class="order-success-row">
                <span>Phương thức thanh toán:</span>
                <strong>
                    {{ $isPayOS ? \App\Models\DonHang::PAYOS_LABEL : ($donHang->PhuongThucThanhToan === 'cod' ? 'Thanh toán khi nhận hàng' : 'Chuyển khoản ngân hàng') }}
                </strong>
            </div>

            @if($isPayOS)
                <div class="order-success-row">
                    <span>Trạng thái thanh toán:</span>
                    <strong>{{ \App\Models\DonHang::payOSPaymentLabel($donHang->TrangThaiThanhToan) }}</strong>
                </div>

                @if($paymentDeadline)
                    <div class="order-success-row">
                        <span>Hạn thanh toán:</span>
                        <strong>{{ $paymentDeadline }}</strong>
                    </div>
                @endif
            @endif

            <div class="order-success-row order-success-total">
                <span>Tổng tiền:</span>
                <strong>{{ number_format($donHang->TongTien, 0, ',', '.') }} VND</strong>
            </div>

        </div>

        <div class="order-success-products">

        <!-- =====    Nếu muốn hiện sản phẩm thì ở đây nè ===-->

        </div>

        @if($canPay)
            <a href="{{ route('payos.continue', $donHang->DonHangID) }}" class="order-success-btn order-success-pay-btn">
                Thanh toán ngay
            </a>
        @endif

        <a href="{{ route('home') }}" class="order-success-btn">
            Về trang chủ
        </a>

    </div>

</main>

@endsection