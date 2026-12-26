@extends('layouts.admin')

@section('title', 'Quản lý nhập hàng')

@push('styles')
    @vite('resources/css/admin/purchase.css')
@endpush

@section('content')

<div class="purchase-page">

    @if (session('purchase_success'))
        <div id="purchaseSuccess" class="purchase-success" role="status">
            <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true">
                <circle cx="12" cy="12" r="10"/>
                <path d="m7 12 3 3 7-7"/>
            </svg>
            <span>{{ session('purchase_success') }}</span>
            <button type="button" aria-label="Đóng thông báo">&times;</button>
        </div>
    @endif

    {{-- TIÊU ĐỀ VÀ NÚT NHẬP HÀNG --}}
    <div class="purchase-header">

        <h1 class="purchase-title">
            QUẢN LÝ NHẬP HÀNG
        </h1>

        <button type="button"
                class="purchase-add-btn"
                id="openPurchaseModal">

            <svg viewBox="0 0 24 24">
                <path d="M12 5v14M5 12h14"/>
            </svg>

            Nhập hàng

        </button>

    </div>

    {{-- THỐNG KÊ NHẬP HÀNG --}}
    <div class="purchase-statistics">

        <div class="purchase-stat-card">

            <div class="purchase-stat-info">
                <span>Số phiếu nhập</span>
                <strong>
                    {{ number_format($tongPhieuNhap ?? 0, 0, ',', '.') }}
                </strong>
            </div>

            <div class="purchase-stat-icon">
                <svg viewBox="0 0 24 24">
                    <rect x="5" y="4" width="14" height="17" rx="2"/>
                    <path d="M9 4V2h6v2M9 9h6M9 13h6M9 17h4"/>
                </svg>
            </div>

        </div>

        <div class="purchase-stat-card">

            <div class="purchase-stat-info">
                <span>Số lượng hàng nhập</span>
                <strong>
                    {{ number_format($tongSoLuong ?? 0, 0, ',', '.') }}
                </strong>
            </div>

            <div class="purchase-stat-icon">
                <svg viewBox="0 0 24 24">
                    <path d="m12 3 9 4.5v9L12 21l-9-4.5v-9L12 3Z"/>
                    <path d="m3 7.5 9 5 9-5M12 12.5V21"/>
                </svg>
            </div>

        </div>

        <div class="purchase-stat-card">

            <div class="purchase-stat-info">
                <span>Tổng giá trị nhập</span>
                <strong>
                    {{ number_format($tongGiaTri ?? 0, 0, ',', '.') }}đ
                </strong>
            </div>

            <div class="purchase-stat-icon">
                <svg viewBox="0 0 24 24">
                    <rect x="3" y="5" width="18" height="15" rx="2"/>
                    <path d="M3 9h18M15 13h6v4h-6Z"/>
                </svg>
            </div>

        </div>

    </div>


    {{-- TÌM KIẾM VÀ BỘ LỌC --}}
    <form action="{{ route('admin.purchase.index') }}"
          method="GET"
          class="purchase-toolbar"
          id="purchaseFilterForm">

        {{-- Tìm kiếm --}}
        <div class="purchase-search">

            <input type="text"
                   name="search"
                   value="{{ request('search') }}"
                   placeholder="Tìm mã phiếu nhập, người nhập..."
                   autocomplete="off">

            <button type="submit"
                    class="purchase-search-btn"
                    aria-label="Tìm kiếm">

                <svg viewBox="0 0 24 24">
                    <circle cx="11" cy="11" r="7"/>
                    <path d="m20 20-4-4"/>
                </svg>

            </button>

        </div>

        {{-- Nhà cung cấp --}}
        <div class="purchase-filter">

            <select name="nha_cung_cap"
                    onchange="this.form.submit()"
                    aria-label="Lọc nhà cung cấp">

                <option value="">Tất cả nhà cung cấp</option>

                @foreach ($nhaCungCaps ?? [] as $ncc)

                    <option value="{{ $ncc->NhaCungCapID }}"
                        @selected(request('nha_cung_cap') == $ncc->NhaCungCapID)>

                        {{ $ncc->TenNhaCungCap }}

                    </option>

                @endforeach

            </select>

        </div>

        {{-- Tháng --}}
        <div class="purchase-filter purchase-month">

            <select name="month"
                    onchange="this.form.submit()"
                    aria-label="Chọn tháng">

                @for ($month = 1; $month <= 12; $month++)

                    <option value="{{ $month }}"
                        @selected(request('month', now()->month) == $month)>

                        Tháng {{ $month }}

                    </option>

                @endfor

            </select>

        </div>

        {{-- Năm --}}
        <div class="purchase-filter purchase-year">

            <select name="year"
                    onchange="this.form.submit()"
                    aria-label="Chọn năm">

                @for ($year = now()->year; $year >= now()->year - 5; $year--)

                    <option value="{{ $year }}"
                        @selected(request('year', now()->year) == $year)>

                        {{ $year }}

                    </option>

                @endfor

            </select>

        </div>

    </form>


    {{-- DANH SÁCH PHIẾU NHẬP --}}
    <div class="purchase-table-wrapper">

        <table class="purchase-table">

            <thead>
                <tr>
                    <th>STT</th>
                    <th>Mã phiếu nhập</th>
                    <th>Nhà cung cấp</th>
                    <th>Người nhập</th>
                    <th>Ngày nhập</th>
                    <th>Tổng tiền</th>
                    <th>Thao tác</th>
                </tr>
            </thead>

            <tbody>

                @forelse ($phieuNhaps ?? [] as $item)

                    <tr>

                        <td>
                            {{ $phieuNhaps->firstItem() + $loop->index }}
                        </td>

                        <td class="purchase-code">
                            {{ $item->MaPhieuNhapHang }}
                        </td>

                        <td>
                            {{ $item->nhaCungCap->TenNhaCungCap ?? '—' }}
                        </td>

                        <td>
                            {{ $item->nguoiTao
                                ? $item->nguoiTao->Ho . ' ' . $item->nguoiTao->Ten
                                : '—' }}
                        </td>

                        <td>
                            {{ $item->NgayNhapHang
                                ? \Carbon\Carbon::parse($item->NgayNhapHang)->format('d/m/Y')
                                : '—' }}
                        </td>

                        <td class="purchase-price">
                            {{ number_format($item->TongTien, 0, ',', '.') }}đ
                        </td>

                        <td>
                            <button type="button"
                                    class="purchase-view-btn"
                                    data-id="{{ $item->PhieuNhapHangID }}">
                                Xem
                            </button>
                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="7" class="purchase-empty">
                            Không tìm thấy phiếu nhập hàng phù hợp.
                        </td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>


    {{-- PHÂN TRANG --}}
    @if (isset($phieuNhaps) && $phieuNhaps->hasPages())

        <div class="purchase-pagination">

            @if ($phieuNhaps->onFirstPage())

                <span class="purchase-page-btn disabled">
                    &lsaquo;
                </span>

            @else

                <a href="{{ $phieuNhaps->previousPageUrl() }}"
                   class="purchase-page-btn"
                   aria-label="Trang trước">
                    &lsaquo;
                </a>

            @endif

            @php
                $currentPage = $phieuNhaps->currentPage();
                $lastPage = $phieuNhaps->lastPage();

                $startPage = max(1, $currentPage - 2);
                $endPage = min($lastPage, $currentPage + 2);
            @endphp

            @for ($page = $startPage; $page <= $endPage; $page++)

                <a href="{{ $phieuNhaps->url($page) }}"
                   class="purchase-page-btn
                   {{ $currentPage == $page ? 'active' : '' }}">

                    {{ $page }}

                </a>

            @endfor

            @if ($phieuNhaps->hasMorePages())

                <a href="{{ $phieuNhaps->nextPageUrl() }}"
                   class="purchase-page-btn"
                   aria-label="Trang tiếp theo">
                    &rsaquo;
                </a>

            @else

                <span class="purchase-page-btn disabled">
                    &rsaquo;
                </span>

            @endif

        </div>

    @endif



{{-- POPUP NHẬP HÀNG --}}
<dialog id="purchaseModal" class="purchase-modal">

    <div class="purchase-modal-header">
        <h2>NHẬP HÀNG</h2>
        <button type="button" data-close="purchaseModal">&times;</button>
    </div>

    <div class="purchase-modal-body">

        <div class="purchase-form-grid purchase-receipt-fields">
            <label>
                Người nhập
                <input type="text" value="{{ $managerName }}" readonly>
            </label>

            <label>
                Nhà cung cấp
                <select id="purchaseSupplier">
                    <option value="">Chọn nhà cung cấp</option>
                    @foreach ($nhaCungCaps ?? [] as $ncc)
                        @if ($ncc->TrangThai === 'HoatDong')
                            <option value="{{ $ncc->NhaCungCapID }}">
                                {{ $ncc->TenNhaCungCap }}
                            </option>
                        @endif
                    @endforeach
                </select>
            </label>
        </div>

        {{-- CHỌN LOẠI SẢN PHẨM --}}
        <div class="purchase-product-section">

            <h3>Thông tin hàng nhập</h3>

            <div class="purchase-product-type">
                <label>
                    <input type="radio" name="productType"
                           value="existing" checked>
                    Sản phẩm hiện có
                </label>

                <label>
                    <input type="radio" name="productType"
                           value="new">
                    Sản phẩm mới
                </label>
            </div>

            {{-- SẢN PHẨM HIỆN CÓ --}}
            <div id="existingProductFields" class="purchase-form-grid">

                <label>
                    Sản phẩm
                    <select id="purchaseProduct">
                        <option value="">Chọn sản phẩm</option>
                    </select>
                </label>

                <label>
                    Biến thể
                    <select id="purchaseVariant">
                        <option value="">Chọn biến thể</option>
                    </select>
                </label>

                <label>
                    Tồn kho hiện tại
                    <input type="text" id="purchaseStock"
                           value="0" readonly>
                </label>

            </div>

            {{-- SẢN PHẨM MỚI --}}
            <div id="newProductFields" class="purchase-form-grid" hidden>

                <label>
                    Tên sản phẩm
                    <input type="text" id="newProductName"
                           maxlength="200">
                </label>

                <label>
                    Danh mục
                    <select id="newProductCategory">
                        <option value="">Chọn danh mục</option>
                        @foreach ($danhMucs ?? [] as $dm)
                            <option value="{{ $dm->DanhMucID }}">
                                {{ $dm->TenDanhMuc }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <label>
                    Thương hiệu
                    <select id="newProductBrand">
                        <option value="">Chọn thương hiệu</option>
                        @foreach ($thuongHieus ?? [] as $th)
                            <option value="{{ $th->ThuongHieuID }}">
                                {{ $th->TenThuongHieu }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <label>
                    Màu sắc
                    <input type="text" id="newProductColor"
                           maxlength="50">
                </label>

                <label>
                    Kích thước
                    <input type="text" id="newProductSize"
                           placeholder="Ví dụ: 30cm" maxlength="50">
                </label>

            </div>

            {{-- SỐ LƯỢNG VÀ GIÁ NHẬP --}}
            <div class="purchase-form-grid">

                <label>
                    Số lượng nhập
                    <input type="number" id="purchaseQuantity"
                           min="1" max="1000000" value="1">
                </label>

                <label>
                    Giá nhập (đ)
                    <input type="text" id="purchaseCost"
                           inputmode="numeric" autocomplete="off">
                </label>

                <label>
                    Thành tiền
                    <input type="text" id="purchaseAmount"
                           value="0đ" readonly>
                </label>

            </div>

            <div class="purchase-add-line">
                <button type="button" id="addPurchaseItem"
                        class="purchase-add-btn">
                    + Thêm hàng
                </button>
            </div>

        </div>

        {{-- DANH SÁCH HÀNG NHẬP --}}
        <h3>Danh sách hàng nhập</h3>

        <div class="purchase-table-wrapper">
            <table class="purchase-table purchase-detail-table">
                <thead>
                    <tr>
                        <th>STT</th>
                        <th>Sản phẩm</th>
                        <th>Biến thể</th>
                        <th>SL nhập</th>
                        <th>Giá nhập</th>
                        <th>Thành tiền</th>
                        <th>Thao tác</th>
                    </tr>
                </thead>

                <tbody id="purchaseItems">
                    <tr>
                        <td colspan="7" class="purchase-empty">
                            Chưa có hàng nhập.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <label class="purchase-note">
            Ghi chú
            <textarea id="purchaseNote" rows="2"
                      maxlength="1000"
                      placeholder="Ghi chú nhập hàng..."></textarea>
        </label>

        <div class="purchase-total">
            <span>Tổng số lượng: <strong id="purchaseTotalQty">0</strong></span>
            <span>Tổng tiền: <strong id="purchaseTotalCost">0đ</strong></span>
        </div>

        <p id="purchaseError" class="purchase-error" role="alert" hidden></p>

    </div>

    <div class="purchase-modal-footer">
        <button type="button" class="purchase-close-btn"
                data-close="purchaseModal">
            Đóng
        </button>

        <button type="button" class="purchase-submit-btn"
                id="submitPurchase">
            Nhập hàng
        </button>
    </div>

</dialog>


{{-- POPUP XÁC NHẬN NHẬP HÀNG --}}
<dialog id="purchaseConfirmModal" class="purchase-modal purchase-confirm-modal"
        aria-labelledby="purchaseConfirmTitle" aria-describedby="purchaseConfirmQuestion">
    <form method="dialog">
        <header class="purchase-confirm-header">
            <h2 id="purchaseConfirmTitle">Xác nhận</h2>
            <button type="submit" class="purchase-confirm-dismiss" value="cancel"
                    aria-label="Đóng xác nhận">&times;</button>
        </header>
        <p id="purchaseConfirmQuestion">Xác nhận nhập hàng và cập nhật tồn kho?</p>
        <div class="purchase-confirm-actions">
            <button type="submit" class="purchase-close-btn" value="cancel" autofocus>Hủy</button>
            <button type="submit" class="purchase-submit-btn" value="confirm">Xác nhận</button>
        </div>
    </form>
</dialog>

{{-- POPUP XEM CHI TIẾT --}}
<dialog id="purchaseDetailModal" class="purchase-modal">

    <div class="purchase-modal-header">
        <h2>CHI TIẾT PHIẾU NHẬP</h2>
        <button type="button" data-close="purchaseDetailModal">
            &times;
        </button>
    </div>

    <div class="purchase-modal-body" id="purchaseDetailContent">
        Đang tải dữ liệu...
    </div>

    <div class="purchase-modal-footer">
        <button type="button" class="purchase-close-btn"
                data-close="purchaseDetailModal">
            Đóng
        </button>
    </div>

</dialog>

{{-- DỮ LIỆU CHO JAVASCRIPT --}}
@php
    $purchaseData = [
        'products' => $sanPhams ?? [],
        'storeUrl' => route('admin.purchase.store'),
        'requestId' => (string) \Illuminate\Support\Str::uuid(),
        'detailUrl' => url('/admin/purchase'),
        'csrfToken' => csrf_token()
    ];
@endphp

<script type="application/json" id="purchaseData">
    @json($purchaseData)
</script>

</div>


@endsection

@push('scripts')
    @vite('resources/js/admin/purchase.js')
@endpush
