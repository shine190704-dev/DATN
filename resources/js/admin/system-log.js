document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('systemLogFilterForm');

    if (!form) return;

    // Dialog gốc của trình duyệt xử lý Escape và trả tiêu điểm về nút đã mở.
    document.querySelectorAll('.system-log-view').forEach(function (button) {
        const dialog = document.getElementById(button.getAttribute('aria-controls'));

        button.addEventListener('click', function () {
            dialog.showModal();
            dialog.scrollTop = 0;
        });

        dialog.addEventListener('click', function (event) {
            if (event.target !== dialog) return;

            const rect = dialog.getBoundingClientRect();
            if (event.clientX < rect.left || event.clientX > rect.right ||
                event.clientY < rect.top || event.clientY > rect.bottom) {
                dialog.close();
            }
        });
    });

    const filterPhanHe = document.getElementById('filterPhanHe');
    const filterHanhDong = document.getElementById('filterHanhDong');
    const filterThoiGian = document.getElementById('filterThoiGian');

    const customDate = document.getElementById('systemLogCustomDate');
    const tuNgay = document.getElementById('filterTuNgay');
    const denNgay = document.getElementById('filterDenNgay');


    /* =========================================
       1. HIỂN THỊ KHOẢNG THỜI GIAN TÙY CHỌN
    ========================================= */

    function toggleCustomDate() {

        const isCustom = filterThoiGian.value === 'custom';

        customDate.hidden = !isCustom;

        tuNgay.disabled = !isCustom;
        denNgay.disabled = !isCustom;

        tuNgay.required = isCustom;
        denNgay.required = isCustom;

        if (!isCustom) {
            tuNgay.value = '';
            denNgay.value = '';
        }

        validateDateRange();
    }


    /* =========================================
       2. KIỂM TRA KHOẢNG THỜI GIAN
    ========================================= */

    function validateDateRange() {

        denNgay.min = tuNgay.value || '';

        denNgay.setCustomValidity('');

        if (
            filterThoiGian.value === 'custom' &&
            tuNgay.value &&
            denNgay.value &&
            denNgay.value < tuNgay.value
        ) {
            denNgay.setCustomValidity(
                'Đến ngày phải lớn hơn hoặc bằng Từ ngày.'
            );
        }
    }


    /* =========================================
       3. TỰ ĐỘNG LỌC PHÂN HỆ VÀ HÀNH ĐỘNG
    ========================================= */

    filterPhanHe.addEventListener('change', function () {
        form.requestSubmit();
    });

    filterHanhDong.addEventListener('change', function () {
        form.requestSubmit();
    });


    /* =========================================
       4. LỌC THEO THỜI GIAN
    ========================================= */

    filterThoiGian.addEventListener('change', function () {

        toggleCustomDate();

        // Nếu chọn thời gian tùy chỉnh,
        // chờ người dùng nhập ngày và nhấn Áp dụng.

        if (this.value !== 'custom') {
            form.requestSubmit();
        }
    });


    /* =========================================
       5. KIỂM TRA KHI THAY ĐỔI NGÀY
    ========================================= */

    tuNgay.addEventListener('change', validateDateRange);

    denNgay.addEventListener('change', validateDateRange);


    /* =========================================
       6. KIỂM TRA TRƯỚC KHI GỬI FORM
    ========================================= */

    form.addEventListener('submit', function (event) {

        validateDateRange();

        if (!form.checkValidity()) {
            event.preventDefault();
            form.reportValidity();
        }
    });


    /* =========================================
       7. KHỞI TẠO GIAO DIỆN
    ========================================= */

    toggleCustomDate();

});
