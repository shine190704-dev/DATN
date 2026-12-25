<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SystemLogQueryService;
use App\Services\SystemLogService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SystemLogController extends Controller
{
    public function index(Request $request, SystemLogQueryService $logs): View
    {
        $this->checkAdmin();

        // Chỉ chuyển những bộ lọc hợp lệ sang service.
        $filters = $request->validate([
            'search' => 'nullable|string|max:200',
            'phan_he' => 'nullable|string|max:100',
            'hanh_dong' => 'nullable|string|max:100',
            'thoi_gian' => 'nullable|in:today,yesterday,7,30,90,custom',
            'tu_ngay' => 'required_if:thoi_gian,custom|nullable|date_format:Y-m-d|before_or_equal:today',
            'den_ngay' => 'required_if:thoi_gian,custom|nullable|date_format:Y-m-d|after_or_equal:tu_ngay|before_or_equal:today',
        ]);

        return view('admin.system-log', $logs->getPageData($filters))->with('filters', $filters);
    }

    private function checkAdmin(): void
    {
        $id = session('AdminNguoiDungID');
        abort_unless($id, 403, 'Phiên đăng nhập không hợp lệ. Vui lòng đăng nhập lại.');
        abort_unless(session('AdminVaiTro') === 'Admin', 403, 'Chỉ tài khoản Admin mới có quyền truy cập lịch sử hệ thống.');

        // Tài khoản có thể đã bị khóa hoặc đổi vai trò sau khi đăng nhập.
        $admin = SystemLogService::activeActor((int) $id);
        abort_unless($admin?->VaiTro === 'Admin', 403,
            'Phiên đăng nhập không còn khớp với tài khoản Admin đang hoạt động. Vui lòng đăng xuất rồi đăng nhập lại.'
        );
    }
}
