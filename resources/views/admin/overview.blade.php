<!DOCTYPE html>
<html lang="vi">

<head>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Merriweather:wght@400;700&display=swap" rel="stylesheet">

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Tổng quan - Dollie</title>

    @vite([
        'resources/css/admin/dashboard.css',
        'resources/css/admin/overview.css'
    ])
</head>

<body>

<div class="admin-overview admin-shell">

    @include('admin.partials.sidebar')

    <main class="admin-main">

        {{-- TIÊU ĐỀ --}}
        <div class="admin-page-title">
            <h1>THỐNG KÊ TỔNG QUAN</h1>
        </div>

        {{-- BỘ LỌC THỜI GIAN --}}
        <form action="{{ route('admin.overview') }}"
              method="GET"
              class="admin-filter">

            <div class="admin-filter-group">
                <label for="tu_ngay">Từ ngày</label>

                <input
                    type="text"
                    id="tu_ngay"
                    name="tu_ngay"
                    value="{{ $tuNgayForm }}"
                    placeholder="dd/mm/yyyy"
                    inputmode="numeric"
                    maxlength="10"
                >
            </div>

            <div class="admin-filter-group">
                <label for="den_ngay">Đến ngày</label>

                <input
                    type="text"
                    id="den_ngay"
                    name="den_ngay"
                    value="{{ $denNgayForm }}"
                    placeholder="dd/mm/yyyy"
                    inputmode="numeric"
                    maxlength="10"
                >
            </div>

            <button type="submit" class="admin-filter-button">
                Xem thống kê
            </button>

        </form>

        <nav class="admin-quick-range" aria-label="Chọn nhanh khoảng thời gian">
            @foreach($chonNhanh as $khoang)
                <a href="{{ $khoang['url'] }}"
                   @class(['active' => $khoang['dangChon']])
                   @if($khoang['dangChon']) aria-current="true" @endif>{{ $khoang['nhan'] }}</a>
            @endforeach
        </nav>

        @if($dateRangeError)
            <p class="admin-filter-error" role="alert">
                {{ $dateRangeError }}
            </p>
        @endif

        {{-- KHOẢNG THỜI GIAN ĐANG XEM --}}
        <div class="admin-viewing-date">
            Đang xem:
            {{ $tuNgay->format('d/m/Y') }}
            —
            {{ $denNgay->format('d/m/Y') }}
        </div>

        @php
            $dinhDangTien = fn (int $tien) => number_format($tien, 0, ',', '.') . '₫';
            $soVoiKyTruoc = array_map(fn (?float $phanTram) => match (true) {
                $phanTram === null => 'Chưa có dữ liệu so sánh',
                $phanTram > 0 => '▲ Tăng ' . str_replace('.', ',', $phanTram) . '% so với kỳ trước',
                $phanTram < 0 => '▼ Giảm ' . str_replace('.', ',', abs($phanTram)) . '% so với kỳ trước',
                default => 'Bằng kỳ trước',
            }, $thongKe['soVoiKyTruoc']);
        @endphp

        {{-- 4 Ô THỐNG KÊ --}}
        <section class="admin-statistics">

            {{-- DOANH THU --}}
            <div class="admin-stat-card">

                <div class="admin-stat-icon">
                    <svg viewBox="0 0 24 24">
                        <path d="M12 3v18"/>
                        <path d="M16 7.5c0-2-1.5-3-4-3s-4 1-4 3
                                 1.5 2.8 4 3.5
                                 4 1.5 4 3.5
                                 -1.5 3-4 3
                                 -4 1-4-3"/>
                    </svg>
                </div>

                <div class="admin-stat-content">
                    <strong>
                        {{ $dinhDangTien($thongKe['doanhThu']) }}
                    </strong>
                    <span>Doanh thu</span>
                    <small>{{ $soVoiKyTruoc['doanhThu'] }}</small>
                </div>

            </div>

            {{-- TỔNG ĐƠN HÀNG --}}
            <div class="admin-stat-card">

                <div class="admin-stat-icon">
                    <svg viewBox="0 0 24 24">
                        <path d="M5 9h14l-1 11H6L5 9z"/>
                        <path d="M8 9V7a4 4 0 0 1 8 0v2"/>
                    </svg>
                </div>

                <div class="admin-stat-content">
                    <strong>{{ $thongKe['tongDonHang'] }}</strong>
                    <span>Tổng đơn hàng</span>
                    <small>{{ $soVoiKyTruoc['tongDonHang'] }}</small>
                </div>

            </div>

            {{-- KHÁCH HÀNG MỚI --}}
            <div class="admin-stat-card">

                <div class="admin-stat-icon">
                    <svg viewBox="0 0 24 24">
                        <circle cx="9" cy="8" r="3"/>
                        <circle cx="17" cy="9" r="2.5"/>
                        <path d="M3.5 19c.5-3.5 2.5-5 5.5-5s5 1.5 5.5 5"/>
                        <path d="M14 14c2.5-.5 5 1 6 4"/>
                    </svg>
                </div>

                <div class="admin-stat-content">
                    <strong>{{ $thongKe['khachHangMoi'] }}</strong>
                    <span>Khách hàng mới</span>
                    <small>{{ $soVoiKyTruoc['khachHangMoi'] }}</small>
                </div>

            </div>

            {{-- ĐỔI TRẢ --}}
            <a href="{{ route('admin.refund.index', ['status' => 'pending']) }}"
               aria-label="Mở trang yêu cầu đổi trả chờ xử lý"
               class="admin-stat-card admin-stat-card-link">

                <div class="admin-stat-icon">
                    <svg viewBox="0 0 24 24">
                        <path d="M5 4h14v16l-7-4-7 4z"/>
                        <path d="M9 9h6"/>
                        <path d="M9 12h4"/>
                    </svg>
                </div>

                <div class="admin-stat-content">
                    <strong>{{ $thongKe['hoanTienChoXuLy'] }}</strong>
                    <span>Đổi trả chờ xử lý</span>
                    <small>Số hiện tại, không theo ngày lọc</small>
                </div>

            </a>

        </section>

        {{-- DOANH THU --}}
        @php
            $chiTiet = $thongKe['chiTietDoanhThu'];
            $tienCaoNhat = max(0, $bieuDo->max('tien') ?? 0);
            $tienThapNhat = min(0, $bieuDo->min('tien') ?? 0);
            $bienDo = $tienCaoNhat - $tienThapNhat;
            $viTri = fn (int|float $tien) => round(($tienCaoNhat - $tien) / $bienDo * 100, 2);
            $buocNhan = max(1, (int) ceil($bieuDo->count() / 8));
        @endphp
        <section class="admin-summary-panel admin-revenue">
            <div class="admin-summary-heading">
                <h2>DOANH THU</h2>
                <strong>Tính theo ngày đơn hoàn thành</strong>
            </div>

            <div class="admin-revenue-layout">
                <dl class="admin-revenue-detail">
                    <div><dt>Tiền hàng ({{ $chiTiet['soDon'] }} đơn)</dt><dd>{{ $dinhDangTien($chiTiet['tienHang']) }}</dd></div>
                    <div><dt>Giảm giá</dt><dd>− {{ $dinhDangTien($chiTiet['giamGia']) }}</dd></div>
                    <div><dt>Hoàn tiền</dt><dd>− {{ $dinhDangTien($chiTiet['hoanTien']) }}</dd></div>
                    <div class="total"><dt>Doanh thu</dt><dd>{{ $dinhDangTien($chiTiet['doanhThu']) }}</dd></div>
                    <div class="note"><dt>Phí ship đã thu (không tính vào doanh thu)</dt><dd>{{ $dinhDangTien($chiTiet['phiShip']) }}</dd></div>
                    <div class="note"><dt>Trung bình mỗi đơn, chưa trừ hoàn tiền</dt><dd>{{ $dinhDangTien($chiTiet['trungBinhDon']) }}</dd></div>
                </dl>

                @if($bienDo > 0)
                    <div class="admin-revenue-chart-area">
                        <div class="admin-revenue-chart" role="group" aria-label="Biểu đồ doanh thu theo thời gian">
                            @foreach(array_unique([$tienCaoNhat, 0, $tienThapNhat]) as $moc)
                                <div class="admin-revenue-line" style="top: {{ $viTri($moc) }}%"><span>{{ $dinhDangTien($moc) }}</span></div>
                            @endforeach

                            <div class="admin-revenue-columns">
                                @foreach($bieuDo as $cot)
                                    <div class="admin-revenue-column" tabindex="0"
                                         aria-label="{{ $cot['nhan'] }}: {{ $dinhDangTien($cot['tien']) }}">
                                        @if($cot['tien'] !== 0)
                                            <i @class(['negative' => $cot['tien'] < 0])
                                               style="top: {{ $viTri(max($cot['tien'], 0)) }}%; height: {{ round(abs($cot['tien']) / $bienDo * 100, 2) }}%"></i>
                                        @endif
                                        @if($loop->index % $buocNhan === 0)
                                            <span class="label">{{ $cot['nhan'] }}</span>
                                        @endif
                                        <span class="tooltip"><strong>{{ $dinhDangTien($cot['tien']) }}</strong>{{ $cot['nhan'] }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        @if($tienThapNhat < 0)
                            <p class="admin-revenue-hint">Cột đỏ bên dưới: tiền hoàn trong ngày nhiều hơn tiền bán.</p>
                        @endif
                    </div>
                @else
                    <p class="admin-revenue-empty">Chưa có doanh thu trong khoảng thời gian này.</p>
                @endif
            </div>
        </section>

        <section class="admin-summary-panel admin-order-summary">
            <div class="admin-summary-heading">
                <h2>THỐNG KÊ ĐƠN HÀNG</h2>
                <strong>Tổng: {{ $thongKe['tongDonHang'] }} đơn · Tỷ lệ hủy: {{ str_replace('.', ',', $thongKe['tyLeHuy']) }}%</strong>
            </div>

            <div class="admin-order-status-grid">
                @foreach($thongKe['donHangTheoTrangThai'] as $nhom)
                    <div class="admin-order-status-card {{ $nhom['tone'] }}">
                        <strong>{{ $nhom['count'] }}</strong>
                        <span>{{ $nhom['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="admin-summary-panel admin-return-summary">
            <div class="admin-summary-heading">
                <h2>THỐNG KÊ ĐỔI TRẢ – HOÀN TIỀN</h2>
                <strong>Tổng: {{ $thongKe['tongYeuCauDoiTra'] }} yêu cầu</strong>
            </div>

            <div class="admin-return-overview">
                <div class="admin-return-type-grid">
                    <div class="admin-return-type-card exchange">
                        <span>Đổi hàng</span>
                        <strong>{{ $thongKe['yeuCauTheoLoai']['doiHang'] }}</strong>
                    </div>
                    <div class="admin-return-type-card refund">
                        <span>Trả hàng hoàn tiền</span>
                        <strong>{{ $thongKe['yeuCauTheoLoai']['traHang'] }}</strong>
                    </div>
                </div>

                <div class="admin-return-chart-area">
                    <div class="admin-return-donut {{ $thongKe['tongYeuCauDoiTra'] ? '' : 'empty' }}"
                         style="--exchange-share: {{ $thongKe['tongYeuCauDoiTra'] ? round($thongKe['yeuCauTheoLoai']['doiHang'] / $thongKe['tongYeuCauDoiTra'] * 100, 2) : 0 }}%">
                    </div>
                    <div class="admin-return-legend">
                        <span><i class="exchange"></i>Đổi hàng</span>
                        <span><i class="refund"></i>Trả hàng hoàn tiền</span>
                    </div>
                </div>
            </div>

            <div class="admin-return-status-list" aria-label="Thống kê theo trạng thái yêu cầu">
                @foreach($thongKe['yeuCauTheoTrangThai'] as $trangThai)
                    <div>
                        <span>{{ $trangThai['label'] }}</span>
                        <strong>{{ $trangThai['count'] }}</strong>
                    </div>
                @endforeach
            </div>
        </section>

        {{-- CẢNH BÁO TỒN KHO --}}
        <section class="admin-stock-warning">

            <div class="admin-low-stock-card">

                <div class="admin-card-title-row">
                    <h2>Cảnh báo tồn kho hiện tại</h2>
                    <span class="admin-stock-links">
                        <a href="{{ route('admin.inventory.index', ['tinh_trang' => 'SapHet']) }}">Xem sắp hết</a>
                        <a href="{{ route('admin.inventory.index', ['tinh_trang' => 'HetHang']) }}">Xem hết hàng</a>
                    </span>
                </div>

                <div class="admin-table-wrapper">

                    <table class="admin-overview-table">

                        <thead>
                            <tr>
                                <th>Sản phẩm</th>
                                <th>Biến thể</th>
                                <th>Số lượng còn lại</th>
                                <th>Trạng thái</th>
                            </tr>
                        </thead>

                        <tbody>

                            @forelse($sanPhamSapHet as $item)

                                <tr>
                                    <td>{{ $item['ten'] }}</td>

                                    <td class="admin-highlight">
                                        {{ $item['bienThe'] }}
                                    </td>

                                    <td>
                                        {{ $item['soLuong'] }}
                                    </td>

                                    <td>
                                        @if($item['soLuong'] <= 0)

                                            <span class="admin-stock-badge out-of-stock">
                                                Hết hàng
                                            </span>

                                        @else

                                            <span class="admin-stock-badge low-stock">
                                                Sắp hết hàng
                                            </span>

                                        @endif
                                    </td>
                                </tr>

                            @empty

                                <tr>
                                    <td colspan="4" class="admin-empty">
                                        Hiện tại không có sản phẩm sắp hết hàng.
                                    </td>
                                </tr>

                            @endforelse

                        </tbody>

                    </table>

                </div>

            </div>

        </section>

        {{-- XẾP HẠNG SẢN PHẨM --}}
        <section class="admin-product-ranking">

            {{-- TOP 5 BÁN CHẠY --}}
            <div class="admin-ranking-card">

                <h2>Top 5 sản phẩm bán chạy</h2>

                <div class="admin-table-wrapper">

                    <table class="admin-overview-table admin-ranking-table">

                        <thead>
                            <tr>
                                <th>STT</th>
                                <th>Sản phẩm</th>
                                <th>Đã bán</th>
                                <th>Tiền bán</th>
                            </tr>
                        </thead>

                        <tbody>

                            @forelse($sanPhamBanChay as $index => $item)

                                <tr>
                                    <td>{{ $index + 1 }}</td>

                                    <td>{{ $item['ten'] }}</td>

                                    <td class="admin-highlight">
                                        {{ $item['daBan'] }}
                                    </td>

                                    <td>{{ $dinhDangTien($item['tien']) }}</td>
                                </tr>

                            @empty

                                <tr>
                                    <td colspan="4" class="admin-empty">
                                        Chưa bán được sản phẩm nào trong khoảng thời gian này.
                                    </td>
                                </tr>

                            @endforelse

                        </tbody>

                    </table>

                </div>

                <p class="admin-ranking-note">
                    Tiền bán tính theo giá sản phẩm, trừ hàng trả hoàn tiền và chưa trừ mã giảm giá.
                </p>

            </div>

            {{-- TOP 5 BÁN CHẬM --}}
            <div class="admin-ranking-card">

                <h2>Top 5 sản phẩm bán chậm</h2>

                <div class="admin-table-wrapper">

                    <table class="admin-overview-table admin-ranking-table">

                        <thead>
                            <tr>
                                <th>STT</th>
                                <th>Sản phẩm</th>
                                <th>Đã bán</th>
                            </tr>
                        </thead>

                        <tbody>

                            @forelse($sanPhamBanCham as $index => $item)

                                <tr>
                                    <td>{{ $index + 1 }}</td>

                                    <td>{{ $item['ten'] }}</td>

                                    <td class="admin-highlight">
                                        {{ $item['daBan'] }}
                                    </td>
                                </tr>

                            @empty

                                <tr>
                                    <td colspan="3" class="admin-empty">
                                        Chưa có dữ liệu sản phẩm.
                                    </td>
                                </tr>

                            @endforelse

                        </tbody>

                    </table>

                </div>

            </div>

        </section>

    </main>

</div>

</body>

</html>
