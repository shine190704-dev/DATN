@extends('layouts.admin')

@section('content')
{{-- SupplierController cấp canManageSuppliers từ tài khoản đã xác minh.
     Admin nhận các nút, popup và JavaScript quản lý. Nhân viên dùng danh sách và tìm kiếm. --}}
@vite('resources/css/admin/supplier.css')
@if ($canManageSuppliers)
    @vite('resources/js/admin/supplier.js')
@endif

<div class="supplier-page">

    {{-- Tiêu đề và nút thêm --}}
    <div class="supplier-heading">
        <h2>QUẢN LÝ NHÀ CUNG CẤP</h2>

        @if ($canManageSuppliers)
            <button
                type="button"
                class="supplier-btn supplier-btn-primary"
                id="btnAddSupplier"
            >
                Thêm nhà cung cấp +
            </button>
        @endif
    </div>

    {{-- Thông báo --}}
    @if (session('success'))
        <div class="supplier-alert supplier-alert-success">
            {{ session('success') }}
        </div>
    @endif

    @if (session('error'))
        <div class="supplier-alert supplier-alert-error">
            {{ session('error') }}
        </div>
    @endif

    <div
        class="supplier-alert supplier-alert-success"
        id="supplierSuccess"
        hidden
    ></div>

    {{-- Tìm kiếm --}}
    <form
        action="{{ route('admin.supplier.index') }}"
        method="GET"
        class="supplier-search"
    >
        <input
            type="text"
            name="search"
            value="{{ $search ?? '' }}"
            placeholder="Tìm theo mã hoặc tên nhà cung cấp..."
            aria-label="Tìm kiếm nhà cung cấp"
        >

        <button type="submit" aria-label="Tìm kiếm">
            <span class="supplier-search-icon"></span>
        </button>
    </form>

    {{-- Bảng nhà cung cấp --}}
    <div class="supplier-table-wrap">
        <table class="supplier-table">

            <thead>
                <tr>
                    <th>Mã NCC</th>
                    <th>Tên nhà cung cấp</th>
                    <th>Số điện thoại</th>
                    <th>Email</th>
                    <th>Địa chỉ</th>
                    <th>Trạng thái</th>
                    @if ($canManageSuppliers)
                        <th>Chi tiết</th>
                    @endif
                </tr>
            </thead>

            <tbody>
                @forelse ($nhaCungCaps as $ncc)
                    <tr>

                        <td>{{ $ncc->NhaCungCapID }}</td>

                        <td>{{ $ncc->TenNhaCungCap }}</td>

                        <td>{{ $ncc->SoDienThoai }}</td>

                        <td>{{ $ncc->Email }}</td>

                        <td>{{ $ncc->DiaChi }}</td>

                        <td>
                            @if ($ncc->TrangThai === 'HoatDong')
                                <span class="supplier-status active">
                                    Hoạt động
                                </span>
                            @else
                                <span class="supplier-status inactive">
                                    Ngừng hoạt động
                                </span>
                            @endif
                        </td>

                        @if ($canManageSuppliers)
                            <td class="supplier-actions">

                                <button
                                    type="button"
                                    class="supplier-btn supplier-btn-edit"
                                    data-supplier-action="edit"
                                    data-supplier-id="{{ $ncc->NhaCungCapID }}"
                                >
                                    Sửa
                                </button>

                                <button
                                    type="button"
                                    class="supplier-btn supplier-btn-delete"
                                    data-supplier-action="delete"
                                    data-supplier-id="{{ $ncc->NhaCungCapID }}"
                                    data-supplier-name="{{ $ncc->TenNhaCungCap }}"
                                >
                                    Xóa
                                </button>

                            </td>
                        @endif

                    </tr>

                @empty

                    <tr>
                        <td colspan="{{ $canManageSuppliers ? 7 : 6 }}" class="supplier-empty">

                            @if (!empty($search))
                                Không tìm thấy nhà cung cấp phù hợp.
                            @else
                                Chưa có nhà cung cấp nào.
                            @endif

                        </td>
                    </tr>

                @endforelse
            </tbody>

        </table>
    </div>

    {{-- Phân trang --}}
    @if ($nhaCungCaps->hasPages())
        <div class="supplier-pagination">
            {{ $nhaCungCaps->links() }}
        </div>
    @endif

</div>


@if ($canManageSuppliers)
{{-- Popup thêm / sửa nhà cung cấp --}}
<div
    class="supplier-modal-overlay"
    id="supplierModal"
    aria-hidden="true"
    hidden
>
    <div
        class="supplier-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="supplierModalTitle"
    >

        <button
            type="button"
            class="supplier-modal-close"
            id="btnCloseSupplierModal"
            aria-label="Đóng"
        >
            ×
        </button>

        <h3 id="supplierModalTitle">
            THÊM NHÀ CUNG CẤP
        </h3>

        <form
            id="supplierForm"
            action="{{ route('admin.supplier.store') }}"
            method="POST"
            novalidate
        >
            @csrf

            <input type="hidden" id="supplierId">

            {{-- Tên nhà cung cấp --}}
            <div class="supplier-form-group">

                <label for="TenNhaCungCap">
                    Tên nhà cung cấp
                </label>

                <input
                    type="text"
                    id="TenNhaCungCap"
                    name="TenNhaCungCap"
                    maxlength="200"
                    placeholder="Nhập tên nhà cung cấp..."
                    required
                >

                <small
                    class="supplier-error"
                    data-error="TenNhaCungCap"
                ></small>

            </div>

            {{-- Số điện thoại và Email --}}
            <div class="supplier-form-row">

                <div class="supplier-form-group">

                    <label for="SoDienThoai">
                        Số điện thoại
                    </label>

                    <input
                        type="tel"
                        id="SoDienThoai"
                        name="SoDienThoai"
                        inputmode="numeric"
                        autocomplete="tel"
                        minlength="7"
                        maxlength="15"
                        pattern="[0-9]{7,15}"
                        title="Số điện thoại gồm từ 7 đến 15 chữ số."
                        placeholder="Nhập số điện thoại..."
                        required
                    >

                    <small
                        class="supplier-error"
                        data-error="SoDienThoai"
                    ></small>

                </div>

                <div class="supplier-form-group">

                    <label for="Email">Email</label>

                    <input
                        type="email"
                        id="Email"
                        name="Email"
                        maxlength="150"
                        pattern=".+@.+\..{2,}"
                        title="Email phải có tên miền hợp lệ, ví dụ ten@domain.com."
                        placeholder="Nhập email..."
                        required
                    >

                    <small
                        class="supplier-error"
                        data-error="Email"
                    ></small>

                </div>

            </div>

            {{-- Địa chỉ --}}
            <div class="supplier-form-group">

                <label for="DiaChi">Địa chỉ</label>

                <textarea
                    id="DiaChi"
                    name="DiaChi"
                    maxlength="225"
                    rows="3"
                    placeholder="Nhập địa chỉ..."
                    required
                ></textarea>

                <small
                    class="supplier-error"
                    data-error="DiaChi"
                ></small>

            </div>

            {{-- Thông báo lỗi --}}
            <div
                class="supplier-form-message"
                id="supplierFormMessage"
                role="alert"
                hidden
            ></div>

            {{-- Nút thao tác --}}
            <div class="supplier-modal-actions">

                <button
                    type="button"
                    class="supplier-btn supplier-btn-cancel"
                    id="btnCancelSupplier"
                >
                    Hủy
                </button>

                <button
                    type="submit"
                    class="supplier-btn supplier-btn-save"
                    id="btnSaveSupplier"
                >
                    Lưu nhà cung cấp
                </button>

            </div>

        </form>
    </div>
</div>


{{-- Popup xác nhận xóa --}}
<div
    class="supplier-modal-overlay"
    id="supplierDeleteModal"
    aria-hidden="true"
    hidden
>
    <div
        class="supplier-modal supplier-delete-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="supplierDeleteTitle"
    >

        <button
            type="button"
            class="supplier-modal-close"
            id="btnCloseDeleteSupplier"
            aria-label="Đóng"
        >
            ×
        </button>

        <h3 id="supplierDeleteTitle">
            XÁC NHẬN XÓA
        </h3>

        <p>
            Bạn có chắc muốn xóa nhà cung cấp
            <strong id="deleteSupplierName"></strong>
            không?
        </p>

        <div
            class="supplier-form-message"
            id="supplierDeleteMessage"
            role="alert"
            hidden
        ></div>

        <form id="deleteSupplierForm" method="POST">

            @csrf
            @method('DELETE')

            <div class="supplier-modal-actions">

                <button
                    type="button"
                    class="supplier-btn supplier-btn-cancel"
                    id="btnCancelDeleteSupplier"
                >
                    Hủy
                </button>

                <button
                    type="submit"
                    class="supplier-btn supplier-btn-delete"
                    id="btnConfirmDeleteSupplier"
                >
                    Xác nhận xóa
                </button>

            </div>

        </form>

    </div>
</div>


{{-- Dữ liệu cho JavaScript --}}
<div
    id="supplierPageConfig"
    data-config="{{ json_encode([
        'storeUrl' => route('admin.supplier.store'),
        'showUrl' => route('admin.supplier.show', ['id' => '__ID__']),
        'updateUrl' => route('admin.supplier.update', ['id' => '__ID__']),
        'deleteUrl' => route('admin.supplier.destroy', ['id' => '__ID__']),
        'csrfToken' => csrf_token(),
    ]) }}"
></div>
@endif

@endsection
