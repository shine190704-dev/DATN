<?php

namespace App\Services;

use App\Models\BienThe;
use App\Models\DonHang;
use App\Models\NguoiDung;
use App\Models\SanPham;
use App\Models\YeuCauDoiTra;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Số liệu của trang thống kê tổng quan trong một khoảng ngày.
 */
class OverviewService
{
    private const NGUONG_SAP_HET_MAC_DINH = 5;
    private const SO_DONG_XEP_HANG = 5;
    private const SO_COT_NGAY_TOI_DA = 31;
    private const SAN_PHAM_DANG_BAN = 'HoatDong';

    private const NHOM_TRANG_THAI_DON = [
        ['label' => 'Đơn mới', 'statuses' => ['MoiTao', 'ChoXacNhan', 'Chờ xác nhận'], 'tone' => 'default'],
        ['label' => 'Đã xác nhận', 'statuses' => ['DaXacNhan', 'Đã xác nhận'], 'tone' => 'default'],
        ['label' => 'Đang giao', 'statuses' => ['DangGiao', 'DangGiaoHang', 'Đang giao hàng'], 'tone' => 'default'],
        ['label' => 'Đã giao', 'statuses' => ['DaGiao', 'Đã giao', 'Đã giao thành công'], 'tone' => 'default'],
        ['label' => 'Hoàn thành', 'statuses' => NetSales::COMPLETED_STATUSES, 'tone' => 'complete'],
        ['label' => 'Đã hủy', 'statuses' => DonHang::CANCELLED_STATUSES, 'tone' => 'cancelled'],
    ];

    private Carbon $tuNgay;
    private Carbon $denNgay;

    /** @var array{string, string} Từ đầu ngày bắt đầu đến trước đầu ngày kế tiếp ngày kết thúc. */
    private array $khoang;

    public function __construct(string $tuNgay, string $denNgay)
    {
        $this->tuNgay = Carbon::parse($tuNgay)->startOfDay();
        $this->denNgay = Carbon::parse($denNgay)->startOfDay();
        $this->khoang = [
            $this->tuNgay->toDateTimeString(),
            $this->denNgay->copy()->addDay()->toDateTimeString(),
        ];
    }

    public function tongQuan(): array
    {
        $doanhThu = $this->doanhThu();
        $donHang = $this->donHang();
        $khachHangMoi = $this->khachHangMoi();
        $kyTruoc = $this->kyTruoc();

        return [
            'doanhThu' => $doanhThu['doanhThu'],
            'chiTietDoanhThu' => $doanhThu,
            'tongDonHang' => $donHang['tong'],
            'donHangTheoTrangThai' => $donHang['theoTrangThai'],
            'tyLeHuy' => $donHang['tyLeHuy'],
            'khachHangMoi' => $khachHangMoi,
            'soVoiKyTruoc' => [
                'doanhThu' => $this->soSanh($doanhThu['doanhThu'], $kyTruoc->doanhThu()['doanhThu']),
                'tongDonHang' => $this->soSanh($donHang['tong'], $kyTruoc->donMua()->count()),
                'khachHangMoi' => $this->soSanh($khachHangMoi, $kyTruoc->khachHangMoi()),
            ],
        ] + $this->doiTra();
    }

    /**
     * Doanh thu = tiền hàng - giảm giá - hoàn tiền, không gồm phí vận chuyển.
     * Đơn tính vào ngày hoàn thành, hoàn tiền trừ vào ngày hoàn tất.
     */
    public function doanhThu(): array
    {
        $tong = $this->donTinhDoanhThu()
            ->selectRaw('COUNT(*) AS soDon, SUM(TongTien) AS tongTien, SUM(PhiVanChuyen) AS phiShip, SUM(SoTienGiam) AS giamGia')
            ->toBase()
            ->first();

        $tienSauGiam = (int) $tong->tongTien - (int) $tong->phiShip;
        $hoanTien = (int) $this->hoanTien()->sum('SoTienHoan');

        return [
            'tienHang' => $tienSauGiam + (int) $tong->giamGia,
            'giamGia' => (int) $tong->giamGia,
            'hoanTien' => $hoanTien,
            'doanhThu' => $tienSauGiam - $hoanTien,
            'phiShip' => (int) $tong->phiShip,
            'soDon' => (int) $tong->soDon,
            'trungBinhDon' => $tong->soDon ? (int) round($tienSauGiam / $tong->soDon) : 0,
        ];
    }

    /** Mỗi cột là một ngày; khoảng dài hơn 31 ngày thì mỗi cột là một tháng. */
    public function bieuDoDoanhThu(): Collection
    {
        $theoThang = $this->tuNgay->diffInDays($this->denNgay) >= self::SO_COT_NGAY_TOI_DA;
        $khoa = $theoThang ? 'Y-m' : 'Y-m-d';

        $tienVao = $this->donTinhDoanhThu()
            ->selectRaw('DATE(' . self::ngayHoanThanh() . ') AS ngay, SUM(TongTien - PhiVanChuyen) AS tien')
            ->groupBy('ngay')
            ->toBase()
            ->get();
        $tienHoan = $this->hoanTien()
            ->selectRaw('DATE(NgayHoanTat) AS ngay, -SUM(SoTienHoan) AS tien')
            ->groupBy('ngay')
            ->toBase()
            ->get();

        $tienTheoCot = $tienVao->concat($tienHoan)
            ->groupBy(fn ($dong) => Carbon::parse($dong->ngay)->format($khoa))
            ->map(fn (Collection $dong) => (int) $dong->sum('tien'));

        $cot = collect();
        $ngay = $theoThang ? $this->thangDauBieuDo() : $this->tuNgay->copy();
        while ($ngay <= $this->denNgay) {
            $cot->push([
                'nhan' => $ngay->format($theoThang ? 'm/Y' : 'd/m'),
                'tien' => $tienTheoCot->get($ngay->format($khoa), 0),
            ]);
            $theoThang ? $ngay->addMonth() : $ngay->addDay();
        }

        return $cot;
    }

    /** Đơn mua tính theo ngày đặt; đơn đổi hàng đã nằm trong phần đổi trả. */
    public function donHang(): array
    {
        $soDon = $this->donMua()
            ->selectRaw('TrangThai, COUNT(*) AS soDon')
            ->groupBy('TrangThai')
            ->toBase()
            ->pluck('soDon', 'TrangThai');
        $dem = fn (array $trangThai) => (int) $soDon->only($trangThai)->sum();

        $tong = (int) $soDon->sum();

        return [
            'tong' => $tong,
            'theoTrangThai' => array_map(
                fn (array $nhom) => $nhom + ['count' => $dem($nhom['statuses'])],
                self::NHOM_TRANG_THAI_DON
            ),
            'tyLeHuy' => $tong ? round($dem(DonHang::CANCELLED_STATUSES) / $tong * 100, 1) : 0,
        ];
    }

    /** Tính theo ngày khách gửi yêu cầu, riêng số chờ xử lý là số hiện tại. */
    public function doiTra(): array
    {
        $yeuCau = $this->trongKhoang(YeuCauDoiTra::query(), 'NgayYeuCau')
            ->get(['LoaiYeuCau', 'TrangThai']);

        return [
            'tongYeuCauDoiTra' => $yeuCau->count(),
            'yeuCauTheoLoai' => [
                'doiHang' => $yeuCau->where('LoaiYeuCau', 'DoiHang')->count(),
                'traHang' => $yeuCau->where('LoaiYeuCau', 'TraHang')->count(),
            ],
            'yeuCauTheoTrangThai' => collect(YeuCauDoiTra::STATUS_LABELS)
                ->map(fn (string $nhan, string $trangThai) => [
                    'label' => $nhan,
                    'count' => $yeuCau->whereIn('TrangThai', YeuCauDoiTra::STATUS_VALUES[$trangThai])->count(),
                ])
                ->values()
                ->all(),
            'hoanTienChoXuLy' => YeuCauDoiTra::query()
                ->whereIn('TrangThai', YeuCauDoiTra::PENDING_STATUSES)
                ->count(),
        ];
    }

    public function khachHangMoi(): int
    {
        return $this->trongKhoang(NguoiDung::query(), 'NgayTao')
            ->where('VaiTro', 'KhachHang')
            ->count();
    }

    /** Tồn khả dụng hiện tại, không phụ thuộc khoảng ngày. */
    public function tonKhoThap(): Collection
    {
        $tonKhaDung = 'CAST(bt.SoLuong AS SIGNED) - COALESCE(bt.SoLuongTamGiu, 0)';

        return BienThe::query()
            ->from('bienthe as bt')
            ->join('sanpham as sp', 'sp.SanPhamID', '=', 'bt.SanPhamID')
            ->where('sp.TrangThai', self::SAN_PHAM_DANG_BAN)
            ->whereRaw("($tonKhaDung) <= COALESCE(bt.LuongTonKhoThap, ?)", [self::NGUONG_SAP_HET_MAC_DINH])
            ->select('sp.TenSanPham', 'bt.MauSac', 'bt.KichThuoc')
            ->selectRaw("$tonKhaDung AS tonKhaDung")
            ->orderBy('tonKhaDung')
            ->orderBy('bt.BienTheID')
            ->limit(self::SO_DONG_XEP_HANG)
            ->toBase()
            ->get()
            ->map(fn ($dong) => [
                'ten' => $dong->TenSanPham,
                'bienThe' => trim($dong->MauSac . ' / ' . $dong->KichThuoc, ' /'),
                'soLuong' => max(0, (int) $dong->tonKhaDung),
            ]);
    }

    public function sanPhamBanChay(): Collection
    {
        return $this->xepHangSanPham('desc', fn (Builder $query) => $query->where('ban.daBan', '>', 0));
    }

    /** Gồm cả sản phẩm đang bán nhưng không bán được trong kỳ. */
    public function sanPhamBanCham(): Collection
    {
        return $this->xepHangSanPham('asc');
    }

    private function xepHangSanPham(string $chieu, ?callable $dieuKien = null): Collection
    {
        return SanPham::query()
            ->leftJoinSub(NetSales::byProductBetween(...$this->khoang), 'ban', 'ban.SanPhamID', '=', 'sanpham.SanPhamID')
            ->where('sanpham.TrangThai', self::SAN_PHAM_DANG_BAN)
            ->when($dieuKien, $dieuKien)
            ->selectRaw('sanpham.TenSanPham AS ten, COALESCE(ban.daBan, 0) AS soLuongBan, COALESCE(ban.tienBan, 0) AS tien')
            ->orderBy('soLuongBan', $chieu)
            ->orderBy('sanpham.SanPhamID')
            ->limit(self::SO_DONG_XEP_HANG)
            ->toBase()
            ->get()
            ->map(fn ($dong) => [
                'ten' => $dong->ten,
                'daBan' => (int) $dong->soLuongBan,
                'tien' => (int) $dong->tien,
            ]);
    }

    /** Khoảng liền trước có cùng số ngày. */
    private function kyTruoc(): self
    {
        $soNgay = (int) $this->tuNgay->diffInDays($this->denNgay) + 1;

        return new self(
            $this->tuNgay->copy()->subDays($soNgay)->toDateString(),
            $this->tuNgay->copy()->subDay()->toDateString()
        );
    }

    /** Phần trăm tăng giảm, null khi kỳ trước không có số dương để so sánh. */
    private function soSanh(int $kyNay, int $kyTruoc): ?float
    {
        return $kyTruoc > 0 ? round(($kyNay - $kyTruoc) / $kyTruoc * 100, 1) : null;
    }

    /** Không vẽ những năm trước khi cửa hàng có đơn đầu tiên. */
    private function thangDauBieuDo(): Carbon
    {
        $donDauTien = DonHang::query()->min('NgayTao');
        $thangDau = $this->tuNgay->copy()->startOfMonth();

        return $donDauTien ? $thangDau->max(Carbon::parse($donDauTien)->startOfYear()) : $thangDau;
    }

    private function donMua(): Builder
    {
        return $this->trongKhoang($this->chiDonMua(), 'NgayTao')->visibleToAdmin();
    }

    private function donTinhDoanhThu(): Builder
    {
        return $this->chiDonMua()
            ->leftJoinSub(NetSales::completionDates(), 'ht', 'ht.DonHangID', '=', 'donhang.DonHangID')
            ->whereIn('donhang.TrangThai', NetSales::COMPLETED_STATUSES)
            ->whereIn('donhang.TrangThaiThanhToan', DonHang::PAID_STATUSES)
            ->whereRaw(self::ngayHoanThanh() . ' >= ?', [$this->khoang[0]])
            ->whereRaw(self::ngayHoanThanh() . ' < ?', [$this->khoang[1]]);
    }

    private function hoanTien(): Builder
    {
        return $this->trongKhoang(YeuCauDoiTra::query(), 'NgayHoanTat')
            ->where('LoaiYeuCau', 'TraHang')
            ->where('TrangThai', YeuCauDoiTra::STATUS_COMPLETED);
    }

    private function chiDonMua(): Builder
    {
        return DonHang::query()->when(
            DonHang::supportsReplacement(),
            fn (Builder $query) => $query->where('LoaiDonHang', DonHang::TYPE_PURCHASE)
        );
    }

    private function trongKhoang(Builder $query, string $cot): Builder
    {
        return $query->where($cot, '>=', $this->khoang[0])->where($cot, '<', $this->khoang[1]);
    }

    private static function ngayHoanThanh(): string
    {
        return NetSales::completionDateSql('donhang');
    }
}
