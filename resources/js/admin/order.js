
document.addEventListener('DOMContentLoaded', function () {

    // ========================================
    // CẤU HÌNH
    // ========================================

    const configElement = document.getElementById('orderPageConfig');

    if (!configElement) return;

    const config = JSON.parse(configElement.dataset.config);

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

        return 'Thanh toán Online';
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

        const contentType =
            response.headers.get('content-type') || '';

        if (!contentType.includes('application/json')) {

            if (response.status === 403) {
                throw new Error(
                    'Bạn không có quyền thực hiện thao tác này.'
                );
            }

            if (response.status === 419 || response.redirected) {
                throw new Error(
                    'Phiên đăng nhập đã hết hạn. Vui lòng tải lại trang.'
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
            formatPaymentMethod(order.PhuongThucThanhToan)
        );

        setText(
            'orderPaymentStatus',
            formatPaymentStatus(order.TrangThaiThanhToan)
        );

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

            const response = await fetch(url, {

                method: 'PATCH',

                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',

                    'X-CSRF-TOKEN': config.csrfToken,

                    'X-Requested-With': 'XMLHttpRequest'
                },

                body: JSON.stringify({
                    TrangThai: newStatus,
                    GhiChu: note || null
                })
            });

            const result = await readResponse(response);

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

});
