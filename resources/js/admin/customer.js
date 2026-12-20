
document.addEventListener('DOMContentLoaded', function () {

    // =========================================
    // 1. CẤU HÌNH
    // =========================================

    const config = document.getElementById('customerPageConfig');

    if (!config) return;

    const indexUrl = config.dataset.indexUrl;
    const showUrl = config.dataset.showUrl;
    const statusUrl = config.dataset.statusUrl;
    const csrfToken = config.dataset.csrfToken;
    const role = config.dataset.role;

    const filterForm = document.getElementById('customerFilterForm');
    const statusFilter = document.getElementById('customerStatusFilter');

    const detailModal = document.getElementById('customerDetailModal');
    const confirmModal = document.getElementById('customerConfirmModal');

    const detailError = document.getElementById('customerDetailError');
    const confirmError = document.getElementById('customerConfirmError');

    const toggleStatusBtn = document.getElementById('btnToggleCustomerStatus');
    const confirmStatusBtn = document.getElementById('btnConfirmCustomerStatus');

    const successMessage = document.getElementById('customerSuccessMessage');

    let currentCustomer = null;
    let targetStatus = null;
    let isSubmitting = false;
    let detailRequest = null;
    let previousOverflow = '';
    let lastViewButton = null;


    // =========================================
    // 2. CÁC HÀM HỖ TRỢ
    // =========================================

    function buildUrl(template, id) {
        return template.replace('__ID__', encodeURIComponent(id));
    }

    function setValue(id, value) {

        const element = document.getElementById(id);

        if (element) {
            element.value = value ?? '';
        }

    }

    function setText(id, value) {

        const element = document.getElementById(id);

        if (element) {
            element.textContent = value ?? '';
        }

    }

    function formatDate(value) {

        if (!value) {
            return 'Chưa cập nhật';
        }

        const match = String(value).match(
            /^(\d{4})-(\d{2})-(\d{2})/
        );

        if (!match) {
            return String(value);
        }

        return `${match[3]}/${match[2]}/${match[1]}`;

    }

    function showError(element, message) {

        if (!element) return;

        element.textContent = message;
        element.hidden = false;

    }

    function clearError(element) {

        if (!element) return;

        element.textContent = '';
        element.hidden = true;

    }

    async function readResponse(response) {

        let data = {};

        try {
            data = await response.json();
        } catch {
            data = {};
        }

        if (!response.ok || data.success === false) {

            let message = data.message || 'Đã xảy ra lỗi. Vui lòng thử lại.';

            if (response.status === 419) {
                message = 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang.';
            }

            if (response.status === 401) {
                message = 'Vui lòng đăng nhập lại.';
            }

            if (response.status === 403) {
                message = 'Bạn không có quyền thực hiện thao tác này.';
            }

            if (response.status === 404) {
                message = 'Không tìm thấy khách hàng.';
            }

            if (response.status === 422 && data.errors) {

                const errors = Object.values(data.errors).flat();

                if (errors.length > 0) {
                    message = errors[0];
                }

            }

            throw new Error(message);

        }

        return data;

    }


    // =========================================
    // 3. TÌM KIẾM VÀ LỌC TRẠNG THÁI
    // =========================================

    if (statusFilter && filterForm) {

        statusFilter.addEventListener('change', function () {
            filterForm.submit();
        });

    }


    // =========================================
    // 4. MỞ VÀ ĐÓNG POPUP
    // =========================================

    function showModal(modal) {

        if (!modal) return;

        const hasOpenModal = [detailModal, confirmModal]
            .some(item => item && !item.hidden);

        if (!hasOpenModal) {
            previousOverflow = document.body.style.overflow;
        }

        modal.hidden = false;
        document.body.style.overflow = 'hidden';

        const closeButton = modal.querySelector('.customer-modal-close');

        if (closeButton) {
            closeButton.focus();
        }

    }

    function hideModal(modal) {

        if (!modal || isSubmitting) return;

        modal.hidden = true;

        if (modal === confirmModal) {

            targetStatus = null;
            clearError(confirmError);

            if (toggleStatusBtn && !detailModal.hidden) {
                toggleStatusBtn.focus();
            }

        }

        if (modal === detailModal) {

            if (detailRequest) {
                detailRequest.abort();
                detailRequest = null;
            }

            currentCustomer = null;
            targetStatus = null;

            if (confirmModal) {
                confirmModal.hidden = true;
            }

            clearError(detailError);

            if (lastViewButton) {
                lastViewButton.focus();
            }

        }

        const hasOpenModal = [detailModal, confirmModal]
            .some(item => item && !item.hidden);

        if (!hasOpenModal) {
            document.body.style.overflow = previousOverflow;
        }

    }

    // Các nút đóng popup
    document.querySelectorAll('[data-close-modal]')
        .forEach(function (button) {

            button.addEventListener('click', function () {

                const modalId = button.dataset.closeModal;
                const modal = document.getElementById(modalId);

                hideModal(modal);

            });

        });

    // Nhấn bên ngoài popup để đóng
    [detailModal, confirmModal].forEach(function (modal) {

        if (!modal) return;

        modal.addEventListener('click', function (event) {

            if (event.target === modal) {
                hideModal(modal);
            }

        });

    });

    // Xử lý bàn phím trong popup
    document.addEventListener('keydown', function (event) {

        const modal = confirmModal && !confirmModal.hidden
            ? confirmModal
            : detailModal && !detailModal.hidden
                ? detailModal
                : null;

        if (!modal) return;

        // Nhấn ESC để đóng popup
        if (event.key === 'Escape') {

            event.preventDefault();
            hideModal(modal);

        }

        // Giữ focus bên trong popup
        if (event.key === 'Tab') {

            const focusable = Array.from(
                modal.querySelectorAll(
                    'button:not([disabled]), input:not([disabled]), a[href], select:not([disabled]), [tabindex="0"]'
                )
            ).filter(element => element.getClientRects().length > 0);

            if (focusable.length === 0) return;

            const first = focusable[0];
            const last = focusable[focusable.length - 1];

            if (event.shiftKey && document.activeElement === first) {

                event.preventDefault();
                last.focus();

            } else if (!event.shiftKey && document.activeElement === last) {

                event.preventDefault();
                first.focus();

            }

        }

    });


    // =========================================
    // 5. HIỂN THỊ TRẠNG THÁI KHÁCH HÀNG
    // =========================================

    function renderStatus(status) {

        const element = document.getElementById('detailCustomerStatus');

        if (!element) return;

        element.className = 'customer-status';

        if (status === 'HoatDong') {

            element.classList.add('status-active');
            element.textContent = 'Hoạt động';

        } else if (status === 'DaKhoa') {

            element.classList.add('status-locked');
            element.textContent = 'Đã khóa';

        } else {

            element.classList.add('status-unknown');
            element.textContent = 'Chưa xác định';

        }

    }

    function renderStatusButton(status) {

        // Dựa vào vai trò để cập nhật nhãn nút trên giao diện. Quyền đổi trạng thái được kiểm tra tại API.
        if (!toggleStatusBtn || role !== 'Admin') return;

        if (status === 'HoatDong') {

            toggleStatusBtn.textContent = 'Khóa tài khoản';
            toggleStatusBtn.disabled = false;

        } else if (status === 'DaKhoa') {

            toggleStatusBtn.textContent = 'Mở khóa tài khoản';
            toggleStatusBtn.disabled = false;

        } else {

            toggleStatusBtn.textContent = 'Khóa tài khoản';
            toggleStatusBtn.disabled = true;

        }

    }


    // =========================================
    // 6. HIỂN THỊ THÔNG TIN KHÁCH HÀNG
    // =========================================

    function resetDetail() {

        currentCustomer = null;

        setValue('detailCustomerCode', '');
        setValue('detailCustomerName', '');
        setValue('detailCustomerEmail', '');
        setValue('detailCustomerPhone', '');
        setValue('detailCustomerBirthday', '');
        setValue('detailCustomerCreatedAt', '');

        renderStatus(null);
        clearError(detailError);

        if (toggleStatusBtn) {

            toggleStatusBtn.disabled = true;
            toggleStatusBtn.textContent = 'Đang tải...';

        }

    }

    function renderCustomer(customer) {

        currentCustomer = customer;

        setValue(
            'detailCustomerCode',
            customer.MaKhachHang
        );

        setValue(
            'detailCustomerName',
            customer.HoTen
        );

        setValue(
            'detailCustomerEmail',
            customer.Email
        );

        setValue(
            'detailCustomerPhone',
            customer.SoDienThoai
        );

        setValue(
            'detailCustomerBirthday',
            formatDate(customer.NgaySinh)
        );

        setValue(
            'detailCustomerCreatedAt',
            formatDate(customer.NgayTao)
        );

        renderStatus(customer.TrangThai);
        renderStatusButton(customer.TrangThai);

    }


    // =========================================
    // 7. LẤY CHI TIẾT KHÁCH HÀNG
    // =========================================

    async function loadCustomer(id) {

        // Hủy request trước đó nếu vẫn đang chạy
        if (detailRequest) {
            detailRequest.abort();
        }

        const controller = new AbortController();

        detailRequest = controller;

        resetDetail();
        showModal(detailModal);

        try {

            const response = await fetch(
                buildUrl(showUrl, id),
                {
                    method: 'GET',

                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest'
                    },

                    credentials: 'same-origin',
                    signal: controller.signal
                }
            );

            const result = await readResponse(response);

            if (detailRequest !== controller || detailModal.hidden) {
                return;
            }

            if (!result.data) {
                throw new Error('Không nhận được thông tin khách hàng.');
            }

            renderCustomer(result.data);

        } catch (error) {

            if (error.name === 'AbortError') return;

            if (detailRequest !== controller || detailModal.hidden) {
                return;
            }

            showError(
                detailError,
                error.message || 'Không thể tải thông tin khách hàng.'
            );

            if (toggleStatusBtn) {

                toggleStatusBtn.textContent = 'Khóa tài khoản';
                toggleStatusBtn.disabled = true;

            }

        } finally {

            if (detailRequest === controller) {
                detailRequest = null;
            }

        }

    }

    // Sự kiện nút Xem
    document.querySelectorAll('.customer-view-btn')
        .forEach(function (button) {

            button.addEventListener('click', function () {

                const id = button.dataset.id;

                if (!id) return;

                lastViewButton = button;

                loadCustomer(id);

            });

        });


    // =========================================
    // 8. POPUP XÁC NHẬN KHÓA / MỞ KHÓA
    // =========================================

    if (toggleStatusBtn && role === 'Admin') {

        toggleStatusBtn.addEventListener('click', function () {

            if (!currentCustomer || isSubmitting) return;

            clearError(confirmError);

            const currentStatus = currentCustomer.TrangThai;
            const customerName = currentCustomer.HoTen;

            if (currentStatus === 'HoatDong') {

                targetStatus = 'DaKhoa';

                setText(
                    'customerConfirmTitle',
                    'XÁC NHẬN KHÓA TÀI KHOẢN'
                );

                setText(
                    'customerConfirmMessage',
                    `Bạn có chắc chắn muốn khóa tài khoản của khách hàng ${customerName} không?`
                );

            } else if (currentStatus === 'DaKhoa') {

                targetStatus = 'HoatDong';

                setText(
                    'customerConfirmTitle',
                    'XÁC NHẬN MỞ KHÓA TÀI KHOẢN'
                );

                setText(
                    'customerConfirmMessage',
                    `Bạn có chắc chắn muốn mở khóa tài khoản của khách hàng ${customerName} không?`
                );

            } else {

                return;

            }

            showModal(confirmModal);

        });

    }


    // =========================================
    // 9. CẬP NHẬT TRẠNG THÁI TÀI KHOẢN
    // =========================================

    async function updateCustomerStatus() {

        // Chỉ gửi thao tác từ popup Admin ở trạng thái hợp lệ. Server kiểm tra lại trước khi cập nhật.
        if (
            role !== 'Admin' ||
            !currentCustomer ||
            !targetStatus ||
            isSubmitting
        ) {
            return;
        }

        isSubmitting = true;

        clearError(confirmError);

        const customerId = currentCustomer.NguoiDungID;
        const newStatus = targetStatus;

        const closeButtons = confirmModal.querySelectorAll(
            '[data-close-modal]'
        );

        confirmStatusBtn.disabled = true;
        confirmStatusBtn.textContent = 'Đang xử lý...';

        closeButtons.forEach(function (button) {
            button.disabled = true;
        });

        try {

            const response = await fetch(
                buildUrl(statusUrl, customerId),
                {
                    method: 'PATCH',

                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest'
                    },

                    credentials: 'same-origin',

                    body: JSON.stringify({
                        TrangThai: newStatus
                    })
                }
            );

            const result = await readResponse(response);

            const message = result.message ||
                'Cập nhật trạng thái thành công.';

            // Lưu thông báo để hiển thị sau khi tải lại
            try {

                sessionStorage.setItem(
                    'customerSuccessMessage',
                    message
                );

            } catch {
                // Vẫn tiếp tục nếu trình duyệt chặn sessionStorage
            }

            // Giữ nguyên từ khóa, bộ lọc và trang hiện tại
            window.location.reload();

        } catch (error) {

            showError(
                confirmError,
                error.message || 'Không thể cập nhật trạng thái tài khoản.'
            );

        } finally {

            isSubmitting = false;

            confirmStatusBtn.disabled = false;
            confirmStatusBtn.textContent = 'Xác nhận';

            closeButtons.forEach(function (button) {
                button.disabled = false;
            });

        }

    }

    if (confirmStatusBtn && role === 'Admin') {

        confirmStatusBtn.addEventListener(
            'click',
            updateCustomerStatus
        );

    }


    // =========================================
    // 10. THÔNG BÁO SAU KHI CẬP NHẬT
    // =========================================

    try {

        const message = sessionStorage.getItem(
            'customerSuccessMessage'
        );

        if (message && successMessage) {

            successMessage.textContent = message;
            successMessage.hidden = false;

            sessionStorage.removeItem(
                'customerSuccessMessage'
            );

            setTimeout(function () {

                successMessage.hidden = true;

            }, 4000);

        }

    } catch {
        // Không ảnh hưởng chức năng nếu sessionStorage bị chặn
    }

});
