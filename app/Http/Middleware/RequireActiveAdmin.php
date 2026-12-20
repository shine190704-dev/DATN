<?php

namespace App\Http\Middleware;

use App\Services\SystemLogService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireActiveAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        // Những route gắn middleware này sẽ kiểm tra quyền trước khi gọi Controller.
        // Lấy vai trò và ID tài khoản từ phiên đăng nhập quản trị.
        $session = $request->session();

        // abort_unless dừng yêu cầu với HTTP 403 nếu điều kiện sai.
        // Nhân viên có vai trò NhanVien nên bị chặn tại bước này.
        abort_unless($session->get('AdminVaiTro') === 'Admin', 403, 'Chỉ Admin mới có quyền thực hiện thao tác này.');

        // Đọc lại tài khoản trong CSDL vì vai trò hoặc trạng thái có thể đã thay đổi sau khi đăng nhập.
        // activeActor chỉ trả về tài khoản Admin hoặc Nhân viên đang hoạt động.
        $actor = SystemLogService::activeActor((int) $session->get('AdminNguoiDungID'));

        // Tài khoản đã bị khóa, đã bị xóa hoặc không còn là Admin sẽ nhận HTTP 403.
        abort_unless($actor?->VaiTro === 'Admin', 403, 'Tài khoản quản trị không hợp lệ hoặc đã bị khóa.');

        // Cho yêu cầu hợp lệ đi tiếp để Controller xử lý nghiệp vụ.
        return $next($request);
    }
}
