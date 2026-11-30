@extends('layouts.admin')

@section('content')

@vite([
    'resources/css/admin/orders.css',
    'resources/js/admin/order.js'
])

@php
    $tabs = [
        'all' => 'Tất cả',
        'new' => 'Đơn mới',
        'confirmed' => 'Đã xác nhận',
        'shipping' => 'Đang giao',
        'delivered' => 'Đã giao',
        'completed' => 'Đã nhận',
        'cancelled' => 'Đã hủy',
    ];

    $statusMap = [
        'MoiTao' => 'new',
        'ChoXacNhan' => 'new',
        'Chờ xác nhận' => 'new',

        'DaXacNhan' => 'confirmed',
        'Đã xác nhận' => 'confirmed',

        'DangGiao' => 'shipping',
        'DangGiaoHang' => 'shipping',
        'Đang giao hàng' => 'shipping',

        'DaGiao' => 'delivered',
        'Đã giao' => 'delivered',

        'HoanThanh' => 'completed',
        'Hoàn thành' => 'completed',

        'DaHuy' => 'cancelled',
        'Đã hủy' => 'cancelled',
    ];
@endphp

<div class="order-page">

    {{-- ========================================
         TIÊU ĐỀ
    ======================================== --}}

    <div class="order-heading">
        <h2>QUẢN LÝ ĐƠN HÀNG</h2>
    </div>

    {{-- ========================================
         THÔNG BÁO
    ======================================== --}}

    @if (session('success'))
        <div class="order-alert order-alert-success">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="order-alert order-alert-error">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="order-alert order-alert-error">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    {{-- Thông báo từ JavaScript --}}
    <div id="orderAlert" class="order-alert" hidden></div>

    {{-- ========================================
         TAB TRẠNG THÁI
    ======================================== --}}

    <div class="order-tabs">

        @foreach ($tabs as $key => $label)

            <a
                href="{{ route('admin.order.index', [
                    'status' => $key,
                    'search' => $keyword ?? '',
                ]) }}"
                class="order-tab {{ $status === $key ? 'active' : '' }}"
                @if ($status === $key)
                    aria-current="page"
                @endif
            >
                {{ $label }}
                ({{ $counts[$key] ?? 0 }})
            </a>

        @endforeach

    </div>

    {{-- ========================================
         TÌM KIẾM ĐƠN HÀNG
    ======================================== --}}

    <form
        action="{{ route('admin.order.index') }}"
        method="GET"
        class="order-search"
    >

        <input
            type="hidden"
            name="status"
            value="{{ $status }}"
        >

        <input
            type="text"
            name="search"
            value="{{ $keyword ?? '' }}"
            placeholder="Tìm kiếm đơn hàng..."
            aria-label="Tìm kiếm đơn hàng"
        >

        <button type="submit" aria-label="Tìm kiếm">

            <svg
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                aria-hidden="true"
            >
                <circle cx="11" cy="11" r="7"/>
                <path d="M16 16l5 5"/>
            </svg>

        </button>

    </form>

    {{-- ========================================
         BẢNG DANH SÁCH ĐƠN HÀNG
    ======================================== --}}

    <div class="order-table-wrap">

        <table class="order-table">

            <thead>
                <tr>
                    <th>Mã đơn</th>
                    <th>Khách hàng</th>
                    <th>Ngày đặt</th>
                    <th>Tổng tiền</th>
                    <th>Thanh toán</th>
                    <th>Trạng thái</th>
                    <th>Chi tiết</th>
                </tr>
            </thead>

            <tbody>

                @forelse ($orders as $order)

                    @php
                        $statusKey =
                            $statusMap[$order->TrangThai]
                            ?? 'unknown';

                        $customerName = trim(
                            ($order->Ho ?? '') . ' ' .
                            ($order->Ten ?? '')
                        );

                        $isCOD = strtolower(
                            trim((string) $order->PhuongThucThanhToan)
                        ) === 'cod';
                    @endphp

                    <tr>

                        {{-- Mã đơn hàng --}}
                        <td class="order-code">
                            {{ $order->MaDonHang }}
                        </td>

                        {{-- Tên khách hàng --}}
                        <td>
                            {{ $customerName ?: $order->TenNguoiNhan }}
                        </td>

                        {{-- Ngày đặt --}}
                        <td>
                            {{ $order->NgayTao
                                ? \Carbon\Carbon::parse(
                                    $order->NgayTao
                                )->format('d/m/Y')
                                : '—' }}
                        </td>

                        {{-- Tổng tiền --}}
                        <td class="order-total">
                            {{ number_format(
                                $order->TongTien,
                                0,
                                ',',
                                '.'
                            ) }}đ
                        </td>

                        {{-- Phương thức thanh toán --}}
                        <td>
                            <span class="order-payment {{ $isCOD
                                ? 'order-payment-cod'
                                : 'order-payment-online' }}">

                                {{ $isCOD ? 'COD' : 'Online' }}

                            </span>
                        </td>

                        {{-- Trạng thái --}}
                        <td>
                            <span class="order-status order-status-{{ $statusKey }}">

                                {{ $tabs[$statusKey]
                                    ?? $order->TrangThai }}

                            </span>
                        </td>

                        {{-- Nút xem chi tiết --}}
                        <td>
                            <button
                                type="button"
                                class="order-btn order-btn-view"
                                data-order-action="view"
                                data-order-id="{{ $order->DonHangID }}"
                            >
                                Xem
                            </button>
                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="7" class="order-empty">

                            @if (!empty($keyword))
                                Không tìm thấy đơn hàng phù hợp.
                            @else
                                Chưa có đơn hàng nào.
                            @endif

                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    {{-- ========================================
         PHÂN TRANG
    ======================================== --}}

    @if ($orders->hasPages())

        <div class="order-pagination">

            <span class="order-pagination-info">
                Hiển thị {{ $orders->firstItem() }}
                - {{ $orders->lastItem() }}
                / {{ $orders->total() }} đơn hàng
            </span>

            <div class="order-pagination-links">

                @if ($orders->onFirstPage())
                    <span class="order-page-link disabled">
                        ‹
                    </span>
                @else
                    <a
                        href="{{ $orders->previousPageUrl() }}"
                        class="order-page-link"
                        aria-label="Trang trước"
                    >
                        ‹
                    </a>
                @endif

                @for (
                    $page = max(1, $orders->currentPage() - 2);
                    $page <= min(
                        $orders->lastPage(),
                        $orders->currentPage() + 2
                    );
                    $page++
                )

                    <a
                        href="{{ $orders->url($page) }}"
                        class="order-page-link {{ $orders->currentPage() === $page
                            ? 'active'
                            : '' }}"
                    >
                        {{ $page }}
                    </a>

                @endfor

                @if ($orders->hasMorePages())
                    <a
                        href="{{ $orders->nextPageUrl() }}"
                        class="order-page-link"
                        aria-label="Trang sau"
                    >
                        ›
                    </a>
                @else
                    <span class="order-page-link disabled">
                        ›
                    </span>
                @endif

            </div>

        </div>

    @endif

</div>

{{-- ========================================
     POPUP CHI TIẾT ĐƠN HÀNG
======================================== --}}

<div
    class="order-modal-overlay"
    id="orderModal"
    aria-hidden="true"
    hidden
>

    <div
        class="order-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="orderModalTitle"
    >

        {{-- Nút đóng popup --}}
        <button
            type="button"
            class="order-modal-close"
            id="orderModalClose"
            aria-label="Đóng"
        >
            ×
        </button>

        {{-- Tiêu đề popup --}}
        <div class="order-modal-heading">

            <h3 id="orderModalTitle">
                CHI TIẾT ĐƠN HÀNG
            </h3>

            <p id="orderModalDate"></p>

        </div>

        {{-- Trạng thái đang tải --}}
        <div
            id="orderModalLoading"
            class="order-modal-loading"
            role="status"
            hidden
        >
            Đang tải thông tin đơn hàng...
        </div>

        {{-- Thông báo lỗi trong popup --}}
        <div
            id="orderModalError"
            class="order-modal-error"
            role="alert"
            hidden
        ></div>

        {{-- Nội dung popup --}}
        <div id="orderModalContent" hidden>

            {{-- ========================================
                 THÔNG TIN NGƯỜI NHẬN
            ======================================== --}}

            <div class="order-recipient">

                <h4>THÔNG TIN NGƯỜI NHẬN</h4>

                <div class="order-recipient-grid">

                    <div class="order-info-item">
                        <span>Họ và tên:</span>
                        <strong id="orderRecipientName"></strong>
                    </div>

                    <div class="order-info-item">
                        <span>Số điện thoại:</span>
                        <strong id="orderRecipientPhone"></strong>
                    </div>

                    <div class="order-info-item order-info-full">
                        <span>Địa chỉ:</span>
                        <strong id="orderRecipientAddress"></strong>
                    </div>

                    <div class="order-info-item">
                        <span>Phương thức thanh toán:</span>
                        <strong id="orderPaymentMethod"></strong>
                    </div>

                    <div class="order-info-item">
                        <span>Trạng thái thanh toán:</span>
                        <strong id="orderPaymentStatus"></strong>
                    </div>

                </div>

            </div>

            {{-- ========================================
                 DANH SÁCH SẢN PHẨM
            ======================================== --}}

            <div class="order-products">

                <h4>SẢN PHẨM ĐÃ ĐẶT</h4>

                {{-- JavaScript sẽ thêm sản phẩm vào đây --}}
                <div
                    id="orderProductList"
                    class="order-product-list"
                ></div>

            </div>

            {{-- ========================================
                 TỔNG TIỀN ĐƠN HÀNG
            ======================================== --}}

            <div class="order-summary">

                <div class="order-summary-row">
                    <span>Tổng tiền sản phẩm</span>
                    <strong id="orderSubtotal"></strong>
                </div>

                <div class="order-summary-row">
                    <span>Phí vận chuyển</span>
                    <strong id="orderShippingFee"></strong>
                </div>

                <div class="order-summary-row">
                    <span>Giảm giá</span>
                    <strong id="orderDiscount"></strong>
                </div>

                <div class="order-summary-divider"></div>

                <div class="order-summary-row order-summary-total">
                    <span>Tổng thanh toán</span>
                    <strong id="orderGrandTotal"></strong>
                </div>

            </div>

            {{-- ========================================
                 THAO TÁC XỬ LÝ ĐƠN HÀNG
            ======================================== --}}

            <div class="order-modal-footer">

                <p
                    id="orderStatusMessage"
                    class="order-status-message"
                ></p>

                {{-- JavaScript hiển thị nút theo trạng thái --}}
                <div
                    id="orderModalActions"
                    class="order-modal-actions"
                ></div>

            </div>

        </div>

    </div>

</div>

{{-- ========================================
     POPUP XÁC NHẬN CẬP NHẬT TRẠNG THÁI
======================================== --}}

<div
    class="order-modal-overlay"
    id="orderConfirmModal"
    aria-hidden="true"
    hidden
>

    <div
        class="order-confirm-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="orderConfirmTitle"
    >

        <button
            type="button"
            class="order-modal-close"
            id="orderConfirmClose"
            aria-label="Đóng"
        >
            ×
        </button>

        <h3 id="orderConfirmTitle">
            XÁC NHẬN THAO TÁC
        </h3>

        <p id="orderConfirmMessage"></p>

        <div id="orderNoteGroup" hidden>

            <label for="orderNote">
                Ghi chú
            </label>

            <textarea
                id="orderNote"
                maxlength="100"
                rows="3"
                placeholder="Nhập ghi chú (nếu có)..."
            ></textarea>

        </div>

        <div class="order-confirm-actions">

            <button
                type="button"
                class="order-btn order-btn-cancel"
                id="orderConfirmCancel"
            >
                Quay lại
            </button>

            <button
                type="button"
                class="order-btn order-btn-confirm"
                id="orderConfirmSubmit"
            >
                Xác nhận
            </button>

        </div>

    </div>

</div>

{{-- ========================================
     CẤU HÌNH JAVASCRIPT
======================================== --}}

<div
    id="orderPageConfig"
    data-config="{{ json_encode([
        'indexUrl' => route('admin.order.index'),

        'showUrl' => route(
            'admin.order.show',
            ['id' => '__ID__']
        ),

        'updateStatusUrl' => route(
            'admin.order.updateStatus',
            ['id' => '__ID__']
        ),

        'csrfToken' => csrf_token(),

        'assetUrl' => asset(''),
    ]) }}"
    hidden
></div>

@endsection
