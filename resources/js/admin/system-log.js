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
    const tuNgay = document.getElementById('filterTuNgay');
    const denNgay = document.getElementById('filterDenNgay');


    // Tự động lọc khi đổi phân hệ hoặc hành động.
    filterPhanHe.addEventListener('change', function () {
        form.requestSubmit();
    });

    filterHanhDong.addEventListener('change', function () {
        form.requestSubmit();
    });


    // Báo lỗi nếu ngày kết thúc trước ngày bắt đầu.
    function validateDateRange() {
        const isWrong = tuNgay.value && denNgay.value && tuNgay.value > denNgay.value;

        denNgay.setCustomValidity(
            isWrong ? 'Ngày kết thúc phải lớn hơn hoặc bằng ngày bắt đầu.' : ''
        );
    }

    tuNgay.addEventListener('change', validateDateRange);
    denNgay.addEventListener('change', validateDateRange);

});
