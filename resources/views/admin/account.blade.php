@extends('layouts.admin')

@section('title', 'Quản lý thông tin tài khoản')

@push('styles')
    @vite('resources/css/admin/account.css')
@endpush

@section('content')

<div class="account-page">

    <h1 class="account-page-title">
        QUẢN LÝ THÔNG TIN TÀI KHOẢN
    </h1>

    {{-- THÔNG BÁO --}}

    <div
        id="accountSuccessMessage"
        class="account-success-message"
        hidden
    ></div>

    {{-- =========================================
         THÔNG TIN CÁ NHÂN
    ========================================== --}}

    <div class="account-card">

        <h2 class="account-card-title">
            THÔNG TIN CỦA TÔI
        </h2>

        <div class="account-info-grid">

            <div class="account-info-item">
                <label>Họ và tên</label>

                <div class="account-info-value">
                    {{ $account->Ho }} {{ $account->Ten }}
                </div>
            </div>

            <div class="account-info-item">
                <label>Số điện thoại</label>

                <div class="account-info-value">
                    {{ $account->SoDienThoai }}
                </div>
            </div>

            <div class="account-info-item">
                <label>Ngày sinh</label>

                <div class="account-info-value">
                    {{ $account->NgaySinh
                        ? \Carbon\Carbon::parse($account->NgaySinh)->format('d/m/Y')
                        : 'Chưa cập nhật' }}
                </div>
            </div>

            <div class="account-info-item">
                <label>Email</label>

                <div class="account-info-value">
                    {{ $account->Email }}
                </div>
            </div>

            <div class="account-info-item">
                <label>Vai trò</label>

                <div class="account-info-value">
                    {{ $account->VaiTro === 'Admin'
                        ? 'Quản trị viên'
                        : 'Nhân viên' }}
                </div>
            </div>

            <div class="account-info-item">
                <label>Trạng thái</label>

                <div class="account-info-value">

                    <span class="account-status active">
                        Hoạt động
                    </span>

                </div>
            </div>

        </div>

        {{-- CÁC NÚT CHỨC NĂNG --}}

        <div class="account-actions">

            <button
                type="button"
                id="btnEditAccount"
                class="account-btn account-btn-green"
            >
                Chỉnh sửa thông tin
            </button>

            {{-- Nút Đổi mật khẩu chỉ hiện cho Admin. AccountController kiểm tra quyền khi lưu mật khẩu. --}}

            @if ($account->VaiTro === 'Admin')

                <button
                    type="button"
                    id="btnChangePassword"
                    class="account-btn account-btn-yellow"
                >
                    Đổi mật khẩu
                </button>

            @endif

        </div>

    </div>

</div>


{{-- =========================================
     POPUP CHỈNH SỬA THÔNG TIN
========================================== --}}

<div
    id="accountEditModal"
    class="account-modal-overlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="accountEditTitle"
    hidden
>

    <div class="account-modal">

        <div class="account-modal-header">

            <h2 id="accountEditTitle">
                CHỈNH SỬA THÔNG TIN
            </h2>

            <button
                type="button"
                class="account-modal-close"
                data-close-modal="accountEditModal"
                aria-label="Đóng"
            >
                &times;
            </button>

        </div>

        <form id="accountEditForm">

            @csrf

            <div class="account-modal-body">

                <div
                    id="accountEditError"
                    class="account-form-error"
                    role="alert"
                    hidden
                ></div>

                {{-- HỌ VÀ TÊN --}}

                <div class="account-form-row">

                    <div class="account-form-group">

                        <label for="accountHo">
                            Họ <span>*</span>
                        </label>

                        <input
                            type="text"
                            id="accountHo"
                            name="Ho"
                            value="{{ $account->Ho }}"
                            maxlength="100"
                            placeholder="Nhập họ"
                            required
                        >

                    </div>

                    <div class="account-form-group">

                        <label for="accountTen">
                            Tên <span>*</span>
                        </label>

                        <input
                            type="text"
                            id="accountTen"
                            name="Ten"
                            value="{{ $account->Ten }}"
                            maxlength="50"
                            placeholder="Nhập tên"
                            required
                        >

                    </div>

                </div>

                {{-- SỐ ĐIỆN THOẠI --}}

                <div class="account-form-group">

                    <label for="accountPhone">
                        Số điện thoại <span>*</span>
                    </label>

                    <input
                        type="tel"
                        id="accountPhone"
                        name="SoDienThoai"
                        value="{{ $account->SoDienThoai }}"
                        maxlength="10"
                        minlength="10"
                        pattern="0[0-9]{9}"
                        inputmode="numeric"
                        placeholder="Nhập số điện thoại"
                        required
                    >

                </div>

                {{-- NGÀY SINH --}}

                <div class="account-form-group">

                    <label for="accountBirthday">
                        Ngày sinh
                    </label>

                    <input
                        type="date"
                        id="accountBirthday"
                        name="NgaySinh"
                        value="{{ $account->NgaySinh
                            ? \Carbon\Carbon::parse($account->NgaySinh)->format('Y-m-d')
                            : '' }}"
                        max="{{ now()->subDay()->format('Y-m-d') }}"
                    >

                </div>

                {{-- EMAIL KHÔNG ĐƯỢC CHỈNH SỬA --}}

                <div class="account-form-group">

                    <label for="accountEmail">
                        Email
                    </label>

                    <input
                        type="email"
                        id="accountEmail"
                        value="{{ $account->Email }}"
                        readonly
                    >

                    <small class="account-form-note">
                        Không thể thay đổi email đăng nhập.
                    </small>

                </div>

            </div>

            {{-- FOOTER POPUP --}}

            <div class="account-modal-footer">

                <button
                    type="button"
                    class="account-btn account-btn-white"
                    data-close-modal="accountEditModal"
                >
                    Hủy bỏ
                </button>

                <button
                    type="submit"
                    id="btnSaveAccount"
                    class="account-btn account-btn-yellow"
                >
                    Lưu thay đổi
                </button>

            </div>

        </form>

    </div>

</div>


{{-- =========================================
     POPUP ĐỔI MẬT KHẨU - CHỈ ADMIN
========================================== --}}

@if ($account->VaiTro === 'Admin')

<div
    id="accountPasswordModal"
    class="account-modal-overlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="accountPasswordTitle"
    hidden
>

    <div class="account-modal account-password-modal">

        <div class="account-modal-header">

            <h2 id="accountPasswordTitle">
                ĐỔI MẬT KHẨU
            </h2>

            <button
                type="button"
                class="account-modal-close"
                data-close-modal="accountPasswordModal"
                aria-label="Đóng"
            >
                &times;
            </button>

        </div>

        <form id="accountPasswordForm" novalidate>

            @csrf

            <div class="account-modal-body">

                <div
                    id="accountPasswordError"
                    class="account-form-error"
                    role="alert"
                    hidden
                ></div>

                {{-- DANH SÁCH TRƯỜNG MẬT KHẨU --}}

                @foreach ([
                    [
                        'id' => 'currentPassword',
                        'name' => 'MatKhauHienTai',
                        'label' => 'Mật khẩu hiện tại',
                        'placeholder' => 'Nhập mật khẩu hiện tại',
                        'autocomplete' => 'current-password'
                    ],
                    [
                        'id' => 'newPassword',
                        'name' => 'MatKhauMoi',
                        'label' => 'Mật khẩu mới',
                        'placeholder' => 'Nhập mật khẩu mới',
                        'autocomplete' => 'new-password'
                    ],
                    [
                        'id' => 'confirmPassword',
                        'name' => 'MatKhauMoi_confirmation',
                        'label' => 'Xác nhận mật khẩu mới',
                        'placeholder' => 'Nhập lại mật khẩu mới',
                        'autocomplete' => 'new-password'
                    ]
                ] as $field)

                    <div class="account-form-group">

                        <label for="{{ $field['id'] }}">
                            {{ $field['label'] }}
                            <span>*</span>
                        </label>

                        <div class="account-password-input">

                            <input
                                type="password"
                                id="{{ $field['id'] }}"
                                name="{{ $field['name'] }}"
                                placeholder="{{ $field['placeholder'] }}"
                                autocomplete="{{ $field['autocomplete'] }}"

                                @if ($field['id'] !== 'currentPassword')
                                    minlength="8"
                                    maxlength="72"
                                @else
                                    maxlength="255"
                                @endif

                                required
                            >

                            <button
                                type="button"
                                class="account-toggle-password"
                                data-password-target="{{ $field['id'] }}"
                                aria-label="Hiện mật khẩu"
                                aria-pressed="false"
                            >

                                <svg
                                    class="password-eye"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                    aria-hidden="true"
                                >
                                    <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>

                                <svg
                                    class="password-eye-off"
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="1.7"
                                    aria-hidden="true"
                                    hidden
                                >
                                    <path d="M3 3l18 18"/>
                                    <path d="M10.5 5.1A11 11 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3 3.8"/>
                                    <path d="M6.2 6.2C3.5 8.3 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5-1.3"/>
                                </svg>

                            </button>

                        </div>

                    </div>

                @endforeach

                <small class="account-form-note">
                    Mật khẩu mới phải có ít nhất 8 ký tự.
                </small>

                <div class="account-password-notice">

                    Sau khi đổi mật khẩu thành công,
                    bạn cần đăng nhập lại vào hệ thống.

                </div>

            </div>

            <div class="account-modal-footer">

                <button
                    type="button"
                    class="account-btn account-btn-white"
                    data-close-modal="accountPasswordModal"
                >
                    Hủy bỏ
                </button>

                <button
                    type="submit"
                    id="btnSavePassword"
                    class="account-btn account-btn-yellow"
                >
                    Lưu thay đổi
                </button>

            </div>

        </form>

    </div>

</div>

@endif


{{-- =========================================
     CẤU HÌNH CHO JAVASCRIPT
========================================== --}}

<div
    id="accountPageConfig"
    data-index-url="{{ route('admin.account.index') }}"
    data-update-url="{{ route('admin.account.update') }}"
    data-password-url="{{ $account->VaiTro === 'Admin'
        ? route('admin.account.changePassword')
        : '' }}"
    data-login-url="{{ route('admin.login') }}"
    data-csrf-token="{{ csrf_token() }}"
    data-role="{{ $account->VaiTro }}"
    hidden
></div>

@endsection

@push('scripts')
    @vite('resources/js/admin/account.js')
@endpush
