<?php

namespace App\Services;

use App\Models\DonHang;
use App\Models\NhatKyHeThong;
use App\Support\SystemLogPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class SystemLogQueryService
{
    public function getPageData(array $filters): array
    {
        // Danh sách và hai bộ lọc cùng giới hạn trong 90 ngày của Admin và nhân viên.
        $base = NhatKyHeThong::query()
            ->where('NgayTao', '>=', now()->subDays(90))
            ->whereHas('nguoiThaoTac', fn ($user) => $user->whereIn('VaiTro', ['Admin', 'NhanVien']));

        // Lọc trên bản sao để các lựa chọn khác vẫn còn khi người dùng chọn một phân hệ.
        $query = clone $base;
        if (filled($filters['phan_he'] ?? null)) {
            $query->where('PhanHe', $filters['phan_he']);
        }
        if (filled($filters['hanh_dong'] ?? null)) {
            $query->where('HanhDong', $filters['hanh_dong']);
        }
        if (filled($filters['search'] ?? null)) {
            $this->search($query, trim($filters['search']));
        }
        $this->filterDates($query, $filters);

        $logs = $query->with('nguoiThaoTac:NguoiDungID,Ho,Ten,VaiTro')
            ->orderByDesc('NgayTao')->orderByDesc('NhatKyHeThongID')
            ->paginate(10)->withQueryString();

        $codes = $this->legacyOrderCodes($logs);
        $logs->through(fn ($log) => SystemLogPresenter::present($log, $codes[$log->DoiTuong] ?? null));

        return [
            'nhatKys' => $logs,
            'phanHes' => $this->options($base, 'PhanHe', SystemLogPresenter::MODULES),
            'hanhDongs' => $this->options($base, 'HanhDong', SystemLogPresenter::ACTIONS),
        ];
    }

    private function options(Builder $base, string $column, array $labels): array
    {
        // Giữ đủ lựa chọn, kể cả phân hệ chưa phát sinh nhật ký trong 90 ngày.
        $options = array_unique($labels);
        $codes = (clone $base)->distinct()->orderBy($column)->pluck($column);
        foreach ($codes as $code) {
            $options[$code] ??= $labels[$code] ?? $code;
        }

        return $options;
    }

    private function filterDates(Builder $query, array $filters): void
    {
        $period = $filters['thoi_gian'] ?? null;
        $today = CarbonImmutable::today();

        if ($period === 'custom') {
            $query->whereBetween('NgayTao', [
                CarbonImmutable::parse($filters['tu_ngay'])->startOfDay(),
                CarbonImmutable::parse($filters['den_ngay'])->endOfDay(),
            ]);
        } elseif ($period === 'today' || $period === 'yesterday') {
            $day = $period === 'today' ? $today : $today->subDay();
            $query->whereBetween('NgayTao', [$day, $day->endOfDay()]);
        } elseif (in_array($period, ['7', '30', '90'], true)) {
            // Hôm nay đã tính là một ngày trong khoảng được chọn.
            $query->where('NgayTao', '>=', $today->subDays((int) $period - 1));
        }
    }

    private function search(Builder $query, string $keyword): void
    {
        $pattern = "%{$keyword}%";
        $sqlite = $query->getConnection()->getDriverName() === 'sqlite';
        $fullName = $sqlite ? "Ho || ' ' || Ten" : "CONCAT_WS(' ', Ho, Ten)";
        $target = $sqlite ? "'DonHangID: ' || DonHangID" : "CONCAT('DonHangID: ', DonHangID)";
        $orders = DonHang::selectRaw($target)->where('MaDonHang', 'like', $pattern);

        // Đổi từ khóa tiếng Việt thành mã lưu trong CSDL, ví dụ "nhap hang" khớp "NhapHang".
        $keyword = Str::lower(Str::ascii($keyword));
        $matches = fn (string $label) => Str::contains(Str::lower(Str::ascii($label)), $keyword);
        $modules = array_keys(array_filter(SystemLogPresenter::MODULES, $matches));
        $actions = array_keys(array_filter(SystemLogPresenter::ACTIONS, $matches));
        $roles = array_keys(array_filter(SystemLogPresenter::ROLES, $matches));

        // Nhóm các điều kiện OR để kết quả vẫn tuân theo bộ lọc và giới hạn 90 ngày.
        $query->where(function ($logs) use ($pattern, $modules, $actions, $orders, $roles, $fullName) {
            $logs->whereAny(['PhanHe', 'HanhDong', 'DoiTuong', 'MoTa'], 'like', $pattern)
                ->orWhereIn('PhanHe', $modules)
                ->orWhereIn('HanhDong', $actions)
                ->orWhere(fn ($log) => $log->where('PhanHe', 'DonHang')->whereIn('DoiTuong', $orders))
                ->orWhereHas('nguoiThaoTac', function ($user) use ($pattern, $roles, $fullName) {
                    $user->whereAny(['Ho', 'Ten', 'Email', 'VaiTro'], 'like', $pattern)
                        ->orWhereIn('VaiTro', $roles)
                        ->orWhereRaw("($fullName) LIKE ?", [$pattern]);
                });
        });
    }

    // Nhật ký cũ lưu "DonHangID: 25". Tra mã đơn một lần cho cả trang để tránh truy vấn từng dòng.
    private function legacyOrderCodes(iterable $logs): array
    {
        $ids = [];
        foreach ($logs as $log) {
            if ($log->PhanHe === 'DonHang' && preg_match('/^DonHangID:\s*(\d+)$/', trim($log->DoiTuong), $match)) {
                $ids[$log->DoiTuong] = (int) $match[1];
            }
        }

        if (!$ids) {
            return [];
        }

        $codes = DonHang::whereKey(array_values($ids))->pluck('MaDonHang', 'DonHangID');

        return array_map(fn ($id) => $codes->get($id) ?: '#'.$id, $ids);
    }
}
