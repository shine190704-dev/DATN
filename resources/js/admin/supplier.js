/* ========================================
   QUẢN LÝ NHÀ CUNG CẤP - DOLLIE
======================================== */

/* Lấy cấu hình từ Blade */

const cfg = (() => {
    const configNode = document.getElementById('supplierPageConfig');
    const raw = configNode?.dataset?.config;

    if (!raw) return {};

    try {
        return JSON.parse(raw);
    } catch (error) {
        console.warn('Supplier config parse failed:', error);
        return {};
    }
})();

const $ = (id) => document.getElementById(id);


/* ========================================
   KHAI BÁO CÁC THÀNH PHẦN
======================================== */

const supplierModal = $('supplierModal');
const supplierForm = $('supplierForm');
const supplierTitle = $('supplierModalTitle');
const supplierId = $('supplierId');

const supplierDeleteModal = $('supplierDeleteModal');
const deleteSupplierForm = $('deleteSupplierForm');
const deleteSupplierName = $('deleteSupplierName');

const supplierFormMessage = $('supplierFormMessage');
const supplierDeleteMessage = $('supplierDeleteMessage');

const btnSaveSupplier = $('btnSaveSupplier');
const btnConfirmDeleteSupplier = $('btnConfirmDeleteSupplier');

const fields = [
    'TenNhaCungCap',
    'SoDienThoai',
    'Email',
    'DiaChi'
];

let currentDeleteId = null;
let lastFocused = null;
let isSaving = false;
let isDeleting = false;
let editRequestId = 0;


/* ========================================
   HÀM HỖ TRỢ
======================================== */

function buildUrl(template, id) {
    return String(template).replace(
        '__ID__',
        encodeURIComponent(id)
    );
}

function setOpen(modal, open) {
    if (!modal) return;

    modal.hidden = !open;

    modal.classList.toggle('is-open', open);

    modal.setAttribute(
        'aria-hidden',
        String(!open)
    );
}

function showMessage(element, message) {
    if (!element) return;

    element.textContent = message;
    element.hidden = false;
}

function clearMessage(element) {
    if (!element) return;

    element.textContent = '';
    element.hidden = true;
}


/* ========================================
   XỬ LÝ LỖI FORM
======================================== */

function clearErrors() {
    supplierForm
        ?.querySelectorAll('.supplier-error')
        .forEach((element) => {
            element.textContent = '';
        });

    clearMessage(supplierFormMessage);
}

function showValidationErrors(errors) {
    let hasFieldError = false;

    Object.entries(errors || {}).forEach(([field, messages]) => {

        const element = Array.from(
            supplierForm.querySelectorAll('[data-error]')
        ).find(item => item.dataset.error === field);

        if (element) {
            element.textContent = Array.isArray(messages)
                ? messages[0]
                : messages;

            hasFieldError = true;
        }
    });

    if (!hasFieldError) {
        showMessage(
            supplierFormMessage,
            'Vui lòng kiểm tra lại thông tin nhà cung cấp.'
        );
    }
}


/* ========================================
   GỬI REQUEST ĐẾN CONTROLLER
======================================== */

async function sendRequest(url, options = {}) {

    const response = await fetch(url, {
        ...options,

        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': cfg.csrfToken,
            'X-Requested-With': 'XMLHttpRequest',
            ...(options.headers || {})
        }
    });

    let data;

    try {
        data = await response.json();
    } catch {
        data = {};
    }

    return {
        response,
        data
    };
}

function getErrorMessage(response, data) {

    if (response.status === 419) {
        return 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang.';
    }

    if (response.status === 401 || response.status === 403) {
        return 'Bạn không có quyền thực hiện thao tác này.';
    }

    if (response.status === 404) {
        return 'Không tìm thấy nhà cung cấp.';
    }

    if (response.status >= 500) {
        return 'Hệ thống xảy ra lỗi. Vui lòng thử lại.';
    }

    return data.message || 'Thao tác không thành công.';
}


/* ========================================
   THÔNG BÁO THÀNH CÔNG
======================================== */

function reloadWithSuccess(message) {

    try {
        sessionStorage.setItem(
            'supplierSuccessMessage',
            message
        );
    } catch {
        // Vẫn tải lại trang nếu sessionStorage không khả dụng
    }

    window.location.reload();
}

function showSuccessAfterReload() {

    try {
        const message = sessionStorage.getItem(
            'supplierSuccessMessage'
        );

        if (!message) return;

        const successElement = $('supplierSuccess');

        if (successElement) {
            showMessage(successElement, message);

            setTimeout(() => {
                clearMessage(successElement);
            }, 3500);
        }

        sessionStorage.removeItem(
            'supplierSuccessMessage'
        );

    } catch {
        // Không ảnh hưởng đến các chức năng chính
    }
}


/* ========================================
   MỞ POPUP THÊM NHÀ CUNG CẤP
======================================== */

function openCreateModal() {

    if (!supplierModal || !supplierForm || isSaving) {
        return;
    }

    editRequestId++;

    lastFocused = document.activeElement;

    supplierForm.reset();

    clearErrors();

    supplierId.value = '';

    supplierForm.action = cfg.storeUrl;

    supplierTitle.textContent = 'THÊM NHÀ CUNG CẤP';

    btnSaveSupplier.textContent = 'Lưu nhà cung cấp';
    btnSaveSupplier.disabled = false;

    setOpen(supplierModal, true);

    $('TenNhaCungCap')?.focus();
}


/* ========================================
   MỞ POPUP SỬA NHÀ CUNG CẤP
======================================== */

async function openEditModal(id) {

    if (!supplierModal || !supplierForm || isSaving) {
        return;
    }

    const requestId = ++editRequestId;

    lastFocused = document.activeElement;

    supplierForm.reset();

    clearErrors();

    supplierId.value = id;

    supplierForm.action = buildUrl(
        cfg.updateUrl,
        id
    );

    supplierTitle.textContent = 'SỬA NHÀ CUNG CẤP';

    btnSaveSupplier.textContent = 'Đang tải...';
    btnSaveSupplier.disabled = true;

    setOpen(supplierModal, true);

    try {

        const { response, data } = await sendRequest(
            buildUrl(cfg.showUrl, id)
        );

        // Bỏ qua request cũ nếu popup đã đóng
        // hoặc người dùng đã chọn nhà cung cấp khác

        if (requestId !== editRequestId) return;

        if (!response.ok || !data.success || !data.data) {

            showMessage(
                supplierFormMessage,
                getErrorMessage(response, data)
            );

            btnSaveSupplier.textContent = 'Lưu thay đổi';

            return;
        }

        const supplier = data.data;

        fields.forEach((field) => {

            const input = $(field);

            if (input) {
                input.value = supplier[field] ?? '';
            }

        });

        btnSaveSupplier.textContent = 'Lưu thay đổi';
        btnSaveSupplier.disabled = false;

        $('TenNhaCungCap')?.focus();

    } catch (error) {

        if (requestId !== editRequestId) return;

        console.error(error);

        showMessage(
            supplierFormMessage,
            'Không thể tải thông tin nhà cung cấp.'
        );

        btnSaveSupplier.textContent = 'Lưu thay đổi';
    }
}


/* ========================================
   ĐÓNG POPUP THÊM / SỬA
======================================== */

function closeSupplierModal() {

    if (isSaving) return;

    editRequestId++;

    setOpen(supplierModal, false);

    supplierForm?.reset();

    clearErrors();

    lastFocused?.focus?.();
}


/* ========================================
   LƯU NHÀ CUNG CẤP
======================================== */

async function saveSupplier(event) {

    event.preventDefault();

    if (isSaving || btnSaveSupplier.disabled) return;

    clearErrors();

    const id = supplierId.value;

    const isEdit = id !== '';

    const formData = new FormData(supplierForm);

    // Laravel Method Spoofing
    if (isEdit) {
        formData.set('_method', 'PUT');
    }

    const url = isEdit
        ? buildUrl(cfg.updateUrl, id)
        : cfg.storeUrl;

    isSaving = true;

    btnSaveSupplier.disabled = true;
    btnSaveSupplier.textContent = 'Đang lưu...';

    try {

        const { response, data } = await sendRequest(url, {
            method: 'POST',
            body: formData
        });

        // Lỗi kiểm tra dữ liệu từ Laravel
        if (response.status === 422 && data.errors) {

            showValidationErrors(data.errors);

            return;
        }

        if (!response.ok || !data.success) {

            showMessage(
                supplierFormMessage,
                getErrorMessage(response, data)
            );

            return;
        }

        reloadWithSuccess(
            data.message || (
                isEdit
                    ? 'Cập nhật nhà cung cấp thành công.'
                    : 'Thêm nhà cung cấp thành công.'
            )
        );

    } catch (error) {

        console.error(error);

        showMessage(
            supplierFormMessage,
            'Không thể kết nối đến hệ thống. Vui lòng thử lại.'
        );

    } finally {

        isSaving = false;

        btnSaveSupplier.disabled = false;

        btnSaveSupplier.textContent = isEdit
            ? 'Lưu thay đổi'
            : 'Lưu nhà cung cấp';
    }
}


/* ========================================
   MỞ POPUP XÁC NHẬN XÓA
======================================== */

function openDeleteModal(id, name) {

    if (isDeleting) return;

    lastFocused = document.activeElement;

    currentDeleteId = id;

    deleteSupplierName.textContent = name || '';

    deleteSupplierForm.action = buildUrl(
        cfg.deleteUrl,
        id
    );

    clearMessage(supplierDeleteMessage);

    btnConfirmDeleteSupplier.disabled = false;

    btnConfirmDeleteSupplier.textContent = 'Xác nhận xóa';

    setOpen(supplierDeleteModal, true);
}


/* ========================================
   ĐÓNG POPUP XÓA
======================================== */

function closeDeleteModal() {

    if (isDeleting) return;

    currentDeleteId = null;

    clearMessage(supplierDeleteMessage);

    setOpen(supplierDeleteModal, false);

    lastFocused?.focus?.();
}


/* ========================================
   XÓA NHÀ CUNG CẤP
======================================== */

async function deleteSupplier(event) {

    event.preventDefault();

    if (isDeleting || !currentDeleteId) return;

    clearMessage(supplierDeleteMessage);

    isDeleting = true;

    btnConfirmDeleteSupplier.disabled = true;

    btnConfirmDeleteSupplier.textContent = 'Đang xóa...';

    try {

        const { response, data } = await sendRequest(
            buildUrl(cfg.deleteUrl, currentDeleteId),
            {
                method: 'DELETE'
            }
        );

        if (!response.ok || !data.success) {

            showMessage(
                supplierDeleteMessage,
                getErrorMessage(response, data)
            );

            return;
        }

        reloadWithSuccess(
            data.message || 'Xóa nhà cung cấp thành công.'
        );

    } catch (error) {

        console.error(error);

        showMessage(
            supplierDeleteMessage,
            'Không thể xóa nhà cung cấp. Vui lòng thử lại.'
        );

    } finally {

        isDeleting = false;

        btnConfirmDeleteSupplier.disabled = false;

        btnConfirmDeleteSupplier.textContent = 'Xác nhận xóa';
    }
}


/* ========================================
   KHỞI TẠO CÁC SỰ KIỆN
======================================== */

function initSupplierHandlers() {

    if (!supplierModal || !supplierForm) return;

    // Nút thêm nhà cung cấp

    $('btnAddSupplier')?.addEventListener(
        'click',
        openCreateModal
    );

    // Nút đóng và hủy popup thêm / sửa

    $('btnCloseSupplierModal')?.addEventListener(
        'click',
        closeSupplierModal
    );

    $('btnCancelSupplier')?.addEventListener(
        'click',
        closeSupplierModal
    );

    // Nút đóng và hủy popup xóa

    $('btnCloseDeleteSupplier')?.addEventListener(
        'click',
        closeDeleteModal
    );

    $('btnCancelDeleteSupplier')?.addEventListener(
        'click',
        closeDeleteModal
    );

    // Nút sửa và xóa trong bảng

    document.addEventListener('click', (event) => {

        const button = event.target.closest(
            '[data-supplier-action]'
        );

        if (!button) return;

        const {
            supplierAction,
            supplierId: id,
            supplierName: name
        } = button.dataset;

        if (supplierAction === 'edit') {

            openEditModal(id);

        } else if (supplierAction === 'delete') {

            openDeleteModal(id, name);
        }
    });

    // Submit form thêm / sửa

    supplierForm.addEventListener(
        'submit',
        saveSupplier
    );

    // Submit form xóa

    deleteSupplierForm?.addEventListener(
        'submit',
        deleteSupplier
    );

    // Đóng popup khi nhấn bên ngoài

    supplierModal.addEventListener('click', (event) => {

        if (event.target === supplierModal) {
            closeSupplierModal();
        }
    });

    supplierDeleteModal?.addEventListener('click', (event) => {

        if (event.target === supplierDeleteModal) {
            closeDeleteModal();
        }
    });

    // Đóng popup bằng phím Escape

    document.addEventListener('keydown', (event) => {

        if (event.key !== 'Escape') return;

        if (supplierModal.classList.contains('is-open')) {
            closeSupplierModal();
        }

        if (
            supplierDeleteModal?.classList.contains('is-open')
        ) {
            closeDeleteModal();
        }
    });

    // Xóa thông báo lỗi khi người dùng nhập lại

    $('SoDienThoai')?.addEventListener('input', (event) => {
        const input = event.currentTarget;
        input.value = input.value.replace(/\D/g, '').slice(0, 15);
    });

    fields.forEach((field) => {

        $(field)?.addEventListener('input', () => {

            const errorElement = supplierForm.querySelector(
                `[data-error="${field}"]`
            );

            if (errorElement) {
                errorElement.textContent = '';
            }
        });
    });

    // Hiển thị thông báo sau khi tải lại trang

    showSuccessAfterReload();
}


/* ========================================
   CHẠY KHI TRANG ĐÃ SẴN SÀNG
======================================== */

if (document.readyState === 'loading') {

    document.addEventListener(
        'DOMContentLoaded',
        initSupplierHandlers,
        { once: true }
    );

} else {

    initSupplierHandlers();
}
