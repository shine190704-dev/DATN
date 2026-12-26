
// resources/js/admin/refund.js
// Popup chi tiết yêu cầu đổi trả (Admin)

document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('refundModal');

    if (!modal) return;

    const typeFilter = document.querySelector('.refund-search select[name="type"]');
    typeFilter?.addEventListener('change', () => typeFilter.form.requestSubmit());
    const statusFilter = document.querySelector('.refund-search select[name="status"]');
    statusFilter?.addEventListener('change', () => statusFilter.form.requestSubmit());

    const $ = (id) => document.getElementById(id);

    const el = {
        close: $('refundModalClose'),

        code: $('modalRefundCode'),
        order: $('modalRefundOrder'),

        status: $('modalRefundStatus'),
        customer: $('modalCustomerName'),
        phone: $('modalPhone'),
        requestDate: $('modalRequestDate'),
        requestType: $('modalRequestType'),
        description: $('modalDescription'),
        media: $('modalMedia'),
        amount: $('modalRefundAmount'),
        amountSection: $('modalRefundAmountSection'),
        resultSection: $('modalResultSection'),
        resultStatus: $('modalResultStatus'),
        processor: $('modalProcessor'),
        processedDate: $('modalProcessedDate'),
        completedDate: $('modalCompletedDate'),
        receivedQuantity: $('modalReceivedQuantity'),
        restockQuantity: $('modalRestockQuantity'),
        actionSection: $('modalActionSection'),
        approveForm: $('approveRefundForm'),
        approveDialog: $('refundApproveDialog'),
        openApprove: $('openRefundApprove'),
        rejectForm: $('rejectRefundForm'),
        rejectDialog: $('refundRejectDialog'),
        openReject: $('openRefundReject'),
        cancelReject: $('cancelRejectForm'),
        rejectNote: $('rejectNote'),
        products: $('modalProducts'),
        productTable: modal.querySelector('.refund-products-table'),
        productsEmpty: $('modalProductsEmpty'),
        preparation: $('modalPreparation'),
        productTemplate: $('refundProductTemplate'),
        receiveForm: $('receiveRefundForm'),
        receiveActions: $('modalReceiveActions'),
        openConvert: $('openRefundConvert'),
        convertDialog: $('refundConvertDialog'),
        convertForm: $('refundConvertForm'),
        convertCode: $('refundConvertCode'),
        completeForm: $('refundCompleteForm'),
        quoteAmount: $('refundQuoteAmount'),
        createReplacement: $('createRefundReplacement'),
        viewReplacement: $('viewRefundReplacement'),
    };

    el.receiveForm.addEventListener('submit', (event) => {
        const invalidQuantity = el.receiveForm.querySelector('[data-receive-restock][data-quantity-valid="false"]');
        if (invalidQuantity) {
            event.preventDefault();
            invalidQuantity.focus();
        }
    });

    let requestId = 0;
    let opener;

    /* =========================================
       1. HÀM ĐỊNH DẠNG DỮ LIỆU
    ========================================= */

    function formatMoney(value) {
        if (value === null || value === undefined || value === '') {
            return '—';
        }

        const number = Number(value);

        if (!Number.isFinite(number)) {
            return value;
        }

        return new Intl.NumberFormat('vi-VN', {
            style: 'currency',
            currency: 'VND',
        }).format(number);
    }

    function formatDate(value) {
        if (!value) return '';

        const date = new Date(value);

        if (Number.isNaN(date.getTime())) {
            return value;
        }

        return new Intl.DateTimeFormat('vi-VN', {
            day: '2-digit',
            month: '2-digit',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        }).format(date);
    }

    /*
     * Chuẩn hóa đường dẫn file.
     * Hỗ trợ:
     * - URL đầy đủ: https://...
     * - Đường dẫn bắt đầu bằng /storage/...
     * - Đường dẫn lưu trong public disk: refunds/abc.jpg
     */
    function normalizeFileUrl(path) {
        if (!path || typeof path !== 'string') return '';

        const value = path.trim();

        if (!value) return '';

        // Không cho phép URL javascript:
        if (/^javascript:/i.test(value)) return '';

        // URL đầy đủ
        if (/^https?:\/\//i.test(value)) {
            return value;
        }

        // Đường dẫn tuyệt đối
        if (value.startsWith('/')) {
            return value;
        }

        // Đường dẫn đã có storage/
        if (value.startsWith('storage/')) {
            return `/${value}`;
        }

        // Mặc định file được lưu trong storage/app/public
        return `/storage/${value}`;
    }

    /*
     * Chuyển dữ liệu ảnh minh chứng thành mảng.
     * Hỗ trợ:
     * - Mảng PHP trả về JSON
     * - Chuỗi JSON
     * - Một đường dẫn ảnh đơn
     */
    function parseImages(value) {
        if (!value) return [];

        if (Array.isArray(value)) {
            return value
                .map(item => {
                    if (typeof item === 'string') return item;

                    if (item && typeof item === 'object') {
                        return item.url || item.path || item.src || '';
                    }

                    return '';
                })
                .filter(Boolean);
        }

        if (typeof value !== 'string') return [];

        const trimmed = value.trim();

        if (!trimmed) return [];

        try {
            const parsed = JSON.parse(trimmed);

            if (Array.isArray(parsed)) {
                return parseImages(parsed);
            }

            if (typeof parsed === 'string') {
                return [parsed];
            }
        } catch (error) {
            // Không phải JSON thì xem là một đường dẫn ảnh.
        }

        return [trimmed];
    }

    /* =========================================
       2. MỞ / ĐÓNG POPUP
    ========================================= */

    function openModal(button) {
        opener = button;
        modal.classList.add('show');
        modal.querySelector('.refund-modal-content').scrollTop = 0;
        document.body.style.overflow = 'hidden';
        el.close.focus();
    }

    function closeModal() {
        modal.classList.remove('show');
        document.body.style.overflow = '';
        opener?.focus();

        // Vô hiệu hóa request đang chờ
        requestId++;
    }

    el.close?.addEventListener('click', closeModal);

    // Bấm ra ngoài popup để đóng
    modal.addEventListener('click', (event) => {
        if (event.target === modal) {
            closeModal();
        }
    });

    // Nhấn ESC để đóng popup
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !document.querySelector('dialog[open]') && modal.classList.contains('show')) {
            closeModal();
        }
    });

    el.openApprove.addEventListener('click', () => el.approveDialog.showModal());
    el.approveDialog.querySelectorAll('[data-approve-dismiss]').forEach((button) => {
        button.addEventListener('click', () => el.approveDialog.close());
    });
    el.openReject.addEventListener('click', () => el.rejectDialog.showModal());
    el.openConvert.addEventListener('click', () => el.convertDialog.showModal());
    document.querySelectorAll('[data-close-dialog]').forEach((button) => {
        button.addEventListener('click', () => button.closest('dialog').close());
    });
    el.cancelReject.addEventListener('click', () => el.rejectDialog.close());
    el.rejectForm.addEventListener('submit', (event) => {
        if (!el.rejectNote.value.trim()) {
            event.preventDefault();
            el.rejectNote.setCustomValidity('Vui lòng nhập lý do từ chối.');
            el.rejectNote.reportValidity();
        }
    });
    el.rejectNote.addEventListener('input', () => el.rejectNote.setCustomValidity(''));

    /* =========================================
       4. TRẠNG THÁI ĐANG TẢI DỮ LIỆU
    ========================================= */

    function setLoading() {
        el.code.textContent = 'Đang tải thông tin…';
        el.order.textContent = '';
        el.status.hidden = true;
        [el.customer, el.phone, el.requestDate, el.requestType, el.description].forEach((field) => {
            field.textContent = '—';
        });

        el.amountSection.hidden = true;
        el.productTable.querySelectorAll('tbody').forEach((body) => body.remove());
        el.products.hidden = true;
        el.productsEmpty.hidden = true;
        el.preparation.hidden = true;
        el.receiveActions.hidden = true;
        el.receiveForm.removeAttribute('action');
        el.media.replaceChildren();
        el.resultSection.hidden = true;
        el.actionSection.hidden = true;
    }

    function renderMedia(imageData, videoData) {
        parseImages(imageData).forEach((path, index) => {
            const url = normalizeFileUrl(path);
            if (!url) return;

            const figure = document.createElement('figure');
            const link = document.createElement('a');
            link.className = 'refund-media-item';
            link.href = url;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';

            const image = document.createElement('img');
            image.src = url;
            image.alt = `Ảnh minh chứng ${index + 1}`;
            image.loading = 'lazy';
            image.addEventListener('error', () => figure.remove(), { once: true });

            const caption = document.createElement('figcaption');
            caption.textContent = 'Ảnh minh chứng';
            link.append(image);
            figure.append(link, caption);
            el.media.append(figure);
        });

        const videoUrl = normalizeFileUrl(videoData);
        if (!videoUrl) return;

        const box = document.createElement('div');
        box.className = 'refund-media-item is-video';

        const video = document.createElement('video');
        video.src = videoUrl;
        video.controls = true;
        video.preload = 'metadata';
        video.setAttribute('aria-label', 'Video minh chứng');
        box.append(video);
        el.media.append(box);
    }

    function setupReceipt(card, line, index) {
        const fields = card.querySelector('[data-receive-fields]');
        const id = fields.querySelector('[data-receive-id]');
        const received = fields.querySelector('[data-receive-quantity]');
        const condition = fields.querySelector('[data-receive-condition]');
        const restock = fields.querySelector('[data-receive-restock]');
        const error = fields.querySelector('[data-receive-error]');
        const hint = fields.querySelector('[data-receive-hint]');

        id.name = `ChiTiets[${index}][ChiTietYeuCauDoiTraID]`;
        id.value = line.ChiTietYeuCauDoiTraID;
        received.name = `ChiTiets[${index}][SoLuongDaNhan]`;
        received.value = line.SoLuongDoiTra;
        condition.name = `ChiTiets[${index}][DuDieuKienNhapLai]`;
        restock.name = `ChiTiets[${index}][SoLuongNhapLai]`;
        restock.max = line.SoLuongDoiTra;
        restock.value = line.SoLuongDoiTra;
        hint.id = `receiveQuantityHint-${line.ChiTietYeuCauDoiTraID}`;
        restock.setAttribute('aria-describedby', hint.id);

        function updateQuantities() {
            const eligible = restock.valueAsNumber;
            let message = '';

            if (restock.value.trim() === '') {
                message = 'Vui lòng nhập số lượng nhập lại kho.';
            } else if (!Number.isInteger(eligible) || eligible < 0) {
                message = 'Số lượng nhập lại kho phải là số nguyên từ 0 trở lên.';
            } else if (eligible > Number(line.SoLuongDoiTra)) {
                message = `Số lượng nhập lại không được vượt quá ${line.SoLuongDoiTra}.`;
            }

            error.textContent = message;
            error.hidden = !message;
            restock.dataset.quantityValid = message ? 'false' : 'true';
            restock.setAttribute('aria-invalid', message ? 'true' : 'false');
            condition.value = !message && eligible > 0 ? '1' : '0';
        }

        fields.disabled = false;
        fields.hidden = false;
        restock.addEventListener('input', updateQuantities);
        updateQuantities();
    }

    function renderProducts(data, button) {
        const items = data.ChiTiets;
        const received = data.TrangThaiChuan === 'DaNhanHang';
        const preparingRefund = data.CanCompleteReturn;
        const showReceipt = received || data.TrangThaiChuan === 'HoanThanh';

        if (data.SettlementError || preparingRefund) {
            el.preparation.textContent = data.SettlementError || 'Tiền hoàn dự kiến theo hàng thực nhận, sau khi phân bổ giảm giá.';
            el.preparation.hidden = false;
        }

        if (!items.length) {
            el.productsEmpty.hidden = false;
            return;
        }

        el.products.hidden = false;
        el.products.classList.toggle('refund-products-receiving', data.CanReceive);

        if (data.CanReceive) {
            el.receiveForm.action = button.dataset.receiveUrl;
            el.receiveActions.hidden = false;
        } else if (data.TrangThaiChuan === 'DaDuyet') {
            el.preparation.textContent = 'Cần có đầy đủ chi tiết thuộc đơn hàng gốc để xác nhận nhận hàng.';
            el.preparation.hidden = false;
        }

        items.forEach((line, index) => {
            const card = el.productTemplate.content.querySelector('tbody').cloneNode(true);
            const image = card.querySelector('[data-product-image]');
            const title = line.TenSanPham || `Dòng đơn hàng #${line.ChiTietDonHangID}`;

            card.querySelector('[data-product-name]').textContent = title;
            card.querySelector('[data-product-variant]').textContent =
                `Phân loại: ${line.MauSac || '—'} / ${line.KichThuoc || '—'}`;
            card.querySelector('[data-product-purchased]').textContent = line.SoLuongDaMua ?? '—';
            card.querySelector('[data-product-requested]').textContent = line.SoLuongDoiTra;
            card.querySelector('[data-product-price]').textContent = formatMoney(line.GiaTaiThoiDiemMua);

            if (line.HinhAnh) {
                image.src = line.HinhAnh;
                image.hidden = false;
                image.addEventListener('error', () => { image.hidden = true; }, { once: true });
            }

            if (data.CanReceive) setupReceipt(card, line, index);

            if (showReceipt) {
                const receipt = card.querySelector('[data-product-receipt]');
                receipt.textContent = `Thực nhận: ${line.SoLuongDaNhan} · Đủ điều kiện nhập lại: ${line.SoLuongNhapLai}`;
                if (line.GhiChu) receipt.append(` · Ghi chú: ${line.GhiChu}`);
                receipt.hidden = false;
            }

            if (line.TienHoanDuKien != null || line.SoTienHoan != null) {
                const amount = card.querySelector('[data-line-amount]');
                amount.textContent = `Tiền hoàn: ${formatMoney(line.SoTienHoan ?? line.TienHoanDuKien)}`;
                amount.hidden = false;
            }

            const stock = line.TonKhoChapThuan;
            if (stock) {
                const label = card.querySelector('[data-approval-stock]');
                label.textContent = `Tồn khả dụng: ${stock.TonKhaDung ?? '—'} · Tổng cần đổi cùng biến thể: ${stock.SoLuongCanDoi} · ${stock.DuTon ? 'Có thể đáp ứng' : 'Chưa thể đáp ứng'}`;
                label.hidden = false;
            }
            card.querySelector('[data-product-details]').hidden = !data.CanReceive && !showReceipt && !stock;
            el.productTable.append(card);
        });
    }

    /* =========================================
       7. HIỂN THỊ CHI TIẾT YÊU CẦU ĐỔI TRẢ
    ========================================= */

    function renderResult(data) {
        const state = data.TrangThaiChuan;
        el.resultStatus.textContent = data.TrangThaiLabel || data.TrangThai || 'Chưa xác định';
        const showReceipt = (state === 'DaNhanHang' || state === 'HoanThanh') && data.ChiTiets.length > 0;
        const details = [
            [el.processor, data.TenNguoiXuLy],
            [el.processedDate, formatDate(data.NgayXuLy)],
            [el.completedDate, formatDate(data.NgayHoanTat)],
            [el.receivedQuantity, showReceipt ? data.ChiTiets.reduce((total, line) => total + line.SoLuongDaNhan, 0) : null],
            [el.restockQuantity, showReceipt ? data.ChiTiets.reduce((total, line) => total + line.SoLuongNhapLai, 0) : null],
        ];

        details.forEach(([field, value]) => {
            field.textContent = value ?? '';
            field.parentElement.hidden = value == null || value === '';
        });
        el.resultSection.hidden = false;
    }

    function render(data, button) {
        el.code.textContent = `#${data.MaYeuCau || data.YeuCauDoiTraID}`;
        el.order.textContent = data.MaDonHang ? `Đơn hàng: #${data.MaDonHang}` : 'Đơn hàng: —';
        el.status.textContent = data.TrangThaiLabel || '—';
        el.status.dataset.status = data.TrangThaiChuan;
        el.status.hidden = false;

        el.customer.textContent = data.TenKhachHang || data.TenNguoiNhan || '—';
        el.phone.textContent = data.SoDienThoaiNguoiNhan || '—';
        el.requestDate.textContent = formatDate(data.NgayYeuCau) || '—';
        el.requestType.textContent = data.LoaiYeuCauLabel || '—';
        el.description.textContent = data.MoTa || '—';

        renderProducts(data, button);
        renderMedia(data.AnhMinhChung, data.VideoMinhChung);
        el.amountSection.hidden = data.LoaiYeuCau !== 'TraHang' || data.SoTienHoan == null;
        el.amount.textContent = formatMoney(data.SoTienHoan);

        renderResult(data);

        // Dùng các cờ từ API chi tiết để hiện nút phù hợp với trạng thái hiện tại.
        // Mỗi endpoint kiểm tra lại điều kiện khi người dùng thực hiện thao tác.
        el.openApprove.hidden = !data.CanApprove;
        el.openReject.hidden = !data.CanProcess;
        el.openConvert.hidden = !data.CanConvert;
        el.completeForm.hidden = !data.CanCompleteReturn;
        el.createReplacement.hidden = !data.CanCreateReplacement;
        el.viewReplacement.hidden = !data.ReplacementUrl;
        el.actionSection.hidden = !(data.CanProcess || data.CanConvert || data.CanCompleteReturn || data.CanCreateReplacement || data.ReplacementUrl);
        el.convertCode.textContent = el.code.textContent;
        el.convertForm.action = button.dataset.convertUrl;
        el.completeForm.reset();
        el.completeForm.action = button.dataset.completeUrl;
        el.completeForm.elements.SoTienHoan.value = data.RefundQuote ?? '';
        el.quoteAmount.textContent = formatMoney(data.RefundQuote);
        // Liên kết mang mã yêu cầu sang trang đơn hàng để mở sẵn form tạo đơn thay thế.
        if (data.ReplacementCreateUrl) el.createReplacement.href = data.ReplacementCreateUrl;
        if (data.ReplacementUrl) {
            el.viewReplacement.href = data.ReplacementUrl;
            el.viewReplacement.textContent = `Xem đơn hàng #${data.ReplacementCode}`;
        }
        if (data.CanProcess) {
            el.approveForm.action = button.dataset.approveUrl;
            el.rejectForm.action = button.dataset.rejectUrl;
            el.rejectNote.value = '';
            el.rejectNote.setCustomValidity('');
        }
    }

    /* =========================================
       8. XỬ LÝ NÚT XEM CHI TIẾT
    ========================================= */

    document.querySelectorAll('.js-refund-view').forEach((button) => {
        button.addEventListener('click', async () => {
            const currentRequest = ++requestId;

            const url = button.dataset.url;

            if (!url) {
                alert('Không tìm thấy đường dẫn chi tiết yêu cầu.');
                return;
            }

            setLoading();
            openModal(button);

            try {
                const response = await fetch(url, {
                    method: 'GET',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });

                const json = await response.json();

                // Bỏ qua kết quả cũ nếu người dùng đã đóng popup
                // hoặc chọn một yêu cầu khác.
                if (currentRequest !== requestId) return;

                if (!response.ok || !json.success) {
                    throw new Error(
                        json.message ||
                        'Không thể tải thông tin yêu cầu đổi trả.'
                    );
                }

                render(json.data, button);

            } catch (error) {
                if (currentRequest !== requestId) return;

                if (el.code) {
                    el.code.textContent = 'Không thể tải dữ liệu';
                }

                if (el.description) {
                    el.description.textContent =
                        error.message || 'Vui lòng thử lại.';
                }

                if (el.media) {
                    el.media.textContent = '';
                }
            }
        });
    });
});
