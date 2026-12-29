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

    <div class="order-statistics" aria-label="Thống kê đơn hàng">
        <div class="order-stat-card">
            <div class="order-stat-info"><span>Tổng đơn hàng</span><strong>{{ number_format($statistics['total'], 0, ',', '.') }}</strong></div>
            <div class="order-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 10h6M9 14h6M9 18h4"/></svg></div>
        </div>
        <div class="order-stat-card">
            <div class="order-stat-info"><span>Đơn hàng COD</span><strong>{{ number_format($statistics['cod'], 0, ',', '.') }}</strong></div>
            <div class="order-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="12" cy="12" r="3"/><path d="M3 9h2M19 15h2"/></svg></div>
        </div>
        <div class="order-stat-card">
            <div class="order-stat-info"><span>Đơn thanh toán online</span><strong>{{ number_format($statistics['online'], 0, ',', '.') }}</strong></div>
            <div class="order-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 9h18M7 15h4"/></svg></div>
        </div>
        <div class="order-stat-card">
            <div class="order-stat-info"><span>Đơn đổi hàng</span><strong>{{ number_format($statistics['exchange'], 0, ',', '.') }}</strong></div>
            <div class="order-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 8h15m-3-3 3 3-3 3M20 16H5m3-3-3 3 3 3"/></svg></div>
        </div>
        <div class="order-stat-card">
            <div class="order-stat-info"><span>Đơn hoàn tiền</span><strong>{{ number_format($statistics['refunded'], 0, ',', '.') }}</strong></div>
            <div class="order-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M20 8v5h-5M20 13a8 8 0 1 0-2.2 5.5"/><path d="M12 7v10m3-8.5h-4a2 2 0 0 0 0 4h2a2 2 0 0 1 0 4H9"/></svg></div>
        </div>
    </div>

    {{-- ========================================
         TAB TRẠNG THÁI
    ======================================== --}}

    <div class="order-tabs">

        @foreach ($tabs as $key => $label)

            <a
                href="{{ route('admin.order.index', [
                    'status' => $key,
                    ...$filters,
                ]) }}"
                class="order-tab {{ $activeTab === $key ? 'active' : '' }}"
                @if ($activeTab === $key)
                    aria-current="page"
                @endif
            >
                {{ $label }}
                ({{ $counts[$key] ?? 0 }})
            </a>

        @endforeach

    </div>

    {{-- ========================================
     TÌM KIẾM, LỌC VÀ TẠO ĐƠN HÀNG
======================================== --}}

<div class="order-toolbar">

    <form
        action="{{ route('admin.order.index') }}"
        method="GET"
        class="order-search"
    >

        <div class="order-search-field">
            <input
                type="text"
                name="search"
                value="{{ $keyword ?? '' }}"
                placeholder="Tìm kiếm đơn hàng..."
                aria-label="Tìm kiếm đơn hàng"
            >

            <button type="submit" aria-label="Tìm kiếm và áp dụng bộ lọc">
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
        </div>

        <select name="payment_method" aria-label="Phương thức thanh toán">
            <option value="">Phương thức thanh toán</option>
            <option value="cod" @selected($paymentMethod === 'cod')>COD</option>
            <option value="online" @selected($paymentMethod === 'online')>Online</option>
        </select>

        <select name="status" aria-label="Trạng thái đơn hàng">
            @if ($status === 'awaiting_confirmation')
                <option value="{{ $status }}" selected hidden>Trạng thái hiện tại</option>
            @endif
            <option value="all">Trạng thái đơn hàng</option>
            <option value="new" @selected($status === 'new')>Đơn mới</option>
            @foreach ($tabs as $value => $label)
                @continue(in_array($value, ['all', 'new'], true))
                <option value="{{ $value }}" @selected($status === $value)>
                    {{ $label }}
                </option>
            @endforeach
            <option value="exchange" @selected($status === 'exchange')>Đổi hàng</option>
            <option value="refunded" @selected($status === 'refunded')>Đã hoàn tiền</option>
        </select>

    </form>

    {{-- Nút tạo đơn hàng hộ khách hàng --}}
    <button
        type="button"
        class="order-create-btn"
        id="btnCreateOrder"
    >
        <span>+</span>
        Tạo đơn hàng
    </button>

</div>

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

                        $paymentMethod = strtolower(trim((string) $order->PhuongThucThanhToan));
                        $isCOD = $paymentMethod === 'cod';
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

                                {{ $order->isExchange() ? 'Đổi hàng' : ($isCOD ? 'COD' : 'Online') }}

                            </span>
                        </td>

                        {{-- Trạng thái --}}
                        <td>
                            <span class="order-status order-status-{{ $order->refundLabel ? 'refunded' : $statusKey }}">

                                {{ $order->refundLabel
                                    ?? $tabs[$statusKey]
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

                            @if ($status !== 'all' || $filters !== [])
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

            <div class="order-recipient" id="orderRecipientSection">

                <h4>THÔNG TIN NGƯỜI NHẬN</h4>

                <div class="order-recipient-grid">

                    <div class="order-info-item">
                        <span>Họ và tên:</span>
                        <strong id="orderRecipientName" data-order-view></strong>
                        @if(session('AdminVaiTro') === 'Admin')
                            <input form="editCodForm" name="TenNguoiNhan" class="order-edit-input" maxlength="150" aria-label="Họ và tên" data-order-edit hidden>
                        @endif
                    </div>

                    <div class="order-info-item">
                        <span>Số điện thoại:</span>
                        <strong id="orderRecipientPhone" data-order-view></strong>
                        @if(session('AdminVaiTro') === 'Admin')
                            <input form="editCodForm" name="SoDienThoaiNguoiNhan" class="order-edit-input" type="tel" inputmode="numeric" maxlength="10" aria-label="Số điện thoại" data-order-edit hidden>
                        @endif
                    </div>

                    <div class="order-info-item order-info-full">
                        <span>Địa chỉ:</span>
                        <strong id="orderRecipientAddress" data-order-view></strong>
                        @if(session('AdminVaiTro') === 'Admin')
                            <div class="order-edit-address" data-order-edit hidden>
                                <input form="editCodForm" name="DiaChi" class="order-edit-input" maxlength="225" aria-label="Địa chỉ cụ thể">
                                <select form="editCodForm" name="ThanhPho" class="order-edit-input" aria-label="Tỉnh / thành phố">
                                    <option value="">Chọn tỉnh / thành phố</option>
                                    @foreach($provinces as $province)
                                        <option value="{{ $province }}">{{ $province }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    </div>

                    <div class="order-info-item">
                        <span>Phương thức thanh toán:</span>
                        <strong id="orderPaymentMethod"></strong>
                    </div>

                    <div class="order-info-item">
                        <span>Trạng thái thanh toán:</span>
                        <strong id="orderPaymentStatus"></strong>
                    </div>

                    <div class="order-info-item" id="orderPaymentDeadlineRow" hidden>
                        <span>Hạn thanh toán:</span>
                        <strong id="orderPaymentDeadline"></strong>
                    </div>

                    <div class="order-info-item" id="orderExchangeRequestRow" hidden>
                        <span>Yêu cầu đổi hàng:</span>
                        <strong id="orderExchangeRequest"></strong>
                    </div>

                    <div class="order-info-item order-info-full" id="orderReturnStatusRow" hidden>
                        <span>Tình trạng đổi trả:</span>
                        <div id="orderReturnStatuses" class="order-return-statuses"></div>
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
                    data-order-view
                ></div>

                @if(session('AdminVaiTro') === 'Admin')
                    <div data-order-edit hidden>
                        <div id="editCodItems" class="order-product-list"></div>
                        <input id="editCodSearch" class="order-edit-input order-edit-search" type="search" autocomplete="off" placeholder="+ Thêm sản phẩm: nhập tên hoặc SKU" aria-label="Tìm sản phẩm để thêm vào đơn">
                        <div id="editCodResults" class="order-edit-results" aria-live="polite"></div>
                    </div>
                @endif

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

                @if(session('AdminVaiTro') === 'Admin')
                    <label id="editCodPromotion" class="order-edit-promotion" hidden>
                        <input form="editCodForm" type="checkbox" name="removePromotion">
                        Bỏ mã giảm giá và hoàn về tài khoản khách hàng
                    </label>
                @endif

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

                <div class="order-modal-actions" data-order-view>
                    {{-- JavaScript hiển thị nút theo trạng thái --}}
                    <div id="orderModalActions" class="order-status-actions"></div>

                    @if(session('AdminVaiTro') === 'Admin')
                        <button type="button" id="editCodOrderOpen" class="order-btn order-btn-edit" hidden>Chỉnh sửa đơn</button>
                    @endif
                </div>

                @if(session('AdminVaiTro') === 'Admin')
                    <form id="editCodForm" data-order-edit hidden novalidate>
                        <p id="editCodMessage" class="order-edit-message" role="status" hidden></p>
                        <div class="order-modal-actions">
                            <button type="button" id="editCodCancel" class="order-btn order-btn-edit">Hủy sửa</button>
                            <button type="submit" id="editCodSave" class="order-btn order-btn-confirm" disabled>Lưu thay đổi</button>
                        </div>
                    </form>
                @endif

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
     POPUP TẠO ĐƠN HÀNG
======================================== --}}

<div
    class="order-modal-overlay"
    id="orderCreateModal"
    aria-hidden="true"
    hidden
>

    <div
        class="order-create-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="orderCreateTitle"
    >

        {{-- Nút đóng popup --}}
        <button
            type="button"
            class="order-modal-close"
            id="orderCreateClose"
            aria-label="Đóng"
        >
            ×
        </button>

        {{-- Tiêu đề --}}
        <div class="order-create-heading">

            <h3 id="orderCreateTitle">
                TẠO ĐƠN HÀNG
            </h3>

        </div>

        {{-- Form tạo đơn hàng --}}
        <form id="orderCreateForm">

            @csrf

            {{-- Thông báo lỗi --}}
            <div
                id="orderCreateError"
                class="order-create-error"
                role="alert"
                hidden
            ></div>

            <div class="order-create-body">
                {{-- Đơn đổi hàng được mở cho cả Admin và Nhân viên có quyền vào trang đơn hàng.
                     Điều kiện ở đây kiểm tra CSDL đã hỗ trợ liên kết đơn thay thế với yêu cầu đổi trả. --}}
                @if(\App\Models\DonHang::supportsReplacement())
                    <section class="order-create-section order-replacement-panel">
                        <h4 id="createOrderInfoTitle">THÔNG TIN ĐƠN HÀNG</h4>
                        <div class="order-replacement-grid">
                            <div>
                                <label for="createOrderType">Loại đơn hàng</label>
                                <select id="createOrderType">
                                    <option value="MuaHang">Đơn mua hàng</option>
                                    <option value="DoiHang">Đơn đổi hàng</option>
                                </select>
                            </div>
                            <div id="createReplacementFields" hidden>
                                <label for="createReplacementRequest">Yêu cầu đổi hàng</label>
                                <select id="createReplacementRequest"></select>
                            </div>
                        </div>
                    </section>

                    <section class="order-create-section" data-replacement-only hidden>
                        <h4>2. THÔNG TIN NGƯỜI NHẬN</h4>
                        <dl class="order-replacement-recipient order-replacement-grid">
                            <div>
                                <dt>Họ và tên</dt>
                                <dd id="createReplacementName">—</dd>
                            </div>
                            <div>
                                <dt>Số điện thoại</dt>
                                <dd id="createReplacementPhone">—</dd>
                            </div>
                            <div class="order-replacement-address">
                                <dt>Địa chỉ nhận hàng</dt>
                                <dd id="createReplacementAddress">—</dd>
                            </div>
                        </dl>
                    </section>

                    <section class="order-create-section" data-replacement-only hidden>
                        <h4>3. SẢN PHẨM ĐỔI HÀNG</h4>
                        <div class="order-replacement-table-wrap">
                            <table class="order-replacement-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Sản phẩm</th>
                                        <th scope="col">SL</th>
                                        <th scope="col">Đơn giá</th>
                                    </tr>
                                </thead>
                                <tbody id="createReturnedItems">
                                    <tr><td colspan="3">Chọn yêu cầu đổi hàng để xem sản phẩm.</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endif

                {{-- ========================================
                     1. THÔNG TIN KHÁCH HÀNG
                ======================================== --}}

                <section class="order-create-section" data-purchase-only>

                    <h4>1. THÔNG TIN KHÁCH HÀNG</h4>

                    <div class="order-customer-types">

                        <label class="order-radio-option">

                            <input
                                type="radio"
                                name="customerType"
                                value="guest"
                                checked
                            >

                            <span>
                                Khách hàng chưa có tài khoản
                            </span>

                        </label>

                        <label class="order-radio-option">

                            <input
                                type="radio"
                                name="customerType"
                                value="member"
                            >

                            <span>
                                Khách hàng đã có tài khoản
                            </span>

                        </label>

                    </div>

                    {{-- ID khách hàng được chọn --}}
                    <input
                        type="hidden"
                        name="NguoiDungID"
                        id="createCustomerId"
                        value=""
                    >

                    {{-- Tìm kiếm khách hàng có tài khoản --}}
                    <div id="createCustomerSearchGroup" hidden>

                        <div class="order-create-search">

                            <input
                                type="text"
                                id="createCustomerSearch"
                                maxlength="100"
                                placeholder="Nhập tên, email hoặc số điện thoại..."
                                aria-label="Tìm kiếm khách hàng"
                            >

                            <button
                                type="button"
                                id="btnSearchCustomer"
                                class="order-create-search-btn"
                                aria-label="Tìm kiếm"
                            >

                                <svg
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                >
                                    <circle cx="11" cy="11" r="7"/>
                                    <path d="M16 16l5 5"/>
                                </svg>

                            </button>

                        </div>

                        {{-- Kết quả tìm kiếm --}}
                        <div
                            id="createCustomerResults"
                            class="order-customer-results"
                            aria-live="polite"
                        ></div>

                        {{-- Khách hàng đã chọn --}}
                        <div
                            id="createSelectedCustomer"
                            class="order-selected-customer"
                            hidden
                        ></div>

                    </div>

                </section>

                {{-- ========================================
                     2. THÔNG TIN NGƯỜI NHẬN
                ======================================== --}}

                <section class="order-create-section" data-purchase-only>

                    <h4>2. THÔNG TIN NGƯỜI NHẬN</h4>

                    <div class="order-create-grid">

                        {{-- Họ và tên --}}
                        <div class="order-create-field">

                            <label for="createRecipientName">
                                Họ và tên <span>*</span>
                            </label>

                            <input
                                type="text"
                                id="createRecipientName"
                                name="TenNguoiNhan"
                                maxlength="150"
                                placeholder="Nhập họ và tên"
                                required
                            >

                        </div>

                        {{-- Số điện thoại --}}
                        <div class="order-create-field">

                            <label for="createRecipientPhone">
                                Số điện thoại <span>*</span>
                            </label>

                            <input
                                type="tel"
                                id="createRecipientPhone"
                                name="SoDienThoaiNguoiNhan"
                                maxlength="10"
                                minlength="10"
                                pattern="0[0-9]{9}"
                                inputmode="numeric"
                                placeholder="Nhập số điện thoại"
                                required
                            >

                        </div>

                        {{-- Tỉnh thành --}}
                        <div class="order-create-field order-create-full">

                            <label for="createProvince">
                                Tỉnh/Thành phố <span>*</span>
                            </label>

                            <select
                                id="createProvince"
                                name="ThanhPho"
                                required
                            >

                                <option value="">
                                    Chọn tỉnh/thành phố
                                </option>

                                @foreach ($provinces as $province)

                                    <option value="{{ $province }}">
                                        {{ $province }}
                                    </option>

                                @endforeach

                            </select>

                        </div>

                        {{-- Địa chỉ nhận hàng --}}
                        <div class="order-create-field order-create-full">

                            <label for="createRecipientAddress">
                                Địa chỉ nhận hàng <span>*</span>
                            </label>

                            <textarea
                                id="createRecipientAddress"
                                name="DiaChi"
                                rows="2"
                                maxlength="225"
                                placeholder="Số nhà, tên đường, phường/xã..."
                                required
                            ></textarea>

                        </div>

                    </div>

                </section>

                {{-- ========================================
                     3. SẢN PHẨM ĐẶT HÀNG
                ======================================== --}}

                <section class="order-create-section" data-purchase-only>

                    <h4>3. SẢN PHẨM ĐẶT HÀNG</h4>

                    {{-- Tìm kiếm sản phẩm --}}
                    <div class="order-create-search">

                        <input
                            type="text"
                            id="createProductSearch"
                            maxlength="200"
                            placeholder="Tìm kiếm tên sản phẩm hoặc SKU..."
                            aria-label="Tìm kiếm sản phẩm"
                        >

                        <button
                            type="button"
                            id="btnSearchProduct"
                            class="order-create-search-btn"
                            aria-label="Tìm kiếm"
                        >

                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="2"
                            >
                                <circle cx="11" cy="11" r="7"/>
                                <path d="M16 16l5 5"/>
                            </svg>

                        </button>

                    </div>

                    {{-- Danh sách kết quả tìm kiếm --}}
                    <div
                        id="createProductResults"
                        class="order-create-product-results"
                        aria-live="polite"
                    ></div>

                    <div
                        id="orderCreateSuccess"
                        class="order-create-success"
                        role="status"
                        aria-live="polite"
                        hidden
                    ></div>

                    {{-- Danh sách sản phẩm đã chọn --}}
                    <div class="order-create-table-wrap">

                        <table class="order-create-table">

                            <thead>

                                <tr>
                                    <th>Sản phẩm</th>
                                    <th>Đơn giá</th>
                                    <th>Tồn khả dụng</th>
                                    <th>Số lượng</th>
                                    <th>Thành tiền</th>
                                    <th>Xóa</th>
                                </tr>

                            </thead>

                            <tbody id="createProductList">

                                <tr id="createProductEmpty">

                                    <td
                                        colspan="6"
                                        class="order-create-empty"
                                    >
                                        Chưa có sản phẩm nào được chọn.
                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                </section>

                {{-- ========================================
                     4. THANH TOÁN
                ======================================== --}}

                <section class="order-create-section">

                    <h4>4. THANH TOÁN</h4>

                    <div class="order-create-payment" data-purchase-only>

                        <span>Phương thức thanh toán</span>

                        <span class="order-payment order-payment-cod">
                            <span id="createPaymentLabel">COD</span>
                        </span>

                        <input
                            type="hidden"
                            name="PhuongThucThanhToan"
                            value="cod"
                        >

                    </div>

                    <div class="order-create-payment-note" id="createPaymentNote" data-purchase-only>
                        Thanh toán khi nhận hàng
                    </div>

                    <div class="order-create-summary">

                        {{-- Tiền sản phẩm --}}
                        <div class="order-create-summary-row">

                            <span id="createSubtotalLabel">Tiền sản phẩm</span>

                            <strong id="createSubtotal">
                                0đ
                            </strong>

                        </div>

                        {{-- Phí vận chuyển --}}
                        <div class="order-create-summary-row">

                            <span>Phí vận chuyển</span>

                            <strong id="createShippingFee">
                                —
                            </strong>

                        </div>

                        {{-- Giảm giá --}}
                        <div class="order-create-summary-row" data-purchase-only>

                            <span>Giảm giá</span>

                            <strong>0đ</strong>

                        </div>

                        <div class="order-create-summary-divider"></div>

                        {{-- Tổng thanh toán --}}
                        <div class="order-create-summary-row order-create-total">

                            <span>Tổng thanh toán</span>

                            <strong id="createGrandTotal">
                                0đ
                            </strong>

                        </div>

                        <p class="order-replacement-payment-note" data-replacement-only hidden>
                            Đơn đổi hàng không phát sinh thanh toán.
                        </p>

                    </div>

                </section>

            </div>

            {{-- ========================================
                 NÚT THAO TÁC
            ======================================== --}}

            <div class="order-create-footer">

                <button
                    type="button"
                    class="order-create-cancel"
                    id="btnCancelCreateOrder"
                >
                    Hủy bỏ
                </button>

                <button
                    type="submit"
                    class="order-create-submit"
                    id="btnSubmitCreateOrder"
                >
                    Tạo đơn hàng
                </button>

            </div>

        </form>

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
        'editUrl' => route('admin.order.edit', ['id' => '__ID__']),

        // Route tìm kiếm khách hàng
        'searchCustomersUrl' => route(
            'admin.order.searchCustomers'
        ),

        // Route tìm kiếm sản phẩm
        'searchProductsUrl' => route(
            'admin.order.searchProducts'
        ),

        // Route tạo đơn hàng
        'storeUrl' => route(
            'admin.order.store'
        ),
        'replacementOptionsUrl' => route('admin.order.replacementOptions'),

        'csrfToken' => csrf_token(),
        'csrfUrl' => route('admin.order.csrfToken', [], false),

        'assetUrl' => asset(''),
    ]) }}"
    hidden
></div>

@endsection
