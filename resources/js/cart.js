document.addEventListener('DOMContentLoaded', function () {
	const cartPage = document.querySelector('.cart-page');

	if (!cartPage) {
		return;
	}

	const updateUrl = cartPage.dataset.updateUrl;
	const removeUrl = cartPage.dataset.removeUrl;
	const csrfToken = cartPage.dataset.csrfToken;
	const toast = document.querySelector('.cart-toast');
	let toastTimer;

	function showToast(message) {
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

	function formatPrice(value) {
		return Number(value).toLocaleString('vi-VN') + ' VND';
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

	function updateCartTitle(count) {
		const title = cartPage.querySelector('[data-cart-title]');

		if (title) {
			title.textContent = 'Giỏ hàng của bạn (' + count + ')';
		}
	}

	async function sendCartRequest(url, payload) {
		const response = await fetch(url, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-CSRF-TOKEN': csrfToken,
				'Accept': 'application/json'
			},
			body: JSON.stringify(payload)
		});

		const data = await response.json();

		if (!response.ok || !data.success) {
			const error = new Error(data.message || 'Không thể cập nhật giỏ hàng.');
			error.conLai = data.conLai;
			throw error;
		}

		return data;
	}

	// Làm xám và cảnh báo món vượt tồn kho, khóa nút thanh toán cho đến khi khách sửa xong.
	function refreshStockState() {
		let hasStockProblem = false;

		cartPage.querySelectorAll('.cart-item').forEach(function (item) {
			const available = Number(item.dataset.available);
			const quantity = Number(item.querySelector('.cart-quantity').textContent.trim());
			const overStock = quantity > available;
			const warning = item.querySelector('.cart-stock-warning');

			item.classList.toggle('is-over-stock', overStock);
			item.querySelector('.cart-quantity-increase').disabled = quantity >= available;
			item.querySelector('.cart-quantity-decrease').disabled = quantity <= 1 || available === 0;
			warning.hidden = !overStock;
			warning.textContent = available === 0
				? 'Hết hàng, vui lòng xóa khỏi giỏ.'
				: 'Chỉ còn ' + available + ' sản phẩm, vui lòng giảm số lượng.';

			hasStockProblem = hasStockProblem || overStock;
		});

		const checkoutButton = cartPage.querySelector('.cart-checkout-btn');

		if (checkoutButton) {
			checkoutButton.classList.toggle('is-disabled', hasStockProblem);
			checkoutButton.setAttribute('aria-disabled', String(hasStockProblem));
		}
	}

	refreshStockState();

	cartPage.addEventListener('click', async function (event) {
		if (event.target.closest('.cart-checkout-btn.is-disabled')) {
			event.preventDefault();
			showToast('Vui lòng điều chỉnh các sản phẩm vượt quá số lượng trong kho.');
			return;
		}

		const quantityButton = event.target.closest('.cart-quantity-btn');
		const removeButton = event.target.closest('.cart-remove-btn');

		if (!quantityButton && !removeButton) {
			return;
		}

		const button = quantityButton || removeButton;
		const item = button.closest('.cart-item');

		if (!item || button.disabled) {
			return;
		}

		const itemId = button.dataset.itemId;
		button.disabled = true;

		try {
			if (removeButton) {

    const data = await sendCartRequest(removeUrl, {
        BienTheID: itemId
    });

    // Xóa sản phẩm khỏi giao diện
    item.remove();

    // Cập nhật số lượng trên icon giỏ hàng
    updateCartBadge(data.cartCount);

    // Cập nhật tiêu đề giỏ hàng
    updateCartTitle(data.cartCount);

    // Tính lại tổng tiền ngay lập tức
    const total = Array.from(
        cartPage.querySelectorAll('.cart-item')
    ).reduce(function (sum, cartItem) {

        const quantity = Number(
            cartItem
                .querySelector('.cart-quantity')
                .textContent
                .trim()
        );

        const unitPrice = Number(
            cartItem.dataset.unitPrice
        );

        return sum + (unitPrice * quantity);

    }, 0);


    const cartTotal =
        cartPage.querySelector('#cartTotal');


    if (cartTotal) {

        cartTotal.textContent =
            formatPrice(total);

    }


    showToast(data.message);


    // Nếu hết sản phẩm thì reload để hiện giao diện giỏ hàng trống
    if (Number(data.cartCount) === 0) {
        window.location.reload();
    }

    return;
}

				const quantityElement = item.querySelector('.cart-quantity');

				if (!quantityElement) {
					throw new Error('Không tìm thấy số lượng sản phẩm.');
				}
//tính số lượng mới. Đang là 1 mà bấm − thì không làm gì.
			const currentQuantity = Number(quantityElement.textContent.trim());
			const nextQuantity = quantityButton.dataset.action === 'increase'
				? currentQuantity + 1
				: currentQuantity - 1;

			if (nextQuantity < 1) {
				return;
			}

			const data = await sendCartRequest(updateUrl, {
				BienTheID: itemId,
				SoLuong: nextQuantity
			});
			//thành tiền và tổng tiền ngay trên trang
			quantityElement.textContent = nextQuantity;
			item.dataset.available = data.conLai;

			const unitPrice = Number(item.dataset.unitPrice);
			const itemTotal = item.querySelector('[data-item-total]');

			if (itemTotal) {
				itemTotal.textContent = formatPrice(unitPrice * nextQuantity);
			}

			const total = Array.from(cartPage.querySelectorAll('.cart-item'))
				.reduce(function (sum, cartItem) {
					const quantity = Number(
						cartItem.querySelector('.cart-quantity').textContent.trim()
					);
					return sum + Number(cartItem.dataset.unitPrice) * quantity;
				}, 0);

			const cartTotal = cartPage.querySelector('#cartTotal');

			if (cartTotal) {
				cartTotal.textContent = formatPrice(total);
			}
			updateCartBadge(data.cartCount);
			updateCartTitle(data.cartCount);
		} catch (error) {
			if (error.conLai !== undefined) {
				item.dataset.available = error.conLai;
			}

			showToast(error.message);
		} finally {
			button.disabled = false;
			refreshStockState();
		}
	});
});
