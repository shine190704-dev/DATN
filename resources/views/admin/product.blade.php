@extends('layouts.admin')

@section('content')

@vite([
    'resources/css/admin/product.css',
    'resources/js/admin/product.js'
])

@php
    $statusLabels = [
        'HoatDong' => 'Đang bán',
        'ChuaMoBan' => 'Chưa mở bán',
        'NgungHoatDong' => 'Ngừng bán',
    ];

    $statusClasses = [
        'HoatDong' => 'selling',
        'ChuaMoBan' => 'pending',
        'NgungHoatDong' => 'inactive',
    ];
@endphp

<div class="product-management">

    {{-- ========================================
        TIÊU ĐỀ TRANG
    ========================================= --}}

    <div class="product-page-header">

        <h1>QUẢN LÝ SẢN PHẨM</h1>

        <button
            type="button"
            class="product-add-btn"
            id="openAddProduct"
        >
            Thêm sản phẩm +
        </button>

    </div>

    {{-- THÔNG BÁO --}}

    <div id="productNotification"
         class="product-notification"
         hidden>
    </div>

    {{-- ========================================
        TÌM KIẾM VÀ BỘ LỌC
    ========================================= --}}

    <div class="product-statistics">
        <div class="product-stat-card">
            <div class="product-stat-info">
                <span>Tổng sản phẩm</span>
                <strong>{{ number_format($statistics['total']) }}</strong>
            </div>
            <div class="product-stat-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24">
                    <path d="m12 3 9 4.5v9L12 21l-9-4.5v-9L12 3Z"/>
                    <path d="m3 7.5 9 5 9-5M12 12.5V21"/>
                </svg>
            </div>
        </div>

        <div class="product-stat-card">
            <div class="product-stat-info">
                <span>Sản phẩm đang bán</span>
                <strong>{{ number_format($statistics['active']) }}</strong>
            </div>
            <div class="product-stat-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="m8 12 2.5 2.5L16 9"/>
                </svg>
            </div>
        </div>

        <div class="product-stat-card">
            <div class="product-stat-info">
                <span>Sản phẩm ngừng bán</span>
                <strong>{{ number_format($statistics['stopped']) }}</strong>
            </div>
            <div class="product-stat-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24">
                    <path d="M5 9h14l-1 11H6L5 9Z"/>
                    <path d="M8 9V7a4 4 0 0 1 8 0v2"/>
                </svg>
            </div>
        </div>

        <div class="product-stat-card">
            <div class="product-stat-info">
                <span>Tổng biến thể</span>
                <strong>{{ number_format($statistics['variants']) }}</strong>
            </div>
            <div class="product-stat-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24">
                    <rect x="3" y="3" width="7" height="7" rx="1"/>
                    <rect x="14" y="3" width="7" height="7" rx="1"/>
                    <rect x="3" y="14" width="7" height="7" rx="1"/>
                    <rect x="14" y="14" width="7" height="7" rx="1"/>
                </svg>
            </div>
        </div>
    </div>

    <form
        method="GET"
        action="{{ route('admin.product.index') }}"
        class="product-filter-form"
    >

        <div class="product-search-box">

            <input
                type="text"
                name="search"
                value="{{ $keyword }}"
                placeholder="Tìm kiếm tên hoặc mã sản phẩm..."
            >

            <button type="submit" aria-label="Tìm kiếm">
                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="2">
                    <circle cx="11" cy="11" r="7"/>
                    <path d="m16 16 5 5"/>
                </svg>
            </button>

        </div>

        <div class="product-filter-group">

            {{-- LỌC DANH MỤC --}}

            <select name="category" class="product-filter-select">

                <option value="">Tất cả danh mục</option>

                @foreach($categories as $item)

                    <option
                        value="{{ $item->DanhMucID }}"
                        @selected((string) $category === (string) $item->DanhMucID)
                    >
                        {{ $item->TenDanhMuc }}
                    </option>

                @endforeach

            </select>

            {{-- LỌC TRẠNG THÁI --}}

            <select name="status" class="product-filter-select">

                <option value="">Tất cả trạng thái</option>

                @foreach($statusLabels as $value => $label)

                    <option
                        value="{{ $value }}"
                        @selected($status === $value)
                    >
                        {{ $label }}
                    </option>

                @endforeach

            </select>

            <select name="supplier" class="product-filter-select">
                <option value="">Tất cả nhà cung cấp</option>
                @foreach($suppliers as $item)
                    <option value="{{ $item->NhaCungCapID }}" @selected($supplier === (string) $item->NhaCungCapID)>
                        {{ $item->TenNhaCungCap }}
                    </option>
                @endforeach
            </select>

        </div>

    </form>

    {{-- ========================================
        DANH SÁCH SẢN PHẨM
    ========================================= --}}

    <div class="product-table-wrapper">

        <table class="product-table">

            <thead>

                <tr>
                    <th>Sản phẩm</th>
                    <th>Phân loại</th>
                    <th>Thương hiệu</th>
                    <th>Giá bán</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                </tr>

            </thead>

            <tbody>

                @forelse($products as $product)

                    {{-- SẢN PHẨM CHA --}}

                    <tr class="product-parent-row">

                        <td>

                            <div class="product-info">

                                <button
                                    type="button"
                                    class="product-expand-btn"
                                    data-product-id="{{ $product->SanPhamID }}"
                                    aria-expanded="false"
                                    aria-label="Xem biến thể"
                                >
                                    <svg viewBox="0 0 24 24"
                                         fill="none"
                                         stroke="currentColor"
                                         stroke-width="2">
                                        <path d="m9 18 6-6-6-6"/>
                                    </svg>
                                </button>

                                <div class="product-thumbnail">

                                    @if($product->HinhAnh)

                                        <img
                                            src="{{ asset('images/' . $product->HinhAnh) }}"
                                            alt="{{ $product->TenSanPham }}"
                                        >

                                    @else

                                        <span>Chưa có ảnh</span>

                                    @endif

                                </div>

                                <div class="product-name-group">

                                    <strong>
                                        {{ $product->TenSanPham }}
                                    </strong>

                                    <span class="product-sku">
                                        {{ $product->MaSKU }}
                                    </span>

                                </div>

                            </div>

                        </td>

                        <td>

                            <div class="product-classification">

                                <span>
                                    {{ $product->SoBienThe }} biến thể
                                </span>
                            </div>

                        </td>

                        <td>
                            {{ $product->TenThuongHieu ?? 'Chưa cập nhật' }}
                        </td>

                        <td>

                            @if($product->GiaCaoNhat <= 0)

                                Chưa thiết lập

                            @elseif($product->GiaThapNhat == $product->GiaCaoNhat)

                                {{ number_format($product->GiaThapNhat, 0, ',', '.') }}đ

                            @else

                                <div class="product-price-range">

                                    <span>
                                        {{ number_format($product->GiaThapNhat, 0, ',', '.') }}đ
                                    </span>

                                    <span>
                                        -
                                        {{ number_format($product->GiaCaoNhat, 0, ',', '.') }}đ
                                    </span>

                                </div>

                            @endif

                        </td>

                        <td>

                            <span class="product-status {{ $statusClasses[$product->TrangThai] ?? 'inactive' }}">

                                {{ $statusLabels[$product->TrangThai] ?? $product->TrangThai }}

                            </span>

                        </td>

                        <td>

                            <button
                                type="button"
                                class="product-edit-btn"
                                data-product-id="{{ $product->SanPhamID }}"
                            >
                                Sửa
                            </button>

                        </td>

                    </tr>

                    {{-- CÁC BIẾN THỂ CỦA SẢN PHẨM --}}

                    @foreach($product->variants as $variant)

                        <tr
                            class="product-variant-row"
                            data-parent-id="{{ $product->SanPhamID }}"
                            hidden
                        >

                            <td>

                                <div class="product-variant-info">

                                    <div class="product-thumbnail variant-thumbnail">

                                        @if($product->HinhAnh)

                                            <img
                                                src="{{ asset('images/' . $product->HinhAnh) }}"
                                                alt="{{ $product->TenSanPham }}"
                                            >

                                        @endif

                                    </div>

                                    <div class="product-name-group">

                                        <span>
                                            {{ $product->TenSanPham }}
                                        </span>

                                        <small>
                                            {{ $variant->MaSKU }}
                                        </small>

                                    </div>

                                </div>

                            </td>

                            <td>

                                <div class="product-classification">

                                    <span>
                                        {{ $variant->KichThuoc }}
                                    </span>

                                    <span>
                                        {{ $variant->MauSac }}
                                    </span>
                                </div>

                            </td>

                            <td>
                                {{ $product->TenThuongHieu ?? '—' }}
                            </td>

                            <td>

                                @if($variant->GiaBienThe > 0)

                                    {{ number_format($variant->GiaBienThe, 0, ',', '.') }}đ

                                @else

                                    Chưa thiết lập

                                @endif

                            </td>

                            <td>

                                <span class="product-status {{ $statusClasses[$product->TrangThai] ?? 'inactive' }}">

                                    {{ $statusLabels[$product->TrangThai] ?? $product->TrangThai }}

                                </span>

                            </td>

                            <td></td>

                        </tr>

                    @endforeach

                @empty

                    <tr>

                        <td colspan="6" class="product-empty">

                            Không tìm thấy sản phẩm phù hợp.

                        </td>

                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    {{-- ========================================
        PHÂN TRANG
    ========================================= --}}

    @if($products->hasPages())

        <div class="product-pagination">
            <div class="product-pagination-links">

                @if($products->onFirstPage())

                    <span class="disabled">‹</span>

                @else

                    <a href="{{ $products->previousPageUrl() }}">
                        ‹
                    </a>

                @endif

                @foreach($products->getUrlRange(
                    max(1, $products->currentPage() - 2),
                    min($products->lastPage(), $products->currentPage() + 2)
                ) as $page => $url)

                    <a
                        href="{{ $url }}"
                        class="{{ $page === $products->currentPage() ? 'active' : '' }}"
                    >
                        {{ $page }}
                    </a>

                @endforeach

                @if($products->hasMorePages())

                    <a href="{{ $products->nextPageUrl() }}">
                        ›
                    </a>

                @else

                    <span class="disabled">›</span>

                @endif

            </div>

        </div>

    @endif

</div>


{{-- ========================================
    POPUP THÊM / SỬA SẢN PHẨM
========================================= --}}

<div
    class="product-modal-overlay"
    id="productModal"
    aria-hidden="true"
    hidden
>

    <div
        class="product-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="productModalTitle"
    >

        <div class="product-modal-header">

            <h2 id="productModalTitle">
                THÊM SẢN PHẨM
            </h2>

            <button
                type="button"
                class="product-modal-close"
                id="closeProductModal"
                aria-label="Đóng"
            >
                ×
            </button>

        </div>

        <div id="productModalLoading" hidden>
            Đang tải dữ liệu...
        </div>

        <div
            id="productFormError"
            class="product-form-error"
            role="alert"
            hidden
        ></div>

        <form
            id="productForm"
            enctype="multipart/form-data"
        >

            @csrf

            <input type="hidden"
                   id="editingProductId"
                   value="">

            <input type="hidden"
                   name="AnhDaiDienID"
                   id="representativeImageId"
                   value="">

            <div class="product-modal-body">

                {{-- TÊN SẢN PHẨM --}}

                <div class="product-form-group">

                    <label for="productName">
                        Tên sản phẩm <span>*</span>
                    </label>

                    <input
                        type="text"
                        name="TenSanPham"
                        id="productName"
                        maxlength="200"
                        placeholder="Nhập tên sản phẩm"
                        required
                    >

                </div>

                <div class="product-form-grid">

                    {{-- DANH MỤC --}}

                    <div class="product-form-group">

                        <label for="productCategory">
                            Danh mục <span>*</span>
                        </label>

                        <select
                            name="DanhMucID"
                            id="productCategory"
                            required
                        >

                            <option value="">
                                Chọn danh mục
                            </option>

                            @foreach($categories as $item)

                                <option
                                    value="{{ $item->DanhMucID }}"
                                    data-status="{{ $item->TrangThai }}"
                                >
                                    {{ $item->TenDanhMuc }}
                                    {{ $item->TrangThai !== 'HoatDong' ? ' (Ngừng hoạt động)' : '' }}
                                </option>

                            @endforeach

                        </select>

                    </div>

                    {{-- THƯƠNG HIỆU --}}

                    <div class="product-form-group">

                        <label for="productBrand">
                            Thương hiệu <span>*</span>
                        </label>

                        <select
                            name="ThuongHieuID"
                            id="productBrand"
                            required
                        >

                            <option value="">
                                Chọn thương hiệu
                            </option>

                            @foreach($brands as $brand)

                                <option
                                    value="{{ $brand->ThuongHieuID }}"
                                    data-status="{{ $brand->TrangThai }}"
                                >
                                    {{ $brand->TenThuongHieu }}
                                    {{ $brand->TrangThai !== 'HoatDong' ? ' (Ngừng hoạt động)' : '' }}
                                </option>

                            @endforeach

                        </select>

                    </div>

                    {{-- NHÀ CUNG CẤP --}}

                    <div class="product-form-group">

                        <label for="productSupplier">
                            Nhà cung cấp <span>*</span>
                        </label>

                        <select
                            name="NhaCungCapID"
                            id="productSupplier"
                            required
                        >

                            <option value="">
                                Chọn nhà cung cấp
                            </option>

                            @foreach($suppliers as $supplier)

                                <option value="{{ $supplier->NhaCungCapID }}">

                                    {{ $supplier->TenNhaCungCap }}

                                </option>

                            @endforeach

                        </select>

                    </div>

                    {{-- TRẠNG THÁI --}}

                    <div class="product-form-group">

                        <label for="productStatus">
                            Trạng thái
                        </label>

                        <select
                            name="TrangThai"
                            id="productStatus"
                        >

                            <option value="ChuaMoBan">
                                Chưa mở bán
                            </option>

                            <option value="HoatDong">
                                Đang bán
                            </option>

                            <option value="NgungHoatDong">
                                Ngừng bán
                            </option>

                        </select>

                    </div>

                    {{-- CHẤT LIỆU --}}

                    <div class="product-form-group product-form-group-full">

                        <label for="productMaterial">
                            Chất liệu
                        </label>

                        <input
                            type="text"
                            name="ChatLieu"
                            id="productMaterial"
                            maxlength="100"
                            placeholder="Nhập chất liệu"
                        >

                    </div>
                </div>

                {{-- MÔ TẢ --}}

                <div class="product-form-group">

                    <label for="productDescription">
                        Mô tả
                    </label>

                    <textarea
                        name="MoTa"
                        id="productDescription"
                        rows="4"
                        placeholder="Nhập mô tả sản phẩm"
                    ></textarea>

                </div>

                {{-- ========================================
                    QUẢN LÝ HÌNH ẢNH
                ========================================= --}}

                <div class="product-form-group">

                    <label>Hình ảnh sản phẩm</label>

                    <div class="product-image-gallery">

                        {{-- Ảnh cũ khi sửa sản phẩm --}}

                        <div
                            id="existingProductImages"
                            class="product-image-list"
                        ></div>

                        {{-- Ảnh mới tải lên --}}

                        <div
                            id="newProductImages"
                            class="product-image-list"
                        ></div>

                        {{-- Nút tải ảnh --}}

                        <label
                            for="productImageInput"
                            class="product-image-upload"
                        >

                            <svg
                                viewBox="0 0 24 24"
                                fill="none"
                                stroke="currentColor"
                                stroke-width="1.5"
                            >
                                <path d="M12 5v14M5 12h14"/>
                            </svg>

                            <span>Thêm ảnh</span>

                        </label>

                        <input
                            type="file"
                            name="images[]"
                            id="productImageInput"
                            accept="image/jpeg,image/png,image/webp"
                            multiple
                            hidden
                        >

                    </div>

                    <small class="product-form-hint">

                        JPG, PNG, WEBP. Tối đa 5MB mỗi ảnh.
                        Mỗi lần lưu được tải tối đa 10 ảnh mới.

                    </small>

                    <small class="product-form-hint">

                        Ảnh đầu tiên mặc định là ảnh đại diện.
                        Có thể thay đổi ảnh đại diện của ảnh đã lưu.

                    </small>

                </div>

                {{-- ========================================
                    QUẢN LÝ BIẾN THỂ
                ========================================= --}}

                <div class="product-variants-section">

                    <h3>Biến thể sản phẩm</h3>

                    <div class="product-variant-form-heading">

                        <span>Kích thước</span>
                        <span>Màu sắc</span>
                        <span>Giá bán (đ)</span>
                        <span>Giá nhập gần nhất (đ)</span>
                        <span></span>

                    </div>

                    <div id="productVariantList">

                        {{-- JavaScript sẽ tạo các dòng biến thể --}}

                    </div>

                    <button
                        type="button"
                        id="addProductVariant"
                        class="product-add-variant-btn"
                    >
                        Thêm biến thể +
                    </button>

                    <small class="product-form-hint">

                        Giá sản phẩm được tính tự động từ giá
                        thấp nhất của các biến thể.

                    </small>

                </div>

            </div>

            {{-- ========================================
                CÁC NÚT THAO TÁC
            ========================================= --}}

            <div class="product-modal-footer">

                {{-- Chỉ Admin thấy nút xóa cả sản phẩm. Nút này gửi đến route có RequireActiveAdmin. --}}
                @if (session('AdminVaiTro') === 'Admin')
                    <button
                        type="button"
                        id="deleteProductButton"
                        class="product-delete-btn"
                        hidden
                    >
                        Xóa sản phẩm
                    </button>
                @endif

                <button
                    type="button"
                    id="cancelProductForm"
                    class="product-cancel-btn"
                >
                    Hủy
                </button>

                <button
                    type="submit"
                    id="saveProductButton"
                    class="product-save-btn"
                >
                    Lưu sản phẩm
                </button>

            </div>

        </form>

    </div>

</div>


{{-- ========================================
    TEMPLATE DÒNG BIẾN THỂ
========================================= --}}

<template id="productVariantTemplate">

    <div class="product-variant-form-row">

        <input
            type="hidden"
            data-field="BienTheID"
        >

        <input
            type="text"
            data-field="KichThuoc"
            autocomplete="off"
            maxlength="50"
            placeholder="30cm"
            aria-label="Kích thước"
            required
        >

        <input
            type="text"
            data-field="MauSac"
            autocomplete="off"
            maxlength="50"
            placeholder="Trắng"
            aria-label="Màu sắc"
            required
        >

        <input
            type="text"
            data-field="GiaBienThe"
            inputmode="numeric"
            autocomplete="off"
            placeholder="240000"
            aria-label="Giá bán"
            required
        >

        <input
            type="text"
            data-field="GiaNhapGanNhat"
            placeholder="0"
            aria-label="Giá nhập gần nhất"
            readonly
        >

        <button
            type="button"
            class="product-remove-variant"
            aria-label="Xóa biến thể"
        >
            ×
        </button>

    </div>

</template>


{{-- ========================================
    POPUP XÁC NHẬN XÓA SẢN PHẨM - CHỈ HIỂN THỊ CHO ADMIN
========================================= --}}

@if (session('AdminVaiTro') === 'Admin')
<div
    class="product-modal-overlay"
    id="productDeleteModal"
    aria-hidden="true"
    hidden
>

    <div
        class="product-confirm-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="productDeleteTitle"
    >

        <div class="product-modal-header">

            <h2 id="productDeleteTitle">
                XÁC NHẬN XÓA
            </h2>

            <button
                type="button"
                id="closeProductDeleteModal"
                class="product-modal-close"
                aria-label="Đóng"
            >
                ×
            </button>

        </div>

        <div class="product-confirm-body">

            <p>

                Bạn có chắc chắn muốn xóa sản phẩm

                <strong id="deleteProductName"></strong>

                không?

            </p>

            <small>

                Chỉ có thể xóa sản phẩm không còn tồn kho
                và chưa phát sinh giao dịch liên quan.

            </small>

            <div
                id="productDeleteError"
                class="product-form-error"
                role="alert"
                hidden
            ></div>

        </div>

        <div class="product-confirm-footer">

            <button
                type="button"
                id="cancelProductDelete"
                class="product-cancel-btn"
            >
                Hủy
            </button>

            <button
                type="button"
                id="confirmProductDelete"
                class="product-delete-btn"
            >
                Xác nhận xóa
            </button>

        </div>

    </div>

</div>
@endif


{{-- ========================================
    CẤU HÌNH CHO JAVASCRIPT
========================================= --}}

<div
    id="productPageConfig"
    data-config="{{ json_encode([
        'indexUrl' => route('admin.product.index'),
        'storeUrl' => route('admin.product.store'),
        'showUrl' => route('admin.product.show', ['id' => '__ID__']),
        'updateUrl' => route('admin.product.update', ['id' => '__ID__']),
        'destroyUrl' => route('admin.product.destroy', ['id' => '__ID__']),
        'imageBaseUrl' => asset('images'),
        'csrfToken' => csrf_token(),
    ]) }}"
    hidden
></div>

@endsection
