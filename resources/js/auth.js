document.addEventListener('DOMContentLoaded', function () {

    // =========================
    // ĐĂNG KÝ
    // =========================

    const registerForm = document.querySelector('.register-page form');

    if (registerForm) {

        // SỐ ĐIỆN THOẠI
        const phoneInput = document.getElementById('phone');

        if (phoneInput) {
            phoneInput.addEventListener('input', function () {

                // Chỉ cho phép nhập số và tối đa 10 số
                this.value = this.value
                    .replace(/\D/g, '')
                    .slice(0, 10);

            });
        }


        // NGÀY SINH
        const birthdayInput = document.getElementById('birthday');

        if (birthdayInput) {

            // Không cho chọn ngày trong tương lai
            const today = new Date()
                .toISOString()
                .split('T')[0];

            birthdayInput.max = today;
        }
    }


    // =========================
    // ĐĂNG NHẬP
    // =========================

    const loginForm = document.querySelector('.login-page form');

    if (loginForm) {

        const emailInput = document.getElementById('email');
        const passwordInput = document.getElementById('password');

        loginForm.addEventListener('submit', function (event) {

            if (emailInput.value.trim() === '') {

                event.preventDefault();

                alert('Vui lòng nhập Email.');

                emailInput.focus();

                return;
            }


            if (passwordInput.value.trim() === '') {

                event.preventDefault();

                alert('Vui lòng nhập mật khẩu.');

                passwordInput.focus();

                return;
            }

        });
    }


    // =========================
    // ĐẶT LẠI MẬT KHẨU
    // =========================

    const resetForm = document.querySelector(
        '.forgot-password-page form'
    );

    if (resetForm) {

        const passwordInput = document.getElementById('password');

        const passwordConfirmationInput =
            document.getElementById('password_confirmation');


        resetForm.addEventListener('submit', function (event) {

            // Kiểm tra mật khẩu mới
            if (
                passwordInput &&
                passwordInput.value.trim() === ''
            ) {

                event.preventDefault();

                alert('Vui lòng nhập mật khẩu mới.');

                passwordInput.focus();

                return;
            }


            // Kiểm tra độ dài mật khẩu
            if (
                passwordInput &&
                passwordInput.value.length < 8
            ) {

                event.preventDefault();

                alert('Mật khẩu mới phải có ít nhất 8 ký tự.');

                passwordInput.focus();

                return;
            }


            // Kiểm tra nhập lại mật khẩu
            if (
                passwordConfirmationInput &&
                passwordConfirmationInput.value.trim() === ''
            ) {

                event.preventDefault();

                alert('Vui lòng nhập lại mật khẩu.');

                passwordConfirmationInput.focus();

                return;
            }


            // Kiểm tra 2 mật khẩu có giống nhau không
            if (
                passwordInput &&
                passwordConfirmationInput &&
                passwordInput.value !==
                passwordConfirmationInput.value
            ) {

                event.preventDefault();

                alert('Mật khẩu nhập lại không khớp.');

                passwordConfirmationInput.focus();

                return;
            }

        });
    }


    // Khởi tạo popup hồ sơ ngay trong sự kiện DOMContentLoaded hiện tại.
    (function initializeCustomerProfile() {

    // =================================================
    // QUẢN LÝ THÔNG TIN CÁ NHÂN KHÁCH HÀNG
    // =================================================

    const config = document.getElementById('customerProfileConfig');

    if (!config || config.dataset.profileInitialized === 'true') return;

    // Vite can load a timestamped copy of this module during development.
    config.dataset.profileInitialized = 'true';

    const editModal = document.getElementById('profileEditModal');

    const passwordModal = document.getElementById(
        'profilePasswordModal'
    );

    const editForm = document.getElementById('profileEditForm');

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

    let activeModal = null;
    let previousFocus = null;
    let previousOverflow = '';

    // =================================================
    // MỞ POPUP
    // =================================================

    function showModal(modal) {

        if (!modal || activeModal) return;

        previousFocus = document.activeElement;

        previousOverflow = document.body.style.overflow;

        modal.hidden = false;

        activeModal = modal;

        document.body.style.overflow = 'hidden';

        const firstInput = modal.querySelector(
            'input:not([type="hidden"]):not([readonly])'
        );

        if (firstInput) {
            firstInput.focus();
        }
    }

    // =================================================
    // ĐÓNG POPUP
    // =================================================

    function hideModal(modal) {

        if (!modal || activeModal !== modal) return;

        modal.hidden = true;

        activeModal = null;

        document.body.style.overflow = previousOverflow;

        // Xóa mật khẩu khi đóng popup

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

    // =================================================
    // MỞ POPUP CHỈNH SỬA THÔNG TIN
    // =================================================

    btnEditProfile?.addEventListener('click', function () {

        showModal(editModal);

    });

    // =================================================
    // MỞ POPUP ĐỔI MẬT KHẨU
    // =================================================

    btnChangePassword?.addEventListener('click', function () {

        passwordForm?.reset();

        resetPasswordVisibility();

        clearPasswordError();

        showModal(passwordModal);

    });

    // =================================================
    // NÚT ĐÓNG VÀ HỦY BỎ
    // =================================================

    document.querySelectorAll(
        '[data-close-profile-modal]'
    ).forEach(function (button) {

        button.addEventListener('click', function () {

            const modalId = button.dataset.closeProfileModal;

            const modal = document.getElementById(modalId);

            hideModal(modal);

        });
    });

    // =================================================
    // ĐÓNG KHI NHẤN BÊN NGOÀI POPUP
    // =================================================

    document.querySelectorAll(
        '.customer-profile-overlay'
    ).forEach(function (modal) {

        modal.addEventListener('click', function (event) {

            if (event.target === modal) {

                hideModal(modal);
            }
        });
    });

    // =================================================
    // ĐÓNG POPUP BẰNG ESC
    // =================================================

    document.addEventListener('keydown', function (event) {

        if (!activeModal) return;

        if (event.key === 'Escape') {

            event.preventDefault();

            hideModal(activeModal);
        }

        // Giữ focus bên trong popup khi nhấn Tab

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

    // =================================================
    // KIỂM TRA SỐ ĐIỆN THOẠI
    // =================================================

    const phoneInput = document.getElementById('SoDienThoai');

    if (phoneInput) {

        phoneInput.addEventListener('input', function () {

            this.value = this.value
                .replace(/\D/g, '')
                .slice(0, 10);

            clearEditFieldError(this);

        });
    }

    // =================================================
    // KIỂM TRA NGÀY SINH
    // =================================================

    const birthdayInput = document.getElementById('NgaySinh');

    function clearEditFieldError(input) {

        const error = document.getElementById(`${input.id}Error`);

        if (error) {
            error.textContent = '';
            error.hidden = true;
        }

        input.classList.remove('is-invalid');
        input.setAttribute('aria-invalid', 'false');
    }

    function showEditFieldError(input, message) {

        const error = document.getElementById(`${input.id}Error`);

        if (error) {
            error.textContent = message;
            error.hidden = false;
        }

        input.classList.add('is-invalid');
        input.setAttribute('aria-invalid', 'true');
        input.focus();
    }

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

    // =================================================
    // KIỂM TRA FORM CHỈNH SỬA THÔNG TIN
    // =================================================

    editForm?.addEventListener('submit', function (event) {

        const nameInput = document.getElementById('HoTen');

        const emailInput = document.getElementById('Email');

        editForm
            .querySelectorAll('input:not([type="hidden"])')
            .forEach(clearEditFieldError);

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
        }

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

        if (emailInput) {

            emailInput.value = emailInput.value.trim();

            if (!emailInput.value) {

                event.preventDefault();

                showEditFieldError(emailInput, 'Email không hợp lệ.');

                return;
            }

            if (emailInput.validity.typeMismatch) {

                event.preventDefault();

                showEditFieldError(
                    emailInput,
                    'Email không hợp lệ.'
                );

                return;
            }
        }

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

        // Cho phép form gửi đến Controller như bình thường

    });

    // Xóa lỗi khi người dùng nhập lại

    editForm?.querySelectorAll(
        'input:not([type="hidden"])'
    ).forEach(function (input) {

        input.addEventListener('input', function () {

            clearEditFieldError(this);

        });
    });

    const passwordToggleButtons = passwordForm?.querySelectorAll('.customer-toggle-password');

    function setPasswordVisibility(button, input, visible) {
        input.type = visible ? 'text' : 'password';
        button.querySelector('.profile-eye')?.toggleAttribute('hidden', visible);
        button.querySelector('.profile-eye-off')?.toggleAttribute('hidden', !visible);
        button.setAttribute('aria-label', visible ? 'Ẩn mật khẩu' : 'Hiện mật khẩu');
        button.setAttribute('aria-pressed', String(visible));
    }

    function resetPasswordVisibility() {
        passwordToggleButtons?.forEach(function (button) {
            const input = passwordForm.elements.namedItem(button.dataset.passwordTarget);
            if (input) setPasswordVisibility(button, input, false);
        });
    }

    passwordToggleButtons?.forEach(function (button) {
        const input = passwordForm.elements.namedItem(button.dataset.passwordTarget);
        if (!input) return;

        button.addEventListener('click', function () {
            setPasswordVisibility(button, input, input.type === 'password');
        });
    });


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

    // =================================================
    // XÓA LỖI MẬT KHẨU
    // =================================================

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

    // =================================================
    // KIỂM TRA FORM ĐỔI MẬT KHẨU
    // =================================================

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

    // =================================================
    // TỰ ĐỘNG MỞ LẠI POPUP KHI SERVER TRẢ VỀ LỖI
    // =================================================

    if (config.dataset.openPassword === 'true') {

        showModal(passwordModal);

    } else if (config.dataset.openEdit === 'true') {

        showModal(editModal);
    }

    })();

});
