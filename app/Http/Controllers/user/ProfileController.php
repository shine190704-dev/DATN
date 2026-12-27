<?php

namespace App\Http\Controllers\user;

use App\Models\DanhMuc;
use App\Models\NguoiDung;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

class ProfileController extends Controller
{
    // Lấy tài khoản khách hàng đang đăng nhập
    private function currentUser()
    {
        return NguoiDung::query()
            ->where('NguoiDungID', session('NguoiDungID'))
            ->where('VaiTro', 'KhachHang')
            ->where('TrangThai', 'HoatDong')
            ->first();
    }

    // Hiển thị thông tin cá nhân
    public function index()
    {
        $user = $this->currentUser();

        if (!$user) {
            return redirect()->route('login');
        }

        $danhMucs = DanhMuc::query()
            ->where('TrangThai', 'HoatDong')
            ->get();

        return view('user.account.profile', compact('user', 'danhMucs'));
    }

    public function edit()
    {
        return redirect()->route('profile');
    }

    // Cập nhật thông tin cá nhân
    public function update(Request $request)
    {
        $user = $this->currentUser();

        if (!$user) {
            return redirect()->route('login');
        }

        $userId = $user->NguoiDungID;

        $validated = $request->validate([
            'HoTen' => [
                'required', 'string', 'max:150',
                'regex:/^[\p{L}]+(?:\s+[\p{L}]+)*$/u',
            ],
            'SoDienThoai' => [
                'required', 'regex:/^0[0-9]{9}$/',
                Rule::unique('nguoidung', 'SoDienThoai')
                    ->ignore($userId, 'NguoiDungID'),
            ],
            'Email' => [
                'required', 'email:rfc,dns', 'max:100',
                Rule::unique('nguoidung', 'Email')
                    ->ignore($userId, 'NguoiDungID'),
            ],
            'NgaySinh' => ['nullable', 'date', 'before_or_equal:today'],
        ], [
            'HoTen.required' => 'Vui lòng nhập họ và tên.',
            'HoTen.regex' => 'Họ và tên không hợp lệ.',
            'HoTen.max' => 'Họ và tên quá dài.',
            'SoDienThoai.required' => 'Vui lòng nhập số điện thoại.',
            'SoDienThoai.regex' => 'Số điện thoại không hợp lệ.',
            'SoDienThoai.unique' => 'Số điện thoại đã được sử dụng.',
            'Email.required' => 'Vui lòng nhập email.',
            'Email.email' => 'Email không hợp lệ.',
            'Email.max' => 'Email quá dài.',
            'Email.unique' => 'Email đã được sử dụng.',
            'NgaySinh.date' => 'Ngày sinh không hợp lệ.',
            'NgaySinh.before_or_equal' => 'Ngày sinh không hợp lệ.',
        ]);

        // Tách họ và tên
        $parts = preg_split('/\s+/u', trim($validated['HoTen']));
        $ten = array_pop($parts);
        $ho = implode(' ', $parts);

        if (mb_strlen($ho) > 100 || mb_strlen($ten) > 50) {
            return back()->withErrors(['HoTen' => 'Họ hoặc tên quá dài.'])
                ->withInput($request->except('current_password'));
        }

        $emailMoi = trim($validated['Email']);
        $emailChanged = strcasecmp($emailMoi, $user->Email) !== 0;

        if ($emailChanged) {
            $key = 'profile-email-change:' . $userId;
            //Mỗi 60 giây chỉ được gửi 1 lần, tránh gửi liên tục
            if (!RateLimiter::attempt($key, 1, fn () => true, 60)) {
                return back()->withErrors([
                    'Email' => 'Vui lòng chờ 60 giây trước khi gửi lại.',
                ])->withInput($request->except('current_password'));
            }
        }

        // Cập nhật thông tin, chưa thay đổi email
        try {
            $user->update([
                'Ho' => $ho,
                'Ten' => $ten,
                'SoDienThoai' => $validated['SoDienThoai'],
                'NgaySinh' => $validated['NgaySinh'] ?? null,
                'NgayCapNhat' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);

            return back()->withErrors([
                'SoDienThoai' => 'Không thể cập nhật thông tin.',
            ])->withInput($request->except('current_password'));
        }

        session([
            'Ho' => $user->Ho,
            'Ten' => $user->Ten,
            'SoDienThoai' => $user->SoDienThoai,
            'NgaySinh' => $user->NgaySinh,
        ]);

        if (!$emailChanged) {
            return redirect()->route('profile')
                ->with('success', 'Cập nhật thông tin thành công.');
        }

        // Gửi email xác thực địa chỉ mới
        try {
            $this->sendEmailChangeVerification($user, $emailMoi);

            return redirect()->route('profile')->with(
                'success',
                'Vui lòng kiểm tra email mới để xác nhận thay đổi trong 15 phút.'
            );
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('profile')->with(
                'error',
                'Thông tin cá nhân đã được lưu nhưng chưa thể gửi email xác thực.'
            );
        }
    }

    // Tạo liên kết và gửi email xác thực
    private function sendEmailChangeVerification(NguoiDung $user, string $emailMoi)
    {
        $link = URL::temporarySignedRoute(
            'profile.email.verify',
            now()->addMinutes(15),
            [
                'id' => $user->NguoiDungID,
                'email' => $emailMoi,
                'old_hash' => hash('sha256', $user->Email),
            ]
        );

        Mail::send('user.account.verify-email-change', [
            'hoTen' => $user->Ho . ' ' . $user->Ten,
            'link' => $link,
        ], function ($message) use ($emailMoi) {
            $message->to($emailMoi)
                ->subject('Dollie - Xác nhận thay đổi email');
        });
    }

    // Xác thực và cập nhật email mới
    public function verifyEmailChange(Request $request, $id)
    {
        if (!$request->hasValidSignature()) {
            return redirect()->route('login')->withErrors([
                'email' => 'Liên kết không hợp lệ hoặc đã hết hạn.',
            ]);
        }

        $emailMoi = $request->query('email');
        $oldHash = $request->query('old_hash');

        if (!is_string($emailMoi) || !is_string($oldHash) ||
            mb_strlen($emailMoi) > 100 ||
            !filter_var($emailMoi, FILTER_VALIDATE_EMAIL)) {
            return redirect()->route('login')->withErrors([
                'email' => 'Liên kết xác thực không hợp lệ.',
            ]);
        }

        try {
            $result = DB::transaction(function () use (
                $id, $emailMoi, $oldHash
            ) {
                $user = NguoiDung::query()
                    ->where('VaiTro', 'KhachHang')
                    ->where('TrangThai', 'HoatDong')
                    ->lockForUpdate()->find($id);

                if (!$user ||
                    !hash_equals(hash('sha256', $user->Email), $oldHash) ||
                    strcasecmp($emailMoi, $user->Email) === 0) {
                    return false;
                }

                if (NguoiDung::where('Email', $emailMoi)
                    ->where('NguoiDungID', '!=', $id)->exists()) {
                    return false;
                }

                $user->update([
                    'Email' => $emailMoi,
                    'NgayXacThucEmail' => now(),
                    'NgayCapNhat' => now(),
                    'MaDatLaiMatKhau' => null,
                    'ThoiGianHetHanMaDatLaiMatKhau' => null,
                ]);

                return true;
            });
        } catch (\Illuminate\Database\QueryException $e) {
            report($e);
            $result = false;
        }

        if (!$result) {
            return redirect()->route('login')->withErrors([
                'email' => 'Không thể thay đổi email. Vui lòng thử lại.',
            ]);
        }

        if ((int) session('NguoiDungID') === (int) $id) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login')->with(
            'success',
            'Thay đổi email thành công. Vui lòng đăng nhập bằng email mới.'
        );
    }
}