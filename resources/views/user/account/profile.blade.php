@extends('layouts.app')

@section('title', 'Thông tin cá nhân')

@section('content')

<main class="account-page customer-profile-page">

    @include('partials.account-sidebar')

    <section class="account-content customer-profile-content">

        <div class="customer-profile-wrapper">

            <h1 class="customer-profile-title">
                QUẢN LÝ THÔNG TIN TÀI KHOẢN
            </h1>

            @if (session('success'))
                <div class="customer-profile-success" role="status">
                    {{ session('success') }}
                </div>
            @endif

            @if (session('error'))
                <div class="customer-profile-error" role="alert">
                    {{ session('error') }}
                </div>
            @endif

            <section class="customer-profile-card" aria-labelledby="customerProfileCardTitle">

                <h2
                    class="customer-profile-card-title"
                    id="customerProfileCardTitle"
                >
                    THÔNG TIN CỦA TÔI
                </h2>

                <div class="customer-profile-grid">

                    <div class="customer-profile-field">
                        <span>Họ và tên</span>
                        <strong>{{ trim(($user->Ho ?? '') . ' ' . ($user->Ten ?? '')) }}</strong>
                    </div>

                    <div class="customer-profile-field">
                        <span>Số điện thoại</span>
                        <strong>{{ $user->SoDienThoai ?: 'Chưa cập nhật' }}</strong>
                    </div>

                    <div class="customer-profile-field">
                        <span>Ngày sinh</span>
                        <strong>
                            {{ $user->NgaySinh
                                ? \Carbon\Carbon::parse($user->NgaySinh)->format('d/m/Y')
                                : 'Chưa cập nhật' }}
                        </strong>
                    </div>

                    <div class="customer-profile-field">
                        <span>Email</span>
                        <strong>{{ $user->Email ?: 'Chưa cập nhật' }}</strong>
                    </div>

                    <div class="customer-profile-field">
                        <span>Trạng thái</span>
                        <strong>
                            <span class="customer-profile-status">
                                {{ $user->TrangThai === 'HoatDong' ? 'Hoạt động' : 'Không hoạt động' }}
                            </span>
                        </strong>
                    </div>

                </div>

                <div class="customer-profile-actions">
                    <button
                        type="button"
                        id="btnEditProfile"
                        class="customer-profile-btn profile-btn-green"
                    >
                        Chỉnh sửa thông tin
                    </button>

                    <button
                        type="button"
                        id="btnChangeProfilePassword"
                        class="customer-profile-btn profile-btn-yellow"
                    >
                        Đổi mật khẩu
                    </button>
                </div>

            </section>

        </div>

    </section>

</main>

<div
    id="profileEditModal"
    class="customer-profile-overlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="profileEditTitle"
    hidden
>

    <div class="customer-profile-modal">

        <div class="customer-profile-modal-header">
            <h2 id="profileEditTitle">CHỈNH SỬA THÔNG TIN</h2>
            <button
                type="button"
                class="customer-profile-close"
                data-close-profile-modal="profileEditModal"
                aria-label="Đóng"
            >
                &times;
            </button>
        </div>

        <form
            id="profileEditForm"
            action="{{ route('profile.update') }}"
            method="POST"
            novalidate
        >
            @csrf
            @method('PUT')

            <div class="customer-profile-modal-body">

                <div class="customer-profile-form-group">
                    <label for="HoTen">Họ và tên</label>
                    <input
                        type="text"
                        id="HoTen"
                        name="HoTen"
                        value="{{ old('HoTen', trim(($user->Ho ?? '') . ' ' . ($user->Ten ?? ''))) }}"
                        maxlength="200"
                        autocomplete="name"
                        aria-describedby="HoTenError"
                        aria-invalid="{{ $errors->has('HoTen') ? 'true' : 'false' }}"
                        required
                    >
                    <small
                        id="HoTenError"
                        class="customer-profile-error"
                        role="alert"
                        {{ $errors->has('HoTen') ? '' : 'hidden' }}
                    >{{ $errors->first('HoTen') }}</small>
                </div>

                <div class="customer-profile-form-group">
                    <label for="SoDienThoai">Số điện thoại</label>
                    <input
                        type="tel"
                        id="SoDienThoai"
                        name="SoDienThoai"
                        value="{{ old('SoDienThoai', $user->SoDienThoai) }}"
                        maxlength="10"
                        minlength="10"
                        pattern="0[0-9]{9}"
                        inputmode="numeric"
                        autocomplete="tel"
                        aria-describedby="SoDienThoaiError"
                        aria-invalid="{{ $errors->has('SoDienThoai') ? 'true' : 'false' }}"
                        required
                    >
                    <small
                        id="SoDienThoaiError"
                        class="customer-profile-error"
                        role="alert"
                        {{ $errors->has('SoDienThoai') ? '' : 'hidden' }}
                    >{{ $errors->first('SoDienThoai') }}</small>
                </div>

                <div class="customer-profile-form-group">
                    <label for="Email">Email</label>
                    <input
                        type="email"
                        id="Email"
                        name="Email"
                        value="{{ old('Email', $user->Email) }}"
                        maxlength="100"
                        autocomplete="email"
                        aria-describedby="EmailError"
                        aria-invalid="{{ $errors->has('Email') ? 'true' : 'false' }}"
                        required
                    >
                    <small
                        id="EmailError"
                        class="customer-profile-error"
                        role="alert"
                        {{ $errors->has('Email') ? '' : 'hidden' }}
                    >{{ $errors->first('Email') }}</small>
                </div>

                <div class="customer-profile-form-group">
                    <label for="NgaySinh">Ngày sinh</label>
                    <input
                        type="date"
                        id="NgaySinh"
                        name="NgaySinh"
                        value="{{ old('NgaySinh', $user->NgaySinh
                            ? \Carbon\Carbon::parse($user->NgaySinh)->format('Y-m-d')
                            : '') }}"
                        autocomplete="bday"
                        aria-describedby="NgaySinhError"
                        aria-invalid="{{ $errors->has('NgaySinh') ? 'true' : 'false' }}"
                    >
                    <small
                        id="NgaySinhError"
                        class="customer-profile-error"
                        role="alert"
                        {{ $errors->has('NgaySinh') ? '' : 'hidden' }}
                    >{{ $errors->first('NgaySinh') }}</small>
                </div>

            </div>

            <div class="customer-profile-modal-footer">
                <button
                    type="button"
                    class="customer-profile-btn profile-btn-white"
                    data-close-profile-modal="profileEditModal"
                >
                    Hủy bỏ
                </button>
                <button
                    type="submit"
                    class="customer-profile-btn profile-btn-yellow"
                >
                    Lưu thay đổi
                </button>
            </div>
        </form>

    </div>

</div>

<div
    id="profilePasswordModal"
    class="customer-profile-overlay"
    role="dialog"
    aria-modal="true"
    aria-labelledby="profilePasswordTitle"
    hidden
>

    <div class="customer-profile-modal customer-password-modal">

        <div class="customer-profile-modal-header">
            <h2 id="profilePasswordTitle">ĐỔI MẬT KHẨU</h2>
            <button
                type="button"
                class="customer-profile-close"
                data-close-profile-modal="profilePasswordModal"
                aria-label="Đóng"
            >
                &times;
            </button>
        </div>

        <form
            id="profilePasswordForm"
            action="{{ route('account.password.update') }}"
            method="POST"
            novalidate
        >
            @csrf

            <div class="customer-profile-modal-body">

                @if (
                        $errors->has('new_password') ||
                        ($errors->has('current_password') && !session()->hasOldInput('Email'))
                    )
                    <div
                        id="profilePasswordError"
                        class="customer-profile-error"
                        role="alert"
                        aria-live="assertive"
                    >
                        {{ $errors->first('current_password') ?: $errors->first('new_password') }}
                    </div>
                @else
                    <div
                        id="profilePasswordError"
                        class="customer-profile-error"
                        role="alert"
                        aria-live="assertive"
                        hidden
                    ></div>
                @endif

                <div class="customer-profile-form-group">
                    <label for="current_password">Mật khẩu hiện tại</label>
                    <div class="customer-password-input">
                        <input
                            type="password"
                            id="current_password"
                            name="current_password"
                            maxlength="255"
                            autocomplete="current-password"
                            required
                        >
                        <button
                            type="button"
                            class="customer-toggle-password"
                            data-password-target="current_password"
                            aria-label="Hiện mật khẩu"
                            aria-pressed="false"
                        >
                            <svg class="profile-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                            <svg class="profile-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true" hidden>
                                <path d="M3 3l18 18"/>
                                <path d="M10.5 5.1A11 11 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3 3.8"/>
                                <path d="M6.2 6.2C3.5 8.3 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5-1.3"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="customer-profile-form-group">
                    <label for="new_password">Mật khẩu mới</label>
                    <div class="customer-password-input">
                        <input
                            type="password"
                            id="new_password"
                            name="new_password"
                            minlength="8"
                            maxlength="72"
                            autocomplete="new-password"
                            required
                        >
                        <button
                            type="button"
                            class="customer-toggle-password"
                            data-password-target="new_password"
                            aria-label="Hiện mật khẩu"
                            aria-pressed="false"
                        >
                            <svg class="profile-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                            <svg class="profile-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true" hidden>
                                <path d="M3 3l18 18"/>
                                <path d="M10.5 5.1A11 11 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3 3.8"/>
                                <path d="M6.2 6.2C3.5 8.3 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5-1.3"/>
                            </svg>
                        </button>
                    </div>
                    <small class="customer-profile-note">Mật khẩu mới phải có ít nhất 8 ký tự.</small>
                </div>

                <div class="customer-profile-form-group">
                    <label for="new_password_confirmation">Xác nhận mật khẩu mới</label>
                    <div class="customer-password-input">
                        <input
                            type="password"
                            id="new_password_confirmation"
                            name="new_password_confirmation"
                            maxlength="72"
                            autocomplete="new-password"
                            required
                        >
                        <button
                            type="button"
                            class="customer-toggle-password"
                            data-password-target="new_password_confirmation"
                            aria-label="Hiện mật khẩu"
                            aria-pressed="false"
                        >
                            <svg class="profile-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                                <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/>
                                <circle cx="12" cy="12" r="3"/>
                            </svg>
                            <svg class="profile-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true" hidden>
                                <path d="M3 3l18 18"/>
                                <path d="M10.5 5.1A11 11 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3 3.8"/>
                                <path d="M6.2 6.2C3.5 8.3 2 12 2 12s3.6 7 10 7a10 10 0 0 0 5-1.3"/>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="customer-profile-password-notice">
                    Mật khẩu mới phải khác mật khẩu hiện tại.
                </div>

            </div>

            <div class="customer-profile-modal-footer">
                <button
                    type="button"
                    class="customer-profile-btn profile-btn-white"
                    data-close-profile-modal="profilePasswordModal"
                >
                    Hủy bỏ
                </button>
                <button
                    type="submit"
                    class="customer-profile-btn profile-btn-yellow"
                >
                    Lưu thay đổi
                </button>
            </div>
        </form>

    </div>

</div>

<div
    id="customerProfileConfig"

    data-open-password="{{
        $errors->has('new_password') ||
        ($errors->has('current_password') && !session()->hasOldInput('Email'))
        ? 'true' : 'false'
    }}"

    data-open-edit="{{
        $errors->has('HoTen') ||
        $errors->has('SoDienThoai') ||
        $errors->has('Email') ||
        $errors->has('NgaySinh')
        ? 'true' : 'false'
    }}"

    hidden
></div>

@endsection

@push('scripts')
    @vite('resources/js/auth.js')
@endpush
