@extends('layouts.admin')

@section('title', 'Quản lý đánh giá')

@section('content')

@vite([
    'resources/css/admin/review.css',
    'resources/js/admin/review.js'
])

<div class="review-page">

    {{-- =================================================
         TIÊU ĐỀ
    ================================================== --}}

    <h1 class="review-title">
        <a href="{{ route('admin.review.index') }}">QUẢN LÝ ĐÁNH GIÁ</a>
    </h1>


    {{-- =================================================
         THANH TÌM KIẾM VÀ BỘ LỌC
    ================================================== --}}

    <form
        action="{{ route('admin.review.index') }}"
        method="GET"
        class="review-filter-form"
        id="reviewFilterForm"
    >

        <div class="review-toolbar">

            {{-- TÌM KIẾM --}}

            <div class="review-search">

                <input
                    type="text"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Tìm kiếm đánh giá..."
                    maxlength="255"
                >

                <button
                    type="submit"
                    class="review-search-button"
                    aria-label="Tìm kiếm"
                >

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                    >
                        <circle cx="11" cy="11" r="7"/>
                        <path d="m16 16 5 5"/>
                    </svg>

                </button>

            </div>


            {{-- LỌC TRẠNG THÁI --}}

            <div class="review-filter">
                <select name="trang_thai" id="reviewStatusFilter">
                    <option value="">Trạng thái</option>
                    <option value="HienThi" @selected($trangThai === 'HienThi')>Hiển thị</option>
                    <option value="DaAn" @selected($trangThai === 'DaAn')>Đã ẩn</option>
                </select>
            </div>

            {{-- LỌC THỜI GIAN --}}

            <div class="review-filter">

                <select
                    name="thoi_gian"
                    id="reviewTimeFilter"
                >

                    <option value="">
                        Thời gian
                    </option>

                    <option
                        value="today"
                        @selected($thoiGian === 'today')
                    >
                        Hôm nay
                    </option>

                    <option
                        value="yesterday"
                        @selected($thoiGian === 'yesterday')
                    >
                        Hôm qua
                    </option>

                    <option
                        value="7days"
                        @selected($thoiGian === '7days')
                    >
                        7 ngày gần đây
                    </option>

                    <option
                        value="30days"
                        @selected($thoiGian === '30days')
                    >
                        30 ngày gần đây
                    </option>

                    <option
                        value="90days"
                        @selected($thoiGian === '90days')
                    >
                        90 ngày gần đây
                    </option>

                    <option
                        value="custom"
                        @selected($thoiGian === 'custom')
                    >
                        Tùy chọn thời gian
                    </option>

                </select>

            </div>

        </div>


        {{-- =================================================
             KHOẢNG THỜI GIAN TÙY CHỌN
        ================================================== --}}

        <div
            class="review-custom-date"
            id="reviewCustomDate"
            @if($thoiGian !== 'custom') hidden @endif
        >

            <div class="review-date-field">

                <label for="reviewFromDate">
                    Từ ngày
                </label>

                <input
                    type="date"
                    name="tu_ngay"
                    id="reviewFromDate"
                    value="{{ $tuNgay }}"
                    @disabled($thoiGian !== 'custom')
                >

            </div>


            <div class="review-date-field">

                <label for="reviewToDate">
                    Đến ngày
                </label>

                <input
                    type="date"
                    name="den_ngay"
                    id="reviewToDate"
                    value="{{ $denNgay }}"
                    @disabled($thoiGian !== 'custom')
                >

            </div>


            <button
                type="submit"
                class="review-apply-button"
            >
                Áp dụng
            </button>

        </div>

    </form>

    {{-- =================================================
         THÔNG BÁO
    ================================================== --}}

    @if($errors->any())

        <div class="review-alert review-alert-error">

            @foreach($errors->all() as $error)

                <div>{{ $error }}</div>

            @endforeach

        </div>

    @endif


    <div
        class="review-alert"
        id="reviewPageAlert"
        role="status"
        hidden
    ></div>


    {{-- =================================================
         BẢNG DANH SÁCH ĐÁNH GIÁ
    ================================================== --}}

    <div class="review-table-wrapper">

        <table class="review-table">

            <thead>

                <tr>

                    <th>Mã đơn hàng</th>

                    <th>Sản phẩm</th>

                    <th>Khách hàng</th>

                    <th>Đánh giá</th>

                    <th>Nội dung</th>

                    <th>Ngày đánh giá</th>

                    <th>Trạng thái</th>

                    <th>Chi tiết</th>

                </tr>

            </thead>


            <tbody>

                @forelse($reviews as $review)

                    @php

                        $hoTen = trim(
                            ($review->nguoiDung?->Ho ?? '') . ' ' .
                            ($review->nguoiDung?->Ten ?? '')
                        );

                    @endphp


                    <tr>

                        {{-- MÃ ĐƠN HÀNG --}}

                        <td class="review-order-code">

                            @if($review->donHang)

                                #{{ $review->donHang->MaDonHang }}

                            @else

                                —

                            @endif

                        </td>


                        {{-- TÊN SẢN PHẨM --}}

                        <td class="review-product-name">

                            {{ $review->sanPham?->TenSanPham ?? '—' }}

                        </td>


                        {{-- KHÁCH HÀNG --}}

                        <td class="review-customer-name">

                            {{ $hoTen ?: '—' }}

                        </td>


                        {{-- SỐ SAO --}}

                        <td>

                            <div
                                class="review-rating"
                                aria-label="{{ $review->DiemDanhGia }} trên 5 sao"
                            >

                                @for($i = 1; $i <= 5; $i++)

                                    <span
                                        class="review-star {{ $i <= $review->DiemDanhGia ? 'active' : '' }}"
                                        aria-hidden="true"
                                    >
                                        ★
                                    </span>

                                @endfor

                            </div>

                        </td>


                        {{-- NỘI DUNG --}}

                        <td class="review-comment-cell">

                            <div class="review-comment-preview">

                                {{ \Illuminate\Support\Str::limit($review->BinhLuan ?? '', 60) }}

                            </div>

                        </td>


                        {{-- NGÀY ĐÁNH GIÁ --}}

                        <td class="review-date">

                            @if($review->NgayTao)

                                {{ \Carbon\Carbon::parse($review->NgayTao)->format('d/m/Y') }}

                            @else

                                —

                            @endif

                        </td>


                        {{-- TRẠNG THÁI --}}

                        <td>

                            @if($review->TrangThai === 'HienThi')

                                <span class="review-status review-status-visible">

                                    Hiển thị

                                </span>

                            @elseif($review->TrangThai === 'DaAn')

                                <span class="review-status review-status-hidden">

                                    Đã ẩn

                                </span>

                            @else

                                <span class="review-status">

                                    Không xác định

                                </span>

                            @endif

                        </td>


                        {{-- CHI TIẾT --}}

                        <td>

                            <button
                                type="button"
                                class="review-detail-button"
                                data-review-id="{{ $review->DanhGiaID }}"
                                data-show-url="{{ route('admin.review.show', $review->DanhGiaID) }}"
                                data-update-url="{{ route('admin.review.updateStatus', $review->DanhGiaID) }}"
                            >

                                Xem

                            </button>

                        </td>

                    </tr>

                @empty

                    <tr>

                        <td
                            colspan="8"
                            class="review-empty"
                        >

                            Không tìm thấy đánh giá nào.

                        </td>

                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>


    {{-- =================================================
         PHÂN TRANG
    ================================================== --}}

    @if($reviews->hasPages())

        <div class="review-pagination">

            {{-- TRANG TRƯỚC --}}

            @if($reviews->onFirstPage())

                <span class="review-page-button disabled">

                    ‹

                </span>

            @else

                <a
                    href="{{ $reviews->previousPageUrl() }}"
                    class="review-page-button"
                    aria-label="Trang trước"
                >

                    ‹

                </a>

            @endif


            {{-- SỐ TRANG --}}

            @php

                $startPage = max(
                    1,
                    $reviews->currentPage() - 2
                );

                $endPage = min(
                    $reviews->lastPage(),
                    $reviews->currentPage() + 2
                );

            @endphp


            @for($page = $startPage; $page <= $endPage; $page++)

                <a
                    href="{{ $reviews->url($page) }}"
                    class="review-page-button {{ $page === $reviews->currentPage() ? 'active' : '' }}"
                >

                    {{ $page }}

                </a>

            @endfor


            {{-- TRANG SAU --}}

            @if($reviews->hasMorePages())

                <a
                    href="{{ $reviews->nextPageUrl() }}"
                    class="review-page-button"
                    aria-label="Trang sau"
                >

                    ›

                </a>

            @else

                <span class="review-page-button disabled">

                    ›

                </span>

            @endif

        </div>

    @endif

</div>


{{-- =====================================================
     POPUP CHI TIẾT ĐÁNH GIÁ
====================================================== --}}

<dialog
    class="review-modal"
    id="reviewDetailModal"
    aria-labelledby="reviewModalTitle"
>

    {{-- HEADER POPUP --}}

    <div class="review-modal-header">

        <h2 id="reviewModalTitle">

            CHI TIẾT ĐÁNH GIÁ

        </h2>


        <button
            type="button"
            class="review-modal-close"
            id="reviewModalClose"
            aria-label="Đóng"
        >

            ×

        </button>

    </div>


    {{-- NỘI DUNG POPUP --}}

    <div class="review-modal-body">

        <div class="review-detail-card">

            {{-- MÃ ĐƠN HÀNG --}}

            <div class="review-detail-row">

                <span class="review-detail-label">

                    Mã đơn hàng:

                </span>

                <strong id="detailOrderCode">

                    —

                </strong>

            </div>


            {{-- SẢN PHẨM --}}

            <div class="review-detail-row">

                <span class="review-detail-label">

                    Sản phẩm:

                </span>

                <strong id="detailProductName">

                    —

                </strong>

            </div>


            {{-- KHÁCH HÀNG --}}

            <div class="review-detail-row">

                <span class="review-detail-label">

                    Khách hàng:

                </span>

                <strong id="detailCustomerName">

                    —

                </strong>

            </div>


            {{-- NGÀY ĐÁNH GIÁ --}}

            <div class="review-detail-row">

                <span class="review-detail-label">

                    Ngày đánh giá:

                </span>

                <span id="detailReviewDate">

                    —

                </span>

            </div>


            {{-- ĐIỂM ĐÁNH GIÁ --}}

            <div class="review-detail-row">

                <span class="review-detail-label">

                    Đánh giá:

                </span>

                <div
                    class="review-rating review-rating-large"
                    id="detailReviewStars"
                >

                    @for($i = 1; $i <= 5; $i++)

                        <span
                            class="review-star"
                            data-star="{{ $i }}"
                        >

                            ★

                        </span>

                    @endfor

                </div>

            </div>


            {{-- TRẠNG THÁI --}}

            <div class="review-detail-row">

                <span class="review-detail-label">

                    Trạng thái:

                </span>

                <span
                    class="review-status"
                    id="detailReviewStatus"
                >

                    —

                </span>

            </div>


            {{-- NỘI DUNG BÌNH LUẬN --}}

            <div class="review-detail-comment">

                <label>

                    Nội dung đánh giá

                </label>

                <div
                    class="review-full-comment"
                    id="detailReviewComment"
                >

                    —

                </div>

            </div>

        </div>


        {{-- THÔNG BÁO LỖI POPUP --}}

        <div
            class="review-modal-error"
            id="reviewModalError"
            role="alert"
            hidden
        ></div>


        {{-- NÚT THAO TÁC --}}

        <div class="review-modal-actions">

            <button
                type="button"
                class="review-modal-cancel"
                id="reviewModalCancel"
            >

                Đóng

            </button>


            <button
                type="button"
                class="review-modal-status-button"
                id="reviewChangeStatus"
                disabled
            >

                Ẩn đánh giá

            </button>

        </div>

    </div>

</dialog>


{{-- =====================================================
     CẤU HÌNH JAVASCRIPT
====================================================== --}}

<script type="application/json" id="reviewPageConfig">
    @json([
        'csrfToken' => csrf_token(),
    ])
</script>

@endsection
