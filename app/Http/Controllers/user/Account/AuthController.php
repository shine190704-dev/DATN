<?php

namespace App\Http\Controllers\user\Account;


use App\Models\DanhMuc;
use App\Models\NguoiDung;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AuthController extends Controller
{
    // =========================================================
    // TRANG ĐĂNG NHẬP
    // =========================================================
    public function showLogin()
    {
        $danhMucs = DanhMuc::query()
            ->where('TrangThai', 'HoatDong')
            ->get();

        return view(
            'user.account.login',
            compact('danhMucs')
        );
    }


    // =========================================================
    // TRANG ĐĂNG KÝ
    // =========================================================
    public function showRegister()
    {
        $danhMucs = DanhMuc::query()
            ->where('TrangThai', 'HoatDong')
            ->get();

        return view(
            'user.account.register',
            compact('danhMucs')
        );
    }


    // =========================================================
    // TRANG QUÊN MẬT KHẨU
    // =========================================================
    public function showForgotPassword()
    {
        $danhMucs = DanhMuc::query()
            ->where('TrangThai', 'HoatDong')
            ->get();

        return view(
            'user.account.forgot-password',
            compact('danhMucs')
        );
    }


    // =========================================================
    // GỬI LINK ĐẶT LẠI MẬT KHẨU QUA EMAIL
    // =========================================================
    public function sendResetLink(Request $request)
    {
        // Kiểm tra Email
        $request->validate([
            'email' => 'required|email:rfc,dns',
        ], [
            'email.required' => 'Vui lòng nhập Email.',
            'email.email' => 'Email không đúng định dạng.',
        ]);


        // Thông báo trả về cho người dùng luôn giống nhau,
        // dù email có tồn tại hay không — tránh lộ email nào
        // đã đăng ký trong hệ thống (user enumeration).
        $thongBaoChung = 'Nếu email tồn tại trong hệ thống, '
            . 'liên kết đặt lại mật khẩu đã được gửi đến hộp thư của bạn.';


        // Tìm tài khoản theo Email
        $nguoiDung = NguoiDung::query()->from('NguoiDung')
            ->where('Email', $request->email)
            ->first();


        // Email chưa đăng ký, hoặc tài khoản không hoạt động
        // -> vẫn trả về thông báo thành công (không tiết lộ lý do thật)
        if (!$nguoiDung || $nguoiDung->TrangThai !== 'HoatDong') {
            return back()->with('success', $thongBaoChung);
        }


        // =====================================================
        // TẠO TOKEN RESET
        // =====================================================

        // Token gốc — chỉ gửi qua email, không lưu dạng này vào DB
        $token = Str::random(64);

        // Hash token trước khi lưu, để nếu DB bị lộ,
        // kẻ tấn công không thể dùng trực tiếp giá trị trong DB
        // để tự đặt lại mật khẩu người khác.
        $tokenHash = Hash::make($token);

        // Token có hiệu lực 15 phút
        $thoiGianHetHan = now()->addMinutes(15);


        // Lưu token (đã hash) vào database
        NguoiDung::query()->from('NguoiDung')
            ->where('NguoiDungID', $nguoiDung->NguoiDungID)
            ->update([
                'MaDatLaiMatKhau' => $tokenHash,
                'ThoiGianHetHanMaDatLaiMatKhau' => $thoiGianHetHan,
            ]);


        // =====================================================
        // TẠO LINK RESET (dùng token gốc, chưa hash)
        // =====================================================

        $resetLink = route('password.reset', [
            'token' => $token,
            'email' => $nguoiDung->Email,
        ]);


        // =====================================================
        // GỬI EMAIL THẬT
        // =====================================================

Mail::html(
    '
    <div style="
        background-color: #E8F4EF;
        border: 1px solid #59A78E;
        border-radius: 12px;
        max-width: 600px;
        margin: 30px auto;
        padding: 35px;
        font-family: Arial, sans-serif;
        color: #333333;
        box-sizing: border-box;
    ">

        <h2 style="
            margin: 0 0 25px;
            text-align: center;
            color: #59A78E;
            font-size: 26px;
        ">
            Dollie
        </h2>

        <h3 style="
            margin: 0 0 30px;
            text-align: center;
            color: #333333;
            font-size: 20px;
        ">
            Yêu cầu đặt lại mật khẩu
        </h3>

        <p>
            Xin chào ' . e($nguoiDung->Ho . ' ' . $nguoiDung->Ten) . ',
        </p>

        <p>
            Bạn vừa yêu cầu đặt lại mật khẩu cho tài khoản Dollie.
        </p>

        <p>
            Nhấn vào nút bên dưới để đặt lại mật khẩu:
        </p>

        <div style="
            text-align: center;
            margin: 30px 0;
        ">
            <a
                href="' . e($resetLink) . '"
                style="
                    display: inline-block;
                    padding: 13px 28px;
                    background-color: #FFD45A;
                    color: #333333;
                    text-decoration: none;
                    border-radius: 8px;
                    font-weight: bold;
                    font-size: 14px;
                "
            >
                ĐẶT LẠI MẬT KHẨU
            </a>
        </div>

        <p>
            Liên kết này có hiệu lực trong
            <strong>15 phút</strong>.
        </p>

        <p>
            Nếu bạn không yêu cầu đặt lại mật khẩu,
            vui lòng bỏ qua email này.
        </p>

        <hr style="
            border: none;
            border-top: 1px solid #59A78E;
            margin: 30px 0 20px;
        ">

        <p style="
            margin: 0;
            text-align: center;
            color: #777777;
            font-size: 13px;
        ">
            Trân trọng,<br>
            <strong>Dollie</strong>
        </p>

    </div>
    ',
    function ($message) use ($nguoiDung) {

        $message->to($nguoiDung->Email)
            ->subject('Dollie - Yêu cầu đặt lại mật khẩu');
    }
);





        // Thông báo thành công (cùng nội dung với trường hợp email không tồn tại)
        return back()->with('success', $thongBaoChung);
    }


    // =========================================================
    // TRANG ĐẶT LẠI MẬT KHẨU
    // =========================================================
    public function showResetPassword(Request $request, $token)
    {
        $email = $request->query('email');


        // Lấy tài khoản theo Email + còn hạn token trước,
        // vì token đã hash nên không thể where() trực tiếp bằng giá trị token gốc.
        $nguoiDung = NguoiDung::query()->from('NguoiDung')
            ->where('Email', $email)
            ->whereNotNull('MaDatLaiMatKhau')
            ->where('ThoiGianHetHanMaDatLaiMatKhau', '>=', now())
            ->first();


        // Token không hợp lệ, hết hạn, hoặc không khớp
        if (!$nguoiDung || !Hash::check($token, $nguoiDung->MaDatLaiMatKhau)) {
            return redirect()
                ->route('password.request')
                ->withErrors([
                    'email' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.'
                ]);
        }


        // Lấy danh mục để hiển thị Navbar
        $danhMucs = DanhMuc::query()
            ->where('TrangThai', 'HoatDong')
            ->get();


        return view(
            'user.account.reset-password',
            compact(
                'danhMucs',
                'token',
                'email'
            )
        );
    }


    // =========================================================
    // XỬ LÝ ĐẶT LẠI MẬT KHẨU
    // =========================================================
    public function resetPassword(Request $request)
    {
        // Kiểm tra dữ liệu
        $request->validate([
            'token' => 'required',
            'email' => 'required|email',
            'password' => 'required|string|min:8|max:255|confirmed',
        ], [
            'email.required' => 'Email không hợp lệ.',
            'email.email' => 'Email không đúng định dạng.',
            'password.required' => 'Vui lòng nhập mật khẩu mới.',
            'password.min' => 'Mật khẩu mới phải có ít nhất 8 ký tự.',
            'password.confirmed' => 'Mật khẩu nhập lại không khớp.',
        ]);


        // Tìm tài khoản theo Email, còn hạn token
        $nguoiDung = NguoiDung::query()->from('NguoiDung')
            ->where('Email', $request->email)
            ->whereNotNull('MaDatLaiMatKhau')
            ->where('ThoiGianHetHanMaDatLaiMatKhau', '>=', now())
            ->first();


        // Token không hợp lệ, hết hạn, hoặc không khớp
        if (!$nguoiDung || !Hash::check($request->token, $nguoiDung->MaDatLaiMatKhau)) {
            return redirect()
                ->route('password.request')
                ->withErrors([
                    'email' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.'
                ]);
        }


        // =====================================================
        // CẬP NHẬT MẬT KHẨU
        // =====================================================

        NguoiDung::query()->from('NguoiDung')
            ->where('NguoiDungID', $nguoiDung->NguoiDungID)
            ->update([
                'MatKhau' => Hash::make($request->password),

                // Xóa token sau khi sử dụng
                'MaDatLaiMatKhau' => null,
                'ThoiGianHetHanMaDatLaiMatKhau' => null,

                'NgayCapNhat' => now(),
            ]);


        // Chuyển về trang đăng nhập
        return redirect()
            ->route('login')
            ->with(
                'success',
                'Đặt lại mật khẩu thành công. Vui lòng đăng nhập.'
            );
    }


    // =========================================================
    // XỬ LÝ ĐĂNG KÝ
    // =========================================================
    public function register(Request $request)
    {
        $request->validate([
            'name' => [
                'required',
                'string',
                'max:150',
                'regex:/^[\p{L}]+(?:\s+[\p{L}]+)*$/u',
            ],

            'email' => 'required|email:rfc,dns|max:100',

            'phone' => [
                'required',
                'digits:10',
                'regex:/^0[0-9]{9}$/',
            ],

            'birthday' => [
                'required',
                'date',
                'before_or_equal:today',
            ],

            'password' => [
                'required',
                'string',
                'min:8',
                'max:255',
            ],
        ], [
            'name.required' => 'Vui lòng nhập họ và tên.',

            'name.regex' =>
                'Họ và tên chỉ được chứa chữ cái và khoảng trắng, không được có số.',

            'email.required' => 'Vui lòng nhập Email.',

            'email.email' =>
                'Email không đúng định dạng.',

            'phone.required' =>
                'Vui lòng nhập số điện thoại.',

            'phone.digits' =>
                'Số điện thoại phải gồm đúng 10 số.',

            'phone.regex' =>
                'Số điện thoại phải bắt đầu bằng số 0.',

            'birthday.required' =>
                'Vui lòng chọn ngày sinh.',

            'birthday.before_or_equal' =>
                'Ngày sinh không được lớn hơn ngày hiện tại.',

            'password.required' =>
                'Vui lòng nhập mật khẩu.',

            'password.min' =>
                'Mật khẩu phải có ít nhất 8 ký tự.',
        ]);


        // =====================================================
        // KIỂM TRA EMAIL
        // =====================================================

        $emailExists = NguoiDung::query()->from('NguoiDung')
            ->where('Email', $request->email)
            ->exists();

        if ($emailExists) {
            return back()
                ->withInput()
                ->withErrors([
                    'email' => 'Email này đã được đăng ký.'
                ]);
        }


        // =====================================================
        // KIỂM TRA SỐ ĐIỆN THOẠI
        // =====================================================

        $phoneExists = NguoiDung::query()->from('NguoiDung')
            ->where('SoDienThoai', $request->phone)
            ->exists();

        if ($phoneExists) {
            return back()
                ->withInput()
                ->withErrors([
                    'phone' => 'Số điện thoại này đã được đăng ký.'
                ]);
        }


        // =====================================================
        // TÁCH HỌ VÀ TÊN
        // =====================================================

        $hoTen = trim($request->name);

        $parts = preg_split(
            '/\s+/',
            $hoTen
        );

        $ten = array_pop($parts);

        $ho = implode(
            ' ',
            $parts
        );


        // =====================================================
        // LƯU TÀI KHOẢN
        // =====================================================

        // Lưu ý: nếu 2 request đăng ký cùng email/SĐT gửi gần như
        // đồng thời, đảm bảo cột Email và SoDienThoai có UNIQUE
        // constraint ở tầng database để tránh trùng do race condition.
        try {
            $id = NguoiDung::query()->insertGetId([
                'Ho' => $ho,

                'Ten' => $ten,

                'Email' => $request->email,

                'SoDienThoai' => $request->phone,

                'NgaySinh' => $request->birthday,

                'MatKhau' => Hash::make(
                    $request->password
                ),

                'VaiTro' => 'KhachHang',

                'TrangThai' => 'HoatDong',

                'NgayXacThucEmail' => null,

                'NgayTao' => now(),

                'NgayCapNhat' => now(),
            ], 'NguoiDungID');
        } catch (\Illuminate\Database\QueryException $e) {
            // Bắt lỗi trùng dữ liệu do race condition (nếu có unique constraint ở DB)
            return back()
                ->withInput()
                ->withErrors([
                    'email' => 'Email hoặc số điện thoại này đã được đăng ký.'
                ]);
        }


        // =====================================================
        // ĐĂNG KÝ THÀNH CÔNG
        // =====================================================

        $nguoiDung = NguoiDung::findOrFail($id);
        $request->session()->put('PendingVerificationID', $id);

        if (!$this->sendVerificationEmail($nguoiDung)) {
            return redirect()->route('verification.notice')
                ->with('error', 'Chưa thể gửi email. Vui lòng thử gửi lại sau 60 giây.');
        }

        return redirect()->route('verification.notice')
            ->with('success', 'Liên kết xác thực đã được gửi đến email của bạn.');
    }


    // =========================================================
    // XỬ LÝ ĐĂNG NHẬP
    // =========================================================
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',

            'password' => 'required|string',
        ], [
            'email.required' =>
                'Vui lòng nhập Email.',

            'email.email' =>
                'Email không đúng định dạng.',

            'password.required' =>
                'Vui lòng nhập mật khẩu.',
        ]);


        // =====================================================
        // TÌM TÀI KHOẢN
        // =====================================================

        $nguoiDung = NguoiDung::query()->from('NguoiDung')
            ->where('Email', $request->email)
            ->first();


        // Email không tồn tại
        if (!$nguoiDung) {
            return back()
                ->withInput()
                ->withErrors([
                    'password' =>
                        'Email hoặc mật khẩu không chính xác.'
                ]);
        }


        // =====================================================
        // KIỂM TRA MẬT KHẨU
        // =====================================================

        if (!Hash::check(
            $request->password,
            $nguoiDung->MatKhau
        )) {
            return back()
                ->withInput()
                ->withErrors([
                    'password' =>
                        'Email hoặc mật khẩu không chính xác.'
                ]);
        }


        // =====================================================
        // KIỂM TRA TRẠNG THÁI
        // =====================================================

        if ($nguoiDung->TrangThai !== 'HoatDong') {
            return back()
                ->withInput()
                ->withErrors([
                    'password' =>
                        'Tài khoản của bạn hiện không hoạt động.'
                ]);
        }


        // Chỉ khách hàng phải xác thực email trước khi đăng nhập.
        if ($nguoiDung->VaiTro === 'KhachHang' && !$nguoiDung->NgayXacThucEmail) {
            $request->session()->put('PendingVerificationID', $nguoiDung->NguoiDungID);
            return redirect()->route('verification.notice')
                ->with('error', 'Vui lòng xác thực email trước khi đăng nhập.');
        }

        $request->session()->forget('PendingVerificationID');

        // =====================================================
        // ĐỔI SESSION ID TRƯỚC KHI LƯU DỮ LIỆU ĐĂNG NHẬP
        // (chống session fixation attack)
        // =====================================================

        $request->session()->regenerate();


        // =====================================================
        // LƯU SESSION
        // =====================================================

        session([
            'NguoiDungID' => $nguoiDung->NguoiDungID,

            'Ho' => $nguoiDung->Ho,

            'Ten' => $nguoiDung->Ten,

            'Email' => $nguoiDung->Email,

            'SoDienThoai' => $nguoiDung->SoDienThoai,

            'NgaySinh' => $nguoiDung->NgaySinh,

            'VaiTro' => $nguoiDung->VaiTro,
        ]);


        // =====================================================
        // ĐĂNG NHẬP THÀNH CÔNG
        // =====================================================

        return redirect()->intended(route('home'));
    }



    // =========================================================
    // XÁC THỰC EMAIL ĐĂNG KÝ
    // =========================================================
    private function sendVerificationEmail(NguoiDung $nguoiDung): bool
    {
        $key = 'dollie-email-verification:' . $nguoiDung->NguoiDungID;

        // Giới hạn gửi theo tài khoản, kể cả khi đổi địa chỉ IP.
        if (!RateLimiter::attempt($key, 1, function () {}, 60)) {
            return false;
        }

        $link = URL::temporarySignedRoute('verification.verify', now()->addMinutes(15), [
            'id' => $nguoiDung->NguoiDungID,
            'hash' => hash('sha256', $nguoiDung->Email),
        ]);
        $name = e($nguoiDung->Ho . ' ' . $nguoiDung->Ten);
        $link = e($link);

        try {
            Mail::html(<<<HTML
<div style="background-color:#E8F4EF;border:1px solid #59A78E;border-radius:12px;max-width:600px;margin:30px auto;padding:35px;font-family:Arial,sans-serif;color:#333333;box-sizing:border-box;">
    <h2 style="margin:0 0 25px;text-align:center;color:#59A78E;font-size:26px;">Dollie</h2>
    <h3 style="margin:0 0 30px;text-align:center;font-size:20px;">Xác thực tài khoản</h3>
    <p>Xin chào {$name},</p>
    <p>Cảm ơn bạn đã đăng ký tài khoản tại Dollie.</p>
    <p>Nhấn vào nút bên dưới để xác thực địa chỉ email:</p>
    <div style="text-align:center;margin:30px 0;">
        <a href="{$link}" style="display:inline-block;padding:13px 28px;background-color:#FFD45A;color:#333333;text-decoration:none;border-radius:8px;font-weight:bold;font-size:14px;">XÁC THỰC EMAIL</a>
    </div>
    <p>Liên kết này có hiệu lực trong <strong>15 phút</strong>.</p>
    <p>Nếu bạn không yêu cầu đăng ký tài khoản, vui lòng bỏ qua email này.</p>
    <hr style="border:none;border-top:1px solid #59A78E;margin:30px 0 20px;">
    <p style="margin:0;text-align:center;color:#777777;font-size:13px;">Trân trọng,<br><strong>Dollie</strong></p>
</div>
HTML, function ($message) use ($nguoiDung) {
                $message->to($nguoiDung->Email)->subject('Dollie - Xác thực tài khoản');
            });
            return true;
        } catch (\Throwable $e) {
            // Không hiển thị thông tin cấu hình SMTP cho khách hàng.
            report($e);
            return false;
        }
    }

    public function showVerifyEmail(Request $request)
    {
        $danhMucs = DanhMuc::query()->where('TrangThai', 'HoatDong')->get();
        $nguoiDung = NguoiDung::query()
            ->where('VaiTro', 'KhachHang')
            ->whereNull('NgayXacThucEmail')
            ->find($request->session()->get('PendingVerificationID'));
        $email = $nguoiDung?->Email;
        return view('user.account.verify-email', compact('danhMucs', 'email'));
    }

    public function verifyEmail(Request $request, $id, $hash)
    {
        if (!$request->hasValidSignature()) {
            return redirect()->route('verification.notice')
                ->with('error', 'Liên kết xác thực không hợp lệ hoặc đã hết hạn. Vui lòng gửi lại email.');
        }

        $verified = DB::transaction(function () use ($id, $hash) {
            $nguoiDung = NguoiDung::query()->where('VaiTro', 'KhachHang')
                ->lockForUpdate()->find($id);
            if (!$nguoiDung || $nguoiDung->TrangThai !== 'HoatDong'
                || !hash_equals(hash('sha256', $nguoiDung->Email), $hash)) {
                return false;
            }
            if (!$nguoiDung->NgayXacThucEmail) {
                $nguoiDung->NgayXacThucEmail = now();
                $nguoiDung->NgayCapNhat = now();
                $nguoiDung->save();
            }
            return true;
        });

        if (!$verified) {
            return redirect()->route('verification.notice')
                ->with('error', 'Không thể xác thực tài khoản bằng liên kết này.');
        }

        $request->session()->forget('PendingVerificationID');
        return redirect()->route('verification.notice')
            ->with('verified', true)
            ->with('success', 'Xác thực email thành công. Vui lòng đăng nhập.');
    }

    public function resendVerificationEmail(Request $request)
    {
        $request->validate(['email' => 'required|email|max:100'], [
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email không đúng định dạng.',
        ]);
        $nguoiDung = NguoiDung::query()->where('Email', $request->email)
            ->where('VaiTro', 'KhachHang')->where('TrangThai', 'HoatDong')
            ->whereNull('NgayXacThucEmail')->first();
        if ($nguoiDung) {
            $this->sendVerificationEmail($nguoiDung);
        }
        // Thông báo chung để không tiết lộ tài khoản có tồn tại hay không.
        return redirect()->route('verification.notice')
            ->with('success', 'Nếu tài khoản đủ điều kiện, email xác thực sẽ được gửi. Vui lòng kiểm tra hộp thư hoặc thử lại sau 60 giây.');
    }

    public function logout(Request $request)
{
    $request->session()->forget('NguoiDungID');
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()
        ->route('home')
        ->with('success', 'Đăng xuất thành công.');
}
}