@extends('layouts.app')

@section('title', 'Dollie-Xác thực email')

@section('content')

<main class="auth-page verify-email-page">

    <section class="auth-box verify-email-box">

        <h2>XÁC THỰC EMAIL</h2>

        @if (session('verified'))

            <div class="verify-email-icon">
                <svg xmlns="http://www.w3.org/2000/svg"
                     width="45"
                     height="45"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.5"
                     stroke-linecap="round"
                     stroke-linejoin="round">

                    <circle cx="12" cy="12" r="10"/>
                    <path d="m7 12 3 3 7-7"/>

                </svg>
            </div>

            <p class="verify-email-description">
                Xác thực email thành công!
                <br>
                Bạn có thể đăng nhập ngay bây giờ.
            </p>

            <div class="verify-email-actions">
                <a href="{{ route('login') }}"
                   class="auth-button">
                    Đăng nhập
                </a>
            </div>

        @else

            <p class="verify-email-description">
                Vui lòng kiểm tra email để xác thực tài khoản.
                Liên kết có hiệu lực trong
                <strong>15 phút.</strong>
            </p>

            @if (session('error'))
                <div class="auth-error">
                    {{ session('error') }}
                </div>
            @endif

            @if (session('success'))
                <div class="auth-success">
                    {{ session('success') }}
                </div>
            @endif

            <form action="{{ route('verification.resend') }}"
                  method="POST">

                @csrf

                <div class="auth-field">

                    <label for="email">Địa chỉ email</label>

                    <input
                        id="email"
                        name="email"
                        type="email"
                        autocomplete="email"
                        value="{{ old('email', $email ?? '') }}"
                        placeholder="Email"
                        maxlength="100"
                        required
                    >

                    @error('email')
                        <div class="auth-error">
                            {{ $message }}
                        </div>
                    @enderror

                </div>

                <p class="verify-email-note">
                    Không nhận được email?
                    Kiểm tra thư mục Spam.
                </p>

                <div class="forgot-password-actions">

                    <a href="{{ route('login') }}"
                       class="auth-button forgot-cancel">
                        Đăng nhập
                    </a>

                    <button type="submit" class="auth-button" id="resendEmail"
                            data-retry-after="{{ $retryAfter }}">
                        Gửi lại email
                    </button>

                </div>

            </form>

        @endif

    </section>

</main>

@endsection
