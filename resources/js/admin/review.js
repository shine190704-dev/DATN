document.addEventListener('DOMContentLoaded', function () {

    /* =====================================================
       CẤU HÌNH TRANG
    ===================================================== */

    const configElement = document.getElementById('reviewPageConfig');

    if (!configElement) return;

    const config = JSON.parse(configElement.textContent);

    const csrfToken = config.csrfToken;


    /* =====================================================
       THANH TÌM KIẾM VÀ BỘ LỌC
    ===================================================== */

    const filterForm = document.getElementById('reviewFilterForm');

    const statusFilter = document.getElementById('reviewStatusFilter');

    const timeFilter = document.getElementById('reviewTimeFilter');

    const customDate = document.getElementById('reviewCustomDate');

    const fromDate = document.getElementById('reviewFromDate');

    const toDate = document.getElementById('reviewToDate');


    // Hiển thị hoặc ẩn khoảng thời gian tùy chọn
    function toggleCustomDate() {

        const isCustom = timeFilter.value === 'custom';

        customDate.hidden = !isCustom;

        fromDate.disabled = !isCustom;
        toDate.disabled = !isCustom;

        fromDate.required = isCustom;
        toDate.required = isCustom;

        if (!isCustom) {

            fromDate.value = '';
            toDate.value = '';

            toDate.min = '';
            toDate.setCustomValidity('');

        }
    }

    // Tự động lọc khi thay đổi trạng thái
    statusFilter.addEventListener('change', function () {
        filterForm.requestSubmit();
    });


    // Kiểm tra khoảng thời gian
    function validateDateRange() {

        toDate.setCustomValidity('');

        if (timeFilter.value !== 'custom') {
            return true;
        }

        if (!fromDate.value || !toDate.value) {
            return false;
        }

        if (fromDate.value > toDate.value) {

            toDate.setCustomValidity(
                'Ngày kết thúc phải lớn hơn hoặc bằng ngày bắt đầu.'
            );

            return false;
        }

        return true;
    }


    // Tự động lọc khi thay đổi thời gian
    timeFilter.addEventListener('change', function () {

        toggleCustomDate();

        // Nếu chọn khoảng thời gian tùy chỉnh
        // thì chờ người dùng nhấn nút Áp dụng
        if (timeFilter.value !== 'custom') {

            filterForm.requestSubmit();

        }

    });


    // Thay đổi ngày bắt đầu
    fromDate.addEventListener('change', function () {

        toDate.min = fromDate.value;

        validateDateRange();

    });


    // Thay đổi ngày kết thúc
    toDate.addEventListener('change', function () {

        validateDateRange();

    });


    // Kiểm tra trước khi gửi bộ lọc
    filterForm.addEventListener('submit', function (event) {

        if (!validateDateRange()) {

            event.preventDefault();

            filterForm.reportValidity();

        }

    });


    // Khởi tạo bộ lọc khi tải trang
    toggleCustomDate();

    if (fromDate.value) {

        toDate.min = fromDate.value;

    }


    /* =====================================================
       KHAI BÁO CÁC THÀNH PHẦN POPUP
    ===================================================== */

    const modal = document.getElementById('reviewDetailModal');

    const modalClose = document.getElementById('reviewModalClose');

    const modalCancel = document.getElementById('reviewModalCancel');

    const modalError = document.getElementById('reviewModalError');

    const changeStatusButton = document.getElementById('reviewChangeStatus');

    const detailButtons = document.querySelectorAll('.review-detail-button');

    const detailOrderCode = document.getElementById('detailOrderCode');

    const detailProductName = document.getElementById('detailProductName');

    const detailCustomerName = document.getElementById('detailCustomerName');

    const detailReviewDate = document.getElementById('detailReviewDate');

    const detailReviewStars = document.getElementById('detailReviewStars');

    const detailReviewStatus = document.getElementById('detailReviewStatus');

    const detailReviewComment = document.getElementById('detailReviewComment');

    const pageAlert = document.getElementById('reviewPageAlert');


    /* =====================================================
       BIẾN LƯU TRẠNG THÁI HIỆN TẠI
    ===================================================== */

    let currentReviewId = null;

    let currentStatus = null;

    let currentUpdateUrl = null;

    let isLoading = false;

    let isUpdating = false;


    /* =====================================================
       THÔNG BÁO TRÊN TRANG
    ===================================================== */

    function showPageAlert(message, type = 'success') {

        pageAlert.textContent = message;

        pageAlert.classList.remove(
            'review-alert-success',
            'review-alert-error'
        );

        pageAlert.classList.add(
            type === 'success'
                ? 'review-alert-success'
                : 'review-alert-error'
        );

        pageAlert.hidden = false;
    }


    /* =====================================================
       THÔNG BÁO LỖI TRONG POPUP
    ===================================================== */

    function showModalError(message) {

        modalError.textContent = message;

        modalError.hidden = false;
    }


    function clearModalError() {

        modalError.textContent = '';

        modalError.hidden = true;
    }


    /* =====================================================
       HIỂN THỊ THÔNG BÁO SAU KHI TẢI LẠI TRANG
    ===================================================== */

    try {

        const successMessage = sessionStorage.getItem(
            'reviewSuccessMessage'
        );

        if (successMessage) {

            showPageAlert(successMessage);

            sessionStorage.removeItem('reviewSuccessMessage');

        }

    } catch (error) {

        console.warn('Không thể đọc thông báo đánh giá.', error);

    }


    /* =====================================================
       XỬ LÝ PHẢN HỒI FETCH API
    ===================================================== */

    async function handleResponse(response) {

        // Phiên đăng nhập hết hạn
        if (response.status === 419) {

            throw new Error(
                'Phiên làm việc đã hết hạn. Vui lòng tải lại trang.'
            );

        }

        const contentType = response.headers.get('content-type') || '';

        // Kiểm tra dữ liệu trả về có phải JSON không
        if (!contentType.includes('application/json')) {

            throw new Error(
                'Máy chủ trả về dữ liệu không hợp lệ. Vui lòng thử lại.'
            );

        }

        const result = await response.json();

        // Xử lý lỗi validation
        if (response.status === 422 && result.errors) {

            const errors = Object.values(result.errors).flat();

            throw new Error(
                errors[0] || 'Dữ liệu không hợp lệ.'
            );

        }

        // Xử lý các lỗi khác
        if (!response.ok || result.success !== true) {

            throw new Error(
                result.message || 'Đã xảy ra lỗi. Vui lòng thử lại.'
            );

        }

        return result;
    }


    /* =====================================================
       HIỂN THỊ SỐ SAO
    ===================================================== */

    function renderStars(rating) {

        const stars = detailReviewStars.querySelectorAll(
            '.review-star'
        );

        stars.forEach(function (star) {

            const starValue = Number(star.dataset.star);

            star.classList.toggle(
                'active',
                starValue <= Number(rating)
            );

        });

        detailReviewStars.setAttribute(
            'aria-label',
            `${rating} trên 5 sao`
        );
    }


    /* =====================================================
       HIỂN THỊ TRẠNG THÁI
    ===================================================== */

    function renderStatus(status) {

        detailReviewStatus.classList.remove(
            'review-status-visible',
            'review-status-hidden'
        );

        if (status === 'HienThi') {

            detailReviewStatus.textContent = 'Hiển thị';

            detailReviewStatus.classList.add(
                'review-status-visible'
            );

        } else if (status === 'DaAn') {

            detailReviewStatus.textContent = 'Đã ẩn';

            detailReviewStatus.classList.add(
                'review-status-hidden'
            );

        } else {

            detailReviewStatus.textContent = 'Không xác định';

        }

    }


    /* =====================================================
       CẬP NHẬT NÚT ẨN / HIỆN LẠI
    ===================================================== */

    function renderStatusButton() {

        if (currentStatus === 'HienThi') {

            changeStatusButton.textContent = 'Ẩn đánh giá';

            changeStatusButton.disabled = isLoading || isUpdating;

        } else if (currentStatus === 'DaAn') {

            changeStatusButton.textContent = 'Hiện lại đánh giá';

            changeStatusButton.disabled = isLoading || isUpdating;

        } else {

            changeStatusButton.textContent = 'Không thể cập nhật';

            changeStatusButton.disabled = true;

        }

    }


    /* =====================================================
       HIỂN THỊ THÔNG TIN CHI TIẾT
    ===================================================== */

    function renderReview(data) {

        currentReviewId = data.DanhGiaID;

        currentStatus = data.TrangThai;


        // Mã đơn hàng
        detailOrderCode.textContent =
            data.MaDonHang && data.MaDonHang !== '-'
                ? '#' + String(data.MaDonHang).replace(/^#+/, '')
                : '—';


        // Tên sản phẩm
        detailProductName.textContent =
            data.TenSanPham || '—';


        // Tên khách hàng
        detailCustomerName.textContent =
            data.HoTen || '—';


        // Ngày đánh giá
        detailReviewDate.textContent =
            data.NgayTao || '—';


        // Nội dung đánh giá
        detailReviewComment.textContent =
            data.BinhLuan || '—';


        // Số sao
        renderStars(data.DiemDanhGia);


        // Trạng thái
        renderStatus(data.TrangThai);


        // Nút thao tác
        renderStatusButton();

    }


    /* =====================================================
       ĐẶT LẠI DỮ LIỆU POPUP
    ===================================================== */

    function resetModal() {

        currentReviewId = null;

        currentStatus = null;

        currentUpdateUrl = null;

        detailOrderCode.textContent = '—';

        detailProductName.textContent = '—';

        detailCustomerName.textContent = '—';

        detailReviewDate.textContent = '—';

        detailReviewComment.textContent = '—';

        detailReviewStatus.textContent = '—';

        detailReviewStatus.classList.remove(
            'review-status-visible',
            'review-status-hidden'
        );

        renderStars(0);

        changeStatusButton.textContent = 'Ẩn đánh giá';

        changeStatusButton.disabled = true;

        clearModalError();

    }


    /* =====================================================
       MỞ POPUP VÀ LẤY CHI TIẾT ĐÁNH GIÁ
    ===================================================== */

    async function openReviewDetail(button) {

        if (isLoading || isUpdating) return;

        resetModal();

        isLoading = true;

        currentUpdateUrl = button.dataset.updateUrl;

        const showUrl = button.dataset.showUrl;

        button.disabled = true;

        changeStatusButton.textContent = 'Đang tải...';

        modal.showModal();

        try {

            const response = await fetch(showUrl, {

                method: 'GET',

                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }

            });

            const result = await handleResponse(response);

            renderReview(result.data);

        } catch (error) {

            showModalError(
                error.message || 'Không thể tải thông tin đánh giá.'
            );

        } finally {

            isLoading = false;

            button.disabled = false;

            renderStatusButton();

        }

    }


    // Gắn sự kiện cho các nút Xem
    detailButtons.forEach(function (button) {

        button.addEventListener('click', function () {

            openReviewDetail(button);

        });

    });


    /* =====================================================
       ĐÓNG POPUP
    ===================================================== */

    function closeModal() {

        if (isLoading || isUpdating) return;

        modal.close();

        resetModal();

    }


    // Nút X
    modalClose.addEventListener('click', closeModal);


    // Nút Đóng
    modalCancel.addEventListener('click', closeModal);


    // Đóng khi nhấn ra ngoài popup
    modal.addEventListener('click', function (event) {
        if (event.target !== modal) return;

        const rect = modal.getBoundingClientRect();
        const isOutside =
            event.clientX < rect.left ||
            event.clientX > rect.right ||
            event.clientY < rect.top ||
            event.clientY > rect.bottom;

        if (isOutside) closeModal();
    });


    // Xử lý khi nhấn phím ESC
    modal.addEventListener('cancel', function (event) {
        event.preventDefault();
        closeModal();
    });


    /* =====================================================
       ẨN HOẶC HIỆN LẠI ĐÁNH GIÁ
    ===================================================== */

    changeStatusButton.addEventListener('click', async function () {

        if (
            isLoading ||
            isUpdating ||
            !currentReviewId ||
            !currentUpdateUrl
        ) {

            return;

        }


        // Kiểm tra trạng thái hiện tại
        if (!['HienThi', 'DaAn'].includes(currentStatus)) {

            showModalError('Trạng thái đánh giá không hợp lệ.');

            return;

        }


        // Xác định trạng thái mới
        const newStatus =
            currentStatus === 'HienThi'
                ? 'DaAn'
                : 'HienThi';


        // Xóa thông báo lỗi cũ
        clearModalError();


        // Khóa thao tác trong lúc cập nhật
        isUpdating = true;

        changeStatusButton.disabled = true;

        modalClose.disabled = true;

        modalCancel.disabled = true;

        changeStatusButton.textContent = 'Đang xử lý...';


        try {

            const response = await fetch(currentUpdateUrl, {

                method: 'PATCH',

                headers: {

                    'Accept': 'application/json',

                    'Content-Type': 'application/json',

                    'X-CSRF-TOKEN': csrfToken,

                    'X-Requested-With': 'XMLHttpRequest'

                },

                body: JSON.stringify({

                    TrangThai: newStatus

                })

            });


            const result = await handleResponse(response);


            // Lưu thông báo để hiển thị sau khi tải lại trang
            try {

                sessionStorage.setItem(
                    'reviewSuccessMessage',
                    result.message
                );

            } catch (error) {

                console.warn(
                    'Không thể lưu thông báo đánh giá.',
                    error
                );

            }


            // Tải lại danh sách và giữ nguyên bộ lọc
            window.location.reload();


        } catch (error) {

            showModalError(
                error.message || 'Không thể cập nhật trạng thái đánh giá.'
            );

        } finally {

            isUpdating = false;

            modalClose.disabled = false;

            modalCancel.disabled = false;

            renderStatusButton();

        }

    });

});
