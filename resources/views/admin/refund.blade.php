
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

    @error('GhiChuXuLy')
        <div class="refund-alert error">{{ $message }}</div>
    @enderror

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

        <input type="hidden" name="status" value="{{ $status }}">

        <div class="refund-search-input">
            <input type="text" name="search" value="{{ $keyword }}"
                   aria-label="Tìm yêu cầu đổi trả"
                   placeholder="Tìm mã yêu cầu, tên khách hàng...">

            <button type="submit" class="refund-search-btn" aria-label="Áp dụng bộ lọc">
                <i class="fas fa-search" aria-hidden="true"></i>
            </button>
        </div>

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
                    <th>Ngày gửi</th>
                    <th>Tổng tiền</th>
                    <th>Lý do</th>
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
                            {{ $refund->NgayYeuCau
                                ? \Carbon\Carbon::parse($refund->NgayYeuCau)->format('d/m/Y')
                                : '—' }}
                        </td>

                        <td>
                            {{ number_format($refund->TongTien ?? 0, 0, ',', '.') }}đ
                        </td>

                        <td>
                            {{ \Illuminate\Support\Str::limit($refund->LyDo ?? '', 35) }}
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
                                data-approve-url="{{ route('admin.refund.approve', $refund->YeuCauDoiTraID) }}"
                                data-reject-url="{{ route('admin.refund.reject', $refund->YeuCauDoiTraID) }}"
                            >
                                Xem
                            </button>
                        </td>
                    </tr>

                @empty

                    <tr>
                        <td colspan="9" class="refund-empty">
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

    <div class="refund-modal-content">

        <button type="button"
                class="refund-modal-close"
                id="refundModalClose">
            &times;
        </button>

        <h3 class="refund-modal-title" id="modalRefundCode">
            Yêu cầu đổi trả
        </h3>

        <div class="refund-modal-subtitle" id="modalRefundOrder">
            —
        </div>

        {{-- THÔNG TIN KHÁCH HÀNG --}}
        <div class="refund-modal-section">
            <h4>THÔNG TIN KHÁCH HÀNG</h4>

            <div class="refund-info-grid">

                <div>
                    <span>Người nhận</span>
                    <strong id="modalCustomerName">—</strong>
                </div>

                <div>
                    <span>Số điện thoại</span>
                    <strong id="modalPhone">—</strong>
                </div>

                <div>
                    <span>Khách hàng</span>
                    <strong id="modalAccountName">—</strong>
                </div>

                <div>
                    <span>Email</span>
                    <strong id="modalEmail">—</strong>
                </div>

                <div>
                    <span>Địa chỉ giao hàng</span>
                    <strong id="modalAddress">—</strong>
                </div>

                <div>
                    <span>Tổng tiền đơn hàng</span>
                    <strong id="modalOrderTotal">—</strong>
                </div>

                <div>
                    <span>Thanh toán</span>
                    <strong id="modalPayment">—</strong>
                </div>

            </div>
        </div>

        {{-- NỘI DUNG YÊU CẦU --}}
        <div class="refund-modal-section">
            <h4>NỘI DUNG YÊU CẦU</h4>

            <div class="refund-description" id="modalDescription">
                —
            </div>
        </div>

        {{-- MINH CHỨNG --}}
        <div class="refund-modal-section">
            <h4>MINH CHỨNG</h4>

            <div class="refund-media-list" id="modalMedia">
                Chưa có minh chứng.
            </div>
        </div>

        {{-- SỐ TIỀN HOÀN --}}
        <div class="refund-amount" id="modalRefundAmountSection" hidden>
            SỐ TIỀN YÊU CẦU HOÀN:
            <span id="modalRefundAmount">0đ</span>
        </div>

        {{-- KẾT QUẢ XỬ LÝ --}}
        <div class="refund-result-section" id="modalResultSection">
            <h4>KẾT QUẢ XỬ LÝ</h4>

            <div class="refund-result" id="modalResult">
                —
            </div>
        </div>

        {{-- FORM XỬ LÝ --}}
        <div class="refund-action-section" id="modalActionSection">

            <h4>XỬ LÝ YÊU CẦU</h4>

            <form method="POST" id="approveRefundForm" action=""
                  onsubmit="return confirm('Bạn có chắc chắn muốn duyệt yêu cầu này?')">
                @csrf
            </form>

            <form method="POST" id="rejectRefundForm" action="">
                @csrf

                <label for="rejectNote">Lý do từ chối</label>

                <textarea
                    name="GhiChuXuLy"
                    id="rejectNote"
                    maxlength="225"
                    required
                    placeholder="Nhập lý do từ chối..."
                ></textarea>

                <div class="refund-modal-actions">
                    <button type="submit" form="approveRefundForm" class="refund-approve-btn">
                        Duyệt yêu cầu
                    </button>

                    <button type="submit" class="refund-reject-btn">
                        Từ chối
                    </button>

                </div>
            </form>

        </div>

    </div>

</div>

<dialog class="refund-modal-content refund-reject-dialog"
        id="refundRejectDialog"
        aria-labelledby="refundRejectTitle"
        aria-describedby="refundRejectMessage">
    <h3 class="refund-modal-title" id="refundRejectTitle">Xác nhận từ chối</h3>
    <p id="refundRejectMessage">Bạn có chắc chắn muốn từ chối yêu cầu đổi trả này?</p>

    <form method="dialog" class="refund-modal-actions">
        <button type="submit" id="cancelRejectForm" autofocus>Quay lại</button>
        <button type="submit" form="rejectRefundForm" class="refund-reject-btn" id="confirmRefundReject">
            Xác nhận từ chối
        </button>
    </form>
</dialog>

@endsection
