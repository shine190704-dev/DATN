
@extends('layouts.admin')

@section('title', 'Quản lý yêu cầu đổi trả')

@section('content')
@vite([
    'resources/css/admin/refund.css',
    'resources/js/admin/refund.js'
])

<div class="refund-page">

    {{-- TIÊU ĐỀ --}}
    <div class="refund-header">
        <h2>QUẢN LÝ YÊU CẦU ĐỔI TRẢ</h2>
    </div>

    {{-- THÔNG BÁO --}}
    @if(session('success'))
        <div class="refund-alert success">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="refund-alert error">
            {{ session('error') }}
        </div>
    @endif

    @foreach(['GhiChuXuLy', 'DoiTra', 'SoTienHoan'] as $field)
        @error($field)
            <div class="refund-alert error" role="alert">{{ $message }}</div>
        @enderror
    @endforeach

    @if($receiptError = $errors->first('ChiTiets') ?: $errors->first('ChiTiets.*'))
        <div class="refund-alert error" role="alert">{{ $receiptError }}</div>
    @endif

    {{-- Tổng quan theo toàn bộ yêu cầu, không phụ thuộc bộ lọc bên dưới. --}}
    <div class="refund-statistics" aria-label="Thống kê yêu cầu đổi trả">
        <div class="refund-stat-card">
            <div class="refund-stat-info"><span>Tổng yêu cầu</span><strong>{{ number_format($statistics['total']) }}</strong></div>
            <div class="refund-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 10h6M9 14h6M9 18h4"/></svg></div>
        </div>
        <div class="refund-stat-card">
            <div class="refund-stat-info"><span>Yêu cầu đổi hàng</span><strong>{{ number_format($statistics['exchange'], 0, ',', '.') }}</strong></div>
            <div class="refund-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 8h15m-3-3 3 3-3 3M20 16H5m3-3-3 3 3 3"/></svg></div>
        </div>
        <div class="refund-stat-card">
            <div class="refund-stat-info"><span>Yêu cầu trả hàng hoàn tiền</span><strong>{{ number_format($statistics['return'], 0, ',', '.') }}</strong></div>
            <div class="refund-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M20 8v5h-5M20 13a8 8 0 1 0-2.2 5.5"/><path d="M12 7v10m3-8.5h-4a2 2 0 0 0 0 4h2a2 2 0 0 1 0 4H9"/></svg></div>
        </div>
        <div class="refund-stat-card">
            <div class="refund-stat-info"><span>Tổng tiền đã hoàn</span><strong>{{ number_format($statistics['refunded'], 0, ',', '.') }}đ</strong></div>
            <div class="refund-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M16 12h5M16 9h5v6h-5a3 3 0 0 1 0-6Z"/><circle cx="16" cy="12" r=".5"/></svg></div>
        </div>
    </div>

    {{-- LỌC TRẠNG THÁI --}}
    <div class="refund-tabs">

        @foreach($statusLabels as $tab => $label)
            <a href="{{ route('admin.refund.index', [...$filters, 'status' => $tab]) }}"
               class="refund-tab {{ $status === $tab ? 'active' : '' }}">
                {{ $label }} ({{ $counts[$tab] }})
            </a>
        @endforeach

    </div>

    {{-- TÌM KIẾM --}}
    <form action="{{ route('admin.refund.index') }}"
          method="GET"
          class="refund-search">

        <div class="refund-search-input">
            <input type="text" name="search" value="{{ $keyword }}"
                   aria-label="Tìm yêu cầu đổi trả"
                   placeholder="Tìm mã yêu cầu, tên khách hàng...">

            <button type="submit" class="refund-search-btn" aria-label="Áp dụng bộ lọc">
                <i class="fas fa-search" aria-hidden="true"></i>
            </button>
        </div>

        <select name="status" aria-label="Trạng thái yêu cầu">
            <option value="all" @selected($status === 'all')>Tất cả trạng thái</option>
            @foreach($statusLabels as $value => $label)
                @continue($value === 'all')
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select>

        <select name="type" aria-label="Loại yêu cầu">
            <option value="all">Tất cả loại yêu cầu</option>
            @foreach($requestTypes as $value => $label)
                <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
            @endforeach
        </select>

    </form>

    {{-- BẢNG DANH SÁCH --}}
    <div class="refund-table-wrapper">

        <table class="refund-table">

            <thead>
                <tr>
                    <th>Mã yêu cầu</th>
                    <th>Mã đơn hàng</th>
                    <th>Khách hàng</th>
                    <th>Loại yêu cầu</th>
                    <th>Sản phẩm đổi trả</th>
                    <th>Thời gian</th>
                    <th>Trạng thái</th>
                    <th>Chi tiết</th>
                </tr>
            </thead>

            <tbody>

                @forelse($refunds as $refund)

                    @php
                        $customerName = trim(
                            ($refund->Ho ?? '') . ' ' . ($refund->Ten ?? '')
                        );

                        $refundCode = 'YC' . str_pad(
                            $refund->YeuCauDoiTraID,
                            3,
                            '0',
                            STR_PAD_LEFT
                        );

                        $statusClass = $statusClasses[$refund->TrangThai] ?? '';
                        $statusLabel = $statusLabels[$statusClass] ?? $refund->TrangThai;
                    @endphp

                    <tr>
                        <td>{{ $refundCode }}</td>
                        <td>{{ $refund->MaDonHang ?? '—' }}</td>

                        <td>
                            {{ $customerName ?: ($refund->TenNguoiNhan ?? 'Không rõ') }}
                        </td>

                        <td>{{ $requestTypes[$refund->LoaiYeuCau] ?? ($refund->LoaiYeuCau ?: '—') }}</td>

                        <td>
                            @forelse($refund->chiTiets as $line)
                                @php
                                    $item = $line->chiTietDonHang;
                                    $name = $item && (int) $item->DonHangID === (int) $refund->DonHangID
                                        ? $item->TenSanPham
                                        : 'Dòng đơn hàng #' . $line->ChiTietDonHangID;
                                @endphp
                                <small class="refund-table-meta">{{ $name }} × {{ $line->SoLuongDoiTra }}</small>
                            @empty
                                <small class="refund-table-meta">Chưa có chi tiết</small>
                            @endforelse
                        </td>

                        <td>
                            <small class="refund-table-meta">
                                {{ $refund->NgayYeuCau ? \Carbon\Carbon::parse($refund->NgayYeuCau)->format('d/m/Y') : '—' }}
                            </small>
                        </td>

                        <td>
                            <span class="refund-status {{ $statusClass }}">
                                {{ $statusLabel }}
                            </span>
                        </td>

                        <td>
                            <button
                                type="button"
                                class="refund-view-btn js-refund-view"
                                data-url="{{ route('admin.refund.show', $refund->YeuCauDoiTraID) }}"
                                data-convert-url="{{ route('admin.refund.convert', $refund->YeuCauDoiTraID) }}"
                                data-complete-url="{{ route('admin.refund.completeReturn', $refund->YeuCauDoiTraID) }}"
                                data-approve-url="{{ route('admin.refund.approve', $refund->YeuCauDoiTraID) }}"
                                data-reject-url="{{ route('admin.refund.reject', $refund->YeuCauDoiTraID) }}"
                                data-receive-url="{{ route('admin.refund.receive', $refund->YeuCauDoiTraID) }}"
                            >
                                Xem
                            </button>
                        </td>
                    </tr>

                @empty

                    <tr>
                        <td colspan="8" class="refund-empty">
                            Không tìm thấy yêu cầu đổi trả nào.
                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    {{-- PHÂN TRANG --}}
    <div class="refund-pagination">
        {{ $refunds->links() }}
    </div>

</div>


{{-- POPUP CHI TIẾT YÊU CẦU --}}
<div class="refund-modal" id="refundModal">
    <div class="refund-modal-content" role="dialog" aria-modal="true" aria-labelledby="refundModalTitle" tabindex="-1">
        <header class="refund-modal-header">
            <h3 class="refund-modal-title" id="refundModalTitle">Chi tiết yêu cầu đổi trả</h3>
            <button type="button" class="refund-modal-close" id="refundModalClose" aria-label="Đóng chi tiết">&times;</button>
        </header>

        <div class="refund-modal-body">
            <div class="refund-modal-summary" aria-live="polite">
                <div>
                    <strong id="modalRefundCode">—</strong>
                    <p id="modalRefundOrder"></p>
                </div>
                <span class="refund-status" id="modalRefundStatus" hidden></span>
            </div>

            <div class="refund-modal-panels">
                <section class="refund-modal-panel">
                    <h4>Thông tin khách hàng</h4>
                    <dl class="refund-modal-facts">
                        <div><dt>Họ và tên</dt><dd><strong id="modalCustomerName">—</strong></dd></div>
                        <div><dt>Số điện thoại</dt><dd id="modalPhone">—</dd></div>
                        <div><dt>Ngày gửi yêu cầu</dt><dd id="modalRequestDate">—</dd></div>
                    </dl>
                </section>

                <section class="refund-modal-panel">
                    <h4>Nội dung yêu cầu</h4>
                    <dl class="refund-modal-facts">
                        <div><dt>Loại yêu cầu</dt><dd><strong id="modalRequestType">—</strong></dd></div>
                        <div><dt>Mô tả chi tiết</dt><dd id="modalDescription">—</dd></div>
                    </dl>
                </section>
            </div>

            <section class="refund-modal-section">
                <h4 id="modalProductsTitle">Sản phẩm yêu cầu đổi trả</h4>
                <p class="refund-preparation" id="modalPreparation" hidden></p>

                <form method="POST" id="receiveRefundForm" novalidate>
                    @csrf
                    <div class="refund-products-list" id="modalProducts" hidden>
                        <table class="refund-products-table" aria-labelledby="modalProductsTitle">
                            <thead>
                                <tr>
                                    <th scope="col">Sản phẩm</th>
                                    <th scope="col">SL đã mua</th>
                                    <th scope="col">SL đổi trả</th>
                                    <th scope="col">Đơn giá</th>
                                </tr>
                            </thead>
                        </table>
                    </div>
                    <p class="refund-products-empty" id="modalProductsEmpty" hidden>Yêu cầu này chưa có dữ liệu chi tiết sản phẩm.</p>

                    <div class="refund-modal-actions refund-receive-actions" id="modalReceiveActions" hidden>
                        <button type="submit" class="refund-approve-btn">Xác nhận nhận hàng</button>
                    </div>
                </form>
            </section>

            <template id="refundProductTemplate">
                <table>
                    <tbody class="refund-product-card">
                        <tr>
                            <td>
                                <div class="refund-product-summary">
                                    <img class="refund-product-image" data-product-image alt="" loading="lazy" hidden>
                                    <div>
                                        <strong data-product-name></strong>
                                        <p data-product-variant></p>
                                    </div>
                                </div>
                            </td>
                            <td data-product-purchased></td>
                            <td data-product-requested></td>
                            <td data-product-price></td>
                        </tr>
                        <tr data-product-details hidden>
                            <td colspan="4">
                                <p data-approval-stock hidden></p>
                                <p data-product-receipt hidden></p>
                                <fieldset class="refund-receive-fields" aria-label="Kết quả kiểm tra hàng" data-receive-fields hidden disabled>
                                    <h5 class="refund-receive-heading">Kết quả kiểm tra hàng</h5>
                                    <input type="hidden" data-receive-id>
                                    <input type="hidden" data-receive-quantity>
                                    <input type="hidden" value="0" data-receive-condition>
                                    <label>
                                        Số lượng nhập lại kho
                                        <input type="number" min="0" step="1" value="0" required data-receive-restock>
                                        <small class="refund-receive-error" data-receive-error role="alert" hidden></small>
                                    </label>
                                    <p class="refund-receive-hint" data-receive-hint>Mặc định là số lượng cần đổi. Giảm số lượng nếu có hàng lỗi.</p>
                                </fieldset>
                                <p class="refund-line-amount" data-line-amount hidden></p>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </template>

            <section class="refund-modal-section">
                <h4>Minh chứng đổi trả</h4>
                <div class="refund-media-list" id="modalMedia"></div>
            </section>

            <p class="refund-amount" id="modalRefundAmountSection" hidden>
                Số tiền hoàn đã lưu <strong id="modalRefundAmount">—</strong>
            </p>

            <section class="refund-result-section" id="modalResultSection" hidden>
                <h4>Kết quả xử lý</h4>
                <dl class="refund-modal-facts refund-result">
                    <div><dt>Trạng thái</dt><dd><strong id="modalResultStatus"></strong></dd></div>
                    <div hidden><dt>Người xử lý</dt><dd id="modalProcessor"></dd></div>
                    <div hidden><dt>Ngày xử lý</dt><dd id="modalProcessedDate"></dd></div>
                    <div hidden><dt>Ngày hoàn thành</dt><dd id="modalCompletedDate"></dd></div>
                    <div class="refund-result-received" hidden><dt>Số lượng thực nhận</dt><dd id="modalReceivedQuantity"></dd></div>
                    <div hidden><dt>Đủ điều kiện nhập lại</dt><dd id="modalRestockQuantity"></dd></div>
                </dl>
            </section>
        </div>

        <footer class="refund-action-section" id="modalActionSection" hidden>
            <div class="refund-modal-actions">
                <button type="button" class="refund-reject-btn" id="openRefundReject">Từ chối</button>
                <button type="button" class="refund-approve-btn" id="openRefundApprove">Xác nhận</button>
                <button type="button" class="refund-approve-btn" id="openRefundConvert" hidden>Chuyển sang hoàn tiền</button>
                {{-- API chi tiết quyết định hiện liên kết dựa trên tình trạng yêu cầu và tồn kho thay thế. --}}
                <a class="refund-action-link" id="createRefundReplacement" hidden>Tạo đơn hàng thay thế</a>
                <a class="refund-action-link" id="viewRefundReplacement" hidden></a>
            </div>
            <form method="POST" id="refundCompleteForm" class="refund-complete-inline" hidden>
                @csrf
                <input type="hidden" name="SoTienHoan">
                <p>Số tiền hoàn theo hàng thực nhận <strong id="refundQuoteAmount"></strong></p>
                <span class="refund-complete-note">Chỉ xác nhận sau khi đã hoàn tiền cho khách hàng ngoài hệ thống.</span>
                <button type="submit" class="refund-approve-btn">Xác nhận hoàn tiền và hoàn thành</button>
            </form>
        </footer>
    </div>
</div>

<dialog class="refund-modal-content refund-confirm-dialog refund-approve-dialog"
        id="refundApproveDialog"
        aria-labelledby="refundApproveTitle"
        aria-describedby="refundApproveQuestion">
    <header class="refund-approve-heading">
        <h3 class="refund-modal-title" id="refundApproveTitle">Xác nhận</h3>
        <button type="button" class="refund-modal-close" data-approve-dismiss aria-label="Đóng xác nhận">×</button>
    </header>
    <p id="refundApproveQuestion">Bạn có chắc chắn muốn xác nhận yêu cầu đổi hàng/hoàn tiền không?</p>
    <form method="POST" id="approveRefundForm" class="refund-modal-actions">
        @csrf
        <button type="button" class="refund-back-btn" data-approve-dismiss autofocus>Hủy</button>
        <button type="submit" class="refund-approve-btn">Xác nhận</button>
    </form>
</dialog>

<dialog class="refund-modal-content refund-confirm-dialog"
        id="refundRejectDialog"
        aria-labelledby="refundRejectTitle">
    <h3 class="refund-modal-title" id="refundRejectTitle">Xác nhận từ chối</h3>
    <form method="POST" id="rejectRefundForm">
        @csrf
        <label for="rejectNote">Lý do từ chối gửi khách hàng</label>
        <textarea name="GhiChuXuLy" id="rejectNote" maxlength="225" required
                  placeholder="Nhập lý do từ chối..."></textarea>

        <div class="refund-modal-actions">
            <button type="button" class="refund-back-btn" id="cancelRejectForm">Quay lại</button>
            <button type="submit" class="refund-reject-btn">Xác nhận từ chối</button>
        </div>
    </form>
</dialog>

<dialog class="refund-modal-content refund-confirm-dialog refund-approve-dialog refund-convert-dialog"
        id="refundConvertDialog" aria-labelledby="refundConvertTitle" aria-describedby="refundConvertQuestion">
    <header class="refund-approve-heading">
        <h3 class="refund-modal-title" id="refundConvertTitle">Xác nhận chuyển sang hoàn tiền</h3>
        <button type="button" class="refund-modal-close" data-close-dialog aria-label="Đóng xác nhận">×</button>
    </header>
    <p id="refundConvertQuestion">Yêu cầu <strong id="refundConvertCode"></strong> không đủ tồn kho để đổi hàng. Bạn có muốn chuyển sang hoàn tiền không?</p>
    <form method="POST" id="refundConvertForm" class="refund-modal-actions">
        @csrf
        <button type="button" class="refund-back-btn" data-close-dialog autofocus>Hủy</button>
        <button type="submit" class="refund-approve-btn">Xác nhận</button>
    </form>
</dialog>

@endsection
