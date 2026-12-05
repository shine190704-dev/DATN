@extends('layouts.admin')

@section('content')

@vite(['resources/css/admin/system-log.css', 'resources/js/admin/system-log.js'])

<div class="system-log-page">

    {{-- TIÊU ĐỀ --}}
    <h1 class="system-log-title">
        <a href="{{ route('admin.system-log.index') }}" title="Đặt lại tìm kiếm và bộ lọc">
            LỊCH SỬ HỆ THỐNG
        </a>
    </h1>

    {{-- TÌM KIẾM VÀ BỘ LỌC --}}
    <form
        id="systemLogFilterForm"
        method="GET"
        action="{{ route('admin.system-log.index') }}"
    >

        <div class="system-log-toolbar">

            {{-- Thanh tìm kiếm --}}
            <div class="system-log-search">

                <input
                    type="text"
                    name="search"
                    value="{{ $search }}"
                    placeholder="Tìm kiếm lịch sử..."
                    maxlength="200"
                >

                <button type="submit" aria-label="Tìm kiếm">
                    <svg viewBox="0 0 24 24">
                        <circle cx="10.5" cy="10.5" r="6.5"/>
                        <path d="m16 16 5 5"/>
                    </svg>
                </button>

            </div>

            {{-- Bộ lọc phân hệ --}}
            <div class="system-log-filter">

                <select name="phan_he" id="filterPhanHe">

                    <option value="">Phân hệ</option>

                    @foreach($phanHes as $item)

                        <option
                            value="{{ $item }}"
                            @selected($phanHe === $item)
                        >
                            {{ $systemLogModuleLabels[$item] ?? $item }}
                        </option>

                    @endforeach

                </select>

            </div>

            {{-- Bộ lọc hành động --}}
            <div class="system-log-filter">

                <select name="hanh_dong" id="filterHanhDong">

                    <option value="">Hành động</option>

                    @foreach($hanhDongs as $item)

                        <option
                            value="{{ $item }}"
                            @selected($hanhDong === $item)
                        >
                            {{ $systemLogActionLabels[$item] ?? $item }}
                        </option>

                    @endforeach

                </select>

            </div>

            {{-- Bộ lọc thời gian --}}
            <div class="system-log-filter">

                <select name="thoi_gian" id="filterThoiGian">

                    <option value="">Thời gian</option>

                    <option value="today"
                        @selected($thoiGian === 'today')>
                        Hôm nay
                    </option>

                    <option value="yesterday"
                        @selected($thoiGian === 'yesterday')>
                        Hôm qua
                    </option>

                    <option value="7"
                        @selected($thoiGian === '7')>
                        7 ngày gần đây
                    </option>

                    <option value="30"
                        @selected($thoiGian === '30')>
                        30 ngày gần đây
                    </option>

                    <option value="90"
                        @selected($thoiGian === '90')>
                        90 ngày gần đây
                    </option>

                    <option value="custom"
                        @selected($thoiGian === 'custom')>
                        Tùy chọn thời gian
                    </option>

                </select>

            </div>

        </div>

        {{-- Khoảng thời gian tùy chọn --}}
        <div
            id="systemLogCustomDate"
            class="system-log-custom-date"
            @if($thoiGian !== 'custom') hidden @endif
        >

            <div class="system-log-date-field">

                <label for="filterTuNgay">
                    Từ ngày
                </label>

                <input
                    type="date"
                    name="tu_ngay"
                    id="filterTuNgay"
                    value="{{ $tuNgay }}"
                    max="{{ now()->format('Y-m-d') }}"
                    @disabled($thoiGian !== 'custom')
                    @required($thoiGian === 'custom')
                >

            </div>

            <div class="system-log-date-field">

                <label for="filterDenNgay">
                    Đến ngày
                </label>

                <input
                    type="date"
                    name="den_ngay"
                    id="filterDenNgay"
                    value="{{ $denNgay }}"
                    max="{{ now()->format('Y-m-d') }}"
                    @disabled($thoiGian !== 'custom')
                    @required($thoiGian === 'custom')
                >

            </div>

            <button
                type="submit"
                class="system-log-apply-btn"
            >
                Áp dụng
            </button>

        </div>

    </form>

    {{-- THÔNG BÁO LỖI --}}
    @if($errors->any())

        <div class="system-log-error">

            @foreach($errors->all() as $error)
                <p>{{ $error }}</p>
            @endforeach

        </div>

    @endif

    {{-- BẢNG LỊCH SỬ HỆ THỐNG --}}
    <div class="system-log-table-wrapper">

        <table class="system-log-table">

            <thead>

                <tr>
                    <th>Thời gian</th>
                    <th>Người thao tác</th>
                    <th>Phân hệ</th>
                    <th>Hành động</th>
                    <th>Đối tượng</th>
                    <th>Nội dung</th>
                </tr>

            </thead>

            <tbody>

                @forelse($nhatKys as $nhatKy)

                    @php

                        // Chuẩn hóa hành động để xác định màu sắc
                        $action = \Illuminate\Support\Str::lower(
                            \Illuminate\Support\Str::ascii(
                                trim($nhatKy->HanhDong)
                            )
                        );

                        $action = preg_replace('/[^a-z0-9]/', '', $action);
                        $actionLabel = $systemLogActionLabels[$nhatKy->HanhDong]
                            ?? $nhatKy->HanhDong;

                        $actionClass = match($action) {

                            'moitao',
                            'choxacnhan',
                            'danggiao'
                                => 'action-warning',

                            'them',
                            'tao',
                            'create',
                            'store'
                                => 'action-success',

                            'daxacnhan',
                            'dagiao',
                            'xacnhan',
                            'duyet',
                            'mokhoa',
                            'moban',
                            'hoanthanh'
                                => 'action-success',

                            'sua',
                            'capnhat',
                            'update',
                            'edit'
                                => 'action-warning',

                            'xoa',
                            'huy',
                            'dahuy',
                            'khoa',
                            'tuchoi',
                            'ngungban',
                            'delete',
                            'destroy'
                                => 'action-danger',

                            default => 'action-default',

                        };

                        // Lấy thông tin người thao tác
                        $nguoiThaoTac = $nhatKy->nguoiThaoTac;

                        $vaiTro = match($nguoiThaoTac?->VaiTro) {
                            'Admin' => 'Admin',
                            'NhanVien' => 'Nhân viên',
                            default => '—',
                        };

                        $doiTuong = $orderTargets->get($nhatKy->DoiTuong)
                            ?? (trim($nhatKy->DoiTuong ?? '') ?: '—');
                        $moTa = trim($nhatKy->MoTa ?? '');

                        if ($nhatKy->PhanHe === 'DonHang' && in_array(
                            \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($moTa)),
                            ['', 'thay doi trang thai don hang', 'khong co'],
                            true
                        )) {
                            $moTa = match ($nhatKy->HanhDong) {
                                'DaXacNhan' => "Xác nhận đơn hàng {$doiTuong}.",
                                'DangGiao' => "Chuyển đơn hàng {$doiTuong} sang đang giao.",
                                'DaGiao' => "Xác nhận đã giao đơn hàng {$doiTuong}.",
                                'DaHuy' => "Hủy đơn hàng {$doiTuong}.",
                                default => "Cập nhật trạng thái đơn hàng {$doiTuong}.",
                            };
                        }

                    @endphp

                    <tr>

                        {{-- Thời gian --}}
                        <td class="system-log-time">

                            {{ $nhatKy->NgayTao?->format('d/m/Y H:i') }}

                        </td>

                        {{-- Người thao tác --}}
                        <td>

                            {{ $vaiTro }}

                        </td>

                        {{-- Phân hệ --}}
                        <td>
                            {{ $systemLogModuleLabels[$nhatKy->PhanHe] ?? $nhatKy->PhanHe }}
                        </td>

                        {{-- Hành động --}}
                        <td>

                            <span class="system-log-action {{ $actionClass }}">
                                {{ $actionLabel }}
                            </span>

                        </td>

                        <td>{{ $doiTuong }}</td>
                        <td class="system-log-description">{{ $moTa ?: '—' }}</td>

                    </tr>

                @empty

                    <tr>

                        <td colspan="6" class="system-log-empty">

                            Không tìm thấy lịch sử hệ thống.

                        </td>

                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    {{-- PHÂN TRANG --}}
    @if ($nhatKys->hasPages())

        <div class="system-log-pagination">

            @if ($nhatKys->onFirstPage())
                <span class="system-log-page-btn disabled" aria-disabled="true">
                    &lsaquo;
                </span>
            @else
                <a href="{{ $nhatKys->previousPageUrl() }}"
                   class="system-log-page-btn"
                   aria-label="Trang trước">
                    &lsaquo;
                </a>
            @endif

            @php
                $currentPage = $nhatKys->currentPage();
                $lastPage = $nhatKys->lastPage();
                $startPage = max(1, $currentPage - 2);
                $endPage = min($lastPage, $currentPage + 2);
            @endphp

            @for ($page = $startPage; $page <= $endPage; $page++)
                <a href="{{ $nhatKys->url($page) }}"
                   class="system-log-page-btn {{ $currentPage === $page ? 'active' : '' }}"
                   @if ($currentPage === $page) aria-current="page" @endif>
                    {{ $page }}
                </a>
            @endfor

            @if ($nhatKys->hasMorePages())
                <a href="{{ $nhatKys->nextPageUrl() }}"
                   class="system-log-page-btn"
                   aria-label="Trang tiếp theo">
                    &rsaquo;
                </a>
            @else
                <span class="system-log-page-btn disabled" aria-disabled="true">
                    &rsaquo;
                </span>
            @endif

        </div>

    @endif

</div>

@endsection
