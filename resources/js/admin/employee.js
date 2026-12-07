document.addEventListener('DOMContentLoaded', () => {

    const page = document.getElementById('employeePage');

    if (!page) return;

    const baseUrl = page.dataset.baseUrl;
    const storeUrl = page.dataset.storeUrl;
    const csrf = page.dataset.csrf;

    const $ = (id) => document.getElementById(id);

    const employeeForm = $('employeeForm');
    const resetForm = $('employeeResetForm');

    let currentEmployee = null;
    let nextStatus = null;
    let formMode = 'add';

    let busy = false;

    /* =================================================
       MỞ / ĐÓNG POPUP
    ================================================= */

    function openModal(id) {
        $(id).hidden = false;
        document.body.style.overflow = 'hidden';
    }

    function closeModal(id) {
        $(id).hidden = true;

        if (!page.querySelector('.employee-modal:not([hidden])')) {
            document.body.style.overflow = '';
        }
    }

    document.querySelectorAll('[data-close]').forEach(button => {
        button.addEventListener('click', () => {
            if (!busy) {
                closeModal(button.dataset.close);
            }
        });
    });

    document.querySelectorAll('.employee-modal').forEach(modal => {
        modal.addEventListener('click', event => {
            if (event.target === modal && !busy) {
                closeModal(modal.id);
            }
        });
    });

    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && !busy) {
            page.querySelectorAll('.employee-modal:not([hidden])')
                .forEach(modal => closeModal(modal.id));
        }
    });

    /* =================================================
       GỬI REQUEST ĐẾN SERVER
    ================================================= */

    async function request(url, method = 'GET', data = null) {

        const options = {
            method,
            credentials: 'same-origin',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf,
                'X-Requested-With': 'XMLHttpRequest'
            }
        };

        if (data !== null) {
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify(data);
        }

        const response = await fetch(url, options);

        const result = await response.json().catch(() => ({}));

        if (!response.ok) {

            let message = result.message || 'Có lỗi xảy ra. Vui lòng thử lại.';

            if (response.status === 403) {
                message = 'Bạn không có quyền thực hiện chức năng này.';
            }

            if (response.status === 419) {
                message = 'Phiên đăng nhập đã hết hạn. Vui lòng tải lại trang.';
            }

            if (response.status === 404) {
                message = 'Không tìm thấy nhân viên.';
            }

            throw {
                message,
                errors: result.errors || {}
            };
        }

        return result;
    }

    /* =================================================
       THÔNG BÁO
    ================================================= */

    function showAlert(message, isError = false) {

        const alert = $('employeeAlert');

        alert.textContent = message;
        alert.hidden = false;
        alert.classList.toggle('error', isError);

        window.scrollTo({
            top: 0,
            behavior: 'smooth'
        });
    }

    function reloadWithMessage(message) {

        sessionStorage.setItem('employeeSuccess', message);

        window.location.reload();
    }

    const successMessage = sessionStorage.getItem('employeeSuccess');

    if (successMessage) {
        showAlert(successMessage);
        sessionStorage.removeItem('employeeSuccess');
    }

    /* =================================================
       XỬ LÝ LỖI VALIDATION
    ================================================= */

    function clearErrors(form, errorID) {

        form.querySelectorAll('[data-error]').forEach(element => {
            element.textContent = '';
        });

        form.querySelectorAll('.is-invalid').forEach(input => {
            input.classList.remove('is-invalid');
        });

        const errorBox = $(errorID);

        errorBox.textContent = '';
        errorBox.hidden = true;
    }

    function showErrors(form, errorID, error) {

        clearErrors(form, errorID);

        const errors = error.errors || {};

        Object.entries(errors).forEach(([field, messages]) => {

            const errorElement = form.querySelector(
                `[data-error="${CSS.escape(field)}"]`
            );

            const input = form.querySelector(
                `[name="${CSS.escape(field)}"]`
            );

            if (errorElement) {
                errorElement.textContent = messages[0];
            }

            if (input) {
                input.classList.add('is-invalid');
            }
        });

        const errorBox = $(errorID);

        errorBox.textContent = Object.keys(errors).length
            ? 'Vui lòng kiểm tra lại thông tin đã nhập.'
            : error.message || 'Có lỗi xảy ra.';

        errorBox.hidden = false;
    }

    /* =================================================
       ĐỊNH DẠNG NGÀY THÁNG
    ================================================= */

    function formatDate(value) {

        if (!value) return '—';

        const match = String(value).match(
            /^(\d{4})-(\d{2})-(\d{2})/
        );

        if (!match) return '—';

        return `${match[3]}/${match[2]}/${match[1]}`;
    }

    function formatInputDate(value) {

        if (!value) return '';

        const match = String(value).match(
            /^\d{4}-\d{2}-\d{2}/
        );

        return match ? match[0] : '';
    }

    /* =================================================
       HIỆN / ẨN MẬT KHẨU
    ================================================= */

    document.querySelectorAll('.employee-toggle-password')
        .forEach(button => {

            button.addEventListener('click', () => {

                const input = $(button.dataset.target);

                if (!input) return;

                const isPassword = input.type === 'password';

                input.type = isPassword ? 'text' : 'password';

                button.setAttribute(
                    'aria-label',
                    isPassword ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'
                );

                button.innerHTML = isPassword
                    ? `
                        <svg viewBox="0 0 24 24">
                            <path d="M3 3l18 18"/>
                            <path d="M10 5c.7-.1 1.3-.2 2-.2
                            6 0 10 7.2 10 7.2
                            a18 18 0 0 1-3 3.8"/>
                            <path d="M6 6C3.5 8.3 2 12 2 12
                            s4 7 10 7c1.5 0 2.8-.4 4-1"/>
                        </svg>
                    `
                    : `
                        <svg viewBox="0 0 24 24">
                            <path d="M2 12s4-7 10-7
                            10 7 10 7-4 7-10 7S2 12 2 12Z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                    `;
            });
        });

    function resetPasswordVisibility(form) {

        form.querySelectorAll('.employee-toggle-password')
            .forEach(button => {

                const input = $(button.dataset.target);

                if (input && input.type === 'text') {
                    button.click();
                }
            });
    }

    /* =================================================
       THÊM NHÂN VIÊN
    ================================================= */

    $('btnAddEmployee').addEventListener('click', () => {

        formMode = 'add';

        employeeForm.reset();

        resetPasswordVisibility(employeeForm);

        clearErrors(employeeForm, 'employeeFormError');

        $('employeeID').value = '';

        $('employeeFormTitle').textContent = 'Thêm nhân viên';

        $('employeeSubmitBtn').textContent = 'Thêm nhân viên';

        $('employeePasswordFields').hidden = false;

        $('employeePassword').disabled = false;
        $('employeePasswordConfirm').disabled = false;

        $('employeePassword').required = true;
        $('employeePasswordConfirm').required = true;

        openModal('employeeFormModal');

        $('employeeHo').focus();
    });

    /* =================================================
       SỬA THÔNG TIN NHÂN VIÊN
    ================================================= */

    document.querySelectorAll('.employee-edit-btn')
        .forEach(button => {

            button.addEventListener('click', async () => {

                if (busy) return;

                busy = true;
                button.disabled = true;

                try {

                    const result = await request(
                        `${baseUrl}/${button.dataset.id}`
                    );

                    const employee = result.data;

                    formMode = 'edit';

                    employeeForm.reset();

                    resetPasswordVisibility(employeeForm);

                    clearErrors(employeeForm, 'employeeFormError');

                    $('employeeID').value = employee.NguoiDungID;

                    $('employeeFormTitle').textContent =
                        'Chỉnh sửa nhân viên';

                    $('employeeSubmitBtn').textContent =
                        'Lưu thay đổi';

                    $('employeeHo').value = employee.Ho || '';
                    $('employeeTen').value = employee.Ten || '';
                    $('employeeEmail').value = employee.Email || '';

                    $('employeePhone').value =
                        employee.SoDienThoai || '';

                    $('employeeBirthday').value =
                        formatInputDate(employee.NgaySinh);

                    // Không chỉnh sửa mật khẩu trong popup này
                    $('employeePasswordFields').hidden = true;

                    $('employeePassword').required = false;
                    $('employeePasswordConfirm').required = false;

                    $('employeePassword').disabled = true;
                    $('employeePasswordConfirm').disabled = true;

                    openModal('employeeFormModal');

                } catch (error) {

                    showAlert(error.message, true);

                } finally {

                    busy = false;
                    button.disabled = false;
                }
            });
        });

    /* =================================================
       LƯU THÔNG TIN THÊM / SỬA
    ================================================= */

    employeeForm.addEventListener('submit', async event => {

        event.preventDefault();

        if (busy) return;

        clearErrors(employeeForm, 'employeeFormError');

        const data = Object.fromEntries(
            new FormData(employeeForm).entries()
        );

        delete data._token;

        if (formMode === 'add') {

            if (data.MatKhau !== data.MatKhau_confirmation) {

                showErrors(employeeForm, 'employeeFormError', {
                    errors: {
                        MatKhau_confirmation: [
                            'Mật khẩu xác nhận không khớp.'
                        ]
                    }
                });

                return;
            }
        }

        const id = $('employeeID').value;

        const url = formMode === 'add'
            ? storeUrl
            : `${baseUrl}/${id}`;

        const method = formMode === 'add' ? 'POST' : 'PUT';

        const submitButton = $('employeeSubmitBtn');

        const oldText = submitButton.textContent;

        busy = true;
        submitButton.disabled = true;
        submitButton.textContent = 'Đang xử lý...';

        try {

            const result = await request(url, method, data);

            reloadWithMessage(result.message);

        } catch (error) {

            showErrors(employeeForm, 'employeeFormError', error);

        } finally {

            busy = false;
            submitButton.disabled = false;
            submitButton.textContent = oldText;
        }
    });

    /* =================================================
       XEM CHI TIẾT NHÂN VIÊN
    ================================================= */

    document.querySelectorAll('.employee-view-btn')
        .forEach(button => {

            button.addEventListener('click', async () => {

                if (busy) return;

                busy = true;
                button.disabled = true;

                try {

                    const result = await request(
                        `${baseUrl}/${button.dataset.id}`
                    );

                    currentEmployee = result.data;

                    renderEmployeeDetail(currentEmployee);

                    openModal('employeeDetailModal');

                } catch (error) {

                    showAlert(error.message, true);

                } finally {

                    busy = false;
                    button.disabled = false;
                }
            });
        });

    function renderEmployeeDetail(employee) {

        $('detailName').textContent = employee.HoTen || '—';

        $('detailCode').textContent = employee.MaNhanVien || '—';

        $('detailEmail').textContent = employee.Email || '—';

        $('detailPhone').textContent = employee.SoDienThoai || '—';

        $('detailBirthday').textContent =
            formatDate(employee.NgaySinh);

        $('detailCreatedAt').textContent =
            formatDate(employee.NgayTao);

        const isActive = employee.TrangThai === 'HoatDong';

        const status = $('detailStatus');

        status.textContent = isActive
            ? 'Hoạt động'
            : employee.TrangThai === 'DaKhoa'
                ? 'Đã khóa'
                : 'Không hoạt động';

        status.classList.toggle('status-active', isActive);
        status.classList.toggle('status-locked', !isActive);

        const statusButton = $('btnChangeStatus');

        statusButton.textContent = isActive
            ? 'Khóa tài khoản'
            : 'Mở khóa tài khoản';

        statusButton.classList.toggle('is-unlock', !isActive);
    }

    /* =================================================
       MỞ POPUP ĐẶT LẠI MẬT KHẨU
    ================================================= */

    $('btnResetPassword').addEventListener('click', () => {

        if (!currentEmployee || busy) return;

        resetForm.reset();

        resetPasswordVisibility(resetForm);

        clearErrors(resetForm, 'employeeResetError');

        $('resetEmployeeID').value =
            currentEmployee.NguoiDungID;

        $('resetEmployeeName').textContent =
            currentEmployee.HoTen;

        closeModal('employeeDetailModal');

        openModal('employeeResetModal');

        $('resetPassword').focus();
    });

    /* =================================================
       LƯU MẬT KHẨU MỚI
    ================================================= */

    resetForm.addEventListener('submit', async event => {

        event.preventDefault();

        if (busy) return;

        clearErrors(resetForm, 'employeeResetError');

        const password = $('resetPassword').value;

        const confirmation = $('resetPasswordConfirm').value;

        if (password !== confirmation) {

            showErrors(resetForm, 'employeeResetError', {
                errors: {
                    MatKhau_confirmation: [
                        'Mật khẩu xác nhận không khớp.'
                    ]
                }
            });

            return;
        }

        const id = $('resetEmployeeID').value;

        const submitButton = resetForm.querySelector(
            'button[type="submit"]'
        );

        const oldText = submitButton.textContent;

        busy = true;
        submitButton.disabled = true;
        submitButton.textContent = 'Đang xử lý...';

        try {

            const result = await request(
                `${baseUrl}/${id}/reset-password`,
                'PATCH',
                {
                    MatKhau: password,
                    MatKhau_confirmation: confirmation
                }
            );

            resetForm.reset();

            reloadWithMessage(result.message);

        } catch (error) {

            showErrors(resetForm, 'employeeResetError', error);

        } finally {

            busy = false;
            submitButton.disabled = false;
            submitButton.textContent = oldText;
        }
    });

    /* =================================================
       MỞ POPUP KHÓA / MỞ KHÓA
    ================================================= */

    $('btnChangeStatus').addEventListener('click', () => {

        if (!currentEmployee || busy) return;

        const isActive = currentEmployee.TrangThai === 'HoatDong';

        nextStatus = isActive ? 'DaKhoa' : 'HoatDong';

        $('employeeStatusTitle').textContent = isActive
            ? 'Xác nhận khóa tài khoản'
            : 'Xác nhận mở khóa tài khoản';

        $('employeeStatusMessage').textContent = isActive
            ? `Bạn có chắc chắn muốn khóa tài khoản của nhân viên ${currentEmployee.HoTen}?`
            : `Bạn có chắc chắn muốn mở khóa tài khoản của nhân viên ${currentEmployee.HoTen}?`;

        const confirmButton = $('btnConfirmStatus');

        confirmButton.textContent = isActive
            ? 'Khóa tài khoản'
            : 'Mở khóa tài khoản';

        confirmButton.classList.toggle('is-unlock', !isActive);

        const confirmIcon = page.querySelector(
            '.employee-confirm-icon'
        );

        confirmIcon.classList.toggle('is-unlock', !isActive);

        confirmIcon.innerHTML = isActive
            ? `
                <svg viewBox="0 0 24 24">
                    <rect x="5" y="10" width="14" height="11" rx="2"/>
                    <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
                </svg>
            `
            : `
                <svg viewBox="0 0 24 24">
                    <rect x="5" y="10" width="14" height="11" rx="2"/>
                    <path d="M8 10V7a4 4 0 0 1 8 0"/>
                </svg>
            `;

        $('employeeStatusError').hidden = true;
        $('employeeStatusError').textContent = '';

        closeModal('employeeDetailModal');

        openModal('employeeStatusModal');
    });

    /* =================================================
       XÁC NHẬN KHÓA / MỞ KHÓA
    ================================================= */

    $('btnConfirmStatus').addEventListener('click', async () => {

        if (!currentEmployee || !nextStatus || busy) return;

        const button = $('btnConfirmStatus');

        const oldText = button.textContent;

        busy = true;
        button.disabled = true;
        button.textContent = 'Đang xử lý...';

        $('employeeStatusError').hidden = true;

        try {

            const result = await request(
                `${baseUrl}/${currentEmployee.NguoiDungID}/status`,
                'PATCH',
                {
                    TrangThai: nextStatus
                }
            );

            reloadWithMessage(result.message);

        } catch (error) {

            $('employeeStatusError').textContent =
                error.message || 'Không thể cập nhật trạng thái.';

            $('employeeStatusError').hidden = false;

        } finally {

            busy = false;
            button.disabled = false;
            button.textContent = oldText;
        }
    });

});