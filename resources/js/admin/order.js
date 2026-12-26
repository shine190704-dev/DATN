import './order-edit.js';
document.addEventListener('DOMContentLoaded', function () {

    // ========================================
    // CẤU HÌNH
    // ========================================

    const configElement = document.getElementById('orderPageConfig');

    if (!configElement) return;

    const config = JSON.parse(configElement.dataset.config);

    document.querySelectorAll('.order-search select').forEach((select) => {
        select.addEventListener('change', () => select.form.requestSubmit());
    });

    const orderModal = document.getElementById('orderModal');
    const confirmModal = document.getElementById('orderConfirmModal');

    const modalLoading = document.getElementById('orderModalLoading');
    const modalContent = document.getElementById('orderModalContent');
    const modalError = document.getElementById('orderModalError');

    const productList = document.getElementById('orderProductList');
    const modalActions = document.getElementById('orderModalActions');

    const confirmSubmit = document.getElementById('orderConfirmSubmit');
    const orderNote = document.getElementById('orderNote');

    let currentOrderId = null;
    let selectedStatus = null;
    let isSubmitting = false;
    let detailRequest = null;
    let lastViewButton = null;

    // ========================================
    // CẤU HÌNH TRẠNG THÁI
    // ========================================

    const statusMap = {
        MoiTao: 'new',
        ChoXacNhan: 'new',
        'Chờ xác nhận': 'new',

        DaXacNhan: 'confirmed',
        'Đã xác nhận': 'confirmed',

        DangGiao: 'shipping',
        DangGiaoHang: 'shipping',
        'Đang giao hàng': 'shipping',

        DaGiao: 'delivered',
        'Đã giao': 'delivered',

        HoanThanh: 'completed',
        'Hoàn thành': 'completed',

        DaHuy: 'cancelled',
        'Đã hủy': 'cancelled'
    };

    const actionConfig = {
        DaXacNhan: {
            label: 'Xác nhận đơn',
            title: 'XÁC NHẬN ĐƠN HÀNG',
            message: 'Bạn có chắc muốn xác nhận đơn hàng này không?',
            className: 'order-btn-confirm'
        },

        DangGiao: {
            label: 'Đang giao hàng',
            title: 'XÁC NHẬN GIAO HÀNG',
            message: 'Bạn có chắc muốn chuyển đơn hàng sang trạng thái đang giao không?',
            className: 'order-btn-confirm'
        },

        DaGiao: {
            label: 'Đã giao',
            title: 'XÁC NHẬN ĐÃ GIAO',
            message: 'Bạn xác nhận đơn hàng đã được giao thành công?',
            className: 'order-btn-confirm'
        },

        DaHuy: {
            label: 'Hủy đơn',
            title: 'XÁC NHẬN HỦY ĐƠN',
            message: 'Bạn có chắc muốn hủy đơn hàng này không?',
            className: 'order-btn-cancel'
        }
    };

    // ========================================
    // HÀM HỖ TRỢ
    // ========================================

    function setText(id, value) {
        const element = document.getElementById(id);

        if (element) {
            element.textContent = value ?? '—';
        }
    }

    function formatMoney(value) {

        if (
            value === null ||
            value === undefined ||
            value === ''
        ) {
            return '—';
        }

        const amount = Number(value);

        if (!Number.isFinite(amount)) {
            return '—';
        }

        return new Intl.NumberFormat('vi-VN')
            .format(amount) + 'đ';
    }

    function formatDate(value) {

        if (!value) return '—';

        const match = String(value).match(
            /^(\d{4})-(\d{2})-(\d{2})/
        );

        if (match) {
            return `${match[3]}/${match[2]}/${match[1]}`;
        }

        return String(value);
    }

    function formatPaymentMethod(value) {

        const method = String(value ?? '').trim();

        if (method.toLowerCase() === 'cod') {
            return 'Thanh toán khi nhận hàng (COD)';
        }

        if (!method) return '—';

        return 'Online';
    }

    function formatPaymentStatus(value) {

        const paymentStatuses = {
            DaThanhToan: 'Đã thanh toán',
            'Đã thanh toán': 'Đã thanh toán',
            paid: 'Đã thanh toán',

            ChuaThanhToan: 'Chưa thanh toán',
            'Chưa thanh toán': 'Chưa thanh toán',
            unpaid: 'Chưa thanh toán',

            ThatBai: 'Thanh toán thất bại',
            ThanhToanThatBai: 'Thanh toán thất bại',
            failed: 'Thanh toán thất bại',

            ChoThanhToan: 'Chờ thanh toán',
            pending: 'Chờ thanh toán'
        };

        return paymentStatuses[value] ?? value ?? '—';
    }

    // ========================================
    // XỬ LÝ ĐƯỜNG DẪN HÌNH ẢNH
    // ========================================

    function getImageUrl(path) {

        if (!path) return null;

        const imagePath = String(path)
            .trim()
            .replace(/\\/g, '/');

        if (!imagePath) return null;

        try {

            let url;
            const assetBase = config.assetUrl.replace(/\/+$/, '') + '/';

            if (/^https?:\/\//i.test(imagePath)) {
                url = new URL(imagePath);

            } else if (imagePath.startsWith('/')) {
                url = new URL(imagePath, window.location.origin);

            } else if (imagePath.startsWith('storage/')) {
                url = new URL(imagePath, assetBase);

            } else if (imagePath.startsWith('images/')) {
                url = new URL(imagePath, assetBase);

            } else {
                url = new URL(`images/${imagePath}`, assetBase);
            }

            if (!['http:', 'https:'].includes(url.protocol)) {
                return null;
            }

            return url.href;

        } catch {
            return null;
        }
    }

    // ========================================
    // MỞ / ĐÓNG POPUP
    // ========================================

    function showModal(modal) {

        modal.hidden = false;
        modal.classList.add('show');
        modal.setAttribute('aria-hidden', 'false');

        document.body.style.overflow = 'hidden';

        modal.querySelector('button')?.focus();
    }

    function hideModal(modal) {

        modal.classList.remove('show');
        modal.setAttribute('aria-hidden', 'true');
        modal.hidden = true;

        if (orderModal.hidden && confirmModal.hidden) {
            document.body.style.overflow = '';
        }
    }

    function closeOrderModal() {

        if (isSubmitting) return;

        // Phần sửa đơn có thể chặn việc đóng khi còn thay đổi chưa lưu.
        if (!document.dispatchEvent(new CustomEvent('admin-order-closing', { cancelable: true }))) return;

        if (detailRequest) {
            detailRequest.abort();
            detailRequest = null;
        }

        hideModal(confirmModal);
        hideModal(orderModal);

        currentOrderId = null;
        selectedStatus = null;

        lastViewButton?.focus();
    }

    function closeConfirmModal() {

        if (isSubmitting) return;

        hideModal(confirmModal);

        selectedStatus = null;
        orderNote.value = '';

        document.getElementById('orderModalClose')?.focus();
    }

    // ========================================
    // THÔNG BÁO LỖI
    // ========================================

    function showModalError(message) {

        modalError.textContent = message;
        modalError.hidden = false;
    }

    function hideModalError() {

        modalError.textContent = '';
        modalError.hidden = true;
    }

    // ========================================
    // XỬ LÝ RESPONSE TỪ SERVER
    // ========================================

    async function readResponse(response) {
        if (response.status === 419) {
            throw new Error('Phiên làm việc đã thay đổi. Vui lòng thử lại.');
        }
        if (response.status === 401 || response.redirected) {
            throw new Error('Phiên quản trị đã hết hạn. Vui lòng đăng nhập lại.');
        }

        const contentType =
            response.headers.get('content-type') || '';

        if (!contentType.includes('application/json')) {

            if (response.status === 403) {
                throw new Error(
                    'Bạn không có quyền thực hiện thao tác này.'
                );
            }

            throw new Error(
                'Máy chủ trả về dữ liệu không hợp lệ.'
            );
        }

        const result = await response.json();

        if (!response.ok || result.success !== true) {

            const validationMessage = result.errors
                ? Object.values(result.errors).flat()[0]
                : null;

            throw new Error(
                validationMessage ||
                result.message ||
                'Không thể xử lý yêu cầu.'
            );
        }

        return result;
    }

    async function refreshOrderCsrfToken() {
        const url = config.csrfUrl || config.indexUrl.replace(/\/?$/, '/csrf-token');
        const response = await fetch(url, {
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { Accept: 'application/json' },
        });
        const result = await readResponse(response);
        if (typeof result.csrfToken !== 'string' || !result.csrfToken) {
            throw new Error('Không thể xác thực phiên làm việc. Vui lòng tải lại trang.');
        }

        config.csrfToken = result.csrfToken;
        const meta = document.querySelector('meta[name="csrf-token"]');
        if (meta) meta.content = result.csrfToken;
        document.querySelectorAll('input[name="_token"]').forEach((input) => {
            input.value = result.csrfToken;
        });
    }

    async function sendOrderRequest(url, method, payload) {
        await refreshOrderCsrfToken();
        const send = () => fetch(url, {
            method,
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': config.csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify(payload),
        });

        let response = await send();
        // Phản hồi 419 xảy ra trước Controller, chỉ thử lại một lần khi token đổi.
        if (response.status === 419) {
            await refreshOrderCsrfToken();
            response = await send();
        }

        return readResponse(response);
    }

    // ========================================
    // 1. LẤY CHI TIẾT ĐƠN HÀNG
    // ========================================

    async function openOrderModal(id) {

        if (isSubmitting) return;

        if (detailRequest) {
            detailRequest.abort();
        }

        const controller = new AbortController();
        detailRequest = controller;

        currentOrderId = id;

        hideModalError();

        modalLoading.hidden = false;
        modalContent.hidden = true;

        productList.replaceChildren();
        modalActions.replaceChildren();

        setText(
            'orderModalTitle',
            'CHI TIẾT ĐƠN HÀNG'
        );

        setText('orderModalDate', '');

        showModal(orderModal);

        try {

            const url = config.showUrl.replace(
                '__ID__',
                encodeURIComponent(id)
            );

            const response = await fetch(url, {
                method: 'GET',

                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },

                signal: controller.signal
            });

            const result = await readResponse(response);

            if (detailRequest !== controller) return;

            renderOrderDetail(result.data);

            modalContent.hidden = false;

        } catch (error) {

            if (error.name === 'AbortError') return;

            if (detailRequest !== controller) return;

            showModalError(error.message);

        } finally {

            if (detailRequest === controller) {
                modalLoading.hidden = true;
                detailRequest = null;
            }
        }
    }

    // ========================================
    // 2. HIỂN THỊ CHI TIẾT ĐƠN HÀNG
    // ========================================

    function renderOrderDetail(data) {

        const order = data.order;
        const items = data.items || [];
        document.dispatchEvent(new CustomEvent('admin-order-detail', { detail: { ...data, imageUrl: getImageUrl } }));

        // Tiêu đề
        setText(
            'orderModalTitle',
            'ĐƠN HÀNG #' + order.MaDonHang
        );

        setText(
            'orderModalDate',
            'Ngày đặt: ' + formatDate(order.NgayTao)
        );

        // Thông tin người nhận
        setText(
            'orderRecipientName',
            order.TenNguoiNhan
        );

        setText(
            'orderRecipientPhone',
            order.SoDienThoaiNguoiNhan
        );

        setText(
            'orderRecipientAddress',
            order.DiaChiNhanHang
        );

        setText(
            'orderPaymentMethod',
            data.paymentMethodLabel ?? formatPaymentMethod(order.PhuongThucThanhToan)
        );

        setText(
            'orderPaymentStatus',
            data.paymentStatusLabel ?? formatPaymentStatus(order.TrangThaiThanhToan)
        );

        const paymentDeadlineRow = document.getElementById('orderPaymentDeadlineRow');
        paymentDeadlineRow.hidden = !data.paymentDeadline;
        setText('orderPaymentDeadline', data.paymentDeadline);

        const exchangeRequest = order.LoaiDonHang === 'DoiHang' && order.YeuCauDoiTraID;
        document.getElementById('orderExchangeRequestRow').hidden = !exchangeRequest;
        setText('orderExchangeRequest', exchangeRequest ? '#YC' + String(exchangeRequest).padStart(3, '0') : '');

        document.getElementById('orderReturnStatusRow').hidden = !order.returnStatuses?.length;
        renderReturnStatuses(document.getElementById('orderReturnStatuses'), order.returnStatuses);

        // Danh sách sản phẩm
        renderProducts(items);

        // Tổng tiền
        setText(
            'orderSubtotal',
            formatMoney(data.subtotal)
        );

        setText(
            'orderShippingFee',
            formatMoney(data.shippingFee)
        );

        setText(
            'orderDiscount',
            Number(data.discount) > 0
                ? '- ' + formatMoney(data.discount)
                : formatMoney(data.discount)
        );

        setText(
            'orderGrandTotal',
            formatMoney(data.total)
        );

        // Trạng thái và nút thao tác
        renderActions(order, data.actions || []);
    }

    // ========================================
    // 3. HIỂN THỊ DANH SÁCH SẢN PHẨM
    // ========================================

    function renderReturnStatuses(container, statuses = []) {
        container.replaceChildren();
        statuses.forEach(status => {
            const badge = document.createElement('span');
            badge.className = 'order-return-status';
            badge.dataset.completed = String(status.completed);
            badge.textContent = status.label;
            container.appendChild(badge);
        });
    }

    function renderProducts(items) {

        productList.replaceChildren();

        if (items.length === 0) {

            const empty = document.createElement('p');

            empty.className = 'order-product-meta';
            empty.textContent = 'Không có thông tin sản phẩm.';

            productList.appendChild(empty);

            return;
        }

        items.forEach(function (item) {

            const product = document.createElement('div');

            product.className = 'order-product-item';

            // Hình ảnh sản phẩm
            const image = document.createElement('img');

            image.className = 'order-product-image';
            image.alt = item.TenSanPham || 'Sản phẩm';
            image.loading = 'lazy';

            const imageUrl = getImageUrl(item.HinhAnh);

            if (imageUrl) {
                image.src = imageUrl;
            } else {
                image.hidden = true;
            }

            image.addEventListener('error', function () {
                image.hidden = true;
            });

            // Thông tin sản phẩm
            const info = document.createElement('div');

            info.className = 'order-product-info';

            const name = document.createElement('h5');

            name.className = 'order-product-name';
            name.textContent = item.TenSanPham || 'Sản phẩm';

            info.appendChild(name);

            function addMeta(label, value) {

                if (
                    value === null ||
                    value === undefined ||
                    value === ''
                ) {
                    return;
                }

                const meta = document.createElement('p');

                meta.className = 'order-product-meta';
                meta.textContent = label + ': ' + value;

                info.appendChild(meta);
            }

            addMeta('Màu sắc', item.MauSac);
            addMeta('Kích thước', item.KichThuoc);
            addMeta('Số lượng', item.SoLuong);

            addMeta(
                'Đơn giá',
                formatMoney(item.GiaTaiThoiDiemMua)
            );

            if (item.returnStatuses?.length) {
                const statuses = document.createElement('div');
                statuses.className = 'order-return-statuses';
                renderReturnStatuses(statuses, item.returnStatuses);
                info.appendChild(statuses);
            }

            // Thành tiền
            const price = document.createElement('div');

            price.className = 'order-product-price';

            price.textContent = formatMoney(
                item.ThanhTien ??
                (
                    Number(item.SoLuong) *
                    Number(item.GiaTaiThoiDiemMua)
                )
            );

            product.append(image, info, price);

            productList.appendChild(product);
        });
    }

    // ========================================
    // 4. HIỂN THỊ NÚT THEO TRẠNG THÁI
    // ========================================

    function renderActions(order, actions) {

        modalActions.replaceChildren();

        setText('orderStatusMessage', '');

        const status = statusMap[order.TrangThai];

        // Đơn đã giao
        if (status === 'delivered') {

            setText(
                'orderStatusMessage',
                'Đang chờ khách hàng xác nhận đã nhận hàng.'
            );

            return;
        }

        // Đơn đã hoàn thành
        if (status === 'completed') {

            setText(
                'orderStatusMessage',
                'Khách hàng đã xác nhận nhận hàng. Đơn hàng đã hoàn thành.'
            );

            return;
        }

        // Đơn đã hủy
        if (status === 'cancelled') {

            setText(
                'orderStatusMessage',
                'Đơn hàng này đã được hủy.'
            );

            return;
        }

        // Đơn Online chưa thanh toán thành công
        if (
            status === 'new' &&
            !actions.includes('DaXacNhan')
        ) {
            setText(
                'orderStatusMessage',
                'Đơn hàng chưa thanh toán thành công.'
            );
        }

        // Tạo nút theo dữ liệu Controller trả về
        actions.forEach(function (action) {

            const settings = actionConfig[action];

            if (!settings) return;

            const button = document.createElement('button');

            button.type = 'button';

            button.className =
                'order-btn ' + settings.className;

            button.textContent = settings.label;

            button.addEventListener('click', function () {

                openConfirmModal(action);
            });

            modalActions.appendChild(button);
        });

        if (
            actions.length === 0 &&
            !['delivered', 'completed', 'cancelled'].includes(status)
        ) {

            setText(
                'orderStatusMessage',
                'Không có thao tác khả dụng cho đơn hàng này.'
            );
        }
    }

    // ========================================
    // 5. POPUP XÁC NHẬN THAO TÁC
    // ========================================

    function openConfirmModal(status) {

        if (isSubmitting || !currentOrderId) return;

        const settings = actionConfig[status];

        if (!settings) return;

        selectedStatus = status;

        setText(
            'orderConfirmTitle',
            settings.title
        );

        setText(
            'orderConfirmMessage',
            settings.message
        );

        orderNote.value = '';

        // Chỉ hiển thị ghi chú khi hủy đơn
        document.getElementById('orderNoteGroup').hidden =
            status !== 'DaHuy';

        confirmSubmit.textContent = 'Xác nhận';

        confirmSubmit.className =
            'order-btn ' + settings.className;

        showModal(confirmModal);
    }

    // ========================================
    // 6. CẬP NHẬT TRẠNG THÁI ĐƠN HÀNG
    // ========================================

    async function updateOrderStatus() {

        if (
            isSubmitting ||
            !currentOrderId ||
            !selectedStatus
        ) {
            return;
        }

        const orderId = currentOrderId;
        const newStatus = selectedStatus;

        const note = orderNote.value.trim();

        if (note.length > 100) {

            setText(
                'orderConfirmMessage',
                'Ghi chú không được vượt quá 100 ký tự.'
            );

            return;
        }

        isSubmitting = true;

        confirmSubmit.disabled = true;
        confirmSubmit.textContent = 'Đang xử lý...';

        hideModalError();

        try {

            const url = config.updateStatusUrl.replace(
                '__ID__',
                encodeURIComponent(orderId)
            );

            const result = await sendOrderRequest(url, 'PATCH', {
                TrangThai: newStatus,
                GhiChu: note || null,
            });

            // Lưu thông báo để hiển thị sau khi tải lại
            try {
                sessionStorage.setItem(
                    'adminOrderSuccess',
                    result.message ||
                    'Cập nhật đơn hàng thành công.'
                );
            } catch {
                // Không ảnh hưởng đến cập nhật đơn hàng
            }

            // Tải lại danh sách và số lượng trên các tab
            window.location.reload();

        } catch (error) {

            isSubmitting = false;

            closeConfirmModal();

            showModalError(error.message);

            // Đưa thông báo lỗi vào vùng nhìn thấy
            modalError.scrollIntoView({
                block: 'nearest'
            });

        } finally {

            isSubmitting = false;

            confirmSubmit.disabled = false;
            confirmSubmit.textContent = 'Xác nhận';
        }
    }

    // ========================================
    // 7. THÔNG BÁO SAU KHI CẬP NHẬT
    // ========================================

    try {

        const successMessage = sessionStorage.getItem(
            'adminOrderSuccess'
        );

        if (successMessage) {

            const alert = document.getElementById('orderAlert');

            if (alert) {

                alert.textContent = successMessage;

                alert.className =
                    'order-alert order-alert-success';

                alert.hidden = false;

                setTimeout(function () {

                    alert.hidden = true;

                }, 4000);
            }

            sessionStorage.removeItem('adminOrderSuccess');
        }

    } catch {
        // Trình duyệt không hỗ trợ sessionStorage
    }

    // ========================================
    // 8. SỰ KIỆN NÚT XEM
    // ========================================

    document.querySelectorAll(
        '[data-order-action="view"]'
    ).forEach(function (button) {

        button.addEventListener('click', function () {

            lastViewButton = button;

            const id = button.dataset.orderId;

            openOrderModal(id);
        });
    });

    // ========================================
    // 9. SỰ KIỆN ĐÓNG POPUP
    // ========================================

    document.getElementById('orderModalClose')
        .addEventListener('click', closeOrderModal);

    document.getElementById('orderConfirmClose')
        .addEventListener('click', closeConfirmModal);

    document.getElementById('orderConfirmCancel')
        .addEventListener('click', closeConfirmModal);

    confirmSubmit.addEventListener(
        'click',
        updateOrderStatus
    );

    // Nhấn bên ngoài popup để đóng
    orderModal.addEventListener('click', function (event) {

        if (
            event.target === orderModal &&
            confirmModal.hidden
        ) {
            closeOrderModal();
        }
    });

    confirmModal.addEventListener('click', function (event) {

        if (event.target === confirmModal) {

            closeConfirmModal();
        }
    });

    // Nhấn ESC để đóng popup
    document.addEventListener('keydown', function (event) {

        if (event.key !== 'Escape') return;

        if (!confirmModal.hidden) {

            closeConfirmModal();

        } else if (!orderModal.hidden) {

            closeOrderModal();
        }
    });




    // ========================================
    // 10. TẠO ĐƠN HÀNG HỘ KHÁCH HÀNG
    // ========================================

    const createModal = document.getElementById('orderCreateModal');
    const createForm = document.getElementById('orderCreateForm');

    const btnCreateOrder = document.getElementById('btnCreateOrder');
    const btnCreateSubmit = document.getElementById('btnSubmitCreateOrder');
    const btnCreateCancel = document.getElementById('btnCancelCreateOrder');

    const createError = document.getElementById('orderCreateError');
    const createSuccess = document.getElementById('orderCreateSuccess');
    const orderType = document.getElementById('createOrderType');
    const replacementFields = document.getElementById('createReplacementFields');
    const replacementSelect = document.getElementById('createReplacementRequest');
    const purchaseSections = createForm.querySelectorAll('[data-purchase-only]');
    const replacementSections = createForm.querySelectorAll('[data-replacement-only]');
    const replacementOptions = new Map();
    const isReplacement = () => orderType?.value === 'DoiHang';

    const customerId = document.getElementById('createCustomerId');
    const customerSearch = document.getElementById('createCustomerSearch');
    const customerResults = document.getElementById('createCustomerResults');
    const customerSearchGroup = document.getElementById('createCustomerSearchGroup');
    const selectedCustomer = document.getElementById('createSelectedCustomer');

    const recipientName = document.getElementById('createRecipientName');
    const recipientPhone = document.getElementById('createRecipientPhone');
    const recipientAddress = document.getElementById('createRecipientAddress');
    const province = document.getElementById('createProvince');

    const productSearch = document.getElementById('createProductSearch');
    const productResults = document.getElementById('createProductResults');
    const createProductList = document.getElementById('createProductList');

    const btnSearchCustomer = document.getElementById('btnSearchCustomer');
    const btnSearchProduct = document.getElementById('btnSearchProduct');

    let createItems = new Map();
    let isCreatingOrder = false;

    let customerSearchRequest = null;
    let productSearchRequest = null;

    // ========================================
    // HÀM HỖ TRỢ TẠO PHẦN TỬ
    // ========================================

    function createElement(tag, className, text) {

        const element = document.createElement(tag);

        if (className) {
            element.className = className;
        }

        if (text !== undefined && text !== null) {
            element.textContent = text;
        }

        return element;
    }

    // ========================================
    // THÔNG BÁO LỖI
    // ========================================

    function showCreateError(message) {

        hideCreateSuccess();

        createError.textContent = message;
        createError.hidden = false;
        createModal.querySelector('.order-create-body').scrollTop = 0;
    }

    function hideCreateError() {

        createError.textContent = '';
        createError.hidden = true;
    }

    function showCreateSuccess(message) {

        hideCreateError();

        createSuccess.textContent = message;
        createSuccess.hidden = false;
    }

    function hideCreateSuccess() {

        createSuccess.textContent = '';
        createSuccess.hidden = true;
    }

    function showSearchMessage(container, message) {

        container.replaceChildren(
            createElement(
                'div',
                'order-create-message',
                message
            )
        );
    }

    // ========================================
    // HỦY YÊU CẦU TÌM KIẾM
    // ========================================

    function abortCustomerSearch() {

        if (customerSearchRequest) {

            customerSearchRequest.abort();
            customerSearchRequest = null;
        }

        btnSearchCustomer.disabled = false;
    }

    function abortProductSearch() {

        if (productSearchRequest) {

            productSearchRequest.abort();
            productSearchRequest = null;
        }

        btnSearchProduct.disabled = false;
    }

    // ========================================
    // XÓA KHÁCH HÀNG ĐÃ CHỌN
    // ========================================

    function clearSelectedCustomer() {

        customerId.value = '';

        selectedCustomer.replaceChildren();
        selectedCustomer.hidden = true;
    }

    // ========================================
    // RESET FORM
    // ========================================

    function resetCreateForm() {

        abortCustomerSearch();
        abortProductSearch();

        createForm.reset();
        updateOrderType();

        createItems.clear();

        clearSelectedCustomer();

        customerSearchGroup.hidden = true;

        customerResults.replaceChildren();
        productResults.replaceChildren();

        hideCreateError();
        hideCreateSuccess();

        renderCreateProducts();
        updateCreateTotal();
    }

    // ========================================
    // MỞ POPUP TẠO ĐƠN HÀNG
    // ========================================

    function openCreateModal() {

        if (isCreatingOrder || isSubmitting) return;

        resetCreateForm();

        showModal(createModal);

        recipientName.focus();
    }

    function updateOrderType() {
        if (!orderType) return;
        const exchange = isReplacement();
        createModal.querySelector('.order-create-modal').classList.toggle('is-replacement', exchange);
        replacementFields.hidden = !exchange;
        replacementSections.forEach((section) => { section.hidden = !exchange; });
        purchaseSections.forEach((section) => {
            section.hidden = exchange;
            section.querySelectorAll('input, select, textarea, button').forEach((field) => { field.disabled = exchange; });
        });
        setText('createPaymentLabel', exchange ? 'Không phát sinh thanh toán' : 'COD');
        setText('createPaymentNote', exchange ? 'Miễn phí vận chuyển. Khách không cần thanh toán lại.' : 'Thanh toán khi nhận hàng');
        setText('createSubtotalLabel', exchange ? 'Giá trị sản phẩm' : 'Tiền sản phẩm');
        setText('createOrderInfoTitle', exchange ? '1. THÔNG TIN ĐƠN HÀNG' : 'THÔNG TIN ĐƠN HÀNG');
        updateCreateTotal();
    }

    function showReturnedItems() {
        // Hiện người nhận từ đơn gốc và các dòng thực nhận mà API đã trả về theo yêu cầu đang chọn.
        const choice = replacementOptions.get(replacementSelect.value);
        setText('createReplacementName', choice?.name || '—');
        setText('createReplacementPhone', choice?.phone || '—');
        setText('createReplacementAddress', choice?.address || '—');
        const items = document.getElementById('createReturnedItems');
        items.replaceChildren();
        if (!choice?.items.length) {
            const row = createElement('tr');
            const cell = createElement('td', 'order-create-empty', 'Chọn yêu cầu đổi hàng để xem sản phẩm.');
            cell.colSpan = 3;
            row.append(cell);
            items.append(row);
        }
        for (const item of choice?.items ?? []) {
            const row = createElement('tr');
            const product = createElement('td');
            product.append(
                createElement('strong', '', item.name),
                createElement('span', '', `Phân loại: ${item.variant}`)
            );
            row.append(product, createElement('td', '', item.quantity), createElement('td', '', formatMoney(item.price)));
            items.append(row);
        }
        updateCreateTotal();
    }

    async function loadReplacementOptions(selected = '') {
        // Tải danh sách đủ điều kiện từ backend. Mã trên URL chỉ được chọn nếu vẫn có trong danh sách.
        replacementSelect.disabled = true;
        replacementSelect.replaceChildren(new Option('Đang tải yêu cầu…', ''));
        showReturnedItems();
        try {
            const response = await fetch(config.replacementOptionsUrl, { headers: { Accept: 'application/json' } });
            if (!response.ok) throw new Error('Không tải được danh sách yêu cầu đổi hàng.');
            const { data } = await response.json();
            replacementOptions.clear();
            replacementSelect.replaceChildren(new Option('Chọn yêu cầu đổi hàng', ''));
            for (const option of data) {
                replacementOptions.set(String(option.id), option);
                replacementSelect.append(new Option(`${option.code} – ${option.orderCode}`, option.id));
            }
            replacementSelect.value = replacementOptions.has(selected) ? selected : '';
            if (selected && !replacementSelect.value && isReplacement()) showCreateError('Yêu cầu đổi hàng không còn đủ điều kiện.');
            showReturnedItems();
        } catch (error) {
            if (isReplacement()) showCreateError(error.message);
        } finally {
            replacementSelect.disabled = false;
        }
    }

    // ========================================
    // ĐÓNG POPUP TẠO ĐƠN HÀNG
    // ========================================

    function closeCreateModal() {

        if (isCreatingOrder) return;

        abortCustomerSearch();
        abortProductSearch();

        hideModal(createModal);

        btnCreateOrder.focus();
    }

    // ========================================
    // CHUYỂN ĐỔI LOẠI KHÁCH HÀNG
    // ========================================

    function getCustomerType() {

        return createForm.querySelector(
            'input[name="customerType"]:checked'
        )?.value || 'guest';
    }

    createForm.querySelectorAll(
        'input[name="customerType"]'
    ).forEach(function (radio) {

        radio.addEventListener('change', function () {

            abortCustomerSearch();

            clearSelectedCustomer();

            customerSearch.value = '';
            customerResults.replaceChildren();

            recipientName.value = '';
            recipientPhone.value = '';

            customerSearchGroup.hidden =
                getCustomerType() !== 'member';

            hideCreateError();

            if (getCustomerType() === 'member') {

                customerSearch.focus();

            } else {

                recipientName.focus();
            }
        });
    });

    // ========================================
    // TÌM KIẾM KHÁCH HÀNG
    // ========================================

    async function searchCreateCustomers() {

        if (isCreatingOrder) return;

        if (getCustomerType() !== 'member') return;

        const keyword = customerSearch.value.trim();

        abortCustomerSearch();

        clearSelectedCustomer();

        customerResults.replaceChildren();

        if (!keyword) {

            showSearchMessage(
                customerResults,
                'Vui lòng nhập tên, email hoặc số điện thoại.'
            );

            return;
        }

        const controller = new AbortController();

        customerSearchRequest = controller;

        btnSearchCustomer.disabled = true;

        showSearchMessage(
            customerResults,
            'Đang tìm kiếm khách hàng...'
        );

        try {

            const url = new URL(
                config.searchCustomersUrl,
                window.location.origin
            );

            url.searchParams.set('search', keyword);

            const response = await fetch(url, {

                method: 'GET',

                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },

                signal: controller.signal
            });

            const result = await readResponse(response);

            if (customerSearchRequest !== controller) return;

            renderCustomerResults(result.data || []);

        } catch (error) {

            if (error.name === 'AbortError') return;

            if (customerSearchRequest !== controller) return;

            showSearchMessage(
                customerResults,
                error.message
            );

        } finally {

            if (customerSearchRequest === controller) {

                customerSearchRequest = null;

                btnSearchCustomer.disabled = false;
            }
        }
    }

    // ========================================
    // HIỂN THỊ KẾT QUẢ KHÁCH HÀNG
    // ========================================

    function renderCustomerResults(customers) {

        customerResults.replaceChildren();

        if (customers.length === 0) {

            showSearchMessage(
                customerResults,
                'Không tìm thấy khách hàng phù hợp.'
            );

            return;
        }

        customers.forEach(function (customer) {

            const row = createElement(
                'div',
                'order-customer-result'
            );

            const info = createElement(
                'div',
                'order-customer-result-info'
            );

            const fullName = [
                customer.Ho,
                customer.Ten
            ].filter(Boolean).join(' ');

            info.append(

                createElement(
                    'strong',
                    '',
                    fullName
                ),

                createElement(
                    'span',
                    '',
                    customer.Email
                ),

                createElement(
                    'span',
                    '',
                    customer.SoDienThoai
                )
            );

            const button = createElement(
                'button',
                'order-select-customer-btn',
                'Chọn'
            );

            button.type = 'button';

            button.addEventListener('click', function () {

                if (isCreatingOrder) return;

                selectCreateCustomer(customer);
            });

            row.append(info, button);

            customerResults.appendChild(row);
        });
    }

    // ========================================
    // CHỌN KHÁCH HÀNG
    // ========================================

    function selectCreateCustomer(customer) {

        const fullName = [
            customer.Ho,
            customer.Ten
        ].filter(Boolean).join(' ');

        customerId.value = customer.NguoiDungID;

        // Tự động điền thông tin người nhận
        recipientName.value = fullName;
        recipientPhone.value = customer.SoDienThoai || '';

        selectedCustomer.replaceChildren(

            createElement(
                'strong',
                '',
                'Khách hàng: ' + fullName
            ),

            createElement(
                'div',
                '',
                'Email: ' + (customer.Email || '—')
            ),

            createElement(
                'div',
                '',
                'Số điện thoại: ' +
                (customer.SoDienThoai || '—')
            )
        );

        selectedCustomer.hidden = false;

        customerSearch.value = '';
        customerResults.replaceChildren();

        hideCreateError();
    }

    // Khi sửa nội dung tìm kiếm,
    // yêu cầu chọn lại đúng tài khoản

    customerSearch.addEventListener('input', function () {

        abortCustomerSearch();

        clearSelectedCustomer();

        customerResults.replaceChildren();
    });

    // ========================================
    // TÌM KIẾM SẢN PHẨM
    // ========================================

    async function searchCreateProducts() {

        if (isCreatingOrder) return;

        hideCreateSuccess();

        const keyword = productSearch.value.trim();

        abortProductSearch();

        const controller = new AbortController();

        productSearchRequest = controller;

        btnSearchProduct.disabled = true;

        showSearchMessage(
            productResults,
            'Đang tìm kiếm sản phẩm...'
        );

        try {

            const url = new URL(
                config.searchProductsUrl,
                window.location.origin
            );

            url.searchParams.set('search', keyword);

            const response = await fetch(url, {

                method: 'GET',

                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                },

                signal: controller.signal
            });

            const result = await readResponse(response);

            if (productSearchRequest !== controller) return;

            renderCreateProductResults(result.data || []);

        } catch (error) {

            if (error.name === 'AbortError') return;

            if (productSearchRequest !== controller) return;

            showSearchMessage(
                productResults,
                error.message
            );

        } finally {

            if (productSearchRequest === controller) {

                productSearchRequest = null;

                btnSearchProduct.disabled = false;
            }
        }
    }

    productSearch.addEventListener('input', function () {

        abortProductSearch();

        productResults.replaceChildren();
        hideCreateSuccess();
    });

    // ========================================
    // HIỂN THỊ KẾT QUẢ SẢN PHẨM
    // ========================================

    function renderCreateProductResults(products) {

        productResults.replaceChildren();

        if (products.length === 0) {

            showSearchMessage(
                productResults,
                'Không tìm thấy sản phẩm còn hàng.'
            );

            return;
        }

        products.forEach(function (product) {

            const row = createElement(
                'div',
                'order-create-product-result'
            );

            // Hình ảnh

            const image = createElement(
                'img',
                'order-create-product-image'
            );

            image.alt = product.TenSanPham || 'Sản phẩm';
            image.loading = 'lazy';

            const imageUrl = getImageUrl(product.HinhAnh);

            if (imageUrl) {

                image.src = imageUrl;

            } else {

                image.hidden = true;
            }

            image.addEventListener('error', function () {

                image.hidden = true;
            });

            // Thông tin sản phẩm

            const info = createElement(
                'div',
                'order-create-product-info'
            );

            const variantText = [
                product.MauSac,
                product.KichThuoc
            ].filter(Boolean).join(' - ');

            info.append(

                createElement(
                    'strong',
                    '',
                    product.TenSanPham
                ),

                createElement(
                    'span',
                    '',
                    variantText
                ),

                createElement(
                    'span',
                    '',
                    'SKU: ' + (product.MaSKU || '—')
                ),

                createElement(
                    'span',
                    '',
                    'Tồn khả dụng: ' +
                    product.SoLuongCoTheBan
                )
            );

            // Giá bán

            const price = createElement(
                'div',
                'order-create-product-price',
                formatMoney(product.GiaBienThe)
            );

            // Nút thêm sản phẩm

            const button = createElement(
                'button',
                'order-add-product-btn',
                '+ Thêm'
            );

            button.type = 'button';

            button.disabled =
                Number(product.SoLuongCoTheBan) <= 0;

            button.addEventListener('click', function () {

                addCreateProduct(product);
            });

            row.append(image, info, price, button);

            productResults.appendChild(row);
        });
    }

    // ========================================
    // THÊM SẢN PHẨM VÀO ĐƠN HÀNG
    // ========================================

    function addCreateProduct(product) {

        if (isCreatingOrder) return;

        hideCreateError();

        const id = Number(product.BienTheID);
        const available = Number(product.SoLuongCoTheBan);
        const price = Number(product.GiaBienThe);

        if (
            !Number.isInteger(id) ||
            id <= 0 ||
            !Number.isInteger(available) ||
            available <= 0 ||
            !Number.isFinite(price) ||
            price <= 0
        ) {

            showCreateError(
                'Sản phẩm hoặc tồn kho không hợp lệ.'
            );

            return;
        }

        const existing = createItems.get(id);

        if (existing) {

            if (
                existing.SoLuong + 1 >
                Math.min(available, 10000)
            ) {

                showCreateError(
                    'Số lượng vượt quá tồn kho hoặc giới hạn cho phép.'
                );

                return;
            }

            existing.SoLuong += 1;

            existing.SoLuongCoTheBan = available;
            existing.GiaBienThe = price;

        } else {

            if (createItems.size >= 100) {

                showCreateError(
                    'Chỉ được chọn tối đa 100 biến thể.'
                );

                return;
            }

            createItems.set(id, {

                BienTheID: id,

                SanPhamID: product.SanPhamID,

                TenSanPham: product.TenSanPham,

                MauSac: product.MauSac,

                KichThuoc: product.KichThuoc,

                MaSKU: product.MaSKU,

                HinhAnh: product.HinhAnh,

                GiaBienThe: price,

                SoLuongCoTheBan: available,

                SoLuong: 1
            });
        }

        productSearch.value = '';
        productResults.replaceChildren();

        renderCreateProducts();

        updateCreateTotal();

        showCreateSuccess(
            existing
                ? `Đã tăng số lượng ${product.TenSanPham} trong đơn hàng.`
                : `Đã thêm ${product.TenSanPham} vào đơn hàng.`
        );
    }

    // ========================================
    // HIỂN THỊ SẢN PHẨM ĐÃ CHỌN
    // ========================================

    function renderCreateProducts() {

        createProductList.replaceChildren();

        if (createItems.size === 0) {

            const row = document.createElement('tr');

            const cell = createElement(
                'td',
                'order-create-empty',
                'Chưa có sản phẩm nào được chọn.'
            );

            cell.colSpan = 6;

            row.appendChild(cell);

            createProductList.appendChild(row);

            return;
        }

        createItems.forEach(function (item, id) {

            const row = document.createElement('tr');

            // Cột sản phẩm

            const nameCell = document.createElement('td');

            const nameInfo = createElement(
                'div',
                'order-create-item-name'
            );

            nameInfo.append(

                createElement(
                    'strong',
                    '',
                    item.TenSanPham
                ),

                createElement(
                    'span',
                    '',
                    [
                        item.MauSac,
                        item.KichThuoc
                    ].filter(Boolean).join(' - ')
                )
            );

            nameCell.appendChild(nameInfo);

            // Cột đơn giá

            const priceCell = createElement(
                'td',
                '',
                formatMoney(item.GiaBienThe)
            );

            // Cột tồn kho khả dụng

            const stockCell = createElement(
                'td',
                '',
                item.SoLuongCoTheBan
            );

            // Cột số lượng

            const qtyCell = document.createElement('td');

            const qtyInput = createElement(
                'input',
                'order-create-qty'
            );

            qtyInput.type = 'number';
            qtyInput.min = '1';

            qtyInput.max = String(
                Math.min(item.SoLuongCoTheBan, 10000)
            );

            qtyInput.step = '1';
            qtyInput.value = item.SoLuong;

            qtyInput.setAttribute(
                'aria-label',
                'Số lượng ' + item.TenSanPham
            );

            qtyCell.appendChild(qtyInput);

            // Cột thành tiền

            const totalCell = createElement(
                'td',
                '',
                formatMoney(
                    item.GiaBienThe * item.SoLuong
                )
            );

            // Thay đổi số lượng

            qtyInput.addEventListener('change', function () {

                if (isCreatingOrder) return;

                hideCreateError();

                const maxQty = Math.min(
                    item.SoLuongCoTheBan,
                    10000
                );

                let qty = Number(qtyInput.value);

                if (!Number.isInteger(qty) || qty < 1) {

                    qty = 1;
                }

                if (qty > maxQty) {

                    qty = maxQty;

                    showCreateError(
                        'Số lượng vượt quá tồn kho hoặc giới hạn cho phép.'
                    );
                }

                item.SoLuong = qty;

                qtyInput.value = qty;

                totalCell.textContent = formatMoney(
                    item.GiaBienThe * qty
                );

                updateCreateTotal();
            });

            // Cột xóa sản phẩm

            const removeCell = document.createElement('td');

            const removeButton = createElement(
                'button',
                'order-remove-product-btn',
                '×'
            );

            removeButton.type = 'button';

            removeButton.setAttribute(
                'aria-label',
                'Xóa ' + item.TenSanPham
            );

            removeButton.addEventListener('click', function () {

                if (isCreatingOrder) return;

                createItems.delete(id);

                hideCreateError();

                renderCreateProducts();

                updateCreateTotal();
            });

            removeCell.appendChild(removeButton);

            row.append(

                nameCell,
                priceCell,
                stockCell,
                qtyCell,
                totalCell,
                removeCell
            );

            createProductList.appendChild(row);
        });
    }

    // ========================================
    // TÍNH PHÍ VẬN CHUYỂN
    // ========================================

    function calculateCreateShipping() {
        if (isReplacement()) return 0;

        const city = province.value.trim();

        if (!city) return null;

        const normalized = city

            .normalize('NFD')

            .replace(/[\u0300-\u036f]/g, '')

            .replace(/đ/g, 'd')

            .replace(/Đ/g, 'D')

            .toLowerCase();

        // TP.HCM: Miễn phí
        // Các tỉnh thành khác: 35.000đ

        return normalized === 'thanh pho ho chi minh'
            ? 0
            : 35000;
    }

    // ========================================
    // TÍNH TỔNG TIỀN ĐƠN HÀNG
    // ========================================

    function updateCreateTotal() {

        let subtotal = 0;

        if (isReplacement()) {
            const returnedItems = replacementOptions.get(replacementSelect.value)?.items ?? [];
            subtotal = returnedItems.reduce((total, item) => total + item.price * item.quantity, 0);
        } else {
            createItems.forEach(function (item) {
                subtotal += item.GiaBienThe * item.SoLuong;
            });
        }

        const shippingFee = calculateCreateShipping();

        const total = isReplacement() ? 0 : subtotal + (shippingFee ?? 0);

        setText(
            'createSubtotal',
            formatMoney(subtotal)
        );

        setText(
            'createShippingFee',

            shippingFee === null
                ? '—'
                : shippingFee === 0
                    ? 'Miễn phí'
                    : formatMoney(shippingFee)
        );

        setText(
            'createGrandTotal',
            formatMoney(total)
        );
    }

    province.addEventListener(
        'change',
        updateCreateTotal
    );

    // ========================================
    // KIỂM TRA DỮ LIỆU TẠO ĐƠN
    // ========================================

    function validateCreateOrder() {

        hideCreateError();

        if (isReplacement()) {
            const choice = replacementOptions.get(replacementSelect.value);
            if (!choice?.items.length) {
                showCreateError('Vui lòng chọn yêu cầu đổi hàng.');
                return false;
            }
            return true;
        } else {
            // Kiểm tra tài khoản khách hàng

            if (getCustomerType() === 'member') {

                if (!customerId.value) {

                    showCreateError(
                        'Vui lòng chọn tài khoản khách hàng.'
                    );

                    return false;
                }

            }

            // Kiểm tra tên người nhận

            if (!recipientName.value.trim()) {

                showCreateError(
                    'Vui lòng nhập tên người nhận.'
                );

                recipientName.focus();

                return false;
            }

            // Kiểm tra số điện thoại

            if (!/^0[0-9]{9}$/.test(
                recipientPhone.value.trim()
            )) {

                showCreateError(
                    'Số điện thoại phải có 10 chữ số và bắt đầu bằng số 0.'
                );

                recipientPhone.focus();

                return false;
            }

            // Kiểm tra tỉnh thành

            if (!province.value) {

                showCreateError(
                    'Vui lòng chọn tỉnh/thành phố.'
                );

                province.focus();

                return false;
            }

            // Kiểm tra địa chỉ

            if (!recipientAddress.value.trim()) {

                showCreateError(
                    'Vui lòng nhập địa chỉ nhận hàng.'
                );

                recipientAddress.focus();

                return false;
            }

            const fullAddress =
                recipientAddress.value.trim() +
                ', ' +
                province.value;

            if ([...fullAddress].length > 225) {

                showCreateError(
                    'Địa chỉ đầy đủ không được vượt quá 225 ký tự.'
                );

                return false;
            }
        }

        // Kiểm tra danh sách sản phẩm

        if (createItems.size === 0) {

            showCreateError(
                'Vui lòng chọn ít nhất một sản phẩm.'
            );

            return false;
        }

        for (const item of createItems.values()) {

            if (
                !Number.isInteger(item.SoLuong) ||
                item.SoLuong < 1 ||
                item.SoLuong > item.SoLuongCoTheBan ||
                item.SoLuong > 10000
            ) {

                showCreateError(
                    'Số lượng sản phẩm không hợp lệ: ' +
                    item.TenSanPham
                );

                return false;
            }
        }

        return true;
    }

    // ========================================
    // GỬI YÊU CẦU TẠO ĐƠN HÀNG
    // ========================================

    async function submitCreateOrder(event) {

        event.preventDefault();

        if (isCreatingOrder) return;

        if (!validateCreateOrder()) return;

        // Chuẩn bị dữ liệu gửi về Controller

        const payload = {

            NguoiDungID:

                getCustomerType() === 'member'

                    ? Number(customerId.value)

                    : null,

            TenNguoiNhan:
                recipientName.value.trim(),

            SoDienThoaiNguoiNhan:
                recipientPhone.value.trim(),

            DiaChi:
                recipientAddress.value.trim(),

            ThanhPho:
                province.value,

            items: Array.from(
                createItems.values()
            ).map(function (item) {

                return {

                    BienTheID: item.BienTheID,

                    SoLuong: item.SoLuong
                };
            })
        };
        if (isReplacement()) {
            payload.LoaiDonHang = 'DoiHang';
            payload.YeuCauDoiTraID = Number(replacementSelect.value);
            // Gộp số lượng nếu nhiều dòng thực nhận cùng một biến thể. Server đối chiếu lại khi lưu.
            const quantities = new Map();
            for (const item of replacementOptions.get(replacementSelect.value).items) {
                quantities.set(item.id, (quantities.get(item.id) ?? 0) + item.quantity);
            }
            payload.items = [...quantities].map(([BienTheID, SoLuong]) => ({ BienTheID, SoLuong }));
        }

        // Ngăn gửi yêu cầu nhiều lần

        isCreatingOrder = true;

        abortCustomerSearch();
        abortProductSearch();

        const controls = Array.from(
            createForm.querySelectorAll(
                'input, select, textarea, button'
            )
        );

        const previousStates = controls.map(
            element => element.disabled
        );

        controls.forEach(function (element) {

            element.disabled = true;
        });

        btnCreateSubmit.textContent =
            'Đang tạo đơn hàng...';

        hideCreateError();

        let created = false;

        try {

            const result = await sendOrderRequest(config.storeUrl, 'POST', payload);

            created = true;

            // Lưu thông báo thành công

            try {

                sessionStorage.setItem(

                    'adminOrderSuccess',

                    result.data?.MaDonHang

                        ? 'Tạo đơn hàng #' +
                          result.data.MaDonHang +
                          ' thành công.'

                        : result.message ||
                          'Tạo đơn hàng thành công.'
                );

            } catch {

                // Không ảnh hưởng đến việc tạo đơn
            }

            // Quay về danh sách tất cả đơn hàng

            window.location.assign(config.indexUrl);

        } catch (error) {

            showCreateError(error.message);

        } finally {

            if (!created) {

                isCreatingOrder = false;

                controls.forEach(function (element, index) {

                    element.disabled = previousStates[index];
                });

                btnCreateSubmit.textContent =
                    'Tạo đơn hàng';
            }
        }
    }

    // ========================================
    // SỰ KIỆN NÚT TẠO ĐƠN HÀNG
    // ========================================

    btnCreateOrder.addEventListener(
        'click',
        openCreateModal
    );

    orderType?.addEventListener('change', () => {
        hideCreateError();
        updateOrderType();
        if (isReplacement()) loadReplacementOptions();
    });
    replacementSelect?.addEventListener('change', showReturnedItems);
    // Liên kết từ trang đổi trả dùng doi_hang để mở popup ở chế độ đơn đổi và điền yêu cầu đang xử lý.
    const requestedAction = new URLSearchParams(window.location.search);
    if (orderType && /^\d+$/.test(requestedAction.get('doi_hang') ?? '')) {
        openCreateModal();
        orderType.value = 'DoiHang';
        updateOrderType();
        loadReplacementOptions(requestedAction.get('doi_hang'));
    } else if (/^\d+$/.test(requestedAction.get('don_hang') ?? '')) {
        openOrderModal(Number(requestedAction.get('don_hang')));
    }

    document.getElementById('orderCreateClose')
        .addEventListener(
            'click',
            closeCreateModal
        );

    btnCreateCancel.addEventListener(
        'click',
        closeCreateModal
    );

    btnSearchCustomer.addEventListener(
        'click',
        searchCreateCustomers
    );

    btnSearchProduct.addEventListener(
        'click',
        searchCreateProducts
    );

    createForm.addEventListener(
        'submit',
        submitCreateOrder
    );

    // ========================================
    // NHẤN ENTER ĐỂ TÌM KIẾM
    // ========================================

    customerSearch.addEventListener(
        'keydown',
        function (event) {

            if (event.key === 'Enter') {

                event.preventDefault();

                searchCreateCustomers();
            }
        }
    );

    productSearch.addEventListener(
        'keydown',
        function (event) {

            if (event.key === 'Enter') {

                event.preventDefault();

                searchCreateProducts();
            }
        }
    );

    // ========================================
    // NHẤN BÊN NGOÀI ĐỂ ĐÓNG POPUP
    // ========================================

    createModal.addEventListener(
        'click',
        function (event) {

            if (event.target === createModal) {

                closeCreateModal();
            }
        }
    );

    // ========================================
    // NHẤN ESC ĐỂ ĐÓNG POPUP
    // ========================================

    document.addEventListener(
        'keydown',
        function (event) {

            if (
                event.key === 'Escape' &&
                !createModal.hidden
            ) {

                closeCreateModal();
            }
        }
    );


});
