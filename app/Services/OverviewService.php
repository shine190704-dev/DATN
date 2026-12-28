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
use Illuminate\Support\Facades\DB;

/**
 * Số liệu của trang thống kê tổng quan trong một khoảng ngày.
 */
class OverviewService
{
    private const NGUONG_SAP_HET_MAC_DINH = 5;
    private const SO_DONG_XEP_HANG = 5;
    private const SAN_PHAM_DANG_BAN = 'HoatDong';

    private const NHOM_TRANG_THAI_DON = [
        ['label' => 'Đơn mới', 'statuses' => ['MoiTao', 'ChoXacNhan', 'Chờ xác nhận'], 'tone' => 'default'],
        ['label' => 'Đã xác nhận', 'statuses' => ['DaXacNhan', 'Đã xác nhận'], 'tone' => 'default'],
        ['label' => 'Đang giao', 'statuses' => ['DangGiao', 'DangGiaoHang', 'Đang giao hàng'], 'tone' => 'default'],
        ['label' => 'Hoàn thành', 'statuses' => NetSales::COMPLETED_STATUSES, 'tone' => 'complete'],
        ['label' => 'Đã hủy', 'statuses' => DonHang::CANCELLED_STATUSES, 'tone' => 'cancelled'],
        ['label' => 'Đã giao', 'statuses' => ['DaGiao', 'Đã giao', 'Đã giao thành công'], 'tone' => 'default'],
    ];

    /** @var array{string, string} Từ đầu ngày bắt đầu đến trước đầu ngày kế tiếp ngày kết thúc. */
    private array $khoang;

    public function __construct(string $tuNgay, string $denNgay)
    {
        $this->khoang = [
            Carbon::parse($tuNgay)->startOfDay()->toDateTimeString(),
            Carbon::parse($denNgay)->addDay()->startOfDay()->toDateTimeString(),
        ];
    }

    public function tongQuan(): array
    {
        $donHang = $this->donHang();

        return [
            'doanhThu' => $this->doanhThu(),
            'tongDonHang' => $donHang['tong'],
            'donHangTheoTrangThai' => $donHang['theoTrangThai'],
            'khachHangMoi' => $this->khachHangMoi(),
        ] + $this->doiTra();
    }

    /**
     * Doanh thu là tiền hàng sau giảm giá trừ hoàn tiền, không gồm phí vận chuyển.
     * Đơn tính vào ngày hoàn thành, hoàn tiền trừ vào ngày hoàn tất.
     */
    public function doanhThu(): int
    {   //sum(TongTien - PhiVanChuyen)  −  sum(SoTienHoan)
        return (int) $this->donTinhDoanhThu()->sum(DB::raw('TongTien - PhiVanChuyen'))
            - (int) $this->hoanTien()->sum('SoTienHoan');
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

        return [
            'tong' => (int) $soDon->sum(),
            'theoTrangThai' => array_map(
                fn (array $nhom) => $nhom + ['count' => $dem($nhom['statuses'])],
                self::NHOM_TRANG_THAI_DON
            ),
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

    /** Khách đăng ký trong tháng hiện tại, không phụ thuộc khoảng ngày. */
    public function khachHangMoi(): int
    {
        return NguoiDung::query()->newCustomersThisMonth()->count();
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
            ->selectRaw('sanpham.TenSanPham AS ten, COALESCE(ban.daBan, 0) AS soLuongBan')
            ->orderBy('soLuongBan', $chieu)
            ->orderBy('sanpham.SanPhamID')
            ->limit(self::SO_DONG_XEP_HANG)
            ->toBase()
            ->get()
            ->map(fn ($dong) => [
                'ten' => $dong->ten,
                'daBan' => (int) $dong->soLuongBan,
            ]);
    }

    private function donMua(): Builder
    {
        return $this->trongKhoang($this->chiDonMua(), 'NgayTao')->visibleToAdmin();
    }

    private function donTinhDoanhThu(): Builder
    {
        $ngayHoanThanh = NetSales::completionDateSql('donhang');

        return $this->chiDonMua()
            ->leftJoinSub(NetSales::completionDates(), 'ht', 'ht.DonHangID', '=', 'donhang.DonHangID')
            ->whereIn('donhang.TrangThai', NetSales::COMPLETED_STATUSES)
            ->whereIn('donhang.TrangThaiThanhToan', DonHang::PAID_STATUSES)
            ->whereRaw("$ngayHoanThanh >= ?", [$this->khoang[0]])
            ->whereRaw("$ngayHoanThanh < ?", [$this->khoang[1]]);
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
}
