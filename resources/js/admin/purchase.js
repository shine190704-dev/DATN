document.addEventListener('DOMContentLoaded', () => {

    const $ = id => document.getElementById(id);

    const success = $('purchaseSuccess');
    if (success) {
        success.querySelector('button').addEventListener('click', () => success.remove());
        setTimeout(() => success.remove(), 4000);
    }

    const data = JSON.parse($('purchaseData').textContent);
    const products = data.products || [];

    const modal = $('purchaseModal');
    const detailModal = $('purchaseDetailModal');
    const confirmModal = $('purchaseConfirmModal');

    const supplier = $('purchaseSupplier');
    const product = $('purchaseProduct');
    const variant = $('purchaseVariant');
    const quantity = $('purchaseQuantity');
    const cost = $('purchaseCost');

    const submitBtn = $('submitPurchase');

    let items = [];
    let selectedSupplier = '';
    let submitting = false;

    const money = value =>
        Number(value || 0).toLocaleString('vi-VN') + 'đ';

    const parseAmount = value => Number(String(value ?? '').replace(/\D/g, '') || 0);
    const formatAmount = value => Number(value || 0).toLocaleString('vi-VN');

    // Chống chèn HTML từ dữ liệu nhập
    const escape = value => String(value ?? '').replace(
        /[&<>"']/g,
        char => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#39;'
        })[char]
    );

    function showError(message = '') {
        $('purchaseError').textContent = message;
        $('purchaseError').hidden = !message;
    }

    function productType() {
        return document.querySelector(
            'input[name="productType"]:checked'
        ).value;
    }

    // Mở và đóng popup
    $('openPurchaseModal').addEventListener('click', () => {
        showError();
        modal.showModal();
    });

    document.querySelectorAll('[data-close]').forEach(button => {
        button.addEventListener('click', () => {
            if (submitting) return;
            $(button.dataset.close).close();
        });
    });

    modal.addEventListener('cancel', event => {
        if (submitting) event.preventDefault();
    });

    // Lọc sản phẩm theo nhà cung cấp
    function loadProducts() {
        product.innerHTML = '<option value="">Chọn sản phẩm</option>';
        variant.innerHTML = '<option value="">Chọn biến thể</option>';

        $('purchaseStock').value = 0;

        products.filter(item =>
            String(item.NhaCungCapID) === supplier.value
        ).forEach(item => {
            product.add(new Option(
                item.TenSanPham,
                item.SanPhamID
            ));
        });
    }

    supplier.addEventListener('change', () => {

        if (items.length && !confirm(
            'Đổi nhà cung cấp sẽ xóa danh sách hàng đang nhập. Tiếp tục?'
        )) {
            supplier.value = selectedSupplier;
            return;
        }

        selectedSupplier = supplier.value;
        items = [];

        loadProducts();
        renderItems();
        showError();
    });

    // Lấy sản phẩm và biến thể đang chọn
    function getProduct() {
        return products.find(item =>
            String(item.SanPhamID) === product.value
        );
    }

    function getVariant() {
        return (getProduct()?.bien_thes || []).find(item =>
            String(item.BienTheID) === variant.value
        );
    }

    // Hiển thị biến thể
    product.addEventListener('change', () => {

        variant.innerHTML = '<option value="">Chọn biến thể</option>';
        $('purchaseStock').value = 0;

        (getProduct()?.bien_thes || []).forEach(item => {
            variant.add(new Option(
                `${item.MauSac} - ${item.KichThuoc}`,
                item.BienTheID
            ));
        });
    });

    variant.addEventListener('change', () => {
        const item = getVariant();

        $('purchaseStock').value = item?.SoLuong || 0;
        const lastImportPrice = item?.last_import_detail?.GiaNhap;
        cost.value = lastImportPrice ? formatAmount(lastImportPrice) : '';

        calculateAmount();
    });

    // Chuyển đổi sản phẩm hiện có / sản phẩm mới
    document.querySelectorAll('input[name="productType"]')
        .forEach(input => {
            input.addEventListener('change', () => {

                const isNew = productType() === 'new';

                $('existingProductFields').hidden = isNew;
                $('newProductFields').hidden = !isNew;

                quantity.value = 1;
                cost.value = '';

                calculateAmount();
                showError();
            });
        });

    // Tính thành tiền
    function calculateAmount() {
        $('purchaseAmount').value = money(
            Number(quantity.value) * parseAmount(cost.value)
        );
    }

    quantity.addEventListener('input', calculateAmount);

    // Tự thêm dấu chấm ngăn cách khi gõ giá nhập, giữ nguyên vị trí con trỏ
    cost.addEventListener('input', () => {
        const digitsBeforeCursor = cost.value.slice(0, cost.selectionStart).replace(/\D/g, '').length;
        const amount = parseAmount(cost.value);
        cost.value = amount ? formatAmount(amount) : '';

        let position = 0;
        let digitsSeen = 0;
        while (position < cost.value.length && digitsSeen < digitsBeforeCursor) {
            if (/\d/.test(cost.value[position])) digitsSeen++;
            position++;
        }
        cost.setSelectionRange(position, position);

        calculateAmount();
    });

    // Thêm hàng vào danh sách
    $('addPurchaseItem').addEventListener('click', () => {

        showError();

        if (!supplier.value) {
            return showError('Vui lòng chọn nhà cung cấp.');
        }

        const qty = Number(quantity.value);
        const price = parseAmount(cost.value);

        if (!Number.isSafeInteger(qty) || qty < 1 || qty > 1000000) {
            return showError('Số lượng nhập không hợp lệ.');
        }

        if (!Number.isSafeInteger(price) || price < 1 ||
            price > 999999999999) {
            return showError('Giá nhập không hợp lệ.');
        }

        if (!Number.isSafeInteger(qty * price) ||
            qty * price > 99999999999999) {
            return showError('Thành tiền vượt giới hạn cho phép.');
        }

        let item;

        if (productType() === 'existing') {

            const p = getProduct();
            const v = getVariant();

            if (!p || !v) {
                return showError('Vui lòng chọn sản phẩm và biến thể.');
            }

            item = {
                type: 'existing',
                BienTheID: v.BienTheID,
                TenSanPham: p.TenSanPham,
                MauSac: v.MauSac,
                KichThuoc: v.KichThuoc,
                SoLuongNhap: qty,
                GiaNhap: price
            };

        } else {

            item = {
                type: 'new',
                TenSanPham: $('newProductName').value.trim(),
                DanhMucID: $('newProductCategory').value,
                ThuongHieuID: $('newProductBrand').value,
                MauSac: $('newProductColor').value.trim(),
                KichThuoc: $('newProductSize').value.trim(),
                SoLuongNhap: qty,
                GiaNhap: price
            };

            if (!item.TenSanPham || !item.DanhMucID ||
                !item.ThuongHieuID || !item.MauSac ||
                !item.KichThuoc) {
                return showError('Vui lòng nhập đầy đủ thông tin sản phẩm mới.');
            }
        }

        // Không thêm trùng biến thể
        const duplicate = items.some(old => {

            if (old.type !== item.type) return false;

            if (item.type === 'existing') {
                return old.BienTheID === item.BienTheID;
            }

            return ['TenSanPham', 'DanhMucID', 'ThuongHieuID',
                    'MauSac', 'KichThuoc'].every(key =>
                String(old[key]).toLowerCase() ===
                String(item[key]).toLowerCase()
            );
        });

        if (duplicate) {
            return showError(
                'Biến thể đã có trong danh sách. Hãy xóa dòng cũ nếu muốn nhập lại.'
            );
        }

        const total = items.reduce((sum, row) =>
            sum + row.SoLuongNhap * row.GiaNhap, 0
        ) + qty * price;

        if (total > 99999999999999) {
            return showError('Tổng tiền phiếu nhập vượt giới hạn.');
        }

        items.push(item);

        quantity.value = 1;
        cost.value = '';

        calculateAmount();
        renderItems();
    });

    // Hiển thị danh sách hàng nhập
    function renderItems() {

        $('purchaseItems').innerHTML = items.length
            ? items.map((item, index) => `
                <tr>
                    <td>${index + 1}</td>
                    <td>
                        ${escape(item.TenSanPham)}
                        ${item.type === 'new' ? '<small>(Mới)</small>' : ''}
                    </td>
                    <td>
                        ${escape(item.MauSac)} -
                        ${escape(item.KichThuoc)}
                    </td>
                    <td>${item.SoLuongNhap}</td>
                    <td>${money(item.GiaNhap)}</td>
                    <td>${money(item.SoLuongNhap * item.GiaNhap)}</td>
                    <td>
                        <button type="button"
                                class="purchase-remove-btn"
                                data-remove="${index}">
                            Xóa
                        </button>
                    </td>
                </tr>
            `).join('')
            : `<tr>
                <td colspan="7" class="purchase-empty">
                    Chưa có hàng nhập.
                </td>
               </tr>`;

        $('purchaseTotalQty').textContent = items.reduce(
            (sum, item) => sum + item.SoLuongNhap, 0
        ).toLocaleString('vi-VN');

        $('purchaseTotalCost').textContent = money(items.reduce(
            (sum, item) => sum + item.SoLuongNhap * item.GiaNhap, 0
        ));
    }

    // Xóa dòng hàng chưa xác nhận nhập
    $('purchaseItems').addEventListener('click', event => {

        const button = event.target.closest('[data-remove]');

        if (!button || submitting) return;

        items.splice(Number(button.dataset.remove), 1);
        renderItems();
    });

    // Mở xác nhận sau khi kiểm tra thông tin nhập hàng
    submitBtn.addEventListener('click', () => {
        if (submitting || confirmModal.open) return;

        showError();
        if (!supplier.value || !items.length) {
            return showError('Vui lòng chọn nhà cung cấp và thêm hàng nhập.');
        }

        confirmModal.returnValue = '';
        confirmModal.showModal();
    });

    // Chỉ gửi yêu cầu khi Admin chọn Xác nhận
    confirmModal.addEventListener('close', async () => {
        if (confirmModal.returnValue !== 'confirm' || submitting) return;

        submitting = true;
        submitBtn.disabled = true;
        submitBtn.textContent = 'Đang nhập hàng...';

        try {

            const response = await fetch(data.storeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': data.csrfToken
                },
                body: JSON.stringify({
                    requestId: data.requestId,
                    NhaCungCapID: supplier.value,
                    GhiChu: $('purchaseNote').value.trim(),
                    items: items
                })
            });

            const result = await response.json().catch(() => ({}));

            if (!response.ok || !result.success) {
                throw new Error(
                    response.status < 500 && result.message
                        ? result.message
                        : 'Không thể nhập hàng. Vui lòng thử lại.'
                );
            }

            window.location.reload();

        } catch (error) {

            showError(error.message);
            submitting = false;
            submitBtn.disabled = false;
            submitBtn.textContent = 'Nhập hàng';
        }
    });

    // Xem chi tiết phiếu nhập
    document.querySelectorAll('.purchase-view-btn')
        .forEach(button => {

            button.addEventListener('click', async () => {

                const content = $('purchaseDetailContent');

                content.textContent = 'Đang tải dữ liệu...';
                detailModal.showModal();

                try {

                    const response = await fetch(
                        `${data.detailUrl}/${encodeURIComponent(button.dataset.id)}`,
                        {
                            headers: {
                                'Accept': 'application/json'
                            }
                        }
                    );

                    const result = await response.json();

                    if (!response.ok) {
                        throw new Error(
                            result.message || 'Không thể tải phiếu nhập.'
                        );
                    }

                    const receipt = result.phieuNhap;
                    const totalQuantity = receipt.chiTiets.reduce(
                        (total, item) => total + Number(item.SoLuongNhap || 0),
                        0
                    );

                    content.innerHTML = `
                        <div class="purchase-detail-info">
                            <div class="purchase-detail-field">
                                <span>Mã phiếu nhập</span>
                                <strong>${escape(receipt.MaPhieuNhapHang)}</strong>
                            </div>
                            <div class="purchase-detail-field">
                                <span>Nhà cung cấp</span>
                                <strong>${escape(receipt.TenNhaCungCap)}</strong>
                            </div>
                            <div class="purchase-detail-field">
                                <span>Người nhập</span>
                                <strong>${escape(receipt.NguoiNhap)}</strong>
                            </div>
                            <div class="purchase-detail-field">
                                <span>Thời gian nhập</span>
                                <strong>${escape(receipt.NgayNhapHang)}</strong>
                            </div>
                        </div>

                        <div class="purchase-detail-stats">
                            <div><strong>${receipt.chiTiets.length}</strong><span>Dòng sản phẩm</span></div>
                            <div><strong>${totalQuantity}</strong><span>Tổng số lượng nhập</span></div>
                            <div><strong>Đã nhập kho</strong><span>Trạng thái phiếu</span></div>
                        </div>

                        <section class="purchase-detail-section">
                            <div class="purchase-detail-section-title">
                                <h3>Danh sách hàng nhập</h3>
                            </div>
                            <div class="purchase-table-wrapper">
                                <table class="purchase-table purchase-detail-table">
                                    <thead>
                                        <tr>
                                            <th>STT</th>
                                            <th>Sản phẩm</th>
                                            <th>Biến thể</th>
                                            <th>Số lượng</th>
                                            <th>Giá nhập</th>
                                            <th>Thành tiền</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        ${receipt.chiTiets.map((item, index) => `
                                            <tr>
                                                <td>${index + 1}</td>
                                                <td class="purchase-detail-product">${escape(item.TenSanPham)}</td>
                                                <td>${escape(item.MauSac)} - ${escape(item.KichThuoc)}</td>
                                                <td>${escape(item.SoLuongNhap)}</td>
                                                <td>${money(item.GiaNhap)}</td>
                                                <td class="purchase-detail-line-total">${money(item.ThanhTien)}</td>
                                            </tr>
                                        `).join('')}
                                    </tbody>
                                </table>
                            </div>
                        </section>

                        <div class="purchase-detail-note">
                            <strong>Ghi chú phiếu nhập</strong>
                            <p>${escape(receipt.GhiChu || 'Không có ghi chú cho phiếu nhập này.')}</p>
                        </div>

                        <div class="purchase-total">
                            <div>
                                <span>Tổng giá trị phiếu nhập</span>
                                <small>Đã gồm toàn bộ ${totalQuantity} sản phẩm</small>
                            </div>
                            <strong>${money(receipt.TongTien)}</strong>
                        </div>
                    `;

                } catch (error) {

                    content.textContent = error.message;
                }
            });
        });

    loadProducts();
    renderItems();
});
