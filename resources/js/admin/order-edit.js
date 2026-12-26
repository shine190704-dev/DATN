// Sửa đơn COD ngay trong khung chi tiết đơn hàng.
document.addEventListener('DOMContentLoaded', () => {
    const open = document.getElementById('editCodOrderOpen');
    if (!open) return;

    const config = JSON.parse(document.getElementById('orderPageConfig').dataset.config);
    const content = document.getElementById('orderModalContent');
    const form = document.getElementById('editCodForm');
    const itemsEl = document.getElementById('editCodItems');
    const messageEl = document.getElementById('editCodMessage');
    const searchEl = document.getElementById('editCodSearch');
    const results = document.getElementById('editCodResults');
    const save = document.getElementById('editCodSave');
    const cancel = document.getElementById('editCodCancel');
    const totalIds = ['orderSubtotal', 'orderShippingFee', 'orderDiscount', 'orderGrandTotal'];

    let detail = null;
    let items = [];
    let token = '';
    let editing = false;
    let dirty = false;
    let saving = false;
    let previewTimer = null;
    let previewVersion = 0;
    let searchTimer = null;
    let searchVersion = 0;
    let originalTotals = [];

    const money = amount => Number(amount).toLocaleString('vi-VN') + 'đ';

    function message(text = '', isError = false) {
        messageEl.textContent = text;
        messageEl.classList.toggle('is-error', isError);
        messageEl.hidden = !text;
    }

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function makeButton(className, text, label, action) {
        const button = element('button', className, text);
        button.type = 'button';
        button.setAttribute('aria-label', label);
        button.addEventListener('click', action);
        return button;
    }

    function makeImage(item) {
        const image = element('img', 'order-product-image');
        const url = detail.imageUrl(item.image);
        image.alt = item.name;
        image.hidden = !url;
        image.addEventListener('error', () => { image.hidden = true; });
        if (url) image.src = url;
        return image;
    }

    async function request(url, options = {}) {
        const response = await fetch(url, { ...options, headers: {
            Accept: 'application/json', 'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
        } });
        const data = await response.json().catch(() => ({}));
        if (!response.ok) throw new Error(Object.values(data.errors || {}).flat()[0] || data.message || 'Không thể xử lý yêu cầu.');
        return data.data;
    }

    function setEditing(value) {
        editing = value;
        content.querySelectorAll('[data-order-view]').forEach(node => { node.hidden = value; });
        content.querySelectorAll('[data-order-edit]').forEach(node => { node.hidden = !value; });
        document.getElementById('editCodPromotion').hidden = !value || !detail?.order.MaGiamGiaID;
        clearTimeout(previewTimer);
        clearTimeout(searchTimer);
        previewVersion++;
        searchVersion++;
        token = '';
        dirty = false;
        save.disabled = true;
        results.replaceChildren();
        message();
    }

    function validationMessage() {
        const fields = form.elements;
        if (!fields.TenNguoiNhan.value.trim()) return 'Vui lòng nhập tên người nhận.';
        if (!/^0[0-9]{9}$/.test(fields.SoDienThoaiNguoiNhan.value.trim())) return 'Số điện thoại phải có 10 chữ số và bắt đầu bằng số 0.';
        if (!fields.DiaChi.value.trim()) return 'Vui lòng nhập địa chỉ nhận hàng.';
        if (!fields.ThanhPho.value) return 'Vui lòng chọn tỉnh/thành phố.';
        if (!items.length) return 'Đơn hàng phải có ít nhất một sản phẩm.';
        if (items.some(item => !item.id)) return 'Đơn hàng cũ thiếu thông tin biến thể nên không thể chỉnh sửa.';
        if (items.some(item => !Number.isInteger(item.quantity) || item.quantity < 1 || item.quantity > 10000)) return 'Số lượng sản phẩm không hợp lệ.';
        return '';
    }

    function send(preview) {
        const fields = form.elements;
        return request(config.editUrl.replace('__ID__', detail.order.DonHangID), { method: 'POST', body: JSON.stringify({
            TenNguoiNhan: fields.TenNguoiNhan.value.trim(),
            SoDienThoaiNguoiNhan: fields.SoDienThoaiNguoiNhan.value.trim(),
            DiaChi: fields.DiaChi.value.trim(),
            ThanhPho: fields.ThanhPho.value,
            items: items.map(item => ({ BienTheID: item.id, SoLuong: item.quantity })),
            removePromotion: fields.removePromotion.checked,
            preview, previewToken: preview ? null : token,
        }) });
    }

    // Mỗi thay đổi đều phải được máy chủ tính lại tổng tiền trước khi cho lưu.
    function changed(note = '') {
        dirty = true;
        token = '';
        save.disabled = true;
        clearTimeout(previewTimer);
        const version = ++previewVersion;
        const invalid = validationMessage();
        if (invalid) { message(invalid, true); return; }
        message('Đang tính lại tổng tiền...');
        previewTimer = setTimeout(async () => {
            try {
                const data = await send(true);
                if (version !== previewVersion) return;
                token = data.previewToken;
                const values = [money(data.subtotal), money(data.shippingFee), (data.discount > 0 ? '- ' : '') + money(data.discount), money(data.total)];
                totalIds.forEach((id, index) => { document.getElementById(id).textContent = values[index]; });
                save.disabled = false;
                message(note, Boolean(note));
            } catch (e) {
                if (version === previewVersion) message(e.message, true);
            }
        }, 400);
    }

    function renderItems() {
        itemsEl.replaceChildren(...items.map(item => {
            const row = element('div', 'order-product-item');
            const info = element('div', 'order-product-info');
            info.append(
                element('h5', 'order-product-name', item.name),
                element('p', 'order-product-meta', `${item.color || '—'} / ${item.size || '—'} · ${money(item.price)}`),
            );

            const price = element('div', 'order-product-price');
            const quantity = element('input');
            quantity.type = 'number';
            quantity.min = '1';
            quantity.max = '10000';
            quantity.value = item.quantity;
            quantity.setAttribute('aria-label', 'Số lượng ' + item.name);
            const update = value => {
                item.quantity = value;
                price.textContent = money(item.price * value);
            };
            const step = amount => {
                const value = Math.min(10000, Math.max(1, (item.quantity || 0) + amount));
                quantity.value = value;
                update(value);
                changed();
            };
            quantity.addEventListener('input', () => update(Number(quantity.value)));
            update(item.quantity);

            const stepper = element('div', 'order-edit-quantity');
            stepper.append(
                makeButton('', '−', 'Giảm số lượng ' + item.name, () => step(-1)),
                quantity,
                makeButton('', '+', 'Tăng số lượng ' + item.name, () => step(1)),
            );
            info.append(stepper);

            const side = element('div', 'order-edit-side');
            side.append(price, makeButton('order-edit-remove', 'Xóa', 'Xóa ' + item.name, () => {
                items = items.filter(line => line !== item);
                renderItems();
                changed();
            }));
            row.append(makeImage(item), info, side);
            return row;
        }));
    }

    function addItem(product) {
        const existing = items.find(item => item.id === product.id);
        if (existing) existing.quantity++;
        else items.push({ ...product, quantity: 1 });
        searchEl.value = '';
        results.replaceChildren();
        renderItems();
        changed();
    }

    async function search() {
        clearTimeout(searchTimer);
        const version = ++searchVersion;
        const keyword = searchEl.value.trim();
        if (!keyword) { results.replaceChildren(); return; }
        const url = new URL(config.searchProductsUrl, window.location.origin);
        url.searchParams.set('search', keyword);
        try {
            const found = await request(url);
            if (version !== searchVersion) return;
            if (!found.length) {
                results.replaceChildren(element('p', 'order-product-meta', 'Không tìm thấy sản phẩm còn hàng.'));
                return;
            }
            results.replaceChildren(...found.map(product => {
                const item = { id: Number(product.BienTheID), name: product.TenSanPham, color: product.MauSac,
                    size: product.KichThuoc, price: Number(product.GiaBienThe), image: product.HinhAnh };
                const button = makeButton('order-edit-result', undefined, 'Thêm ' + item.name, () => addItem(item));
                const info = element('span', 'order-product-info');
                info.append(
                    element('strong', '', item.name),
                    element('small', '', `${item.color} / ${item.size} · ${money(item.price)} · Còn ${product.SoLuongCoTheBan}`),
                );
                button.append(makeImage(item), info, element('span', 'order-edit-add', '+ Thêm'));
                return button;
            }));
        } catch (e) {
            if (version === searchVersion) results.replaceChildren(element('p', 'order-product-meta', e.message));
        }
    }

    function stopEditing() {
        totalIds.forEach((id, index) => { document.getElementById(id).textContent = originalTotals[index]; });
        setEditing(false);
    }

    document.addEventListener('admin-order-detail', event => {
        detail = event.detail;
        setEditing(false);
        const order = detail.order;
        open.hidden = !(String(order.PhuongThucThanhToan || '').trim().toLowerCase() === 'cod'
            && order.LoaiDonHang !== 'DoiHang'
            && ['MoiTao', 'ChoXacNhan', 'Chờ xác nhận', 'DaXacNhan', 'Đã xác nhận'].includes(order.TrangThai)
            && ['ChuaThanhToan', 'Chưa thanh toán', 'unpaid'].includes(order.TrangThaiThanhToan)
            && detail.items.length && detail.items.every(item => item.BienTheID));
    });

    // Tránh mất nội dung đang sửa khi lỡ đóng khung chi tiết.
    document.addEventListener('admin-order-closing', event => {
        if (!editing) return;
        if (saving || (dirty && !window.confirm('Bỏ các thay đổi chưa lưu của đơn hàng này?'))) {
            event.preventDefault();
            return;
        }
        stopEditing();
    });

    open.addEventListener('click', () => {
        if (!detail) return;
        const order = detail.order;
        const fields = form.elements;
        const address = order.DiaChiNhanHang || '';
        const city = [...fields.ThanhPho.options].map(option => option.value)
            .find(value => value && address.endsWith(', ' + value));

        originalTotals = totalIds.map(id => document.getElementById(id).textContent);
        fields.TenNguoiNhan.value = order.TenNguoiNhan || '';
        fields.SoDienThoaiNguoiNhan.value = order.SoDienThoaiNguoiNhan || '';
        fields.ThanhPho.value = city || '';
        fields.DiaChi.value = city ? address.slice(0, -(city.length + 2)) : address;
        fields.removePromotion.checked = false;
        searchEl.value = '';
        items = detail.items.map(item => ({ id: Number(item.BienTheID), name: item.TenSanPham, color: item.MauSac,
            size: item.KichThuoc, price: Number(item.GiaTaiThoiDiemMua), quantity: Number(item.SoLuong), image: item.HinhAnh }));
        setEditing(true);
        renderItems();
        fields.TenNguoiNhan.focus({ preventScroll: true });
        document.getElementById('orderRecipientSection').scrollIntoView({ block: 'nearest' });
    });

    cancel.addEventListener('click', () => { if (!saving) { stopEditing(); open.focus(); } });

    content.addEventListener('input', event => {
        if (!editing) return;
        if (event.target === searchEl) {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(search, 300);
        } else {
            changed();
        }
    });
    searchEl.addEventListener('keydown', event => {
        if (event.key === 'Enter') { event.preventDefault(); search(); }
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!editing || saving || !token) return;
        saving = true;
        content.inert = true;
        save.disabled = true;
        message('Đang lưu đơn hàng...');
        try {
            await send(false);
            try { sessionStorage.setItem('adminOrderSuccess', 'Đã chỉnh sửa đơn hàng thành công.'); } catch { /* Không hỗ trợ sessionStorage */ }
            window.location.reload();
        } catch (e) {
            // Tính lại để người dùng xem tổng tiền mới rồi có thể lưu lại.
            saving = false;
            content.inert = false;
            changed(e.message);
        }
    });
});
