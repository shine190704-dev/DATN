@extends('layouts.admin')

@section('title', 'Lịch sử hệ thống - Dollie')

@section('content')

@vite(['resources/css/admin/system-log.css', 'resources/js/admin/system-log.js'])

<div class="system-log-page">

    {{-- TIÊU ĐỀ --}}
    <h1 class="system-log-title">
        <a href="{{ route('admin.system-log.index') }}" title="Đặt lại tìm kiếm và bộ lọc">
            LỊCH SỬ HỆ THỐNG
        </a>
    </h1>

    {{-- Giữ nguyên bộ lọc khi tìm kiếm hoặc chuyển trang. --}}
    <form id="systemLogFilterForm" method="GET" action="{{ route('admin.system-log.index') }}">
        <div class="system-log-toolbar">
            <div class="system-log-search">
                <input type="text" name="search" value="{{ $filters['search'] ?? '' }}"
                       aria-label="Tìm kiếm lịch sử" maxlength="200"
                       placeholder="Tìm theo người, hành động, đối tượng...">
                <button type="submit" aria-label="Tìm kiếm">
                    <svg viewBox="0 0 24 24">
                        <circle cx="10.5" cy="10.5" r="6.5"/>
                        <path d="m16 16 5 5"/>
                    </svg>
                </button>
            </div>
            <div class="system-log-filter">
                <select name="phan_he" id="filterPhanHe" aria-label="Phân hệ">
                    <option value="">Phân hệ</option>
                    @foreach($phanHes as $code => $label)
                        <option value="{{ $code }}" @selected(($filters['phan_he'] ?? '') === $code)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="system-log-filter">
                <select name="hanh_dong" id="filterHanhDong" aria-label="Hành động">
                    <option value="">Hành động</option>
                    @foreach($hanhDongs as $code => $label)
                        <option value="{{ $code }}" @selected(($filters['hanh_dong'] ?? '') === $code)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>
            @php
                $period = $filters['thoi_gian'] ?? '';
            @endphp
            <div class="system-log-filter">
                <select name="thoi_gian" id="filterThoiGian" aria-label="Thời gian">
                    <option value="">Thời gian</option>
                    <option value="today" @selected($period === 'today')>Hôm nay</option>
                    <option value="yesterday" @selected($period === 'yesterday')>Hôm qua</option>
                    @foreach(['7', '30', '90'] as $days)
                        <option value="{{ $days }}" @selected($period === $days)>{{ $days }} ngày gần đây</option>
                    @endforeach
                    <option value="custom" @selected($period === 'custom')>Tùy chọn thời gian</option>
                </select>
            </div>
        </div>

        {{-- Chỉ gửi hai mốc ngày khi người dùng chọn khoảng thời gian tùy chỉnh. --}}
        <div id="systemLogCustomDate" class="system-log-custom-date" @if($period !== 'custom') hidden @endif>
            <div class="system-log-date-field">
                <label for="filterTuNgay">Từ ngày</label>
                <input type="date" name="tu_ngay" id="filterTuNgay" value="{{ $filters['tu_ngay'] ?? '' }}"
                       max="{{ now()->toDateString() }}" @disabled($period !== 'custom') @required($period === 'custom')>
            </div>
            <div class="system-log-date-field">
                <label for="filterDenNgay">Đến ngày</label>
                <input type="date" name="den_ngay" id="filterDenNgay" value="{{ $filters['den_ngay'] ?? '' }}"
                       max="{{ now()->toDateString() }}" @disabled($period !== 'custom') @required($period === 'custom')>
            </div>
            <button type="submit" class="system-log-apply-btn">Áp dụng</button>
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
                    <th>Chi tiết</th>
                </tr>
            </thead>
            <tbody>
                @forelse($nhatKys as $log)
                    <tr>
                        <td class="system-log-time">
                            {{ $log['time']?->format('d/m/Y H:i') }}
                        </td>
                        <td class="system-log-actor">
                            <strong>{{ $log['name'] }}</strong>
                            <small>{{ $log['role'] }}</small>
                        </td>
                        <td>{{ $log['module'] }}</td>
                        <td>
                            <span class="system-log-action action-{{ $log['color'] }}">
                                {{ $log['action'] }}
                            </span>
                        </td>
                        <td>{{ $log['target'] }}</td>
                        <td class="system-log-description">
                            <span>{{ $log['summary'] ?: '—' }}</span>
                        </td>
                        <td>
                            <button type="button" class="system-log-view"
                                    aria-label="Xem chi tiết nhật ký #{{ $log['id'] }}"
                                    aria-haspopup="dialog" aria-controls="log-{{ $log['id'] }}"
                                    title="Xem chi tiết">
                                <svg width="19" height="19" viewBox="0 0 24 24" fill="none"
                                     stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                    <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z"/>
                                    <circle cx="12" cy="12" r="3"/>
                                </svg>
                            </button>
                            <dialog class="system-log-dialog" id="log-{{ $log['id'] }}"
                                    aria-labelledby="log-title-{{ $log['id'] }}">
                                <form method="dialog" class="log-dialog-heading">
                                    <h2 id="log-title-{{ $log['id'] }}">Chi tiết lịch sử hệ thống</h2>
                                    <button aria-label="Đóng" autofocus>×</button>
                                </form>
                                <div class="log-dialog-body">
                                    <dl class="log-details">
                                        <div>
                                            <dt>Người thao tác</dt>
                                            <dd>{{ $log['name'] }} ({{ $log['role'] }})</dd>
                                        </div>
                                        <div>
                                            <dt>Thời gian</dt>
                                            <dd>{{ $log['time']?->format('d/m/Y H:i:s') }}</dd>
                                        </div>
                                        <div>
                                            <dt>Phân hệ</dt>
                                            <dd>{{ $log['module'] }}</dd>
                                        </div>
                                        <div>
                                            <dt>Hành động</dt>
                                            <dd>{{ $log['action'] }}</dd>
                                        </div>
                                        <div>
                                            <dt>Đối tượng</dt>
                                            <dd>{{ $log['target'] }}</dd>
                                        </div>
                                        <div class="log-full-description">
                                            <dt>Nội dung</dt>
                                            <dd>{{ $log['description'] }}</dd>
                                        </div>
                                    </dl>
                                    @if($log['changes'])
                                        <table class="log-changes">
                                            <caption>Thông tin thay đổi</caption>
                                            <thead>
                                                <tr>
                                                    <th scope="col">Thuộc tính</th>
                                                    <th scope="col">Trước thay đổi</th>
                                                    <th scope="col">Sau thay đổi</th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach($log['changes'] as [$field, $old, $new])
                                                    <tr>
                                                        <th scope="row">{{ $field }}</th>
                                                        <td>{{ $old }}</td>
                                                        <td>{{ $new }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    @else
                                        <p class="log-no-changes">Nhật ký này không có dữ liệu để so sánh.</p>
                                    @endif
                                </div>
                            </dialog>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="system-log-empty">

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
