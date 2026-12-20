<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DonHang;
use App\Models\NhatKyHeThong;
use App\Models\NguoiDung;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Carbon\Carbon;

class SystemLogController extends Controller
{
    // Lịch sử hệ thống chỉ mở cho vai trò Admin trong session và tài khoản Admin đang hoạt động trong CSDL.
    private function checkAdmin()
    {
        $adminID = session('AdminNguoiDungID');

        if (!$adminID) {
            abort(403, 'Phiên đăng nhập không hợp lệ. Vui lòng đăng nhập lại.');
        }

        if (session('AdminVaiTro') !== 'Admin') {
            abort(403, 'Chỉ tài khoản Admin mới có quyền truy cập lịch sử hệ thống.');
        }

        $admin = NguoiDung::where('NguoiDungID', $adminID)
            ->where('VaiTro', 'Admin')
            ->where('TrangThai', 'HoatDong')
            ->first();

        if (!$admin) {
            abort(
                403,
                'Phiên đăng nhập không còn khớp với tài khoản Admin đang hoạt động. Vui lòng đăng xuất rồi đăng nhập lại.'
            );
        }
    }

    // Hiển thị danh sách lịch sử hệ thống
    public function index(Request $request)
    {
        $this->checkAdmin();

        // Kiểm tra dữ liệu bộ lọc
        $request->validate([
            'search' => 'nullable|string|max:200',
            'phan_he' => 'nullable|string|max:100',
            'hanh_dong' => 'nullable|string|max:100',
            'thoi_gian' => 'nullable|in:today,yesterday,7,30,90,custom',
            'tu_ngay' => 'required_if:thoi_gian,custom|nullable|date_format:Y-m-d|before_or_equal:today',
            'den_ngay' => 'required_if:thoi_gian,custom|nullable|date_format:Y-m-d|after_or_equal:tu_ngay|before_or_equal:today',
        ]);

        // Lấy giá trị tìm kiếm và bộ lọc
        $search = trim($request->input('search', ''));
        $phanHe = $request->input('phan_he');
        $hanhDong = $request->input('hanh_dong');
        $thoiGian = $request->input('thoi_gian');
        $tuNgay = $request->input('tu_ngay');
        $denNgay = $request->input('den_ngay');
        $systemLogModuleLabels = ['DonHang' => 'Đơn hàng'];
        $systemLogActionLabels = [
            'DaXacNhan' => 'Xác nhận',
            'DangGiao' => 'Đang giao',
            'DaGiao' => 'Đã giao',
            'DaHuy' => 'Hủy',
        ];

        // Chỉ hiển thị nhật ký gần đây do Admin hoặc Nhân viên thực hiện.
        $query = $this->recentStaffLogs()
            ->with('nguoiThaoTac');

        // Tìm kiếm nhật ký
        if ($search !== '') {
            $matchesLabel = fn ($label) => Str::contains(
                Str::lower(Str::ascii($label)),
                Str::lower(Str::ascii($search))
            );
            $modules = array_keys(array_filter($systemLogModuleLabels, $matchesLabel));
            $actions = array_keys(array_filter($systemLogActionLabels, $matchesLabel));
            $roles = array_keys(array_filter(['Admin' => 'Admin', 'NhanVien' => 'Nhân viên'], $matchesLabel));
            $sqlite = $query->getConnection()->getDriverName() === 'sqlite';
            $fullName = $sqlite ? "Ho || ' ' || Ten" : "CONCAT_WS(' ', Ho, Ten)";
            $legacyTarget = $sqlite ? "'DonHangID: ' || DonHangID" : "CONCAT('DonHangID: ', DonHangID)";
            $matchingOrders = DonHang::query()->selectRaw($legacyTarget)
                ->where('MaDonHang', 'like', "%{$search}%");

            $query->where(function ($q) use ($search, $modules, $actions, $roles, $fullName, $matchingOrders) {
                $q->where('PhanHe', 'like', "%{$search}%")
                    ->orWhere('HanhDong', 'like', "%{$search}%")
                    ->orWhere('DoiTuong', 'like', "%{$search}%")
                    ->orWhere('MoTa', 'like', "%{$search}%")
                    ->orWhereIn('PhanHe', $modules)
                    ->orWhereIn('HanhDong', $actions)
                    ->orWhere(fn ($orderLog) => $orderLog->where('PhanHe', 'DonHang')
                        ->whereIn('DoiTuong', $matchingOrders))
                    ->orWhereHas('nguoiThaoTac', function ($user) use ($search, $roles, $fullName) {
                        $user->where('Ho', 'like', "%{$search}%")
                            ->orWhere('Ten', 'like', "%{$search}%")
                            ->orWhere('Email', 'like', "%{$search}%")
                            ->orWhere('VaiTro', 'like', "%{$search}%")
                            ->orWhereIn('VaiTro', $roles)
                            ->orWhereRaw(
                                "({$fullName}) LIKE ?",
                                ["%{$search}%"]
                            );
                    });
            });
        }

        // Lọc theo phân hệ
        if ($phanHe) {
            $query->where('PhanHe', $phanHe);
        }

        // Lọc theo hành động
        if ($hanhDong) {
            $query->where('HanhDong', $hanhDong);
        }

        // Lọc theo thời gian
        switch ($thoiGian) {
            case 'today':
                $query->whereBetween('NgayTao', [
                    now()->startOfDay(),
                    now()->endOfDay(),
                ]);
                break;

            case 'yesterday':
                $query->whereBetween('NgayTao', [
                    now()->subDay()->startOfDay(),
                    now()->subDay()->endOfDay(),
                ]);
                break;

            case '7':
                $query->where(
                    'NgayTao',
                    '>=',
                    now()->subDays(6)->startOfDay()
                );
                break;

            case '30':
                $query->where(
                    'NgayTao',
                    '>=',
                    now()->subDays(29)->startOfDay()
                );
                break;

            case '90':
                $query->where(
                    'NgayTao',
                    '>=',
                    now()->subDays(89)->startOfDay()
                );
                break;

            case 'custom':
                $query->whereBetween('NgayTao', [
                    Carbon::parse($tuNgay)->startOfDay(),
                    Carbon::parse($denNgay)->endOfDay(),
                ]);
                break;
        }

        // Lấy danh sách nhật ký và phân trang
        $nhatKys = $query
            ->orderByDesc('NgayTao')
            ->orderByDesc('NhatKyHeThongID')
            ->paginate(10)
            ->withQueryString();

        $orderIds = $nhatKys->getCollection()
            ->filter(fn ($log) => $log->PhanHe === 'DonHang')
            ->mapWithKeys(function ($log) {
                if (preg_match('/^DonHangID:\s*(\d+)$/', trim($log->DoiTuong ?? ''), $matches)) {
                    return [$log->DoiTuong => (int) $matches[1]];
                }

                return [];
            });

        $orderCodes = $orderIds->isEmpty()
            ? collect()
            : DonHang::query()->whereKey($orderIds->values()->unique()->all())
                ->pluck('MaDonHang', 'DonHangID');
        $orderTargets = $orderIds->map(fn ($id) => $orderCodes->get($id) ?: '#' . $id);

        // Lấy danh sách phân hệ cho bộ lọc
        $phanHes = $this->recentStaffLogs()
            ->select('PhanHe')
            ->distinct()
            ->orderBy('PhanHe')
            ->pluck('PhanHe');

        // Lấy danh sách hành động cho bộ lọc
        $hanhDongs = $this->recentStaffLogs()
            ->select('HanhDong')
            ->distinct()
            ->orderBy('HanhDong')
            ->pluck('HanhDong');

        // Truyền dữ liệu sang giao diện
        return view('admin.system-log', compact(
            'nhatKys',
            'orderTargets',
            'systemLogModuleLabels',
            'systemLogActionLabels',
            'phanHes',
            'hanhDongs',
            'search',
            'phanHe',
            'hanhDong',
            'thoiGian',
            'tuNgay',
            'denNgay'
        ));
    }

    private function recentStaffLogs()
    {
        return NhatKyHeThong::query()
            ->where('NgayTao', '>=', now()->subDays(90))
            ->whereHas('nguoiThaoTac', function ($query) {
                $query->whereIn('VaiTro', ['Admin', 'NhanVien']);
            });
    }
}
