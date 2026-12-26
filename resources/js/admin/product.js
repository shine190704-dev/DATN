
document.addEventListener('DOMContentLoaded', function () {

    // =========================================
    // CẤU HÌNH TRANG QUẢN LÝ SẢN PHẨM
    // =========================================

    const configElement = document.getElementById('productPageConfig');

    if (!configElement) return;

    const productFilterForm = document.querySelector('.product-filter-form');
    productFilterForm?.querySelectorAll('select').forEach(function (select) {
        select.addEventListener('change', function () {
            productFilterForm.requestSubmit();
        });
    });

    const config = JSON.parse(configElement.dataset.config);

    const get = (id) => document.getElementById(id);


    // =========================================
    // KHAI BÁO CÁC THÀNH PHẦN
    // =========================================

    const productModal = get('productModal');
    const productForm = get('productForm');
    const productModalTitle = get('productModalTitle');

    const editingProductId = get('editingProductId');

    const productVariantList = get('productVariantList');
    const productVariantTemplate = get('productVariantTemplate');

    const productImageInput = get('productImageInput');
    const existingProductImages = get('existingProductImages');
    const newProductImages = get('newProductImages');

    const representativeImageId = get('representativeImageId');

    const productFormError = get('productFormError');
    const productModalLoading = get('productModalLoading');

    const saveProductButton = get('saveProductButton');
    const deleteProductButton = get('deleteProductButton');

    const productDeleteModal = get('productDeleteModal');
    const productDeleteError = get('productDeleteError');
    const confirmProductDelete = get('confirmProductDelete');

    const productNotification = get('productNotification');


    // =========================================
    // BIẾN QUẢN LÝ DỮ LIỆU
    // =========================================

    let currentProduct = null;

    let existingImages = [];
    let selectedFiles = [];
    let deletedImages = [];

    let previewUrls = [];

    let isSubmitting = false;
    let isDeleting = false;
    let isLoading = false;

    let requestVersion = 0;


    // =========================================
    // TẠO URL THEO ID
    // =========================================

    function buildUrl(url, id) {

        return url.replace('__ID__', encodeURIComponent(id));

    }


    // =========================================
    // HIỂN THỊ THÔNG BÁO
    // =========================================

    function showNotification(message, type = 'success') {

        productNotification.textContent = message;

        productNotification.classList.remove('success', 'error');

        productNotification.classList.add(type);

        productNotification.hidden = false;

    }


    // =========================================
    // HIỂN THỊ LỖI
    // =========================================

    function showError(element, message) {

        element.textContent = message;

        element.hidden = false;

    }

    function clearError(element) {

        element.textContent = '';

        element.hidden = true;

    }


    // =========================================
    // XỬ LÝ LỖI TỪ LARAVEL
    // =========================================

    function getErrorMessage(data) {

        if (data.errors) {

            return Object.values(data.errors)
                .flat()
                .join('\n');

        }

        return data.message || 'Đã xảy ra lỗi. Vui lòng thử lại.';

    }


    // =========================================
    // GỬI REQUEST AJAX
    // =========================================

    async function sendRequest(url, options = {}) {

        const response = await fetch(url, {

            ...options,

            headers: {

                'Accept': 'application/json',

                'X-Requested-With': 'XMLHttpRequest',

                'X-CSRF-TOKEN': config.csrfToken,

                ...(options.headers || {})

            }

        });

        let data;

        try {

            data = await response.json();

        } catch {

            throw new Error(
                'Không nhận được dữ liệu hợp lệ từ hệ thống.'
            );

        }

        if (!response.ok || data.success === false) {

            throw new Error(getErrorMessage(data));

        }

        return data;

    }


    // =========================================
    // MỞ VÀ ĐÓNG POPUP
    // =========================================

    function openModal(modal) {

        modal.hidden = false;

        modal.setAttribute('aria-hidden', 'false');

        document.body.style.overflow = 'hidden';

    }

    function closeModal(modal) {

        modal.hidden = true;

        modal.setAttribute('aria-hidden', 'true');

        if (productModal.hidden && (!productDeleteModal || productDeleteModal.hidden)) {

            document.body.style.overflow = '';

        }

    }


    // =========================================
    // GIẢI PHÓNG URL XEM TRƯỚC HÌNH ẢNH
    // =========================================

    function clearPreviewUrls() {

        previewUrls.forEach(function (url) {

            URL.revokeObjectURL(url);

        });

        previewUrls = [];

    }


    // =========================================
    // RESET FORM SẢN PHẨM
    // =========================================

    function resetProductForm() {

        productForm.reset();

        editingProductId.value = '';

        representativeImageId.value = '';

        currentProduct = null;

        existingImages = [];

        selectedFiles = [];

        deletedImages = [];

        clearPreviewUrls();

        productVariantList.innerHTML = '';

        existingProductImages.innerHTML = '';

        newProductImages.innerHTML = '';

        productImageInput.value = '';

        if (deleteProductButton) deleteProductButton.hidden = true;

        get('productStatus').value = 'ChuaMoBan';

        clearError(productFormError);

        productModalLoading.hidden = true;

        productForm.hidden = false;

        saveProductButton.disabled = false;

        saveProductButton.textContent = 'Lưu sản phẩm';

    }


    // =========================================
    // THÊM DÒNG BIẾN THỂ
    // =========================================

    function formatPrice(value) {
        const digits = String(value ?? '').replace(/\D/g, '').slice(0, 12);
        return digits ? Number(digits).toLocaleString('vi-VN') : '';
    }

    function addVariant(variant = {}) {

        const fragment = productVariantTemplate.content.cloneNode(true);

        const row = fragment.querySelector(
            '.product-variant-form-row'
        );

        row.querySelector('[data-field="BienTheID"]').value =
            variant.BienTheID ?? '';

        row.querySelector('[data-field="KichThuoc"]').value =
            variant.KichThuoc ?? '';

        row.querySelector('[data-field="MauSac"]').value =
            variant.MauSac ?? '';

        row.querySelector('[data-field="GiaBienThe"]').value =
            formatPrice(variant.GiaBienThe);

        const latestImportPrice = variant.last_import_detail?.GiaNhap;
        row.querySelector('[data-field="GiaNhapGanNhat"]').value = latestImportPrice == null
            ? ''
            : Number(latestImportPrice).toLocaleString('vi-VN');

        productVariantList.appendChild(fragment);

        updateVariantNames();

    }

    productVariantList.addEventListener('input', function (event) {
        const input = event.target;
        if (!input.matches('[data-field="GiaBienThe"]')) return;

        const cursor = input.selectionStart ?? input.value.length;
        const digitsBeforeCursor = input.value.slice(0, cursor).replace(/\D/g, '').length;
        input.value = formatPrice(input.value);

        let position = 0;
        let digitsSeen = 0;
        while (position < input.value.length && digitsSeen < digitsBeforeCursor) {
            if (/\d/.test(input.value[position])) digitsSeen++;
            position++;
        }
        input.setSelectionRange(position, position);
    });


    // =========================================
    // CẬP NHẬT NAME CHO CÁC BIẾN THỂ
    // =========================================

    function updateVariantNames() {

        const rows = productVariantList.querySelectorAll(
            '.product-variant-form-row'
        );

        rows.forEach(function (row, index) {

            row.querySelectorAll('[data-field]').forEach(function (input) {

                input.name =
                    `variants[${index}][${input.dataset.field}]`;

            });

        });

    }


    // =========================================
    // NÚT THÊM BIẾN THỂ
    // =========================================

    get('addProductVariant').addEventListener('click', function () {

        addVariant();

    });


    // =========================================
    // NÚT XÓA BIẾN THỂ
    // =========================================

    productVariantList.addEventListener('click', function (event) {

        const button = event.target.closest(
            '.product-remove-variant'
        );

        if (!button) return;

        const rows = productVariantList.querySelectorAll(
            '.product-variant-form-row'
        );

        if (rows.length <= 1) {

            showError(
                productFormError,
                'Sản phẩm phải có ít nhất một biến thể.'
            );

            return;

        }

        button.closest('.product-variant-form-row').remove();

        updateVariantNames();

        clearError(productFormError);

    });


    // =========================================
    // TẠO NÚT THAO TÁC HÌNH ẢNH
    // =========================================

    function createImageButton(className, text, title) {

        const button = document.createElement('button');

        button.type = 'button';

        button.className = className;

        button.textContent = text;

        button.title = title;

        button.setAttribute('aria-label', title);

        return button;

    }


    // =========================================
    // HIỂN THỊ HÌNH ẢNH ĐÃ LƯU
    // =========================================

    function renderExistingImages() {

        existingProductImages.innerHTML = '';

        existingImages.forEach(function (image) {

            const imageId = String(image.HinhAnhSanPhamID);

            const isRepresentative =
                representativeImageId.value === imageId;

            const item = document.createElement('div');

            item.className = 'product-image-item';

            if (isRepresentative) {

                item.classList.add('is-representative');

            }

            const img = document.createElement('img');

            img.src = config.imageBaseUrl.replace(/\/$/, '') +
                '/' + image.DuongDanAnh;

            img.alt = 'Hình ảnh sản phẩm';

            item.appendChild(img);


            // Nút xóa hình ảnh

            const removeButton = createImageButton(

                'product-image-remove',

                '×',

                'Xóa hình ảnh'

            );

            removeButton.addEventListener('click', function () {

                removeExistingImage(imageId);

            });

            item.appendChild(removeButton);


            // Nút chọn ảnh đại diện

            const representativeButton = createImageButton(

                'product-image-representative',

                isRepresentative ? 'Ảnh đại diện' : 'Chọn đại diện',

                'Chọn ảnh đại diện'

            );

            representativeButton.addEventListener('click', function () {

                representativeImageId.value = imageId;

                renderExistingImages();

                renderNewImages();

            });

            item.appendChild(representativeButton);

            existingProductImages.appendChild(item);

        });

    }


    // =========================================
    // XÓA HÌNH ẢNH ĐÃ LƯU
    // =========================================

    function removeExistingImage(imageId) {

        deletedImages.push(imageId);

        existingImages = existingImages.filter(function (image) {

            return String(image.HinhAnhSanPhamID) !== imageId;

        });

        // Nếu xóa ảnh đại diện thì chọn ảnh còn lại đầu tiên

        if (representativeImageId.value === imageId) {

            representativeImageId.value = existingImages.length > 0

                ? String(existingImages[0].HinhAnhSanPhamID)

                : '';

        }

        renderExistingImages();

        renderNewImages();

    }


    // =========================================
    // CHỌN HÌNH ẢNH MỚI
    // =========================================

    productImageInput.addEventListener('change', function () {

        clearError(productFormError);

        const files = Array.from(productImageInput.files);

        const allowedTypes = [

            'image/jpeg',

            'image/png',

            'image/webp'

        ];

        const maxSize = 5 * 1024 * 1024;

        for (const file of files) {

            if (!allowedTypes.includes(file.type)) {

                showError(

                    productFormError,

                    'Chỉ chấp nhận ảnh JPG, JPEG, PNG hoặc WEBP.'

                );

                productImageInput.value = '';

                return;

            }

            if (file.size > maxSize) {

                showError(

                    productFormError,

                    'Mỗi hình ảnh không được vượt quá 5MB.'

                );

                productImageInput.value = '';

                return;

            }

        }

        if (selectedFiles.length + files.length > 10) {

            showError(

                productFormError,

                'Chỉ được tải lên tối đa 10 hình ảnh mới mỗi lần lưu.'

            );

            productImageInput.value = '';

            return;

        }

        files.forEach(function (file) {

            const isDuplicate = selectedFiles.some(function (item) {

                return item.name === file.name

                    && item.size === file.size

                    && item.lastModified === file.lastModified;

            });

            if (!isDuplicate) {

                selectedFiles.push(file);

            }

        });

        productImageInput.value = '';

        renderNewImages();

    });


    // =========================================
    // HIỂN THỊ HÌNH ẢNH MỚI
    // =========================================

    function renderNewImages() {

        clearPreviewUrls();

        newProductImages.innerHTML = '';

        selectedFiles.forEach(function (file, index) {

            const item = document.createElement('div');

            item.className = 'product-image-item';

            const img = document.createElement('img');

            const previewUrl = URL.createObjectURL(file);

            previewUrls.push(previewUrl);

            img.src = previewUrl;

            img.alt = file.name;

            item.appendChild(img);


            // Xóa ảnh chưa tải lên

            const removeButton = createImageButton(

                'product-image-remove',

                '×',

                'Xóa hình ảnh'

            );

            removeButton.addEventListener('click', function () {

                selectedFiles.splice(index, 1);

                renderNewImages();

            });

            item.appendChild(removeButton);


            // Ảnh đầu tiên là ảnh đại diện nếu chưa có ảnh cũ

            if (existingImages.length === 0 && index === 0) {

                item.classList.add('is-representative');

                const label = document.createElement('span');

                label.className = 'product-image-representative';

                label.textContent = 'Ảnh đại diện';

                item.appendChild(label);

            }

            newProductImages.appendChild(item);

        });

    }


    // =========================================
    // MỞ POPUP THÊM SẢN PHẨM
    // =========================================

    get('openAddProduct').addEventListener('click', function () {

        requestVersion++;

        isLoading = false;

        resetProductForm();

        productModalTitle.textContent = 'THÊM SẢN PHẨM';

        addVariant();

        openModal(productModal);

    });


    // =========================================
    // ĐÓNG POPUP SẢN PHẨM
    // =========================================

    function closeProductForm() {

        if (isSubmitting || isDeleting) return;

        requestVersion++;

        isLoading = false;

        closeModal(productModal);

        resetProductForm();

    }

    get('closeProductModal').addEventListener(

        'click',

        closeProductForm

    );

    get('cancelProductForm').addEventListener(

        'click',

        closeProductForm

    );


    // =========================================
    // MỞ RỘNG / THU GỌN BIẾN THỂ
    // =========================================

    document.querySelectorAll('.product-expand-btn')

        .forEach(function (button) {

            button.addEventListener('click', function () {

                const productId = button.dataset.productId;

                const expanded =

                    button.getAttribute('aria-expanded') === 'true';

                document.querySelectorAll('.product-variant-row')

                    .forEach(function (row) {

                        if (row.dataset.parentId === productId) {

                            row.hidden = expanded;

                        }

                    });

                button.setAttribute(

                    'aria-expanded',

                    String(!expanded)

                );

                button.classList.toggle(

                    'expanded',

                    !expanded

                );

            });

        });


    // =========================================
    // MỞ POPUP SỬA SẢN PHẨM
    // =========================================

    document.querySelectorAll('.product-edit-btn')

        .forEach(function (button) {

            button.addEventListener('click', function () {

                openEditProduct(button.dataset.productId);

            });

        });


    async function openEditProduct(id) {

        const version = ++requestVersion;

        resetProductForm();

        isLoading = true;

        editingProductId.value = id;

        productModalTitle.textContent = 'CẬP NHẬT SẢN PHẨM';

        productModalLoading.hidden = false;

        productForm.hidden = true;

        openModal(productModal);

        try {

            const response = await sendRequest(

                buildUrl(config.showUrl, id)

            );

            // Bỏ qua request cũ nếu popup đã đóng

            if (version !== requestVersion) return;

            const { product, variants, images } = response.data;

            currentProduct = product;


            // Thông tin sản phẩm

            get('productName').value = product.TenSanPham ?? '';

            get('productCategory').value = product.DanhMucID ?? '';

            get('productBrand').value = product.ThuongHieuID ?? '';

            get('productSupplier').value = product.NhaCungCapID ?? '';

            get('productStatus').value = product.TrangThai ?? 'ChuaMoBan';

            get('productMaterial').value = product.ChatLieu ?? '';

            get('productDescription').value = product.MoTa ?? '';


            // Danh sách biến thể

            if (variants && variants.length > 0) {

                variants.forEach(function (variant) {

                    addVariant(variant);

                });

            } else {

                addVariant();

            }


            // Danh sách hình ảnh

            existingImages = images || [];

            const representative = existingImages.find(function (image) {

                return Number(image.AnhDaiDien) === 1;

            });

            representativeImageId.value = representative

                ? String(representative.HinhAnhSanPhamID)

                : existingImages.length > 0

                    ? String(existingImages[0].HinhAnhSanPhamID)

                    : '';

            renderExistingImages();

            if (deleteProductButton) deleteProductButton.hidden = false;

            productForm.hidden = false;

        } catch (error) {

            if (version !== requestVersion) return;

            productForm.hidden = false;

            saveProductButton.disabled = true;

            showError(productFormError, error.message);

        } finally {

            if (version === requestVersion) {

                productModalLoading.hidden = true;

                isLoading = false;

            }

        }

    }


    // =========================================
    // KIỂM TRA DỮ LIỆU TRƯỚC KHI LƯU
    // =========================================

    function validateProductForm() {

        const rows = productVariantList.querySelectorAll(

            '.product-variant-form-row'

        );

        const variantKeys = new Set();

        const status = get('productStatus').value;

        if (rows.length === 0) {

            throw new Error(

                'Sản phẩm phải có ít nhất một biến thể.'

            );

        }

        for (const row of rows) {

            const size = row.querySelector(

                '[data-field="KichThuoc"]'

            ).value.trim();

            const color = row.querySelector(

                '[data-field="MauSac"]'

            ).value.trim();

            const priceValue = row.querySelector(

                '[data-field="GiaBienThe"]'

            ).value.replace(/\D/g, '');

            const price = Number(priceValue);

            if (!size || !color) {

                throw new Error(

                    'Vui lòng nhập đầy đủ kích thước và màu sắc.'

                );

            }

            if (

                priceValue === '' ||

                !Number.isInteger(price) ||

                price < 0 ||

                price > 999999999999

            ) {

                throw new Error('Giá bán không hợp lệ.');

            }

            if (status === 'HoatDong' && price <= 0) {

                throw new Error(

                    'Biến thể phải có giá bán lớn hơn 0 khi mở bán.'

                );

            }

            const key = JSON.stringify([

                size.toLowerCase(),

                color.toLowerCase()

            ]);

            if (variantKeys.has(key)) {

                throw new Error(

                    'Không được tạo biến thể trùng màu sắc và kích thước.'

                );

            }

            variantKeys.add(key);

        }

        if (

            status === 'HoatDong' &&

            existingImages.length === 0 &&

            selectedFiles.length === 0

        ) {

            throw new Error(

                'Sản phẩm phải có hình ảnh trước khi mở bán.'

            );

        }

    }


    // =========================================
    // LƯU SẢN PHẨM
    // =========================================

    productForm.addEventListener('submit', async function (event) {

        event.preventDefault();

        if (isSubmitting || isLoading || isDeleting) return;

        clearError(productFormError);

        try {

            validateProductForm();

        } catch (error) {

            showError(productFormError, error.message);

            return;

        }

        isSubmitting = true;

        saveProductButton.disabled = true;

        saveProductButton.textContent = 'Đang lưu...';

        let success = false;

        try {

            updateVariantNames();

            const formData = new FormData(productForm);

            productVariantList.querySelectorAll('.product-variant-form-row').forEach(row => {
                const priceInput = row.querySelector('[data-field="GiaBienThe"]');
                formData.set(priceInput.name, priceInput.value.replace(/\D/g, ''));
                formData.delete(row.querySelector('[data-field="GiaNhapGanNhat"]').name);
            });

            const id = editingProductId.value;

            // Không gửi dữ liệu nổi bật thủ công

            formData.delete('NoiBat');

            // Ngày mở bán do Controller tự xử lý

            formData.delete('NgayMoBan');


            // Xóa dữ liệu ảnh mặc định của input

            formData.delete('images[]');


            // Thêm các ảnh mới được chọn

            selectedFiles.forEach(function (file) {

                formData.append('images[]', file);

            });


            // Thêm danh sách ảnh cần xóa

            deletedImages.forEach(function (imageId) {

                formData.append('deleted_images[]', imageId);

            });


            // Laravel Method Spoofing khi cập nhật

            let url = config.storeUrl;

            if (id) {

                formData.set('_method', 'PUT');

                url = buildUrl(config.updateUrl, id);

            }

            const response = await sendRequest(url, {

                method: 'POST',

                body: formData

            });

            success = true;

            sessionStorage.setItem(

                'productSuccessMessage',

                response.message || 'Lưu sản phẩm thành công.'

            );

            window.location.reload();

        } catch (error) {

            showError(productFormError, error.message);

        } finally {

            if (!success) {

                isSubmitting = false;

                saveProductButton.disabled = false;

                saveProductButton.textContent = 'Lưu sản phẩm';

            }

        }

    });


    // =========================================
    // MỞ POPUP XÁC NHẬN XÓA
    // =========================================

    // Blade chỉ dựng nút xóa cả sản phẩm cho Admin. Nếu nút vắng mặt, bỏ qua việc gắn sự kiện.
    deleteProductButton?.addEventListener('click', function () {

        if (!currentProduct || isSubmitting || isDeleting) return;

        get('deleteProductName').textContent =

            currentProduct.TenSanPham;

        clearError(productDeleteError);

        openModal(productDeleteModal);

    });


    // =========================================
    // ĐÓNG POPUP XÁC NHẬN XÓA
    // =========================================

    function closeDeleteModal() {

        if (isDeleting) return;

        closeModal(productDeleteModal);

        clearError(productDeleteError);

    }

    get('closeProductDeleteModal')?.addEventListener(

        'click',

        closeDeleteModal

    );

    get('cancelProductDelete')?.addEventListener(

        'click',

        closeDeleteModal

    );


    // =========================================
    // XÁC NHẬN XÓA SẢN PHẨM
    // =========================================

    confirmProductDelete?.addEventListener('click', async function () {

        if (!currentProduct || isDeleting || isSubmitting) return;

        isDeleting = true;

        confirmProductDelete.disabled = true;

        confirmProductDelete.textContent = 'Đang xóa...';

        clearError(productDeleteError);

        let success = false;

        try {

            const response = await sendRequest(

                buildUrl(

                    config.destroyUrl,

                    currentProduct.SanPhamID

                ),

                {

                    method: 'DELETE'

                }

            );

            success = true;

            sessionStorage.setItem(

                'productSuccessMessage',

                response.message || 'Xóa sản phẩm thành công.'

            );

            window.location.reload();

        } catch (error) {

            showError(productDeleteError, error.message);

        } finally {

            if (!success) {

                isDeleting = false;

                confirmProductDelete.disabled = false;

                confirmProductDelete.textContent = 'Xóa sản phẩm';

            }

        }

    });


    // =========================================
    // ĐÓNG POPUP BẰNG PHÍM ESC
    // =========================================

    document.addEventListener('keydown', function (event) {

        if (event.key !== 'Escape') return;

        if (productDeleteModal && !productDeleteModal.hidden) {

            closeDeleteModal();

        } else if (!productModal.hidden) {

            closeProductForm();

        }

    });


    // =========================================
    // HIỂN THỊ THÔNG BÁO SAU KHI TẢI LẠI TRANG
    // =========================================

    const successMessage = sessionStorage.getItem(

        'productSuccessMessage'

    );

    if (successMessage) {

        showNotification(successMessage, 'success');

        sessionStorage.removeItem('productSuccessMessage');

        setTimeout(function () {

            productNotification.hidden = true;

        }, 4000);

    }

});
