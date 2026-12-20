<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    public function index(Request $request)
    {
        // Kiểm tra đăng nhập Admin/Nhân viên
        if (!$request->session()->has('AdminNguoiDungID')) {
            return redirect()
                ->route('admin.login')
                ->withErrors([
                    'email' => 'Vui lòng đăng nhập để truy cập khu vực quản trị.',
                ]);
        }

        // Kiểm tra vai trò trong session để chọn trang quản trị phù hợp.
        $vaiTro = $request->session()->get('AdminVaiTro');

        if (!in_array($vaiTro, ['Admin', 'NhanVien'])) {
            $request->session()->forget([
                'AdminNguoiDungID',
                'AdminHo',
                'AdminTen',
                'AdminEmail',
                'AdminVaiTro',
            ]);

            return redirect()
                ->route('admin.login')
                ->withErrors([
                    'email' => 'Tài khoản không có quyền truy cập khu vực quản trị.',
                ]);
        }

        // Trang đích tiếp tục kiểm tra tài khoản và phân quyền trước khi trả dữ liệu.
        return redirect()->route(
            $vaiTro === 'Admin'
                ? 'admin.overview'
                : 'admin.order.index'
        );
    }
}
