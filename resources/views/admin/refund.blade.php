
@extends('layouts.admin')

@section('title', 'Quản lý yêu cầu hoàn tiền')

@section('content')
@vite([
    'resources/css/admin/refund.css',
    'resources/js/admin/refund.js'
])

<div class="refund-page">

    {{-- TIÊU ĐỀ --}}
    <div class="refund-header">
        <h2>YÊU CẦU HOÀN TIỀN</h2>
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

    {{-- LỌC TRẠNG THÁI --}}
    <div class="refund-tabs">

        <a href="{{ route('admin.refund.index', ['status' => 'all']) }}"
           class="refund-tab {{ $status === 'all' ? 'active' : '' }}">
            Tất cả ({{ $counts['all'] }})
        </a>

        <a href="{{ route('admin.refund.index', ['status' => 'pending']) }}"
           class="refund-tab {{ $status === 'pending' ? 'active' : '' }}">
            Chờ xử lý ({{ $counts['pending'] }})
        </a>

        <a href="{{ route('admin.refund.index', ['status' => 'approved']) }}"
           class="refund-tab {{ $status === 'approved' ? 'active' : '' }}">
            Đã duyệt ({{ $counts['approved'] }})
        </a>

        <a href="{{ route('admin.refund.index', ['status' => 'rejected']) }}"
           class="refund-tab {{ $status === 'rejected' ? 'active' : '' }}">
            Đã từ chối ({{ $counts['rejected'] }})
        </a>

    </div>

    {{-- TÌM KIẾM --}}
    <form action="{{ route('admin.refund.index') }}"
          method="GET"
          class="refund-search">

        <input type="hidden" name="status" value="{{ $status }}">

        <input
            type="text"
            name="search"
            value="{{ request('search') }}"
            placeholder="Tìm mã yêu cầu, tên khách hàng..."
        >

        <button type="submit" class="refund-search-btn">
            <i class="fas fa-search"></i>
        </button>

    </form>

    {{-- BẢNG DANH SÁCH --}}
    <div class="refund-table-wrapper">

        <table class="refund-table">

            <thead>
                <tr>
                    <th>Mã yêu cầu</th>
                    <th>Khách hàng</th>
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
                            $refund->YeuCauHoanTienID,
                            3,
                            '0',
                            STR_PAD_LEFT
                        );

                        $statusClass = match($refund->TrangThai) {
                            'ChoXuLy' => 'pending',
                            'DaDuyet' => 'approved',
                            'TuChoi' => 'rejected',
                            default => 'pending',
                        };

                        $statusLabel = match($refund->TrangThai) {
                            'ChoXuLy' => 'Chờ xử lý',
                            'DaDuyet' => 'Đã duyệt',
                            'TuChoi' => 'Đã từ chối',
                            default => $refund->TrangThai,
                        };
                    @endphp

                    <tr>
                        <td>{{ $refundCode }}</td>

                        <td>
                            {{ $customerName ?: ($refund->TenNguoiNhan ?? 'Không rõ') }}
                        </td>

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
                                data-url="{{ route('admin.refund.show', $refund->YeuCauHoanTienID) }}"
                                data-approve-url="{{ route('admin.refund.approve', $refund->YeuCauHoanTienID) }}"
                                data-reject-url="{{ route('admin.refund.reject', $refund->YeuCauHoanTienID) }}"
                            >
                                Xem
                            </button>
                        </td>
                    </tr>

                @empty

                    <tr>
                        <td colspan="7" class="refund-empty">
                            Không tìm thấy yêu cầu hoàn tiền nào.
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
            Yêu cầu hoàn tiền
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
        <div class="refund-amount">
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

            {{-- DUYỆT --}}
            <form method="POST" id="approveRefundForm" action="">
                @csrf

                <label for="approveNote">Ghi chú xử lý</label>

                <textarea
                    name="GhiChuXuLy"
                    id="approveNote"
                    maxlength="225"
                    placeholder="Nhập ghi chú nếu cần..."
                ></textarea>

                <div class="refund-modal-actions">

                    <button type="submit"
                            class="refund-approve-btn"
                            onclick="return confirm('Bạn có chắc chắn muốn duyệt yêu cầu này?')">
                        Duyệt yêu cầu
                    </button>

                    <button type="button"
                            class="refund-reject-btn"
                            id="openRejectForm">
                        Từ chối
                    </button>

                </div>
            </form>

            {{-- TỪ CHỐI --}}
            <form method="POST"
                  id="rejectRefundForm"
                  action=""
                  style="display: none;">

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

                    <button type="submit"
                            class="refund-reject-btn"
                            onclick="return confirm('Bạn có chắc chắn muốn từ chối yêu cầu này?')">
                        Xác nhận từ chối
                    </button>

                    <button type="button"
                            id="cancelRejectForm">
                        Quay lại
                    </button>

                </div>
            </form>

        </div>

    </div>

</div>

@endsection
