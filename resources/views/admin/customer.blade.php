
@extends('layouts.admin')

@section('title', 'Quản lý khách hàng')

@section('content')

@vite([
    'resources/css/admin/customer.css',
    'resources/js/admin/customer.js'
])

<div class="customer-page">

    <h1 class="customer-title">
        QUẢN LÝ KHÁCH HÀNG
    </h1>

    <div class="customer-statistics" aria-label="Thống kê khách hàng">
        <div class="customer-stat-card">
            <div class="customer-stat-info"><span>Tổng khách hàng</span><strong>{{ number_format($statistics['total'], 0, ',', '.') }}</strong></div>
            <div class="customer-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6M17 14a5 5 0 0 1 4 5v1"/></svg></div>
        </div>
        <div class="customer-stat-card">
            <div class="customer-stat-info"><span>Đang hoạt động</span><strong>{{ number_format($statistics['active'], 0, ',', '.') }}</strong></div>
            <div class="customer-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12 2.5 2.5L16 9"/></svg></div>
        </div>
        <div class="customer-stat-card">
            <div class="customer-stat-info"><span>Đã khóa</span><strong>{{ number_format($statistics['locked'], 0, ',', '.') }}</strong></div>
            <div class="customer-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg></div>
        </div>
        <div class="customer-stat-card">
            <div class="customer-stat-info"><span>Khách hàng mới</span><strong>{{ number_format($statistics['new'], 0, ',', '.') }}</strong></div>
            <div class="customer-stat-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="10" cy="8" r="3"/><path d="M4 20v-2a6 6 0 0 1 12 0v2M19 8v6M16 11h6"/></svg></div>
        </div>
    </div>

    {{-- ========================================
         1. TÌM KIẾM VÀ LỌC KHÁCH HÀNG
    ======================================== --}}

    <form action="{{ route('admin.customer.index') }}"
          method="GET"
          class="customer-toolbar"
          id="customerFilterForm">

        <div class="customer-search">

            <input type="text"
                   name="search"
                   value="{{ $keyword }}"
                   placeholder="Tìm tên, số điện thoại, email..."
                   autocomplete="off">

            <button type="submit"
                    class="customer-search-btn"
                    aria-label="Tìm kiếm">

                <svg width="18" height="18"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="2">

                    <circle cx="11" cy="11" r="7"/>
                    <path d="m20 20-4-4"/>

                </svg>

            </button>

        </div>

        <div class="customer-filter">

            <select name="status"
                    id="customerStatusFilter"
                    aria-label="Lọc trạng thái">

                <option value="">
                    Trạng thái
                </option>

                <option value="HoatDong"
                    {{ $status === 'HoatDong' ? 'selected' : '' }}>
                    Hoạt động
                </option>

                <option value="DaKhoa"
                    {{ $status === 'DaKhoa' ? 'selected' : '' }}>
                    Đã khóa
                </option>

            </select>

        </div>

        <div class="customer-date-filter" role="group" aria-label="Lọc theo ngày đăng ký">

            <input type="date"
                   name="tu_ngay"
                   id="customerTuNgay"
                   aria-label="Đăng ký từ ngày"
                   value="{{ $tuNgay }}">

            <label for="customerDenNgay">đến</label>
            <input type="date"
                   name="den_ngay"
                   id="customerDenNgay"
                   value="{{ $denNgay }}">

            <button type="submit" class="customer-filter-btn">Lọc</button>

            @if ($keyword !== '' || $status || $tuNgay || $denNgay || $dateError)
                <a href="{{ route('admin.customer.index') }}" class="customer-filter-clear">Xóa lọc</a>
            @endif

        </div>

    </form>

    @if ($dateError)
        <p class="customer-filter-error" role="alert">{{ $dateError }}</p>
    @endif

    {{-- Thông báo thao tác thành công --}}

    <div id="customerSuccessMessage"
         class="customer-success-message"
         role="status"
         hidden>
    </div>

    {{-- ========================================
         2. BẢNG DANH SÁCH KHÁCH HÀNG
    ======================================== --}}

    <div class="customer-table-wrapper">

        <table class="customer-table">

            <thead>
                <tr>
                    <th>Mã KH</th>
                    <th>Họ và tên</th>
                    <th>Email</th>
                    <th>Số điện thoại</th>
                    <th>Ngày đăng ký</th>
                    <th>Trạng thái</th>
                    <th>Chi tiết</th>
                </tr>
            </thead>

            <tbody>

                @forelse ($customers as $customer)

                    <tr>

                        {{-- Mã khách hàng --}}

                        <td class="customer-code">
                            KH{{ str_pad(
                                $customer->NguoiDungID,
                                3,
                                '0',
                                STR_PAD_LEFT
                            ) }}
                        </td>

                        {{-- Họ và tên --}}

                        <td class="customer-name">
                            {{ trim($customer->Ho . ' ' . $customer->Ten) }}
                        </td>

                        {{-- Email --}}

                        <td class="customer-email">
                            {{ $customer->Email }}
                        </td>

                        {{-- Số điện thoại --}}

                        <td class="customer-phone">
                            {{ $customer->SoDienThoai }}
                        </td>

                        {{-- Ngày đăng ký --}}

                        <td>
                            {{ $customer->NgayTao
                                ? \Carbon\Carbon::parse(
                                    $customer->NgayTao
                                  )->format('d/m/Y')
                                : '—'
                            }}
                        </td>

                        {{-- Trạng thái --}}

                        <td>

                            @if ($customer->TrangThai === 'HoatDong')

                                <span class="customer-status status-active">
                                    Hoạt động
                                </span>

                            @elseif ($customer->TrangThai === 'DaKhoa')

                                <span class="customer-status status-locked">
                                    Đã khóa
                                </span>

                            @else

                                <span class="customer-status status-unknown">
                                    Chưa xác định
                                </span>

                            @endif

                        </td>

                        {{-- Nút xem chi tiết --}}

                        <td>

                            <button type="button"
                                    class="customer-view-btn"
                                    data-id="{{ $customer->NguoiDungID }}">

                                Xem

                            </button>

                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="7"
                            class="customer-empty">

                            Không tìm thấy khách hàng.

                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    {{-- ========================================
         3. PHÂN TRANG
    ======================================== --}}

    @if ($customers->hasPages())

        <div class="customer-pagination">

            {{-- Trang trước --}}

            @if ($customers->onFirstPage())

                <span class="customer-page-btn disabled">
                    &lsaquo;
                </span>

            @else

                <a href="{{ $customers->previousPageUrl() }}"
                   class="customer-page-btn">

                    &lsaquo;

                </a>

            @endif

            {{-- Số trang --}}

            @php
                $startPage = max(
                    1,
                    $customers->currentPage() - 2
                );

                $endPage = min(
                    $customers->lastPage(),
                    $customers->currentPage() + 2
                );
            @endphp

            @for ($page = $startPage; $page <= $endPage; $page++)

                @if ($page === $customers->currentPage())

                    <span class="customer-page-btn active">
                        {{ $page }}
                    </span>

                @else

                    <a href="{{ $customers->url($page) }}"
                       class="customer-page-btn">

                        {{ $page }}

                    </a>

                @endif

            @endfor

            {{-- Trang tiếp theo --}}

            @if ($customers->hasMorePages())

                <a href="{{ $customers->nextPageUrl() }}"
                   class="customer-page-btn">

                    &rsaquo;

                </a>

            @else

                <span class="customer-page-btn disabled">
                    &rsaquo;
                </span>

            @endif

        </div>

    @endif

</div>

{{-- ========================================
     4. POPUP CHI TIẾT KHÁCH HÀNG
======================================== --}}

<div class="customer-modal-overlay"
     id="customerDetailModal"
     role="dialog"
     aria-modal="true"
     aria-labelledby="customerDetailTitle"
     hidden>

    <div class="customer-modal customer-detail-modal">

        {{-- Tiêu đề popup --}}

        <div class="customer-modal-header">

            <h2 id="customerDetailTitle">
                CHI TIẾT KHÁCH HÀNG
            </h2>

            <button type="button"
                    class="customer-modal-close"
                    data-close-modal="customerDetailModal"
                    aria-label="Đóng">

                &times;

            </button>

        </div>

        {{-- Nội dung popup --}}

        <div class="customer-modal-body">

            <div id="customerDetailError"
                 class="customer-error-message"
                 role="alert"
                 hidden>
            </div>

            {{-- Mã khách hàng và họ tên --}}

            <div class="customer-form-row">

                <div class="customer-form-group">

                    <label for="detailCustomerCode">
                        Mã khách hàng
                    </label>

                    <input type="text"
                           id="detailCustomerCode"
                           readonly>

                </div>

                <div class="customer-form-group">

                    <label for="detailCustomerName">
                        Họ và tên
                    </label>

                    <input type="text"
                           id="detailCustomerName"
                           readonly>

                </div>

            </div>

            {{-- Email --}}

            <div class="customer-form-group">

                <label for="detailCustomerEmail">
                    Email
                </label>

                <input type="text"
                       id="detailCustomerEmail"
                       readonly>

            </div>

            {{-- Số điện thoại --}}

            <div class="customer-form-group">

                <label for="detailCustomerPhone">
                    Số điện thoại
                </label>

                <input type="text"
                       id="detailCustomerPhone"
                       readonly>

            </div>

            {{-- Ngày sinh và ngày đăng ký --}}

            <div class="customer-form-row">

                <div class="customer-form-group">

                    <label for="detailCustomerBirthday">
                        Ngày sinh
                    </label>

                    <input type="text"
                           id="detailCustomerBirthday"
                           readonly>

                </div>

                <div class="customer-form-group">

                    <label for="detailCustomerCreatedAt">
                        Ngày đăng ký
                    </label>

                    <input type="text"
                           id="detailCustomerCreatedAt"
                           readonly>

                </div>

            </div>

            {{-- Trạng thái --}}

            <div class="customer-form-group">

                <label>Trạng thái</label>

                <div class="customer-detail-status">

                    <span id="detailCustomerStatus"
                          class="customer-status status-unknown">
                        —
                    </span>

                </div>

            </div>

        </div>

        {{-- Hai nút thao tác căn giữa --}}

        <div class="customer-modal-footer">

            <button type="button"
                    class="customer-btn customer-btn-close"
                    data-close-modal="customerDetailModal">

                Đóng

            </button>

            {{-- Nút khóa hoặc mở khóa chỉ hiện cho Admin. CustomerController kiểm tra lại vai trò khi nhận PATCH. --}}

            @if (session('AdminVaiTro') === 'Admin')

                <button type="button"
                        class="customer-btn customer-btn-yellow"
                        id="btnToggleCustomerStatus"
                        disabled>

                    Khóa tài khoản

                </button>

            @endif

        </div>

    </div>

</div>

{{-- ========================================
     5. POPUP XÁC NHẬN KHÓA / MỞ KHÓA - CHỈ HIỂN THỊ CHO ADMIN
======================================== --}}

@if (session('AdminVaiTro') === 'Admin')

    <div class="customer-modal-overlay customer-confirm-overlay"
         id="customerConfirmModal"
         role="dialog"
         aria-modal="true"
         aria-labelledby="customerConfirmTitle"
         hidden>

        <div class="customer-modal customer-confirm-modal">

            <div class="customer-modal-header">

                <h2 id="customerConfirmTitle">
                    XÁC NHẬN KHÓA TÀI KHOẢN
                </h2>

                <button type="button"
                        class="customer-modal-close"
                        data-close-modal="customerConfirmModal"
                        aria-label="Đóng">

                    &times;

                </button>

            </div>

            <div class="customer-modal-body customer-confirm-body">

                <p id="customerConfirmMessage"
                   class="customer-confirm-message">
                </p>

                <div id="customerConfirmError"
                     class="customer-error-message"
                     role="alert"
                     hidden>
                </div>

            </div>

            <div class="customer-modal-footer">

                <button type="button"
                        class="customer-btn customer-btn-close"
                        data-close-modal="customerConfirmModal">

                    Hủy bỏ

                </button>

                <button type="button"
                        class="customer-btn customer-btn-yellow"
                        id="btnConfirmCustomerStatus">

                    Xác nhận

                </button>

            </div>

        </div>

    </div>

@endif

{{-- ========================================
     6. CẤU HÌNH DỮ LIỆU CHO JAVASCRIPT
======================================== --}}

<div id="customerPageConfig"
     data-index-url="{{ route('admin.customer.index') }}"
     data-show-url="{{ route('admin.customer.show', ['id' => '__ID__']) }}"
     data-status-url="{{ route('admin.customer.updateStatus', ['id' => '__ID__']) }}"
     data-csrf-token="{{ csrf_token() }}"
     data-role="{{ session('AdminVaiTro') }}"
     hidden>
</div>

@endsection
