document.addEventListener('DOMContentLoaded', function () {
    const detailPage = document.querySelector('.product-detail-page');
    const variantData = detailPage
        ? JSON.parse(detailPage.dataset.variants || '[]')
        : [];
    const mainImage = document.getElementById('mainProductImage');
    const thumbnails = Array.from(
        document.querySelectorAll('.product-thumbnail')
    );
    const previousButton = document.querySelector('.product-gallery-prev');
    const nextButton = document.querySelector('.product-gallery-next');
    let currentIndex = 0;
    let selectedVariant = variantData[0] || null;

    function showProductImage(index) {
        if (!mainImage || thumbnails.length === 0) {
            return;
        }

        currentIndex = (index + thumbnails.length) % thumbnails.length;
        const thumbnail = thumbnails[currentIndex];

        mainImage.src = thumbnail.dataset.imageUrl;
        thumbnails.forEach(function (item) {
            item.classList.toggle('active', item === thumbnail);
        });
    }

    thumbnails.forEach(function (thumbnail, index) {
        thumbnail.addEventListener('click', function () {
            showProductImage(index);
        });
    });

    if (previousButton) {
        previousButton.addEventListener('click', function () {
            showProductImage(currentIndex - 1);
        });
    }

    if (nextButton) {
        nextButton.addEventListener('click', function () {
            showProductImage(currentIndex + 1);
        });
    }

    showProductImage(0);

    const sizeButtons = Array.from(document.querySelectorAll('.variant-size'));
    const colorButtons = Array.from(document.querySelectorAll('.variant-color'));
    const priceElement = document.getElementById('variantPrice');
    const quantityElement = document.getElementById('selectedQuantity');
    const decreaseButton = document.querySelector('.quantity-decrease');
    const increaseButton = document.querySelector('.quantity-increase');
    const outOfStockNotice = document.getElementById('productOutOfStockNotice');
    const addCartButton = document.querySelector('.product-add-cart');
    const buyNowButton = document.querySelector('.product-buy-now');
    let selectedQuantity = 1;
    let selectedStock = 0;
    let isAddingToCart = false;

    function getAvailableStock(variant) {
        return Math.max(
            0,
            Number(variant?.SoLuong || 0) -
                Number(variant?.SoLuongTamGiu || 0)
        );
    }

    function updateStockControls() {
        const hasStock = Boolean(selectedVariant) && selectedStock > 0;

        if (quantityElement) {
            quantityElement.textContent = hasStock ? selectedQuantity : 0;
        }

        if (outOfStockNotice) {
            outOfStockNotice.hidden = hasStock;
        }

        if (decreaseButton) {
            decreaseButton.disabled = !hasStock || selectedQuantity <= 1;
        }

        if (increaseButton) {
            increaseButton.disabled = !hasStock || selectedQuantity >= selectedStock;
        }

        if (addCartButton) {
            addCartButton.hidden = !hasStock;
            addCartButton.disabled = !hasStock || isAddingToCart;
        }

        if (buyNowButton) {
            buyNowButton.hidden = !hasStock;
            buyNowButton.disabled = !hasStock;
        }
    }

    function updateVariant() {
        const selectedSize = document.querySelector('.variant-size.active')?.dataset.size;
        const selectedColor = document.querySelector('.variant-color.active')?.dataset.color;
        const variant = variantData.find(function (item) {
            return item.KichThuoc === selectedSize && item.MauSac === selectedColor;
        });

        if (!variant) {
            selectedVariant = null;
            selectedStock = 0;
            selectedQuantity = 0;
            updateStockControls();
            return;
        }

        selectedVariant = variant;

        if (priceElement) {
            priceElement.textContent = Number(variant.GiaBienThe).toLocaleString('vi-VN') + ' VND';
        }

        selectedStock = getAvailableStock(variant);
        selectedQuantity = selectedStock > 0
            ? Math.min(Math.max(selectedQuantity, 1), selectedStock)
            : 0;
        updateStockControls();
    }

    sizeButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            sizeButtons.forEach(function (item) {
                item.classList.remove('active');
            });
            button.classList.add('active');
            updateVariant();
        });
    });

    colorButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            colorButtons.forEach(function (item) {
                item.classList.remove('active');
            });
            button.classList.add('active');
            updateVariant();
        });
    });

    decreaseButton?.addEventListener('click', function () {
        if (selectedStock <= 0) {
            return;
        }

        selectedQuantity = Math.max(1, selectedQuantity - 1);
        updateStockControls();
    });

    increaseButton?.addEventListener('click', function () {
        if (selectedQuantity < selectedStock) {
            selectedQuantity += 1;
            updateStockControls();
        }
    });

    const toast = document.querySelector('.cart-toast');
    let toastTimer;

    function showCartToast(message) {
        if (!toast) {
            return;
        }

        toast.textContent = message;
        toast.classList.add('show');
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () {
            toast.classList.remove('show');
        }, 2500);
    }

    function updateCartBadge(count) {
        const cartIcon = document.querySelector('.header-cart-icon');

        if (!cartIcon) {
            return;
        }

        let badge = cartIcon.querySelector('.cart-count-badge');

        if (!badge) {
            badge = document.createElement('span');
            badge.className = 'cart-count-badge';
            cartIcon.appendChild(badge);
        }

        badge.textContent = count;
        badge.hidden = Number(count) < 1;
    }

    addCartButton?.addEventListener('click', async function () {
        if (!selectedVariant) {
            showCartToast('Sản phẩm chưa có biến thể để thêm vào giỏ.');
            return;
        }

        if (selectedStock <= 0) {
            showCartToast('Sản phẩm hiện đang hết hàng.');
            return;
        }

        if (selectedQuantity < 1 || selectedQuantity > selectedStock) {
            showCartToast('Số lượng sản phẩm không hợp lệ.');
            return;
        }

        isAddingToCart = true;
        updateStockControls();

        try {
            const response = await fetch(addCartButton.dataset.cartUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': addCartButton.dataset.csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    BienTheID: selectedVariant.BienTheID,
                    SoLuong: selectedQuantity
                })
            });

            const data = await response.json();

            if (!response.ok || !data.success) {
                showCartToast(data.message || 'Không thể thêm sản phẩm vào giỏ.');
                return;
            }

            updateCartBadge(data.cartCount);
            showCartToast(data.message);
        } catch (error) {
            console.error('Lỗi giỏ hàng:', error);
            showCartToast('Không thể kết nối đến máy chủ.');
        } finally {
            isAddingToCart = false;
            updateStockControls();
        }
    });

        // =========================================================
    // MUA NGAY
    // =========================================================

    buyNowButton?.addEventListener('click', function () {

        console.log('Đã bấm Mua ngay');
        console.log('Biến thể:', selectedVariant);
        console.log('Số lượng:', selectedQuantity);
        console.log('Tồn kho:', selectedStock);

        if (!selectedVariant) {
            showCartToast('Vui lòng chọn biến thể sản phẩm.');
            return;
        }

        if (selectedStock <= 0) {
            showCartToast('Sản phẩm hiện đang hết hàng.');
            return;
        }

        if (selectedQuantity < 1 || selectedQuantity > selectedStock) {
            showCartToast('Số lượng sản phẩm không hợp lệ.');
            return;
        }

        const checkoutUrl = buyNowButton.dataset.checkoutUrl;

        console.log('Checkout URL:', checkoutUrl);

        if (!checkoutUrl) {
            showCartToast('Không tìm thấy trang thanh toán.');
            return;
        }

        const params = new URLSearchParams({
            BienTheID: selectedVariant.BienTheID,
            SoLuong: selectedQuantity
        });

        const finalUrl = checkoutUrl + '?' + params.toString();

        console.log('Chuyển đến:', finalUrl);

        window.location.href = finalUrl;
    });


    // =========================================================
    // KHỞI TẠO BIẾN THỂ
    // =========================================================

    updateVariant();

});

