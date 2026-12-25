document.addEventListener('DOMContentLoaded', function () {

    // Tính theo thời điểm kết thúc để đồng hồ vẫn đúng khi khách chuyển sang tab email.
    const resend = document.getElementById('resendEmail');
    if (resend) {
        const deadline = Date.now() + Number(resend.dataset.retryAfter) * 1000;
        function updateResendButton() {
            const seconds = Math.ceil((deadline - Date.now()) / 1000);
            resend.disabled = seconds > 0;
            resend.textContent = seconds > 0 ? `Gửi lại sau ${seconds}s` : 'Gửi lại email';
            if (seconds > 0) setTimeout(updateResendButton, 1000);
        }

        updateResendButton();
        resend.form.addEventListener('submit', () => {
            resend.disabled = true;
            resend.textContent = 'Đang gửi...';
        });
    }

    // =========================================
    // ĐĂNG KÝ
    // =========================================

    const registerForm = document.querySelector('.register-page form');

    if (registerForm) {

        const phoneInput = document.getElementById('phone');

        if (phoneInput) {
            phoneInput.addEventListener('input', function () {
                this.value = this.value
                    .replace(/\D/g, '')
                    .slice(0, 10);
            });
        }

        const birthdayInput = document.getElementById('birthday');

        if (birthdayInput) {
            birthdayInput.max = new Date()
                .toISOString()
                .split('T')[0];
        }
    }

    // =========================================
    // ĐĂNG NHẬP
    // =========================================

    const loginForm = document.querySelector('.login-page form');

    if (loginForm) {

        const emailInput = document.getElementById('email');
        const passwordInput = document.getElementById('password');

        loginForm.addEventListener('submit', function (event) {

            if (!emailInput.value.trim()) {
                event.preventDefault();
                alert('Vui lòng nhập Email.');
                emailInput.focus();
                return;
            }

            if (!passwordInput.value.trim()) {
                event.preventDefault();
                alert('Vui lòng nhập mật khẩu.');
                passwordInput.focus();
            }
        });
    }

    // =========================================
    // ĐẶT LẠI MẬT KHẨU
    // =========================================

    const resetForm = document.querySelector(
        '.forgot-password-page form'
    );

    if (resetForm) {

        const passwordInput = document.getElementById('password');

        const confirmInput = document.getElementById(
            'password_confirmation'
        );

        resetForm.addEventListener('submit', function (event) {

            if (passwordInput && !passwordInput.value.trim()) {
                event.preventDefault();
                alert('Vui lòng nhập mật khẩu mới.');
                passwordInput.focus();
                return;
            }

            if (passwordInput && passwordInput.value.length < 8) {
                event.preventDefault();
                alert('Mật khẩu mới phải có ít nhất 8 ký tự.');
                passwordInput.focus();
                return;
            }

            if (confirmInput && !confirmInput.value.trim()) {
                event.preventDefault();
                alert('Vui lòng nhập lại mật khẩu.');
                confirmInput.focus();
                return;
            }

            if (
                passwordInput &&
                confirmInput &&
                passwordInput.value !== confirmInput.value
            ) {
                event.preventDefault();
                alert('Mật khẩu nhập lại không khớp.');
                confirmInput.focus();
            }
        });
    }

    // =========================================
    // QUẢN LÝ THÔNG TIN CÁ NHÂN
    // =========================================

    (function initializeCustomerProfile() {

        const config = document.getElementById(
            'customerProfileConfig'
        );

        if (!config || config.dataset.profileInitialized === 'true') {
            return;
        }

        config.dataset.profileInitialized = 'true';

        // Khai báo popup

        const editModal = document.getElementById(
            'profileEditModal'
        );

        const passwordModal = document.getElementById(
            'profilePasswordModal'
        );

        const editForm = document.getElementById(
            'profileEditForm'
        );

        const passwordForm = document.getElementById(
            'profilePasswordForm'
        );

        const btnEditProfile = document.getElementById(
            'btnEditProfile'
        );

        const btnChangePassword = document.getElementById(
            'btnChangeProfilePassword'
        );

        const passwordError = document.getElementById(
            'profilePasswordError'
        );

        // Các trường thông tin cá nhân

        const nameInput = document.getElementById('HoTen');

        const phoneInput = document.getElementById('SoDienThoai');

        const emailInput = document.getElementById('Email');

        const birthdayInput = document.getElementById('NgaySinh');

        let activeModal = null;
        let previousFocus = null;
        let previousOverflow = '';

        // =========================================
        // MỞ POPUP
        // =========================================

        function showModal(modal) {

            if (!modal || activeModal) return;

            previousFocus = document.activeElement;

            previousOverflow = document.body.style.overflow;

            modal.hidden = false;

            activeModal = modal;

            document.body.style.overflow = 'hidden';

            const firstInput = modal.querySelector(
                'input:not([type="hidden"]):not([readonly]):not([disabled])'
            );

            firstInput?.focus();
        }

        // =========================================
        // ĐÓNG POPUP
        // =========================================

        function hideModal(modal) {

            if (!modal || activeModal !== modal) return;

            modal.hidden = true;

            activeModal = null;

            document.body.style.overflow = previousOverflow;

            // Xóa dữ liệu popup đổi mật khẩu

            if (modal === passwordModal && passwordForm) {

                passwordForm.reset();

                resetPasswordVisibility();

                clearPasswordError();
            }

            if (previousFocus) {

                previousFocus.focus();

                previousFocus = null;
            }
        }

        // =========================================
        // NÚT MỞ POPUP
        // =========================================

        btnEditProfile?.addEventListener('click', function () {

            showModal(editModal);
        });

        btnChangePassword?.addEventListener('click', function () {

            passwordForm?.reset();

            resetPasswordVisibility();

            clearPasswordError();

            showModal(passwordModal);
        });

        // =========================================
        // NÚT ĐÓNG VÀ HỦY BỎ
        // =========================================

        document.querySelectorAll(
            '[data-close-profile-modal]'
        ).forEach(function (button) {

            button.addEventListener('click', function () {

                const modal = document.getElementById(
                    button.dataset.closeProfileModal
                );

                hideModal(modal);
            });
        });

        // Đóng khi nhấn bên ngoài popup

        document.querySelectorAll(
            '.customer-profile-overlay'
        ).forEach(function (modal) {

            modal.addEventListener('click', function (event) {

                if (event.target === modal) {
                    hideModal(modal);
                }
            });
        });

        // =========================================
        // ĐÓNG BẰNG ESC VÀ GIỮ FOCUS
        // =========================================

        document.addEventListener('keydown', function (event) {

            if (!activeModal) return;

            if (event.key === 'Escape') {

                event.preventDefault();

                hideModal(activeModal);

                return;
            }

            if (event.key === 'Tab') {

                const focusable = Array.from(
                    activeModal.querySelectorAll(
                        'button:not([disabled]), ' +
                        'input:not([disabled]):not([type="hidden"]), ' +
                        'select:not([disabled]), ' +
                        'textarea:not([disabled]), a[href]'
                    )
                ).filter(function (element) {

                    return element.getClientRects().length > 0;
                });

                if (!focusable.length) return;

                const first = focusable[0];

                const last = focusable[focusable.length - 1];

                if (
                    event.shiftKey &&
                    document.activeElement === first
                ) {

                    event.preventDefault();

                    last.focus();

                } else if (
                    !event.shiftKey &&
                    document.activeElement === last
                ) {

                    event.preventDefault();

                    first.focus();
                }
            }
        });

        // =========================================
        // XÓA LỖI THÔNG TIN CÁ NHÂN
        // =========================================

        function clearEditFieldError(input) {

            if (!input) return;

            const error = document.getElementById(
                input.getAttribute('aria-describedby')
                || `${input.id}Error`
            );

            if (error) {

                error.textContent = '';

                error.hidden = true;
            }

            input.classList.remove('is-invalid');

            input.setAttribute('aria-invalid', 'false');
        }

        // =========================================
        // HIỂN THỊ LỖI THÔNG TIN CÁ NHÂN
        // =========================================

        function showEditFieldError(input, message) {

            if (!input) return;

            const error = document.getElementById(
                input.getAttribute('aria-describedby')
                || `${input.id}Error`
            );

            if (error) {

                error.textContent = message;

                error.hidden = false;
            }

            input.classList.add('is-invalid');

            input.setAttribute('aria-invalid', 'true');

            input.focus();
        }

        // =========================================
        // KIỂM TRA SỐ ĐIỆN THOẠI
        // =========================================

        phoneInput?.addEventListener('input', function () {

            this.value = this.value
                .replace(/\D/g, '')
                .slice(0, 10);

            clearEditFieldError(this);
        });

        // =========================================
        // KIỂM TRA NGÀY SINH
        // =========================================

        if (birthdayInput) {

            const today = new Date();

            const year = today.getFullYear();

            const month = String(
                today.getMonth() + 1
            ).padStart(2, '0');

            const day = String(
                today.getDate()
            ).padStart(2, '0');

            birthdayInput.max = `${year}-${month}-${day}`;
        }

        // =========================================
        // KIỂM TRA FORM CHỈNH SỬA THÔNG TIN
        // =========================================

        editForm?.addEventListener('submit', function (event) {

            editForm.querySelectorAll(
                'input:not([type="hidden"])'
            ).forEach(clearEditFieldError);

            // Kiểm tra họ và tên

            if (nameInput) {

                nameInput.value = nameInput.value.trim();

                if (!nameInput.value) {

                    event.preventDefault();

                    showEditFieldError(
                        nameInput,
                        'Họ và tên không hợp lệ.'
                    );

                    return;
                }

                if (nameInput.value.length > 150) {

                    event.preventDefault();

                    showEditFieldError(
                        nameInput,
                        'Họ và tên không được vượt quá 150 ký tự.'
                    );

                    return;
                }
            }

            // Kiểm tra số điện thoại

            if (phoneInput) {

                phoneInput.value = phoneInput.value.trim();

                if (!/^0[0-9]{9}$/.test(phoneInput.value)) {

                    event.preventDefault();

                    showEditFieldError(
                        phoneInput,
                        'Số điện thoại không hợp lệ.'
                    );

                    return;
                }
            }

            // Kiểm tra email

            if (emailInput) {

                emailInput.value = emailInput.value.trim();

                if (
                    !emailInput.value ||
                    emailInput.validity.typeMismatch
                ) {

                    event.preventDefault();

                    showEditFieldError(
                        emailInput,
                        'Email không hợp lệ.'
                    );

                    return;
                }

                if (emailInput.value.length > 100) {

                    event.preventDefault();

                    showEditFieldError(
                        emailInput,
                        'Email không được vượt quá 100 ký tự.'
                    );

                    return;
                }
            }

            // Kiểm tra ngày sinh

            if (
                birthdayInput &&
                birthdayInput.value &&
                birthdayInput.value > birthdayInput.max
            ) {

                event.preventDefault();

                showEditFieldError(
                    birthdayInput,
                    'Ngày sinh không hợp lệ.'
                );

                return;
            }

            // Cho phép gửi form đến Controller
        });

        // Xóa lỗi khi người dùng nhập lại

        editForm?.querySelectorAll(
            'input:not([type="hidden"])'
        ).forEach(function (input) {

            input.addEventListener('input', function () {

                clearEditFieldError(this);
            });
        });

        // =========================================
        // HIỆN / ẨN MẬT KHẨU
        // =========================================

        const passwordToggleButtons =
            passwordForm?.querySelectorAll(
                '.customer-toggle-password'
            );

        function setPasswordVisibility(button, input, visible) {

            input.type = visible ? 'text' : 'password';

            button.querySelector('.profile-eye')
                ?.toggleAttribute('hidden', visible);

            button.querySelector('.profile-eye-off')
                ?.toggleAttribute('hidden', !visible);

            button.setAttribute(
                'aria-label',
                visible ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'
            );

            button.setAttribute(
                'aria-pressed',
                String(visible)
            );
        }

        function resetPasswordVisibility() {

            passwordToggleButtons?.forEach(function (button) {

                const input = passwordForm.elements.namedItem(
                    button.dataset.passwordTarget
                );

                if (input) {

                    setPasswordVisibility(
                        button,
                        input,
                        false
                    );
                }
            });
        }

        passwordToggleButtons?.forEach(function (button) {

            const input = passwordForm.elements.namedItem(
                button.dataset.passwordTarget
            );

            if (!input) return;

            button.addEventListener('click', function () {

                setPasswordVisibility(
                    button,
                    input,
                    input.type === 'password'
                );
            });
        });

        // =========================================
        // HIỂN THỊ LỖI ĐỔI MẬT KHẨU
        // =========================================

        function showPasswordError(message, input = null) {

            if (passwordError) {

                passwordError.textContent = message;

                passwordError.hidden = false;
            }

            if (input) {

                input.classList.add('is-invalid');

                input.setAttribute('aria-invalid', 'true');

                input.focus();
            }
        }

        // =========================================
        // XÓA LỖI ĐỔI MẬT KHẨU
        // =========================================

        function clearPasswordError() {

            if (passwordError) {

                passwordError.textContent = '';

                passwordError.hidden = true;
            }

            passwordForm?.querySelectorAll(
                '.is-invalid'
            ).forEach(function (input) {

                input.classList.remove('is-invalid');

                input.removeAttribute('aria-invalid');
            });
        }

        // =========================================
        // KIỂM TRA FORM ĐỔI MẬT KHẨU
        // =========================================

        passwordForm?.addEventListener('submit', function (event) {

            clearPasswordError();

            const currentPassword = document.getElementById(
                'current_password'
            );

            const newPassword = document.getElementById(
                'new_password'
            );

            const confirmPassword = document.getElementById(
                'new_password_confirmation'
            );

            // Mật khẩu hiện tại

            if (!currentPassword.value) {

                event.preventDefault();

                showPasswordError(
                    'Vui lòng nhập mật khẩu hiện tại.',
                    currentPassword
                );

                return;
            }

            // Mật khẩu mới

            if (!newPassword.value) {

                event.preventDefault();

                showPasswordError(
                    'Vui lòng nhập mật khẩu mới.',
                    newPassword
                );

                return;
            }

            // Kiểm tra độ dài

            if (Array.from(newPassword.value).length < 8) {

                event.preventDefault();

                showPasswordError(
                    'Mật khẩu mới phải có ít nhất 8 ký tự.',
                    newPassword
                );

                return;
            }

            // Không được trùng mật khẩu hiện tại

            if (newPassword.value === currentPassword.value) {

                event.preventDefault();

                showPasswordError(
                    'Mật khẩu mới không được trùng mật khẩu hiện tại.',
                    newPassword
                );

                return;
            }

            // Kiểm tra mật khẩu xác nhận

            if (!confirmPassword.value) {

                event.preventDefault();

                showPasswordError(
                    'Vui lòng xác nhận mật khẩu mới.',
                    confirmPassword
                );

                return;
            }

            if (newPassword.value !== confirmPassword.value) {

                event.preventDefault();

                showPasswordError(
                    'Mật khẩu xác nhận không khớp.',
                    confirmPassword
                );

                return;
            }

            // Cho phép gửi form đến Controller
        });

        // Xóa lỗi khi nhập lại mật khẩu

        passwordForm?.querySelectorAll(
            'input:not([type="hidden"])'
        ).forEach(function (input) {

            input.addEventListener('input', function () {

                clearPasswordError();
            });
        });

        // =========================================
        // TỰ ĐỘNG MỞ POPUP KHI SERVER TRẢ VỀ LỖI
        // =========================================

        if (config.dataset.openPassword === 'true') {

            showModal(passwordModal);

        } else if (config.dataset.openEdit === 'true') {

            showModal(editModal);
        }

    })();

});
