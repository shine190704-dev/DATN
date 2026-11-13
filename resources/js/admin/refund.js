
// resources/js/admin/refund.js
// Popup chi tiết yêu cầu hoàn tiền (Admin)

document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('refundModal');

    if (!modal) return;

    const $ = (id) => document.getElementById(id);

    const el = {
        close: $('refundModalClose'),

        code: $('modalRefundCode'),
        order: $('modalRefundOrder'),

        customer: $('modalCustomerName'),
        phone: $('modalPhone'),
        orderTotal: $('modalOrderTotal'),
        payment: $('modalPayment'),

        description: $('modalDescription'),
        media: $('modalMedia'),
        amount: $('modalRefundAmount'),

        resultSection: $('modalResultSection'),
        result: $('modalResult'),

        actionSection: $('modalActionSection'),

        approveForm: $('approveRefundForm'),
        rejectForm: $('rejectRefundForm'),

        openReject: $('openRejectForm'),
        cancelReject: $('cancelRejectForm'),

        approveNote: $('approveNote'),
        rejectNote: $('rejectNote'),
    };

    // Trạng thái thanh toán trong database
    const PAYMENT_LABELS = {
        DaThanhToan: 'Đã thanh toán',
        ChuaThanhToan: 'Chưa thanh toán',
        DaHoanTien: 'Đã hoàn tiền',
    };

    // Trạng thái yêu cầu hoàn tiền
    const REFUND_STATUS_LABELS = {
        ChoXuLy: 'Chờ xử lý',
        DaDuyet: 'Đã duyệt',
        TuChoi: 'Đã từ chối',
    };

    let requestId = 0;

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

    function getPaymentLabel(value) {
        return PAYMENT_LABELS[value] || value || '—';
    }

    function getRefundStatusLabel(value) {
        return REFUND_STATUS_LABELS[value] || value || '—';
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

    function openModal() {
        modal.classList.add('show');
        document.body.style.overflow = 'hidden';
    }

    function closeModal() {
        modal.classList.remove('show');
        document.body.style.overflow = '';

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
        if (event.key === 'Escape' && modal.classList.contains('show')) {
            closeModal();
        }
    });

    /* =========================================
       3. CHUYỂN ĐỔI FORM DUYỆT / TỪ CHỐI
    ========================================= */

    function showApproveForm() {
        if (el.rejectForm) {
            el.rejectForm.style.display = 'none';
        }

        if (el.approveForm) {
            el.approveForm.style.display = '';
        }
    }

    function showRejectForm() {
        if (el.approveForm) {
            el.approveForm.style.display = 'none';
        }

        if (el.rejectForm) {
            el.rejectForm.style.display = '';
        }

        el.rejectNote?.focus();
    }

    el.openReject?.addEventListener('click', showRejectForm);

    el.cancelReject?.addEventListener('click', showApproveForm);

    /* =========================================
       4. TRẠNG THÁI ĐANG TẢI DỮ LIỆU
    ========================================= */

    function setLoading() {
        if (el.code) el.code.textContent = 'Đang tải thông tin...';
        if (el.order) el.order.textContent = '';

        [
            el.customer,
            el.phone,
            el.orderTotal,
            el.payment,
            el.amount,
        ].forEach((item) => {
            if (item) item.textContent = '—';
        });

        if (el.description) {
            el.description.textContent = 'Đang tải...';
        }

        if (el.media) {
            el.media.textContent = 'Đang tải minh chứng...';
        }

        if (el.resultSection) {
            el.resultSection.style.display = 'none';
        }

        if (el.actionSection) {
            el.actionSection.style.display = 'none';
        }
    }

    /* =========================================
       5. HIỂN THỊ ẢNH / VIDEO MINH CHỨNG
    ========================================= */

    function renderMedia(imageData, videoData) {
        if (!el.media) return;

        el.media.replaceChildren();

        const images = parseImages(imageData);
        const videoUrl = normalizeFileUrl(videoData);

        // Hiển thị ảnh
        images.forEach((path, index) => {
            const url = normalizeFileUrl(path);

            if (!url) return;

            const link = document.createElement('a');
            link.className = 'refund-media-item';
            link.href = url;
            link.target = '_blank';
            link.rel = 'noopener noreferrer';

            const image = document.createElement('img');
            image.src = url;
            image.alt = `Ảnh minh chứng ${index + 1}`;
            image.loading = 'lazy';

            image.addEventListener('error', () => {
                link.remove();
            });

            link.appendChild(image);
            el.media.appendChild(link);
        });

        // Hiển thị video
        if (videoUrl) {
            const box = document.createElement('div');
            box.className = 'refund-media-item is-video';

            const video = document.createElement('video');
            video.src = videoUrl;
            video.controls = true;
            video.preload = 'metadata';

            box.appendChild(video);
            el.media.appendChild(box);
        }

        // Không có minh chứng
        if (!el.media.children.length) {
            el.media.textContent =
                'Khách hàng không gửi kèm ảnh hoặc video minh chứng.';
        }
    }

    /* =========================================
       6. HIỂN THỊ KẾT QUẢ XỬ LÝ
    ========================================= */

    function renderResult(data) {
        if (!el.result) return;

        const lines = [];

        const status = data.TrangThai;
        const statusLabel = getRefundStatusLabel(status);

        const processor = data.TenNguoiXuLy || 'Admin';
        const processedDate = formatDate(data.NgayXuLy);

        lines.push(`Trạng thái: ${statusLabel}`);
        lines.push(`Người xử lý: ${processor}`);

        if (processedDate) {
            lines.push(`Ngày xử lý: ${processedDate}`);
        }

        if (data.GhiChuXuLy) {
            lines.push(`Ghi chú xử lý: ${data.GhiChuXuLy}`);
        }

        el.result.textContent = lines.join('\n');
    }

    /* =========================================
       7. HIỂN THỊ CHI TIẾT YÊU CẦU HOÀN TIỀN
    ========================================= */

    function render(data, button) {
        // Mã yêu cầu
        if (el.code) {
            el.code.textContent = `Yêu cầu hoàn tiền #${data.MaYeuCau || data.YeuCauHoanTienID || ''}`;
        }

        // Thông tin đơn hàng và ngày gửi yêu cầu
        const orderParts = [];

        if (data.MaDonHang) {
            orderParts.push(`Đơn hàng #${data.MaDonHang}`);
        }

        const requestDate = formatDate(data.NgayYeuCau);

        if (requestDate) {
            orderParts.push(`Gửi ngày ${requestDate}`);
        }

        if (el.order) {
            el.order.textContent = orderParts.join(' · ') || '—';
        }

        // Thông tin khách hàng
        if (el.customer) {
            el.customer.textContent =
                data.TenNguoiNhan ||
                data.TenKhachHang ||
                '—';
        }

        if (el.phone) {
            el.phone.textContent =
                data.SoDienThoaiNguoiNhan || '—';
        }

        // Tổng tiền đơn hàng
        if (el.orderTotal) {
            el.orderTotal.textContent = formatMoney(data.TongTien);
        }

        // Phương thức và trạng thái thanh toán
        const paymentParts = [];

        if (data.PhuongThucThanhToan) {
            paymentParts.push(data.PhuongThucThanhToan);
        }

        if (data.TrangThaiThanhToan) {
            paymentParts.push(
                getPaymentLabel(data.TrangThaiThanhToan)
            );
        }

        if (el.payment) {
            el.payment.textContent =
                paymentParts.join(' · ') || '—';
        }

        // Lý do và mô tả yêu cầu
        const descriptionParts = [];

        if (data.LyDo) {
            descriptionParts.push(`Lý do: ${data.LyDo}`);
        }

        if (data.MoTa) {
            descriptionParts.push(data.MoTa);
        }

        if (el.description) {
            el.description.textContent =
                descriptionParts.join('\n') || '—';
        }

        // Ảnh và video minh chứng
        renderMedia(
            data.AnhMinhChung,
            data.VideoMinhChung
        );

        // Số tiền yêu cầu hoàn
        if (el.amount) {
            el.amount.textContent = formatMoney(data.SoTienHoan);
        }

        /* -------------------------------------
           YÊU CẦU ĐANG CHỜ XỬ LÝ
        ------------------------------------- */

        if (data.TrangThai === 'ChoXuLy') {
            if (el.resultSection) {
                el.resultSection.style.display = 'none';
            }

            if (el.actionSection) {
                el.actionSection.style.display = '';
            }

            // Lấy URL từ data attribute của nút Xem
            if (el.approveForm) {
                el.approveForm.action =
                    button.dataset.approveUrl || '';
            }

            if (el.rejectForm) {
                el.rejectForm.action =
                    button.dataset.rejectUrl || '';
            }

            if (el.approveNote) {
                el.approveNote.value = '';
            }

            if (el.rejectNote) {
                el.rejectNote.value = '';
            }

            showApproveForm();

        } else {
            /* ---------------------------------
               YÊU CẦU ĐÃ ĐƯỢC XỬ LÝ
            --------------------------------- */

            if (el.actionSection) {
                el.actionSection.style.display = 'none';
            }

            if (el.resultSection) {
                el.resultSection.style.display = '';
            }

            renderResult(data);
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
            openModal();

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
                        'Không thể tải thông tin yêu cầu hoàn tiền.'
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
