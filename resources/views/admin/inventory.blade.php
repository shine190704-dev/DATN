@extends('layouts.admin')

@section('title', 'Quản lý kho hàng')

@push('styles')
    @vite('resources/css/admin/inventory.css')
@endpush

@section('content')

<div class="inventory-page">

    {{-- TIÊU ĐỀ --}}
    <h1 class="inventory-title">
        QUẢN LÝ KHO HÀNG
    </h1>

    <div class="inventory-container">

        {{-- =========================================
             TÌM KIẾM VÀ BỘ LỌC
        ========================================= --}}

        <form action="{{ route('admin.inventory.index') }}"
              method="GET"
              class="inventory-toolbar"
              id="inventoryFilterForm">

            {{-- Tìm kiếm --}}
            <div class="inventory-search">

                <input type="text"
                       name="search"
                       value="{{ $search }}"
                       placeholder="Tìm tên sản phẩm, mã SKU..."
                       autocomplete="off">

                <button type="submit"
                        class="inventory-search-btn"
                        aria-label="Tìm kiếm">

                    <svg xmlns="http://www.w3.org/2000/svg"
                         width="22"
                         height="22"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="2"
                         stroke-linecap="round">

                        <circle cx="11" cy="11" r="7"/>
                        <path d="m20 20-4-4"/>

                    </svg>

                </button>

            </div>

            {{-- Lọc danh mục --}}
            <div class="inventory-filter">

                <select name="danh_muc"
                        onchange="this.form.submit()"
                        aria-label="Lọc danh mục">

                    <option value="">
                        Tất cả danh mục
                    </option>

                    @foreach ($danhMucs as $dm)

                        <option value="{{ $dm->DanhMucID }}"
                            @selected($danhMucID == $dm->DanhMucID)>

                            {{ $dm->TenDanhMuc }}

                        </option>

                    @endforeach

                </select>

            </div>

            {{-- Lọc tình trạng tồn kho --}}
            <div class="inventory-filter">

                <select name="tinh_trang"
                        onchange="this.form.submit()"
                        aria-label="Lọc tình trạng tồn kho">

                    <option value="">
                        Tình trạng tồn
                    </option>

                    <option value="ConHang"
                        @selected($tinhTrang == 'ConHang')>
                        Còn hàng
                    </option>

                    <option value="SapHet"
                        @selected($tinhTrang == 'SapHet')>
                        Sắp hết
                    </option>

                    <option value="HetHang"
                        @selected($tinhTrang == 'HetHang')>
                        Hết hàng
                    </option>

                </select>

            </div>

        </form>


        {{-- =========================================
             BẢNG QUẢN LÝ KHO HÀNG
        ========================================= --}}

        <div class="inventory-table-wrapper">

            <table class="inventory-table">

                <thead>
                    <tr>
                        <th>Mã hàng hóa</th>
                        <th>Tên hàng</th>
                        <th>Danh mục</th>
                        <th>Giá bán</th>
                        <th>Giá vốn</th>
                        <th>Tồn kho</th>
                        <th>Đặt hàng</th>
                        <th>Đã bán</th>
                        <th>Tình trạng</th>
                    </tr>
                </thead>

                <tbody>

                    @forelse ($khoHang as $item)

                        <tr>

                            {{-- Mã hàng hóa --}}
                            <td class="inventory-sku">
                                {{ $item->MaSKU ?? '—' }}
                            </td>

                            {{-- Tên hàng và phân loại --}}
                            <td>

                                <div class="inventory-product-name">
                                    {{ $item->TenSanPham }}
                                </div>

                                <div class="inventory-variant">
                                    {{ $item->KichThuoc }}
                                    -
                                    {{ $item->MauSac }}
                                </div>

                            </td>

                            {{-- Danh mục --}}
                            <td>
                                {{ $item->TenDanhMuc }}
                            </td>

                            {{-- Giá bán --}}
                            <td class="inventory-price">

                                {{ number_format(
                                    $item->GiaBienThe, 0, ',', '.'
                                ) }}đ

                            </td>

                            {{-- Giá vốn --}}
                            <td class="inventory-price">

                                @if ($item->GiaVon !== null)

                                    {{ number_format(
                                        $item->GiaVon, 0, ',', '.'
                                    ) }}đ

                                @else
                                    —
                                @endif

                            </td>

                            {{-- Tồn kho --}}
                            <td class="inventory-quantity">
                                {{ $item->SoLuong }}
                            </td>

                            {{-- Đặt hàng --}}
                            <td class="inventory-quantity">
                                {{ $item->SoLuongTamGiu }}
                            </td>

                            {{-- Đã bán --}}
                            <td class="inventory-quantity">
                                {{ $item->SoLuongDaBan }}
                            </td>

                            {{-- Tình trạng tồn kho --}}
                            <td>

                                @switch($item->TinhTrang)

                                    @case('ConHang')

                                        <span class="inventory-status status-in-stock">
                                            Còn hàng
                                        </span>

                                        @break

                                    @case('SapHet')

                                        <span class="inventory-status status-low-stock">
                                            Sắp hết
                                        </span>

                                        @break

                                    @case('HetHang')

                                        <span class="inventory-status status-out-stock">
                                            Hết hàng
                                        </span>

                                        @break

                                @endswitch

                            </td>

                        </tr>

                    @empty

                        <tr>
                            <td colspan="9"
                                class="inventory-empty">

                                Không tìm thấy hàng hóa phù hợp.

                            </td>
                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>


        {{-- =========================================
             PHÂN TRANG
        ========================================= --}}

        @if ($khoHang->hasPages())

            <div class="inventory-pagination">

                {{-- Trang trước --}}
                @if ($khoHang->onFirstPage())

                    <span class="inventory-page-btn disabled">
                        &lsaquo;
                    </span>

                @else

                    <a href="{{ $khoHang->previousPageUrl() }}"
                       class="inventory-page-btn"
                       aria-label="Trang trước">

                        &lsaquo;

                    </a>

                @endif


                {{-- Danh sách số trang --}}
                @php
                    $currentPage = $khoHang->currentPage();
                    $lastPage = $khoHang->lastPage();

                    $startPage = max(1, $currentPage - 2);
                    $endPage = min($lastPage, $currentPage + 2);
                @endphp

                @for ($page = $startPage; $page <= $endPage; $page++)

                    <a href="{{ $khoHang->url($page) }}"
                       class="inventory-page-btn
                       {{ $currentPage == $page ? 'active' : '' }}">

                        {{ $page }}

                    </a>

                @endfor


                {{-- Trang tiếp theo --}}
                @if ($khoHang->hasMorePages())

                    <a href="{{ $khoHang->nextPageUrl() }}"
                       class="inventory-page-btn"
                       aria-label="Trang tiếp theo">

                        &rsaquo;

                    </a>

                @else

                    <span class="inventory-page-btn disabled">
                        &rsaquo;
                    </span>

                @endif

            </div>

        @endif

    </div>

</div>

@endsection