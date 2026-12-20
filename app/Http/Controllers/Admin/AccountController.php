<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NguoiDung;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    // =================================================
    // KIỂM TRA TÀI KHOẢN ĐANG ĐĂNG NHẬP
    // =================================================

    // Admin và Nhân viên được xem, sửa hồ sơ của chính tài khoản lấy từ session.
    private function checkAccess(bool $adminOnly = false): NguoiDung
    {
        $nguoiDungID = session('AdminNguoiDungID');
        $vaiTro = session('AdminVaiTro');

        abort_unless(
            $nguoiDungID &&
            in_array($vaiTro, ['Admin', 'NhanVien'], true),
            403,
            'Bạn không có quyền truy cập.'
        );

        // Dùng tài khoản đang hoạt động có vai trò khớp session, không nhận ID tài khoản từ form.
        $account = NguoiDung::query()
            ->where('NguoiDungID', $nguoiDungID)
            ->where('VaiTro', $vaiTro)
            ->where('TrangThai', 'HoatDong')
            ->first();

        abort_unless(
            $account,
            403,
            'Tài khoản không tồn tại hoặc đã bị khóa.'
        );

        // Luồng đổi mật khẩu bật adminOnly để kiểm tra thêm vai trò Admin.
        if ($adminOnly) {
            abort_unless(
                $account->VaiTro === 'Admin',
                403,
                'Chỉ Admin được phép đổi mật khẩu.'
            );
        }

        return $account;
    }

    // =================================================
    // HIỂN THỊ THÔNG TIN TÀI KHOẢN
    // =================================================

    public function index()
    {
        $account = $this->checkAccess();

        return view('admin.account', compact('account'));
    }

    // =================================================
    // CẬP NHẬT THÔNG TIN CÁ NHÂN
    // =================================================

    public function update(Request $request)
    {
        $account = $this->checkAccess();

        $validated = $request->validate([
            'Ho' => [
                'required',
                'string',
                'max:100'
            ],

            'Ten' => [
                'required',
                'string',
                'max:50'
            ],

            'SoDienThoai' => [
                'required',
                'regex:/^0[0-9]{9}$/',
                Rule::unique('nguoidung', 'SoDienThoai')
                    ->ignore(
                        $account->NguoiDungID,
                        'NguoiDungID'
                    )
            ],

            'NgaySinh' => [
                'nullable',
                'date',
                'before:today'
            ],

        ], [
            'Ho.required' => 'Vui lòng nhập họ.',
            'Ho.max' => 'Họ không được vượt quá 100 ký tự.',

            'Ten.required' => 'Vui lòng nhập tên.',
            'Ten.max' => 'Tên không được vượt quá 50 ký tự.',

            'SoDienThoai.required' =>
                'Vui lòng nhập số điện thoại.',

            'SoDienThoai.regex' =>
                'Số điện thoại phải có 10 chữ số và bắt đầu bằng số 0.',

            'SoDienThoai.unique' =>
                'Số điện thoại đã được sử dụng.',

            'NgaySinh.date' =>
                'Ngày sinh không hợp lệ.',

            'NgaySinh.before' =>
                'Ngày sinh phải nhỏ hơn ngày hiện tại.'
        ]);

        $account->Ho = trim($validated['Ho']);
        $account->Ten = trim($validated['Ten']);
        $account->SoDienThoai = $validated['SoDienThoai'];
        $account->NgaySinh = $validated['NgaySinh'] ?? null;

        // Không cập nhật nếu thông tin không thay đổi
        if (!$account->isDirty()) {
            return response()->json([
                'success' => true,
                'message' => 'Thông tin tài khoản không thay đổi.'
            ]);
        }

        $account->NgayCapNhat = now();
        $account->save();

        // Cập nhật thông tin hiển thị trên Sidebar
        session([
            'AdminHo' => $account->Ho,
            'AdminTen' => $account->Ten
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Cập nhật thông tin tài khoản thành công.'
        ]);
    }

    // =================================================
    // ĐỔI MẬT KHẨU - CHỈ DÀNH CHO ADMIN
    // =================================================

    public function changePassword(Request $request)
    {
        $account = $this->checkAccess(true);

        $validated = $request->validate([

            'MatKhauHienTai' => [
                'required',
                'string',
                'max:255'
            ],

            'MatKhauMoi' => [
                'required',
                'string',
                'min:8',
                'max:72',
                'confirmed'
            ],

        ], [
            'MatKhauHienTai.required' =>
                'Vui lòng nhập mật khẩu hiện tại.',

            'MatKhauMoi.required' =>
                'Vui lòng nhập mật khẩu mới.',

            'MatKhauMoi.min' =>
                'Mật khẩu mới phải có ít nhất 8 ký tự.',

            'MatKhauMoi.max' =>
                'Mật khẩu mới không được vượt quá 72 ký tự.',

            'MatKhauMoi.confirmed' =>
                'Mật khẩu xác nhận không khớp.'
        ]);

        // Giới hạn độ dài theo byte để tương thích bcrypt
        if (strlen($validated['MatKhauMoi']) > 72) {
            throw ValidationException::withMessages([
                'MatKhauMoi' =>
                    'Mật khẩu mới không được vượt quá 72 byte.'
            ]);
        }

        DB::transaction(function () use ($account, $validated) {

            // Khóa bản ghi trong quá trình đổi mật khẩu
            $currentAccount = NguoiDung::query()
                ->where('NguoiDungID', $account->NguoiDungID)
                ->where('VaiTro', 'Admin')
                ->where('TrangThai', 'HoatDong')
                ->lockForUpdate()
                ->firstOrFail();

            // Kiểm tra mật khẩu hiện tại
            if (!Hash::check(
                $validated['MatKhauHienTai'],
                $currentAccount->MatKhau
            )) {
                throw ValidationException::withMessages([
                    'MatKhauHienTai' =>
                        'Mật khẩu hiện tại không chính xác.'
                ]);
            }

            // Không cho phép mật khẩu mới trùng mật khẩu cũ
            if (Hash::check(
                $validated['MatKhauMoi'],
                $currentAccount->MatKhau
            )) {
                throw ValidationException::withMessages([
                    'MatKhauMoi' =>
                        'Mật khẩu mới không được trùng mật khẩu hiện tại.'
                ]);
            }

            // Cập nhật mật khẩu đã băm
            $currentAccount->MatKhau = Hash::make(
                $validated['MatKhauMoi']
            );

            // Hủy mã đặt lại mật khẩu cũ nếu có
            $currentAccount->MaDatLaiMatKhau = null;
            $currentAccount->ThoiGianHetHanMaDatLaiMatKhau = null;

            $currentAccount->NgayCapNhat = now();

            $currentAccount->save();
        });

        // Xóa thông tin đăng nhập của Admin hiện tại
        $request->session()->forget([
            'AdminNguoiDungID',
            'AdminHo',
            'AdminTen',
            'AdminEmail',
            'AdminVaiTro'
        ]);

        // Thay đổi Session ID và CSRF Token
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();

        return response()->json([
            'success' => true,
            'message' =>
                'Đổi mật khẩu thành công. Vui lòng đăng nhập lại.',

            'redirect' => route('admin.login')
        ]);
    }
}
