@extends('layouts.app')

@section('title', 'Đánh giá của tôi')

@section('content')

<main class="account-page reviews-page">

    {{-- =====================================================
         SIDEBAR
    ====================================================== --}}
    @include('partials.account-sidebar')


    {{-- =====================================================
         NỘI DUNG
    ====================================================== --}}
    <section class="account-content reviews-content">

        {{-- TIÊU ĐỀ --}}
        <div class="reviews-head">
            <h1>Đánh giá của tôi</h1>
        </div>

        {{-- =================================================
             THÔNG BÁO
        ================================================== --}}
        @if(session('success'))
            <div class="refund-alert refund-alert-success">
                {{ session('success') }}
            </div>
        @endif


        {{-- =================================================
             TABS
        ================================================== --}}
        <div class="reviews-tabs">

            <button
                type="button"
                class="reviews-tab {{ $activeReviewTab === 'pending' ? 'active' : '' }}"
                data-review-tab="pending"
            >
                Chưa đánh giá ({{ $pendingCount }})
            </button>


            <button
                type="button"
                class="reviews-tab {{ $activeReviewTab === 'reviewed' ? 'active' : '' }}"
                data-review-tab="reviewed"
            >
             Đã đánh giá ({{ $reviewedCount }})
            </button>

        </div>

        <form action="{{ route('reviews.index') }}" method="GET" class="account-search">
            <input type="hidden" name="tab" value="{{ $activeReviewTab }}" id="reviewSearchTab">
            <input
                type="search"
                name="search"
                value="{{ $search }}"
                placeholder="Tìm tên sản phẩm, mã đơn..."
                aria-label="Tìm sản phẩm hoặc mã đơn trong đánh giá"
            >
            <button type="submit" aria-label="Tìm kiếm">
                <span class="account-search-icon"></span>
            </button>
        </form>


        {{-- =================================================
             TAB: CHƯA ĐÁNH GIÁ
        ================================================== --}}
        <div
            class="reviews-tab-content {{ $activeReviewTab === 'pending' ? 'active' : '' }}"
            data-review-content="pending"
        >

            @forelse($pendingReviews as $item)

                <div class="review-order-card">

                    {{-- HEADER ĐƠN HÀNG --}}
                    <div class="review-order-header">

                        <div class="review-order-info">

                            <span>
                                Đơn hàng:
                                <strong>
                                    #{{ $item->MaDonHang }}
                                </strong>
                            </span>

                            <span>
                                Ngày nhận:
                                <strong>
                                    {{ \Carbon\Carbon::parse($item->NgayNhan)->format('d/m/Y') }}
                                </strong>
                            </span>

                        </div>


                        <span class="review-order-status">
                            Chưa đánh giá
                        </span>

                    </div>


                    {{-- SẢN PHẨM --}}
                    <div class="review-product">

                        {{-- ẢNH --}}
                        <div class="review-product-image">

                            @if(!empty($item->HinhAnh))

                                <img
                                    src="{{ asset('images/' . $item->HinhAnh) }}"
                                    alt="{{ $item->TenSanPham }}"
                                >

                            @else

                                <div class="review-image-empty">
                                    Không có ảnh
                                </div>

                            @endif

                        </div>


                        {{-- THÔNG TIN --}}
                        <div class="review-product-info">

                            <h3>
                                {{ $item->TenSanPham }}
                            </h3>

                        </div>


                        {{-- NÚT ĐÁNH GIÁ --}}
                        <button
                            type="button"
                            class="review-action-btn"
                            data-review-open

                            data-product-id="{{ $item->SanPhamID }}"

                            data-order-id="{{ $item->DonHangID }}"

                            data-product-name="{{ $item->TenSanPham }}"

                            data-product-image="{{ !empty($item->HinhAnh) ? asset('images/' . $item->HinhAnh) : '' }}"
                        >
                            Đánh giá
                        </button>

                    </div>

                </div>

            @empty

                <div class="review-empty">
                    {{ $search !== '' ? 'Không tìm thấy sản phẩm phù hợp.' : 'Bạn chưa có sản phẩm nào cần đánh giá.' }}
                </div>

            @endforelse

        </div>


        {{-- =================================================
             TAB: ĐÃ ĐÁNH GIÁ
        ================================================== --}}
        <div
            class="reviews-tab-content {{ $activeReviewTab === 'reviewed' ? 'active' : '' }}"
            data-review-content="reviewed"
        >

            @forelse($reviewedReviews as $item)

                <div class="review-order-card reviewed-card">

                    {{-- HEADER --}}
                    <div class="review-order-header">

                        <div class="review-order-info">

                            <span>
                                Đơn hàng:
                                <strong>
                                    #{{ $item->MaDonHang }}
                                </strong>
                            </span>

                            <span>
                                Ngày nhận:
                                <strong>
                                    {{ \Carbon\Carbon::parse($item->NgayNhan)->format('d/m/Y') }}
                                </strong>
                            </span>

                        </div>


                        <span class="review-order-status reviewed {{ $item->TrangThai === 'DaAn' ? 'review-hidden' : '' }}">
                            {{ $item->TrangThai === 'DaAn' ? 'Đã ẩn' : 'Đã đánh giá' }}
                        </span>

                    </div>


                    {{-- SẢN PHẨM --}}
                    <div class="review-product">

                        {{-- ẢNH --}}
                        <div class="review-product-image">

                            @if(!empty($item->HinhAnh))

                                <img src="{{ asset('images/' . $item->HinhAnh) }}" 
                                alt="{{ $item->TenSanPham }}">

                            @else

                                <div class="review-image-empty">
                                    Không có ảnh
                                </div>

                            @endif

                        </div>


                        {{-- THÔNG TIN --}}
                        <div class="review-product-info">

                            <h3>
                                {{ $item->TenSanPham }}
                            </h3>

                            {{-- SAO --}}
                            <div class="review-stars-small">

                                @for($i = 1; $i <= 5; $i++)

                                    <span
                                        class="{{ $i <= $item->SoSao ? 'active' : '' }}"
                                    >
                                        ★
                                    </span>

                                @endfor

                            </div>

                        </div>

                    </div>


                    {{-- NỘI DUNG ĐÁNH GIÁ --}}
                    @if($item->TrangThai === 'DaAn')

                        <div class="review-hidden-notice" role="status">
                            <div class="review-hidden-title">
                                <i class="fa-solid fa-eye-slash" aria-hidden="true"></i>
                                <strong>Đánh giá đã bị ẩn</strong>
                            </div>
                            <p>
                                Đánh giá của bạn hiện không được hiển thị công khai trên trang sản phẩm.
                            </p>
                        </div>

                    @elseif(!empty($item->NoiDung))

                        <div class="review-content-text">
                            {{ $item->NoiDung }}
                        </div>

                    @endif

                </div>

            @empty

                <div class="review-empty">
                    {{ $search !== '' ? 'Không tìm thấy đánh giá phù hợp.' : 'Bạn chưa có đánh giá nào.' }}
                </div>

            @endforelse

        </div>

    </section>

</main>


{{-- =========================================================
     POPUP ĐÁNH GIÁ
========================================================= --}}
<dialog
    class="review-dialog"
    id="reviewDialog"
    data-validation-error="{{ $errors->any() ? '1' : '0' }}"
    data-old-product-id="{{ old('SanPhamID') }}"
    data-old-order-id="{{ old('DonHangID') }}"
>

    <form
        id="reviewForm"
        method="POST"
        action="{{ route('reviews.store') }}"
    >

        @csrf


        {{-- =================================================
             HEADER POPUP
        ================================================== --}}
        <div class="review-dialog-header">

            <h2>
                Đánh giá sản phẩm
            </h2>

            <button
                type="button"
                class="review-dialog-close"
                data-review-close
                aria-label="Đóng"
            >
                ×
            </button>

        </div>


        {{-- =================================================
             THÔNG TIN SẢN PHẨM
        ================================================== --}}
        <div class="review-dialog-product">

            <div class="review-dialog-image">
                <img
                    id="reviewProductImage"
                    src=""
                    alt="Sản phẩm"
                >

            </div>


            <div class="review-dialog-product-info">

                <h3 id="reviewProductName">
                    Sản phẩm
                </h3>

            </div>

        </div>


        {{-- =================================================
             HIDDEN DATA
        ================================================== --}}

        <input
            type="hidden"
            name="SanPhamID"
            id="reviewProductId"
        >

        <input
            type="hidden"
            name="DonHangID"
            id="reviewOrderId"
        >


        {{-- =================================================
             CHỌN SỐ SAO
        ================================================== --}}
        <div class="review-field">

            <label>
                Đánh giá
            </label>


            <div class="review-stars">

                @for($i = 1; $i <= 5; $i++)

                    <button
                        type="button"
                        class="review-star"
                        data-star="{{ $i }}"
                        aria-label="{{ $i }} sao"
                    >
                        ★
                    </button>

                @endfor

            </div>


            <input
                type="hidden"
                name="DiemDanhGia"
                id="reviewRating"
                value="{{ old('DiemDanhGia') }}"
            >

        </div>


        {{-- =================================================
             BÌNH LUẬN
        ================================================== --}}
        <div class="review-field">

            <label for="reviewComment">
                Bình luận
            </label>


                <textarea
                    id="reviewComment"
                    name="BinhLuan"
                    maxlength="500"
                    placeholder="Hãy chia sẻ cảm nhận của bạn về sản phẩm..."
                >{{ old('BinhLuan') }}</textarea>

                <div class="review-character-count">

                    <span id="reviewCharCount">
                    0
                    </span>

                    / 500

                </div>

                <div
                    class="review-form-error"
                    id="reviewFormError"
                    role="alert"
                    aria-live="polite"
                    @if(!$errors->any()) hidden @endif
                >
                    @foreach($errors->getMessages() as $field => $messages)
                        @foreach($messages as $message)
                            <div data-review-error="{{ $field }}">{{ $message }}</div>
                        @endforeach
                    @endforeach
                </div>

        </div>


        {{-- =================================================
             BUTTON
        ================================================== --}}
        <div class="review-dialog-actions">

            <button
                type="button"
                class="review-btn-solid"
                data-review-close
            >
                Hủy
            </button>


            <button
                type="submit"
                class="review-btn-outline"
            >
                Gửi đánh giá
            </button>

        </div>

    </form>

</dialog>

@endsection
