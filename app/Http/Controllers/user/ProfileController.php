<?php

namespace App\Http\Controllers\user;


use App\Models\DanhMuc;
use App\Models\NguoiDung;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    public function index()
    {
        // Kiểm tra đã đăng nhập
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        // Lấy thông tin người dùng đang đăng nhập
        $user = NguoiDung::query()->from('NguoiDung')
            ->where('NguoiDungID', session('NguoiDungID'))
            ->first();

        if (!$user) {
            session()->forget('NguoiDungID');

            return redirect()->route('login');
        }

        // Lấy danh mục cho navbar
        $danhMucs = DanhMuc::query()
            ->where('TrangThai', 'HoatDong')
            ->get();

        return view('user.account.profile', compact(
            'user',
            'danhMucs'
        ));
    }


    public function edit()
    {
        return redirect()->route('profile');
    }

    public function update(Request $request)
{
    // Kiểm tra đăng nhập
    if (!session()->has('NguoiDungID')) {
        return redirect()->route('login');
    }

    $userId = session('NguoiDungID');

    // Kiểm tra người dùng tồn tại
    $user = NguoiDung::query()->from('NguoiDung')
        ->where('NguoiDungID', $userId)
        ->first();

    if (!$user) {
        session()->forget('NguoiDungID');

        return redirect()->route('login');
    }

    // Kiểm tra dữ liệu
    $validated = $request->validate([
        'HoTen' => [
            'required',
            'string',
            'max:200',
            'regex:/^[\p{L}\s]+$/u',
        ],

        'SoDienThoai' => [
            'required',
            'regex:/^0[0-9]{9}$/',
        ],

        'Email' => [
            'required',
            'email',
            'max:255',
        ],

        'NgaySinh' => [
            'nullable',
            'date',
            'before_or_equal:today',
        ],
    ], [
        'HoTen.required' => 'Họ và tên không hợp lệ.',
        'HoTen.regex' => 'Họ và tên không hợp lệ.',
        'HoTen.max' => 'Họ và tên không hợp lệ.',

        'SoDienThoai.required' => 'Số điện thoại không hợp lệ.',
        'SoDienThoai.regex' => 'Số điện thoại không hợp lệ.',

        'Email.required' => 'Email không hợp lệ.',
        'Email.email' => 'Email không hợp lệ.',
        'Email.max' => 'Email không hợp lệ.',

        'NgaySinh.date' => 'Ngày sinh không hợp lệ.',
        'NgaySinh.before_or_equal' => 'Ngày sinh không hợp lệ.',
    ]);

    // Chuẩn hóa họ tên
    $hoTen = trim($validated['HoTen']);
    $hoTen = preg_replace('/\s+/', ' ', $hoTen);

    // Tách họ và tên
    $parts = explode(' ', $hoTen);

    $ten = array_pop($parts);
    $ho = implode(' ', $parts);

    // Cập nhật
    NguoiDung::query()->from('NguoiDung')
        ->where('NguoiDungID', $userId)
        ->update([
            'Ho' => $ho,
            'Ten' => $ten,
            'SoDienThoai' => $validated['SoDienThoai'],
            'Email' => $validated['Email'],
            'NgaySinh' => $validated['NgaySinh'] ?? null,
        ]);

    return redirect()
        ->route('profile')
        ->with('success', 'Cập nhật thông tin thành công.');
}


}