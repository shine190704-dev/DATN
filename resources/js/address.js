// =========================
// POPUP THÊM / SỬA ĐỊA CHỈ
// =========================

(function () {

    const dialog = document.getElementById('addressFormDialog');
    const form = document.getElementById('addressForm');

    // Trang không có popup thì không làm gì
    if (!dialog || !form) {
        return;
    }

    // Có address là đang sửa, không có là đang thêm
    function openForm(address, url) {

        document.getElementById('addressFormTitle').textContent = address ? 'CHỈNH SỬA ĐỊA CHỈ' : 'THÊM ĐỊA CHỈ';

        // Ẩn lỗi của lần lưu trước
        form.querySelectorAll('.customer-profile-error').forEach(function (error) {
            error.hidden = true;
        });

        form.action = url;

        // Laravel cần _method = PUT khi sửa, khi thêm thì tắt ô này
        form.elements._method.disabled = !address;

        // Sửa thì điền thông tin cũ, thêm thì để trống
        ['DiaChiNguoiDungID', 'TenNguoiNhan', 'SoDienThoai', 'DiaChi', 'ThanhPho'].forEach(function (name) {
            form.elements[name].value = address ? address[name] : '';
        });

        dialog.showModal();
        form.elements.TenNguoiNhan.focus();

    }

    // Nút "+ Thêm địa chỉ"
    document.querySelector('[data-address-add]')?.addEventListener('click', function () {
        openForm(null, form.dataset.storeUrl);
    });

    // Nút "Sửa"
    document.querySelectorAll('[data-address-edit]').forEach(function (button) {
        button.addEventListener('click', function () {
            openForm(JSON.parse(button.dataset.addressEdit), button.dataset.updateUrl);
        });
    });

    // Nút "×" và "Hủy bỏ"
    dialog.querySelectorAll('[data-address-close]').forEach(function (button) {
        button.addEventListener('click', function () {
            dialog.close();
        });
    });

    // Lưu bị lỗi thì mở lại popup, thông tin khách nhập vẫn còn
    if ('hasError' in dialog.dataset) {
        dialog.showModal();
    }

})();


// =========================
// POPUP XÁC NHẬN: ĐẶT MẶC ĐỊNH, XÓA
// =========================

(function () {

    const dialog = document.getElementById('addressConfirmDialog');

    if (!dialog) {
        return;
    }

    let selectedForm = null;

    // Mỗi nút có câu hỏi riêng trong data-confirm
    document.querySelectorAll('.address-actions [data-confirm]').forEach(function (button) {
        button.addEventListener('click', function () {
            selectedForm = button.closest('form');
            document.getElementById('addressConfirmMessage').textContent = button.dataset.confirm;
            dialog.showModal();
        });
    });

    // Nút "Có": gửi form của nút vừa bấm
    document.getElementById('addressConfirmYes').addEventListener('click', function () {
        selectedForm.submit();
    });

    // Nút "Không" hoặc bấm ra ngoài popup
    document.getElementById('addressConfirmNo').addEventListener('click', function () {
        dialog.close();
    });

    dialog.addEventListener('click', function (event) {
        if (event.target === dialog) {
            dialog.close();
        }
    });

})();
