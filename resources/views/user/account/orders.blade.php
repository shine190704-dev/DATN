@extends('layouts.app')

@section('title', 'Đơn hàng của tôi')

@section('content')

@php
    $promptPayOSOrder = null;
    $promptPaymentID = request()->integer('payment');

    // Mã trạng thái trong DB -> nhãn hiển thị
    $statusLabels = [
        'MoiTao'         => 'Đơn mới',
        'ChoXacNhan'     => 'Đơn mới',
        'Chờ xác nhận'   => 'Đơn mới',

        'DaXacNhan'      => 'Đã xác nhận',
        'Đã xác nhận'    => 'Đã xác nhận',

        'DangGiao'       => 'Đang giao',
        'DangGiaoHang'   => 'Đang giao',
        'Đang giao hàng' => 'Đang giao',

        'DaGiao'         => 'Chờ xác nhận',
        'Đã giao'        => 'Chờ xác nhận',

        'HoanThanh'      => 'Đã nhận',
        'Hoàn thành'     => 'Đã nhận',

        'DaHuy'          => 'Đã hủy',
        'Đã hủy'         => 'Đã hủy',
    ];

    $searchParams = $search !== '' ? ['search' => $search] : [];
@endphp


<main class="account-page">

    {{-- SIDEBAR --}}
    @include('partials.account-sidebar')


    {{-- NỘI DUNG --}}
    <section class="account-content order-list-content">

        <div class="account-title-wrap">
            <h1 class="account-page-title">Đơn hàng của tôi</h1>
        </div>


        {{-- THÔNG BÁO --}}
        @if(session('success'))
            <div class="order-alert order-alert-success">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="order-alert order-alert-error">
                {{ session('error') }}
            </div>
        @endif


        {{-- BỘ LỌC TRẠNG THÁI --}}
        <div class="order-filter">

            {{-- TẤT CẢ --}}
            {{-- TẤT CẢ --}}
            <a href="{{ route('order.index', $searchParams) }}"
            class="{{ request('status') ? '' : 'active' }}">
                Tất cả ({{ $orderCounts['TatCa'] ?? 0 }})
            </a>

            {{-- ĐƠN MỚI --}}
            <a href="{{ route('order.index', ['status' => 'ChoXacNhan', ...$searchParams]) }}"
            class="{{ request('status') === 'ChoXacNhan' ? 'active' : '' }}">
             Đơn mới ({{ $orderCounts['ChoXacNhan'] ?? 0 }})
            </a>

            {{-- ĐÃ XÁC NHẬN --}}
            <a href="{{ route('order.index', ['status' => 'DaXacNhan', ...$searchParams]) }}"
            class="{{ request('status') === 'DaXacNhan' ? 'active' : '' }}">
                Đã xác nhận ({{ $orderCounts['DaXacNhan'] ?? 0 }})
            </a>

            {{-- ĐANG GIAO --}}
            <a href="{{ route('order.index', ['status' => 'DangGiao', ...$searchParams]) }}"
            class="{{ request('status') === 'DangGiao' ? 'active' : '' }}">
             Đang giao ({{ $orderCounts['DangGiao'] ?? 0 }})
            </a>

            {{-- ĐÃ GIAO, CHỜ KHÁCH XÁC NHẬN --}}
            <a href="{{ route('order.index', ['status' => 'DaGiao', ...$searchParams]) }}"
             class="{{ request('status') === 'DaGiao' ? 'active' : '' }}">
                Chờ xác nhận ({{ $orderCounts['DaGiao'] ?? 0 }})
            </a>

            {{-- KHÁCH ĐÃ XÁC NHẬN NHẬN HÀNG --}}
            <a href="{{ route('order.index', ['status' => 'HoanThanh', ...$searchParams]) }}"
             class="{{ request('status') === 'HoanThanh' ? 'active' : '' }}">
                Đã nhận ({{ $orderCounts['HoanThanh'] ?? 0 }})
            </a>

            {{-- ĐÃ HỦY --}}
            <a href="{{ route('order.index', ['status' => 'DaHuy', ...$searchParams]) }}"
            class="{{ request('status') === 'DaHuy' ? 'active' : '' }}">
             Đã hủy ({{ $orderCounts['DaHuy'] ?? 0 }})
            </a>

         </div>

        {{-- TÌM KIẾM SẢN PHẨM TRONG ĐƠN HÀNG --}}
        <form action="{{ route('order.index') }}" method="GET" class="order-search">
            @if(request('status'))
                <input type="hidden" name="status" value="{{ request('status') }}">
            @endif
            <input
                type="text"
                name="search"
                value="{{ $search }}"
                placeholder="Tìm tên sản phẩm, mã SKU..."
                aria-label="Tìm tên sản phẩm hoặc mã SKU"
            >
            <button type="submit" aria-label="Tìm kiếm">
                <span class="order-search-icon"></span>
            </button>
        </form>


        {{-- DANH SÁCH ĐƠN --}}
        @forelse($orders as $order)

            @php
                // Đơn COD được hủy đến trước khi bàn giao vận chuyển.
                $isPayOS = strtolower(trim((string) $order->PhuongThucThanhToan)) === 'payos';
                $isCOD = strtolower(trim((string) $order->PhuongThucThanhToan)) === 'cod';
                $isNewOrder = in_array($order->TrangThai, [
                    'MoiTao',
                    'ChoXacNhan',
                    'Chờ xác nhận',
                ], true);
                $canCancel = ($isNewOrder && (!$isPayOS || in_array(
                    $order->TrangThaiThanhToan,
                    \App\Models\DonHang::UNPAID_STATUSES,
                    true
                ))) || ($isCOD && in_array($order->TrangThai, ['DaXacNhan', 'Đã xác nhận'], true)
                    && !in_array($order->TrangThaiThanhToan, \App\Models\DonHang::PAID_STATUSES, true));
                $payOSDeadline = $isPayOS ? $order->payOSPaymentDeadline() : null;
                $canContinuePayOS = $isPayOS
                    && $isNewOrder
                    && in_array($order->TrangThaiThanhToan, [
                        ...\App\Models\DonHang::UNPAID_STATUSES,
                        \App\Models\DonHang::PARTIALLY_PAID,
                    ], true)
                    && $payOSDeadline
                    && $payOSDeadline->isFuture();

                if ($canContinuePayOS && (int) $order->DonHangID === $promptPaymentID) {
                    $promptPayOSOrder = $order;
                }

                // Chỉ cho khách xác nhận sau khi quản trị viên đánh dấu đã giao
                $canReceive = in_array($order->TrangThai, [
                    'DaGiao',
                    'Đã giao',
                ], true);
                

                // Chỉ hiện nút nếu đơn đã nhận và còn sản phẩm chưa đánh giá
                $canReview = $order->TrangThai === 'HoanThanh'
                    && $order->items->contains(
                        fn ($item) => !$item->daDanhGia
                    );
            @endphp


            {{-- THẺ ĐƠN HÀNG --}}
            <div class="order-card">


                {{-- HEADER --}}
                <div class="order-card-header">

                    <div>
                        Mã đơn
                        <strong>
                            #{{ $order->MaDonHang }}
                        </strong>
                    </div>


                    <div>
                        Đặt ngày
                        <strong>
                            {{ \Carbon\Carbon::parse($order->NgayTao)->format('d/m/Y') }}
                        </strong>
                    </div>


                    {{-- BADGE TRẠNG THÁI --}}
                    <span class="order-status">
                        {{ $statusLabels[$order->TrangThai] ?? $order->TrangThai }}
                    </span>

                </div>

                {{-- SẢN PHẨM --}}
                <div class="order-products">

                    @foreach($order->items as $item)

                        <div class="order-product">


                            {{-- HÌNH ẢNH --}}
                            <div class="order-product-image">

                                @if($item->HinhAnh)

                                    <img
                                        src="{{ asset('images/' . $item->HinhAnh) }}"
                                        alt="{{ $item->TenSanPham }}"
                                    >

                                @endif

                            </div>


                            {{-- THÔNG TIN SẢN PHẨM --}}
                            <div class="order-product-info">

                                <strong>
                                    {{ $item->TenSanPham }}
                                </strong>

                                <span>
                                    Số lượng: {{ $item->SoLuong }}
                                </span>


                                @if($item->KichThuoc)

                                    <span>
                                        Kích thước: {{ $item->KichThuoc }}
                                    </span>

                                @endif


                                @if($item->MauSac)

                                    <span>
                                        Màu: {{ $item->MauSac }}
                                    </span>

                                @endif

                            </div>


                            {{-- GIÁ --}}
                            <div class="order-product-price">

                                {{ number_format(
                                    $item->GiaTaiThoiDiemMua * $item->SoLuong,
                                    0,
                                    ',',
                                    '.'
                                ) }} VND

                            </div>

                        </div>

                    @endforeach

                </div>


                {{-- FOOTER --}}
                <div class="order-card-footer">


                    {{-- TỔNG TIỀN --}}
                    <div class="order-total">

                        <span>
                            TỔNG TIỀN:
                        </span>

                        <strong>
                            {{ number_format(
                                $order->TongTien,
                                0,
                                ',',
                                '.'
                            ) }} VND
                        </strong>

                    </div>


                    {{-- CÁC NÚT --}}
                    <div class="order-actions">


                        {{-- CHI TIẾT --}}
                    <button
                        type="button"
                        class="order-detail-btn"
                        data-detail-id="{{ $order->DonHangID }}"
                    >
                        Chi tiết
                    </button>

                        @if($canContinuePayOS)
                            <a
                                href="{{ route('payos.continue', $order->DonHangID) }}"
                                data-payment-return="{{ route('order.index', ['payment' => $order->DonHangID]) }}"
                                class="order-pay-btn"
                            >
                                Tiếp tục thanh toán
                            </a>
                        @endif


                        {{-- Hủy đơn khi còn đủ điều kiện. --}}
                        @if($canCancel)

                            <button
                                type="button"
                                class="order-cancel-btn"
                                data-cancel-url="{{ route('order.cancel', $order->DonHangID) }}"
                            >
                                Hủy đơn
                            </button>

                        @endif


                        {{-- ĐÃ NHẬN HÀNG
                             CHỈ HIỆN KHI TRẠNG THÁI = DaGiao
                        --}}
                        @if($canReceive)

                            <button
                                type="button"
                                class="order-receive-btn"
                                data-receive-url="{{ route('order.receive', $order->DonHangID) }}"
                            >
                                Đã nhận hàng
                            </button>

                        @endif


                        {{-- ĐÁNH GIÁ
                             CHỈ HIỆN KHI TRẠNG THÁI = HoanThanh
                        --}}
                        @if($canReview)

                            <a
                                href="{{ route('reviews.index') }}"
                                class="order-review-btn"
                            >
                                Đánh giá
                            </a>

                        @elseif($order->TrangThai === 'HoanThanh' && $order->items->isNotEmpty())

                            <span class="order-reviewed-btn">
                                Đã đánh giá
                            </span>

                        @endif

                    </div>

                </div>

            </div>


        @empty

            <div class="order-empty">

                <p>
                    Bạn chưa có đơn hàng nào.
                </p>

            </div>

        @endforelse

        {{-- =========================================================
     POPUP CHI TIẾT ĐƠN HÀNG
========================================================= --}}

@foreach($orders as $order)

    @php
        $subtotal = $order->items->sum(
            fn ($item) => $item->GiaTaiThoiDiemMua * $item->SoLuong
        );

        $giamGia = (float) ($order->SoTienGiam ?? 0);

        $phiVanChuyen = $order->shippingFee((int) $subtotal);

        $paymentLabels = [
            'ChuaThanhToan' => 'Chưa thanh toán',
            'DaThanhToan'   => 'Đã thanh toán',
            'KhongPhatSinh' => 'Không phát sinh thanh toán',
        ];
        $isPayOS = strtolower(trim((string) $order->PhuongThucThanhToan)) === 'payos';
        $payOSDeadline = $isPayOS ? $order->payOSPaymentDeadline() : null;
        $paymentDeadline = $isPayOS
            ? \App\Models\DonHang::formatPaymentDeadline($payOSDeadline?->toDateTimeString())
            : null;
        $paymentStatus = $isPayOS ? \App\Models\DonHang::payOSPaymentLabel($order->TrangThaiThanhToan)
            : ($paymentLabels[$order->TrangThaiThanhToan] ?? $order->TrangThaiThanhToan);
        $canContinuePayOS = $isPayOS
            && in_array($order->TrangThai, ['MoiTao', 'ChoXacNhan', 'Chờ xác nhận'], true)
            && in_array($order->TrangThaiThanhToan, [
                ...\App\Models\DonHang::UNPAID_STATUSES,
                \App\Models\DonHang::PARTIALLY_PAID,
            ], true)
            && $payOSDeadline
            && $payOSDeadline->isFuture();

    @endphp

    <dialog
        class="order-detail-dialog"
        id="orderDetail{{ $order->DonHangID }}"
    >

        <div class="order-detail-popup">

            {{-- HEADER --}}
            <div class="order-detail-header">

                <div>
                    <h2>
                        {{ $order->isExchange() ? 'Đơn đổi hàng' : 'Đơn hàng' }}
                        <span>#{{ $order->MaDonHang }}</span>
                    </h2>

                    <p>
                        Đặt ngày
                        <strong>
                            {{ \Carbon\Carbon::parse($order->NgayTao)->format('d/m/Y') }}
                        </strong>
                    </p>
                </div>

                <button
                    type="button"
                    class="order-detail-close"
                    data-detail-close="{{ $order->DonHangID }}"
                >
                    ×
                </button>

            </div>

            @include('partials.order-return-status', ['returnStatuses' => $order->returnStatuses])

            {{-- SẢN PHẨM --}}
            <div class="order-detail-products">

                @foreach($order->items as $item)

                    <div class="order-detail-product">

                        {{-- ẢNH --}}
                        <div class="order-detail-product-image">

                            @if($item->HinhAnh)

                                <img
                                    src="{{ asset('images/' . $item->HinhAnh) }}"
                                    alt="{{ $item->TenSanPham }}"
                                >

                            @endif

                        </div>


                        {{-- THÔNG TIN --}}
                        <div class="order-detail-product-info">

                            <strong>
                                {{ $item->TenSanPham }}
                            </strong>

                            <span>
                                Số lượng: {{ $item->SoLuong }}

                                @if($item->KichThuoc)
                                    · Kích thước: {{ $item->KichThuoc }}
                                @endif

                                @if($item->MauSac)
                                    · Màu: {{ $item->MauSac }}
                                @endif
                            </span>

                            @if($order->TrangThai === 'HoanThanh' && $item->daDanhGia)

                                <span class="order-product-reviewed">
                                    Đã đánh giá
                                </span>

                            @endif

                            @include('partials.order-return-status', ['returnStatuses' => $item->returnStatuses])

                        </div>


                        {{-- GIÁ --}}
                        <div class="order-detail-product-price">

                            {{ number_format(
                                $item->GiaTaiThoiDiemMua * $item->SoLuong,
                                0,
                                ',',
                                '.'
                            ) }} VND

                        </div>

                    

                    </div>

                @endforeach

            </div>


            {{-- TỔNG TIỀN --}}
            <div class="order-detail-summary">

                <div>
                    <span>Tạm tính:</span>

                    <strong>
                        {{ number_format(
                            $subtotal,
                            0,
                            ',',
                            '.'
                        ) }} VND
                    </strong>
                </div>


                <div>
                    <span>Phí vận chuyển:</span>

                    <strong>
                        @if($phiVanChuyen > 0)

                            {{ number_format(
                                $phiVanChuyen,
                                0,
                                ',',
                                '.'
                            ) }} VND

                        @else

                            Miễn phí

                        @endif
                    </strong>
                </div>


                @if($giamGia > 0)

                    <div>
                        <span>Mã giảm giá:</span>

                        <strong class="order-detail-discount">
                            -{{ number_format(
                                $giamGia,
                                0,
                                ',',
                                '.'
                            ) }} VND
                        </strong>
                    </div>

                @endif


                <div class="order-detail-total">

                    <span>TỔNG TIỀN:</span>

                    <strong>
                        {{ number_format(
                            $order->TongTien,
                            0,
                            ',',
                            '.'
                        ) }} VND
                    </strong>

                </div>

            </div>

            {{-- THÔNG TIN NHẬN HÀNG --}}
                    <div class="order-detail-info">

                        <p>
                            <span>Người nhận:</span>
                            <strong>{{ $order->TenNguoiNhan }}</strong>
                        </p>

                        <p>
                            <span>Số điện thoại:</span>
                            <strong>{{ $order->SoDienThoaiNguoiNhan }}</strong>
                        </p>

                        <p>
                            <span>Địa chỉ:</span>
                            <strong>{{ $order->DiaChiNhanHang }}</strong>
                        </p>

                        <p>
                            <span>Thanh toán:</span>
                            <strong>
                                {{ $order->isExchange() ? 'Đổi hàng' : ($isPayOS ? \App\Models\DonHang::PAYOS_LABEL : strtoupper($order->PhuongThucThanhToan)) }}
                                ({{ $paymentStatus }})
                            </strong>
                        </p>

                        @if($paymentDeadline)
                            <p><span>Hạn thanh toán:</span> <strong>{{ $paymentDeadline }}</strong></p>
                        @endif
                        @if($canContinuePayOS)
                            <a
                                href="{{ route('payos.continue', $order->DonHangID) }}"
                                data-payment-return="{{ route('order.index', ['payment' => $order->DonHangID]) }}"
                                class="order-pay-btn"
                            >
                                Tiếp tục thanh toán
                            </a>
                        @endif

                    </div>

                    {{-- CÁC MỐC THỜI GIAN --}}
                    <div class="order-detail-timeline">
                        <p>
                            <span>Thời gian đặt hàng:</span>
                            <strong>
                                {{ $order->ThoiGianDatHang
                                    ? \Carbon\Carbon::parse($order->ThoiGianDatHang)->format('d/m/Y H:i')
                                    : 'Chưa có dữ liệu' }}
                            </strong>
                        </p>
                        <p>
                            <span>Thời gian bắt đầu giao hàng:</span>
                            <strong>
                                {{ $order->ThoiGianDangGiao
                                    ? \Carbon\Carbon::parse($order->ThoiGianDangGiao)->format('d/m/Y H:i')
                                    : 'Chưa cập nhật' }}
                            </strong>
                        </p>
                        <p>
                            <span>Thời gian giao hàng thành công:</span>
                            <strong>
                                {{ $order->ThoiGianDaGiao
                                    ? \Carbon\Carbon::parse($order->ThoiGianDaGiao)->format('d/m/Y H:i')
                                    : 'Chưa cập nhật' }}
                            </strong>
                        </p>
                    </div>


        </div>

    </dialog>

@endforeach

    </section>

</main>


{{-- =========================================================
     HỘP XÁC NHẬN HỦY ĐƠN
========================================================= --}}

<dialog
    class="order-confirm"
    id="cancelDialog"
>

    <form
        method="POST"
        id="cancelForm"
    >

        @csrf

        <p>
            Bạn có chắc muốn hủy đơn hàng này không?
        </p>


        <div class="order-confirm-actions">

            <button
                type="button"
                class="order-confirm-no"
                id="cancelClose"
            >
                Không
            </button>


            <button
                type="submit"
                class="order-cancel-btn"
            >
                Hủy đơn
            </button>

        </div>

    </form>

</dialog>


{{-- =========================================================
     HỘP XÁC NHẬN ĐÃ NHẬN HÀNG
========================================================= --}}

<dialog
    class="order-confirm"
    id="receiveDialog"
>

    <form
        method="POST"
        id="receiveForm"
    >

        @csrf

        <p>
            Bạn xác nhận đã nhận được hàng?
        </p>


        <div class="order-confirm-actions">

            <button
                type="button"
                class="order-confirm-no"
                id="receiveClose"
            >
                Không
            </button>


            <button
                type="submit"
                class="order-receive-btn"
            >
                Đã nhận hàng
            </button>

        </div>

    </form>

</dialog>



@if($promptPayOSOrder)
    <dialog class="order-confirm" id="payOSPaymentDialog" aria-labelledby="payOSPaymentPrompt" tabindex="-1" autofocus>
        <form method="POST" action="{{ route('order.cancel', $promptPayOSOrder->DonHangID) }}">
            @csrf

            <p id="payOSPaymentPrompt">Bạn có muốn tiếp tục thanh toán đơn #{{ $promptPayOSOrder->MaDonHang }} không?</p>

            <div class="order-confirm-actions">
                @if(in_array($promptPayOSOrder->TrangThaiThanhToan, \App\Models\DonHang::UNPAID_STATUSES, true))
                    <button type="submit" class="order-cancel-btn">Hủy thanh toán</button>
                @endif
                <a class="order-pay-btn" href="{{ route('payos.continue', $promptPayOSOrder->DonHangID) }}">Tiếp tục thanh toán</a>
            </div>
        </form>
    </dialog>

@endif

@push('scripts')
    <script>
        document.addEventListener('click', (event) => {
            const link = event.target.closest('[data-payment-return]');
            if (link && !event.defaultPrevented && !event.ctrlKey && !event.metaKey && !event.shiftKey && !event.altKey && event.button === 0) {
                history.replaceState(history.state, '', link.dataset.paymentReturn);
            }
        });

        window.addEventListener('pageshow', (event) => {
            if (event.persisted && new URL(window.location.href).searchParams.has('payment')) {
                window.location.reload();
                return;
            }

            const dialog = document.getElementById('payOSPaymentDialog');
            if (dialog && !dialog.open) dialog.showModal();
        });
    </script>
@endpush

@endsection
