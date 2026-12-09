@extends('layouts.admin')

@section('title', 'Quản lý nhân viên')

@push('styles')
    @vite('resources/css/admin/employee.css')
@endpush

@push('scripts')
    @vite('resources/js/admin/employee.js')
@endpush

@section('content')

<div class="employee-page"
     id="employeePage"
     data-base-url="{{ url('/admin/employees') }}"
     data-store-url="{{ route('admin.employee.store') }}"
     data-csrf="{{ csrf_token() }}">

    <h1 class="employee-title">
        QUẢN LÝ NHÂN VIÊN
    </h1>

    {{-- THANH TÌM KIẾM VÀ THÊM NHÂN VIÊN --}}

    <div class="employee-toolbar">

        <form
            action="{{ route('admin.employee.index') }}"
            method="GET"
            class="employee-search"
        >
            <input
                type="text"
                name="keyword"
                value="{{ $keyword ?? '' }}"
                placeholder="Tìm theo tên hoặc mã nhân viên..."
                autocomplete="off"
            >

            <button type="submit" aria-label="Tìm kiếm">
                <svg viewBox="0 0 24 24">
                    <circle cx="11" cy="11" r="7"/>
                    <path d="m16 16 5 5"/>
                </svg>
            </button>
        </form>

        <button
            type="button"
            class="employee-add-btn"
            id="btnAddEmployee"
        >
            <span>+</span>
            Thêm nhân viên
        </button>

    </div>

    {{-- THÔNG BÁO --}}

    <div
        id="employeeAlert"
        class="employee-alert"
        hidden
    ></div>

    {{-- DANH SÁCH NHÂN VIÊN --}}

    <div class="employee-table-wrapper">

        <table class="employee-table">

            <thead>
                <tr>
                    <th>Mã NV</th>
                    <th>Họ và tên</th>
                    <th>Email</th>
                    <th>Số điện thoại</th>
                    <th>Ngày tạo</th>
                    <th>Trạng thái</th>
                    <th>Chi tiết</th>
                </tr>
            </thead>

            <tbody>

                @forelse($employees as $employee)

                    <tr>

                        <td class="employee-code">
                            NV{{ str_pad($employee->NguoiDungID, 3, '0', STR_PAD_LEFT) }}
                        </td>

                        <td class="employee-name">
                            {{ $employee->Ho }} {{ $employee->Ten }}
                        </td>

                        <td>
                            {{ $employee->Email }}
                        </td>

                        <td>
                            {{ $employee->SoDienThoai }}
                        </td>

                        <td>
                            {{ $employee->NgayTao
                                ? \Carbon\Carbon::parse($employee->NgayTao)->format('d/m/Y')
                                : '—' }}
                        </td>

                        <td>

                            @if($employee->TrangThai === 'HoatDong')

                                <span class="employee-status status-active">
                                    Hoạt động
                                </span>

                            @elseif($employee->TrangThai === 'DaKhoa')

                                <span class="employee-status status-locked">
                                    Đã khóa
                                </span>

                            @else

                                <span class="employee-status status-locked">
                                    Không hoạt động
                                </span>

                            @endif

                        </td>

                        <td>

                            <div class="employee-actions">

                                <button
                                    type="button"
                                    class="employee-view-btn"
                                    data-id="{{ $employee->NguoiDungID }}"
                                >
                                    Xem
                                </button>

                                <button
                                    type="button"
                                    class="employee-edit-btn"
                                    data-id="{{ $employee->NguoiDungID }}"
                                >
                                    Sửa
                                </button>

                            </div>

                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="7" class="employee-empty">
                            Không tìm thấy nhân viên nào.
                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    {{-- PHÂN TRANG --}}

    @if($employees->hasPages())

        <div class="employee-pagination">

            @if($employees->onFirstPage())

                <span class="employee-page-btn disabled">
                    &laquo;
                </span>

            @else

                <a
                    href="{{ $employees->previousPageUrl() }}"
                    class="employee-page-btn"
                >
                    &laquo;
                </a>

            @endif

            @foreach($employees->getUrlRange(
                max(1, $employees->currentPage() - 2),
                min($employees->lastPage(), $employees->currentPage() + 2)
            ) as $page => $url)

                <a
                    href="{{ $url }}"
                    class="employee-page-btn {{ $page == $employees->currentPage() ? 'active' : '' }}"
                >
                    {{ $page }}
                </a>

            @endforeach

            @if($employees->hasMorePages())

                <a
                    href="{{ $employees->nextPageUrl() }}"
                    class="employee-page-btn"
                >
                    &raquo;
                </a>

            @else

                <span class="employee-page-btn disabled">
                    &raquo;
                </span>

            @endif

        </div>

    @endif


    {{-- =================================================
         POPUP THÊM / SỬA NHÂN VIÊN
    ================================================== --}}

    <div class="employee-modal" id="employeeFormModal" hidden>

        <div class="employee-modal-box"
             role="dialog"
             aria-modal="true"
             aria-labelledby="employeeFormTitle">

            <div class="employee-modal-header">

                <h2 id="employeeFormTitle">
                    Thêm nhân viên
                </h2>

                <button
                    type="button"
                    class="employee-modal-close"
                    data-close="employeeFormModal"
                    aria-label="Đóng"
                >
                    &times;
                </button>

            </div>

            <form id="employeeForm">

                @csrf

                <input type="hidden" id="employeeID">

                <div class="employee-modal-body">

                    <div class="employee-form-error"
                         id="employeeFormError"
                         hidden>
                    </div>

                    {{-- HỌ VÀ TÊN --}}

                    <div class="employee-form-row">

                        <div class="employee-form-group">

                            <label for="employeeHo">
                                Họ <span>*</span>
                            </label>

                            <input
                                type="text"
                                name="Ho"
                                id="employeeHo"
                                maxlength="100"
                                placeholder="Nhập họ"
                                required
                            >

                            <small data-error="Ho"></small>

                        </div>

                        <div class="employee-form-group">

                            <label for="employeeTen">
                                Tên <span>*</span>
                            </label>

                            <input
                                type="text"
                                name="Ten"
                                id="employeeTen"
                                maxlength="50"
                                placeholder="Nhập tên"
                                required
                            >

                            <small data-error="Ten"></small>

                        </div>

                    </div>

                    {{-- EMAIL --}}

                    <div class="employee-form-group">

                        <label for="employeeEmail">
                            Email <span>*</span>
                        </label>

                        <input
                            type="email"
                            name="Email"
                            id="employeeEmail"
                            maxlength="100"
                            placeholder="Nhập địa chỉ email"
                            required
                        >

                        <small data-error="Email"></small>

                    </div>

                    {{-- SỐ ĐIỆN THOẠI --}}

                    <div class="employee-form-group">

                        <label for="employeePhone">
                            Số điện thoại <span>*</span>
                        </label>

                        <input
                            type="tel"
                            name="SoDienThoai"
                            id="employeePhone"
                            minlength="10"
                            maxlength="10"
                            pattern="0[0-9]{9}"
                            placeholder="Nhập số điện thoại"
                            required
                        >

                        <small data-error="SoDienThoai"></small>

                    </div>

                    {{-- NGÀY SINH --}}

                    <div class="employee-form-group">

                        <label for="employeeBirthday">
                            Ngày sinh
                        </label>

                        <input
                            type="date"
                            name="NgaySinh"
                            id="employeeBirthday"
                            max="{{ now()->subDay()->format('Y-m-d') }}"
                        >

                        <small data-error="NgaySinh"></small>

                    </div>

                    {{-- MẬT KHẨU: CHỈ DÙNG KHI THÊM --}}

                    <div id="employeePasswordFields">

                        <div class="employee-form-group">

                            <label for="employeePassword">
                                Mật khẩu <span>*</span>
                            </label>

                            <div class="employee-password-wrapper">

                                <input
                                    type="password"
                                    name="MatKhau"
                                    id="employeePassword"
                                    minlength="8"
                                    maxlength="72"
                                    autocomplete="new-password"
                                    placeholder="Nhập ít nhất 8 ký tự"
                                    required
                                >

                                <button
                                    type="button"
                                    class="employee-toggle-password"
                                    data-target="employeePassword"
                                    aria-label="Hiện hoặc ẩn mật khẩu"
                                >
                                    <svg viewBox="0 0 24 24">
                                        <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                </button>

                            </div>

                            <small data-error="MatKhau"></small>

                        </div>

                        <div class="employee-form-group">

                            <label for="employeePasswordConfirm">
                                Xác nhận mật khẩu <span>*</span>
                            </label>

                            <div class="employee-password-wrapper">

                                <input
                                    type="password"
                                    name="MatKhau_confirmation"
                                    id="employeePasswordConfirm"
                                    minlength="8"
                                    maxlength="72"
                                    autocomplete="new-password"
                                    placeholder="Nhập lại mật khẩu"
                                    required
                                >

                                <button
                                    type="button"
                                    class="employee-toggle-password"
                                    data-target="employeePasswordConfirm"
                                    aria-label="Hiện hoặc ẩn mật khẩu"
                                >
                                    <svg viewBox="0 0 24 24">
                                        <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/>
                                        <circle cx="12" cy="12" r="3"/>
                                    </svg>
                                </button>

                            </div>

                            <small data-error="MatKhau_confirmation"></small>

                        </div>

                    </div>

                </div>

                <div class="employee-modal-footer">

                    <button
                        type="button"
                        class="employee-cancel-btn"
                        data-close="employeeFormModal"
                    >
                        Hủy
                    </button>

                    <button
                        type="submit"
                        class="employee-save-btn"
                        id="employeeSubmitBtn"
                    >
                        Thêm nhân viên
                    </button>

                </div>

            </form>

        </div>

    </div>


    {{-- =================================================
         POPUP XEM CHI TIẾT NHÂN VIÊN
    ================================================== --}}

    <div class="employee-modal" id="employeeDetailModal" hidden>

        <div class="employee-modal-box"
             role="dialog"
             aria-modal="true"
             aria-labelledby="employeeDetailTitle">

            <div class="employee-modal-header">

                <h2 id="employeeDetailTitle">
                    Chi tiết nhân viên
                </h2>

                <button
                    type="button"
                    class="employee-modal-close"
                    data-close="employeeDetailModal"
                    aria-label="Đóng"
                >
                    &times;
                </button>

            </div>

            <div class="employee-modal-body">

                <div class="employee-detail-avatar">

                    <svg viewBox="0 0 24 24">
                        <circle cx="12" cy="7" r="4"/>
                        <path d="M4 21a8 8 0 0 1 16 0"/>
                    </svg>

                </div>

                <h3 class="employee-detail-name" id="detailName">
                    —
                </h3>

                <div class="employee-detail-role">
                    Nhân viên
                </div>

                <div class="employee-detail-list">

                    <div class="employee-detail-item">
                        <span>Mã nhân viên</span>
                        <strong id="detailCode">—</strong>
                    </div>

                    <div class="employee-detail-item">
                        <span>Email</span>
                        <strong id="detailEmail">—</strong>
                    </div>

                    <div class="employee-detail-item">
                        <span>Số điện thoại</span>
                        <strong id="detailPhone">—</strong>
                    </div>

                    <div class="employee-detail-item">
                        <span>Ngày sinh</span>
                        <strong id="detailBirthday">—</strong>
                    </div>

                    <div class="employee-detail-item">
                        <span>Ngày tạo tài khoản</span>
                        <strong id="detailCreatedAt">—</strong>
                    </div>

                    <div class="employee-detail-item">
                        <span>Vai trò</span>
                        <strong>Nhân viên</strong>
                    </div>

                    <div class="employee-detail-item">
                        <span>Trạng thái</span>
                        <strong id="detailStatus">—</strong>
                    </div>

                </div>

                <button
                    type="button"
                    class="employee-reset-password-btn"
                    id="btnResetPassword"
                >
                    Đặt lại mật khẩu
                </button>

            </div>

            <div class="employee-modal-footer">

                <button
                    type="button"
                    class="employee-cancel-btn"
                    data-close="employeeDetailModal"
                >
                    Đóng
                </button>

                <button
                    type="button"
                    class="employee-lock-btn"
                    id="btnChangeStatus"
                >
                    Khóa tài khoản
                </button>

            </div>

        </div>

    </div>


    {{-- =================================================
         POPUP ĐẶT LẠI MẬT KHẨU
    ================================================== --}}

    <div class="employee-modal" id="employeeResetModal" hidden>

        <div class="employee-modal-box"
             role="dialog"
             aria-modal="true"
             aria-labelledby="employeeResetTitle">

            <div class="employee-modal-header">

                <h2 id="employeeResetTitle">
                    Đặt lại mật khẩu
                </h2>

                <button
                    type="button"
                    class="employee-modal-close"
                    data-close="employeeResetModal"
                    aria-label="Đóng"
                >
                    &times;
                </button>

            </div>

            <form id="employeeResetForm" novalidate>

                @csrf

                <input type="hidden" id="resetEmployeeID">

                <div class="employee-modal-body">

                    <p class="employee-reset-description">
                        Đặt lại mật khẩu cho nhân viên:
                        <strong id="resetEmployeeName"></strong>
                    </p>

                    <div
                        class="employee-form-error"
                        id="employeeResetError"
                        hidden
                    ></div>

                    <div class="employee-form-group">

                        <label for="resetPassword">
                            Mật khẩu mới <span>*</span>
                        </label>

                        <div class="employee-password-wrapper">

                            <input
                                type="password"
                                name="MatKhau"
                                id="resetPassword"
                                minlength="8"
                                maxlength="72"
                                autocomplete="new-password"
                                placeholder="Nhập mật khẩu mới"
                                required
                            >

                            <button
                                type="button"
                                class="employee-toggle-password"
                                data-target="resetPassword"
                                aria-label="Hiện hoặc ẩn mật khẩu"
                            >
                                <svg viewBox="0 0 24 24">
                                    <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                            </button>

                        </div>

                        <small data-error="MatKhau"></small>

                    </div>

                    <div class="employee-form-group">

                        <label for="resetPasswordConfirm">
                            Xác nhận mật khẩu <span>*</span>
                        </label>

                        <div class="employee-password-wrapper">

                            <input
                                type="password"
                                name="MatKhau_confirmation"
                                id="resetPasswordConfirm"
                                minlength="8"
                                maxlength="72"
                                autocomplete="new-password"
                                placeholder="Nhập lại mật khẩu mới"
                                required
                            >

                            <button
                                type="button"
                                class="employee-toggle-password"
                                data-target="resetPasswordConfirm"
                                aria-label="Hiện hoặc ẩn mật khẩu"
                            >
                                <svg viewBox="0 0 24 24">
                                    <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7S2 12 2 12Z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                            </button>

                        </div>

                        <small data-error="MatKhau_confirmation"></small>

                    </div>

                </div>

                <div class="employee-modal-footer">

                    <button
                        type="button"
                        class="employee-cancel-btn"
                        data-close="employeeResetModal"
                    >
                        Hủy
                    </button>

                    <button
                        type="submit"
                        class="employee-save-btn"
                    >
                        Lưu mật khẩu
                    </button>

                </div>

            </form>

        </div>

    </div>


    {{-- =================================================
         POPUP XÁC NHẬN KHÓA / MỞ KHÓA
    ================================================== --}}

    <div class="employee-modal" id="employeeStatusModal" hidden>

        <div class="employee-modal-box employee-confirm-box"
             role="dialog"
             aria-modal="true"
             aria-labelledby="employeeStatusTitle">

            <div class="employee-modal-header">

                <h2 id="employeeStatusTitle">
                    Xác nhận khóa tài khoản
                </h2>

                <button
                    type="button"
                    class="employee-modal-close"
                    data-close="employeeStatusModal"
                    aria-label="Đóng"
                >
                    &times;
                </button>

            </div>

            <div class="employee-modal-body">

                <div class="employee-confirm-icon">

                    <svg viewBox="0 0 24 24">
                        <rect x="5" y="10" width="14" height="11" rx="2"/>
                        <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
                    </svg>

                </div>

                <p id="employeeStatusMessage">
                    Bạn có chắc chắn muốn khóa tài khoản này?
                </p>

                <div
                    class="employee-form-error"
                    id="employeeStatusError"
                    hidden
                ></div>

            </div>

            <div class="employee-modal-footer">

                <button
                    type="button"
                    class="employee-cancel-btn"
                    data-close="employeeStatusModal"
                >
                    Hủy
                </button>

                <button
                    type="button"
                    class="employee-lock-btn"
                    id="btnConfirmStatus"
                >
                    Xác nhận
                </button>

            </div>

        </div>

    </div>

</div>

@endsection