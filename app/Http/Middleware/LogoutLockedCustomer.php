<?php

namespace App\Http\Middleware;

use App\Models\NguoiDung;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Khách bị khóa khi đang đăng nhập sẽ bị đăng xuất ở lần thao tác tiếp theo.
class LogoutLockedCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        $customerId = $request->session()->get('NguoiDungID');

        // Bỏ qua khách chưa đăng nhập và trang quản trị.
        // Trang payOS trả về vẫn chạy để ghi nhận tiền khách đã thanh toán.
        if (
            !$customerId
            || $request->is('admin', 'admin/*')
            || $request->routeIs('payos.return', 'payos.cancel')
        ) {
            return $next($request);
        }

        // Đọc lại trạng thái trong CSDL vì tài khoản có thể vừa bị khóa.
        if (NguoiDung::query()->whereKey($customerId)->value('TrangThai') === 'HoatDong') {
            return $next($request);
        }

        // Chỉ xóa thông tin của khách, không đụng tới phiên quản trị trên cùng trình duyệt.
        $request->session()->forget([
            'NguoiDungID', 'Ho', 'Ten', 'Email', 'SoDienThoai', 'NgaySinh', 'VaiTro', 'shopping_cart',
        ]);

        $message = 'Tài khoản của bạn đã bị khóa hoặc không còn hoạt động.';

        // Thao tác bằng JavaScript như thêm giỏ hàng thì trả JSON.
        if ($request->expectsJson()) {
            return response()->json(['success' => false, 'message' => $message], 401);
        }

        return redirect()->route('login')->with('error', $message);
    }
}
