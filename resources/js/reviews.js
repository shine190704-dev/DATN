document.addEventListener('DOMContentLoaded', function () {

    /* =========================================================
       TAB: CHƯA ĐÁNH GIÁ / ĐÃ ĐÁNH GIÁ
    ========================================================= */

    const tabs = document.querySelectorAll('[data-review-tab]');
    const tabContents = document.querySelectorAll('[data-review-content]');

    tabs.forEach(function (tab) {

        tab.addEventListener('click', function () {

            const target = tab.getAttribute('data-review-tab');

            const searchTab = document.getElementById('reviewSearchTab');
            if (searchTab) {
                searchTab.value = target;
            }

            tabs.forEach(function (item) {
                item.classList.remove('active');
            });

            tabContents.forEach(function (content) {
                content.classList.remove('active');
            });

            tab.classList.add('active');

            const targetContent = document.querySelector(
                '[data-review-content="' + target + '"]'
            );

            if (targetContent) {
                targetContent.classList.add('active');
            }

        });

    });



    /* =========================================================
       POPUP ĐÁNH GIÁ
    ========================================================= */

    const dialog = document.getElementById('reviewDialog');

    if (!dialog) {
        return;
    }


    const openButtons =
        document.querySelectorAll('[data-review-open]');

    const closeButtons =
        document.querySelectorAll('[data-review-close]');


    const imgEl =
        document.getElementById('reviewProductImage');

    const nameEl =
        document.getElementById('reviewProductName');

    // ID sản phẩm
    const productIdEl =
        document.getElementById('reviewProductId');

    // ID đơn hàng
    const orderIdEl =
        document.getElementById('reviewOrderId');



    function openReviewDialog(button, reset) {
        const image = button.getAttribute('data-product-image');
        const productName = button.getAttribute('data-product-name') || '';
        const productId = button.getAttribute('data-product-id') || '';
        const orderId = button.getAttribute('data-order-id') || '';

        if (nameEl) {
            nameEl.textContent = productName;
        }

        if (productIdEl) {
            productIdEl.value = productId;
        }

        if (orderIdEl) {
            orderIdEl.value = orderId;
        }

        if (imgEl) {
            if (image) {
                imgEl.src = image;
                imgEl.style.display = '';
            } else {
                imgEl.removeAttribute('src');
                imgEl.style.display = 'none';
            }
        }

        if (reset) {
            resetForm();
        }

        if (!dialog.open) {
            dialog.showModal();
        }
    }

    openButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            openReviewDialog(button, true);
        });
    });



    /* =========================================================
       ĐÓNG POPUP
    ========================================================= */

    closeButtons.forEach(function (button) {

        button.addEventListener('click', function () {

            dialog.close();

        });

    });



    /* =========================================================
       BẤM RA NGOÀI POPUP ĐỂ ĐÓNG
    ========================================================= */

    dialog.addEventListener('click', function (event) {

        if (event.target !== dialog) {
            return;
        }


        const rect =
            dialog.getBoundingClientRect();


        const clickedOutside =
            event.clientX < rect.left ||
            event.clientX > rect.right ||
            event.clientY < rect.top ||
            event.clientY > rect.bottom;


        if (clickedOutside) {
            dialog.close();
        }

    });



    /* =========================================================
       CHỌN SAO
    ========================================================= */

    const starButtons =
        document.querySelectorAll('.review-star');

    const ratingInput =
        document.getElementById('reviewRating');


    function setStars(value) {

        starButtons.forEach(function (star) {

            const starValue =
                parseInt(
                    star.getAttribute('data-star'),
                    10
                );


            star.classList.toggle(
                'active',
                starValue <= value
            );

        });

    }



    /* =========================================================
       ĐẾM KÝ TỰ BÌNH LUẬN
    ========================================================= */

    const comment =
        document.getElementById('reviewComment');

    const charCount =
        document.getElementById('reviewCharCount');

    const reviewForm =
        document.getElementById('reviewForm');

    const formError =
        document.getElementById('reviewFormError');


    function showFormError(message, field) {
        if (!formError) {
            return;
        }

        clearFormError(field);

        const errorMessage = document.createElement('div');
        errorMessage.setAttribute('data-review-error', field);
        errorMessage.textContent = message;
        formError.appendChild(errorMessage);
        formError.hidden = false;
    }


    function clearFormError(field) {
        if (!formError) {
            return;
        }

        Array.from(formError.children).forEach(function (error) {
            if (!field || error.getAttribute('data-review-error') === field) {
                error.remove();
            }
        });

        formError.hidden = formError.childElementCount === 0;
    }


    if (reviewForm) {

        reviewForm.addEventListener('submit', function (event) {
            let valid = true;
            let firstInvalidField = null;
            const rating = Number(ratingInput ? ratingInput.value : NaN);

            if (!Number.isInteger(rating) || rating < 1 || rating > 5) {
                showFormError('Vui lòng chọn từ 1 đến 5 sao.', 'DiemDanhGia');
                valid = false;
                firstInvalidField = starButtons[0] || null;
            } else {
                clearFormError('DiemDanhGia');
            }

            const commentValue = comment ? comment.value : '';
            if (!commentValue.trim()) {
                showFormError('Vui lòng nhập bình luận.', 'BinhLuan');
                valid = false;
                firstInvalidField = firstInvalidField || comment;
            } else if (commentValue.length > 500) {
                showFormError('Bình luận tối đa 500 ký tự.', 'BinhLuan');
                valid = false;
                firstInvalidField = firstInvalidField || comment;
            } else {
                clearFormError('BinhLuan');
            }

            if (!valid) {
                event.preventDefault();
                if (firstInvalidField) {
                    firstInvalidField.focus();
                }
            }
        });
    }


    if (comment && charCount) {

        charCount.textContent = comment.value.length;

        comment.addEventListener(
            'input',
            function () {

                charCount.textContent =
                    comment.value.length;

                if (comment.value.trim() && comment.value.length <= 500) {
                    clearFormError('BinhLuan');
                }
            }
        );
    }



    /* =========================================================
       RESET FORM
    ========================================================= */

    function resetForm() {
        setStars(0);

        if (ratingInput) {
            ratingInput.value = '';
        }

        if (comment) {
            comment.value = '';
        }

        if (charCount) {
            charCount.textContent = '0';
        }

        clearFormError();
    }

    starButtons.forEach(function (star) {
        star.addEventListener('click', function () {
            const value = parseInt(star.getAttribute('data-star'), 10);

            setStars(value);

            if (ratingInput) {
                ratingInput.value = value;
            }

            clearFormError('DiemDanhGia');
        });
    });

    const initialRating = Number(ratingInput ? ratingInput.value : NaN);
    if (Number.isInteger(initialRating) && initialRating >= 1 && initialRating <= 5) {
        setStars(initialRating);
    } else {
        setStars(0);
    }

    if (comment && charCount) {
        charCount.textContent = comment.value.length;
    }

    const validationError = dialog.getAttribute('data-validation-error');
    const oldProductId = dialog.getAttribute('data-old-product-id');
    const oldOrderId = dialog.getAttribute('data-old-order-id');

    if (validationError === '1' && oldProductId && oldOrderId) {
        const errorButton = document.querySelector(
            '[data-review-open][data-product-id="' +
            oldProductId +
            '"][data-order-id="' +
            oldOrderId +
            '"]'
        );

        if (errorButton) {
            openReviewDialog(errorButton, false);
        }
    }

});
