
document.addEventListener('DOMContentLoaded', function () {

    // =================================================
    // CẤU HÌNH
    // =================================================

    const config = document.getElementById('accountPageConfig');

    if (!config) return;

    const indexUrl = config.dataset.indexUrl;
    const updateUrl = config.dataset.updateUrl;
    const passwordUrl = config.dataset.passwordUrl;
    const loginUrl = config.dataset.loginUrl;
    const csrfToken = config.dataset.csrfToken;
    const role = config.dataset.role;

    const editModal = document.getElementById('accountEditModal');
    const passwordModal = document.getElementById('accountPasswordModal');

    const editForm = document.getElementById('accountEditForm');
    const passwordForm = document.getElementById('accountPasswordForm');

    const btnEditAccount = document.getElementById('btnEditAccount');
    const btnChangePassword = document.getElementById('btnChangePassword');

    const btnSaveAccount = document.getElementById('btnSaveAccount');
    const btnSavePassword = document.getElementById('btnSavePassword');

    const editError = document.getElementById('accountEditError');
    const passwordError = document.getElementById('accountPasswordError');

    const successMessage = document.getElementById('accountSuccessMessage');

    let activeModal = null;
    let previousFocus = null;
    let previousOverflow = '';
    let isSubmitting = false;

    // =================================================
    // HIỂN THỊ POPUP
    // =================================================

    function showModal(modal) {

        if (!modal || isSubmitting) return;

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

        if (!modal || isSubmitting) return;

        modal.hidden = true;

        document.body.style.overflow = previousOverflow;

        activeModal = null;

        if (modal === passwordModal && passwordForm) {
            passwordForm.reset();
            resetPasswordVisibility();
            clearErrors(passwordForm, passwordError);
        }

        if (previousFocus) {
            previousFocus.focus();
            previousFocus = null;
        }
    }

    // =================================================
    // XỬ LÝ NÚT ĐÓNG POPUP
    // =================================================

    document.querySelectorAll(
        '.account-modal-overlay [data-close-modal]'
    ).forEach(function (button) {

        button.addEventListener('click', function () {

            const modalId = button.dataset.closeModal;

            hideModal(document.getElementById(modalId));

        });
    });

    // Đóng khi nhấn bên ngoài popup

    document.querySelectorAll(
        '.account-modal-overlay'
    ).forEach(function (modal) {

        modal.addEventListener('click', function (event) {

            if (event.target === modal) {
                hideModal(modal);
            }

        });
    });

    // Đóng bằng phím ESC và giữ focus trong popup

    document.addEventListener('keydown', function (event) {

        if (!activeModal) return;

        if (event.key === 'Escape') {

            event.preventDefault();
            hideModal(activeModal);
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

            if (event.shiftKey && document.activeElement === first) {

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
    // XÓA THÔNG BÁO LỖI
    // =================================================

    function clearErrors(form, errorBox) {

        if (errorBox) {

            errorBox.hidden = true;
            errorBox.textContent = '';
        }

        if (form) {

            form.querySelectorAll('.is-invalid')
                .forEach(function (input) {

                    input.classList.remove('is-invalid');
                    input.removeAttribute('aria-invalid');
                });
        }
    }

    // =================================================
    // HIỂN THỊ THÔNG BÁO LỖI
    // =================================================

    function showError(errorBox, message) {

        if (!errorBox) return;

        errorBox.textContent = message;
        errorBox.hidden = false;

        errorBox.scrollIntoView({
            behavior: 'smooth',
            block: 'nearest'
        });
    }

    // =================================================
    // HIỂN THỊ LỖI VALIDATION
    // =================================================

    function showValidationErrors(form, errorBox, error) {

        const messages = [];

        if (error.errors) {

            Object.entries(error.errors)
                .forEach(function ([field, fieldErrors]) {

                    const input = form.elements.namedItem(field);

                    if (input instanceof HTMLElement) {

                        input.classList.add('is-invalid');
                        input.setAttribute('aria-invalid', 'true');
                    }

                    if (Array.isArray(fieldErrors)) {
                        messages.push(...fieldErrors);
                    } else {
                        messages.push(String(fieldErrors));
                    }
                });
        }

        showError(
            errorBox,
            messages.length
                ? messages.join('\n')
                : error.message || 'Đã xảy ra lỗi. Vui lòng thử lại.'
        );
    }

    // =================================================
    // ĐỌC PHẢN HỒI TỪ SERVER
    // =================================================

    async function readResponse(response) {

        let data = null;

        const contentType =
            response.headers.get('content-type') || '';

        if (contentType.includes('application/json')) {

            try {
                data = await response.json();
            } catch {
                data = null;
            }
        }

        if (response.status === 401) {

            throw new Error(
                'Phiên đăng nhập đã hết hạn. Vui lòng đăng nhập lại.'
            );
        }

        if (response.status === 403) {

            throw new Error(
                'Bạn không có quyền thực hiện chức năng này.'
            );
        }

        if (response.status === 419) {

            throw new Error(
                'Phiên làm việc đã hết hạn. Vui lòng tải lại trang.'
            );
        }

        if (!response.ok || !data || data.success !== true) {

            const error = new Error(
                data?.message ||
                'Không thể thực hiện yêu cầu. Vui lòng thử lại.'
            );

            error.errors = data?.errors || null;

            throw error;
        }

        return data;
    }

    // =================================================
    // GỬI YÊU CẦU ĐẾN CONTROLLER
    // =================================================

    async function sendRequest(url, method, payload) {

        const response = await fetch(url, {

            method: method,

            credentials: 'same-origin',

            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest'
            },

            body: JSON.stringify(payload)

        });

        return await readResponse(response);
    }

    // =================================================
    // TRẠNG THÁI ĐANG XỬ LÝ
    // =================================================

    function setSubmitting(button, loading) {

        isSubmitting = loading;

        if (!button) return;

        if (loading) {

            button.dataset.originalText = button.textContent.trim();

            button.disabled = true;
            button.textContent = 'Đang xử lý...';

        } else {

            button.disabled = false;

            button.textContent =
                button.dataset.originalText || 'Lưu thay đổi';
        }

        if (activeModal) {

            activeModal.querySelectorAll('[data-close-modal]')
                .forEach(function (closeButton) {

                    closeButton.disabled = loading;
                });
        }
    }

    // =================================================
    // THÔNG BÁO THÀNH CÔNG SAU KHI TẢI LẠI
    // =================================================

    if (successMessage) {

        try {

            const message = sessionStorage.getItem(
                'accountSuccessMessage'
            );

            if (message) {

                successMessage.textContent = message;
                successMessage.hidden = false;

                sessionStorage.removeItem(
                    'accountSuccessMessage'
                );

                setTimeout(function () {

                    successMessage.hidden = true;

                }, 4000);
            }

        } catch {
            // Không làm gián đoạn trang nếu storage bị chặn
        }
    }

    // =================================================
    // MỞ POPUP CHỈNH SỬA THÔNG TIN
    // =================================================

    btnEditAccount?.addEventListener('click', function () {

        editForm.reset();

        clearErrors(editForm, editError);

        showModal(editModal);
    });

    // =================================================
    // KIỂM TRA THÔNG TIN CÁ NHÂN
    // =================================================

    function validateAccount(payload) {

        if (!payload.Ho) {
            return 'Vui lòng nhập họ.';
        }

        if (payload.Ho.length > 100) {
            return 'Họ không được vượt quá 100 ký tự.';
        }

        if (!payload.Ten) {
            return 'Vui lòng nhập tên.';
        }

        if (payload.Ten.length > 50) {
            return 'Tên không được vượt quá 50 ký tự.';
        }

        if (!/^0[0-9]{9}$/.test(payload.SoDienThoai)) {

            return 'Số điện thoại phải có 10 chữ số và bắt đầu bằng số 0.';
        }

        if (payload.NgaySinh) {

            const birthdayInput =
                document.getElementById('accountBirthday');

            if (
                birthdayInput.max &&
                payload.NgaySinh > birthdayInput.max
            ) {

                return 'Ngày sinh phải nhỏ hơn ngày hiện tại.';
            }
        }

        return null;
    }

    // =================================================
    // CẬP NHẬT THÔNG TIN CÁ NHÂN
    // =================================================

    editForm?.addEventListener('submit', async function (event) {

        event.preventDefault();

        if (isSubmitting) return;

        clearErrors(editForm, editError);

        const payload = {

            Ho: document.getElementById('accountHo').value.trim(),

            Ten: document.getElementById('accountTen').value.trim(),

            SoDienThoai:
                document.getElementById('accountPhone').value.trim(),

            NgaySinh:
                document.getElementById('accountBirthday').value || null
        };

        const validationError = validateAccount(payload);

        if (validationError) {

            showError(editError, validationError);
            return;
        }

        setSubmitting(btnSaveAccount, true);

        try {

            const data = await sendRequest(
                updateUrl,
                'PUT',
                payload
            );

            try {

                sessionStorage.setItem(
                    'accountSuccessMessage',
                    data.message ||
                    'Cập nhật thông tin tài khoản thành công.'
                );

            } catch {
                // Vẫn tải lại trang nếu storage bị chặn
            }

            window.location.href = indexUrl;

        } catch (error) {

            showValidationErrors(
                editForm,
                editError,
                error
            );

            setSubmitting(btnSaveAccount, false);
        }
    });

    // =================================================
    // ẨN / HIỆN MẬT KHẨU
    // =================================================

    function setPasswordVisibility(button, visible) {

        const input = document.getElementById(
            button.dataset.passwordTarget
        );

        if (!input) return;

        input.type = visible ? 'text' : 'password';

        const eye = button.querySelector('.password-eye');
        const eyeOff = button.querySelector('.password-eye-off');

        if (eye) eye.hidden = visible;

        if (eyeOff) eyeOff.hidden = !visible;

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

        document.querySelectorAll(
            '.account-toggle-password'
        ).forEach(function (button) {

            setPasswordVisibility(button, false);
        });
    }

    document.querySelectorAll(
        '.account-toggle-password'
    ).forEach(function (button) {

        button.addEventListener('click', function () {

            const input = document.getElementById(
                button.dataset.passwordTarget
            );

            if (!input) return;

            setPasswordVisibility(
                button,
                input.type === 'password'
            );
        });
    });

    // =================================================
    // ĐỔI MẬT KHẨU - CHỈ ADMIN
    // =================================================

    // Chỉ khởi tạo form đổi mật khẩu khi Blade đã cấp giao diện cho Admin. Endpoint tự kiểm tra quyền.
    if (
        role === 'Admin' &&
        passwordForm &&
        passwordModal &&
        passwordUrl
    ) {

        // Mở popup đổi mật khẩu

        btnChangePassword?.addEventListener('click', function () {

            passwordForm.reset();

            clearErrors(passwordForm, passwordError);

            resetPasswordVisibility();

            showModal(passwordModal);
        });

        // Gửi yêu cầu đổi mật khẩu

        passwordForm.addEventListener(
            'submit',
            async function (event) {

                event.preventDefault();

                if (isSubmitting) return;

                clearErrors(passwordForm, passwordError);

                const currentPassword =
                    document.getElementById('currentPassword').value;

                const newPassword =
                    document.getElementById('newPassword').value;

                const confirmPassword =
                    document.getElementById('confirmPassword').value;

                // Kiểm tra dữ liệu

                if (
                    !currentPassword ||
                    !newPassword ||
                    !confirmPassword
                ) {

                    showError(
                        passwordError,
                        'Vui lòng nhập đầy đủ thông tin.'
                    );

                    return;
                }

                if (Array.from(newPassword).length < 8) {

                    showError(
                        passwordError,
                        'Mật khẩu mới phải có ít nhất 8 ký tự.'
                    );

                    return;
                }

                if (
                    new TextEncoder().encode(newPassword).length > 72
                ) {

                    showError(
                        passwordError,
                        'Mật khẩu mới không được vượt quá 72 byte.'
                    );

                    return;
                }

                if (newPassword === currentPassword) {

                    showError(
                        passwordError,
                        'Mật khẩu mới không được trùng mật khẩu hiện tại.'
                    );

                    return;
                }

                if (newPassword !== confirmPassword) {

                    showError(
                        passwordError,
                        'Mật khẩu xác nhận không khớp.'
                    );

                    return;
                }

                const payload = {

                    MatKhauHienTai: currentPassword,

                    MatKhauMoi: newPassword,

                    MatKhauMoi_confirmation: confirmPassword
                };

                setSubmitting(btnSavePassword, true);

                try {

                    const data = await sendRequest(
                        passwordUrl,
                        'PATCH',
                        payload
                    );

                    // Xóa mật khẩu khỏi các ô nhập

                    passwordForm.reset();

                    resetPasswordVisibility();

                    alert(
                        data.message ||
                        'Đổi mật khẩu thành công. Vui lòng đăng nhập lại.'
                    );

                    // Chuyển về trang đăng nhập Admin

                    window.location.replace(loginUrl);

                } catch (error) {

                    showValidationErrors(
                        passwordForm,
                        passwordError,
                        error
                    );

                    setSubmitting(btnSavePassword, false);
                }
            }
        );
    }

    // =================================================
    // XÓA ĐÁNH DẤU LỖI KHI NHẬP LẠI
    // =================================================

    document.querySelectorAll(
        '.account-modal input'
    ).forEach(function (input) {

        input.addEventListener('input', function () {

            input.classList.remove('is-invalid');

            input.removeAttribute('aria-invalid');
        });
    });

});
