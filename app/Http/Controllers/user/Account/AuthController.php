<?php

namespace App\Http\Controllers\user\Account;
use App\Http\Controllers\Controller;
use App\Models\DanhMuc;
use App\Services\CustomerAuthService;
use App\Services\CustomerEmailVerificationService;
use App\Services\CustomerPasswordResetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Stringable;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(
        private readonly CustomerAuthService $auth,
        private readonly CustomerEmailVerificationService $verification,
        private readonly CustomerPasswordResetService $passwordReset
    ) {
    }

    // Giao diện đăng nhập

    public function showLogin(): View
    {
        return $this->authView('login');
    }

    // Giao diện đăng ký

    public function showRegister(): View
    {
        return $this->authView('register');
    }


    // Giao diện quên mat khẩu

    public function showForgotPassword(): View
    {
        return $this->authView('forgot-password');
    }




    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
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
            'name.regex' => 'Họ và tên chỉ được chứa chữ cái và khoảng trắng, không được có số.',
            'email.required' => 'Vui lòng nhập Email.',
            'email.email' => 'Email không đúng định dạng.',
            'phone.required' => 'Vui lòng nhập số điện thoại.',
            'phone.digits' => 'Số điện thoại phải gồm đúng 10 số.',
            'phone.regex' => 'Số điện thoại phải bắt đầu bằng số 0.',
            'birthday.required' => 'Vui lòng chọn ngày sinh.',
            'birthday.before_or_equal' => 'Ngày sinh không được lớn hơn ngày hiện tại.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
            'password.min' => 'Mật khẩu phải có ít nhất 8 ký tự.',
        ]);

        try {
            $user = $this->auth->register($data);
        } catch (ValidationException $error) {
            return back()->withInput($request->except('password'))->withErrors($error->errors());
        }

        $request->session()->put('PendingVerificationID', $user->NguoiDungID);

        if (!$this->verification->send($user)) {
            return redirect()->route('verification.notice')
                ->with('error', 'Chưa thể gửi email. Vui lòng thử gửi lại sau 60 giây.');
        }

        return redirect()->route('verification.notice')
            ->with('success', 'Liên kết xác thực đã được gửi đến email của bạn.');
    }




    public function login(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ], [
            'email.required' => 'Vui lòng nhập Email.',
            'email.email' => 'Email không đúng định dạng.',
            'password.required' => 'Vui lòng nhập mật khẩu.',
        ]);

        $user = $this->auth->matchCredentials($data['email'], $data['password']);
        if (!$user) {
            return back()->withInput($request->except('password'))
                ->withErrors(['password' => 'Email hoặc mật khẩu không chính xác.']);
        }

        if ($user->TrangThai !== 'HoatDong') {
            return back()->withInput($request->except('password'))
                ->withErrors(['password' => 'Tài khoản của bạn hiện không hoạt động.']);
        }

        $session = $request->session();
        if ($user->VaiTro === 'KhachHang' && !$user->NgayXacThucEmail) {
            $session->put('PendingVerificationID', $user->NguoiDungID);

            return redirect()->route('verification.notice')
                ->with('error', 'Vui lòng xác thực email trước khi đăng nhập.');
        }

        $session->forget('PendingVerificationID');
        $session->regenerate();
        $session->put([
            'NguoiDungID' => $user->NguoiDungID,
            'Ho' => $user->Ho,
            'Ten' => $user->Ten,
            'Email' => $user->Email,
            'SoDienThoai' => $user->SoDienThoai,
            'NgaySinh' => $user->NgaySinh,
            'VaiTro' => $user->VaiTro,
        ]);

        return redirect()->intended(route('home'));
    }


    public function logout(Request $request): RedirectResponse
    {
        $session = $request->session();
        $session->invalidate();
        $session->regenerateToken();

        return redirect()->route('home')->with('success', 'Đăng xuất thành công.');
    }

    public function showVerifyEmail(Request $request): View
    {
        $pendingId = $request->session()->get('PendingVerificationID');
        $email = $this->verification->pendingEmail($pendingId);
        $retryAfter = $this->verification->retryAfter($request->ip(), $pendingId);

        return $this->authView('verify-email', compact('email', 'retryAfter'));
    }


    public function verifyEmail(Request $request, int $id, string $hash): RedirectResponse
    {
        if (!$request->hasValidSignature()) {
            return redirect()->route('verification.notice')
                ->with('error', 'Liên kết xác thực không hợp lệ hoặc đã hết hạn. Vui lòng gửi lại email.');
        }

        if (!$this->verification->verify($id, $hash)) {
            return redirect()->route('verification.notice')
                ->with('error', 'Không thể xác thực tài khoản bằng liên kết này.');
        }

        $request->session()->forget('PendingVerificationID');

        return redirect()->route('verification.notice')
            ->with('verified', true)
            ->with('success', 'Xác thực email thành công. Vui lòng đăng nhập.');
    }
    

    public function resendVerificationEmail(Request $request): RedirectResponse
    {
        $pendingId = $request->session()->get('PendingVerificationID');
        $retryAfter = $this->verification->retryAfter($request->ip(), $pendingId);
        if ($retryAfter > 0) {
            $message = 'Vui lòng chờ hết thời gian đếm ngược trước khi gửi lại email.';
            abort_if($request->expectsJson(), 429, $message, ['Retry-After' => $retryAfter]);

            return redirect()->route('verification.notice')->with('error', $message);
        }

        $data = $request->validate(['email' => 'required|email|max:100'], [
            'email.required' => 'Vui lòng nhập email.',
            'email.email' => 'Email không đúng định dạng.',
        ]);

        $this->verification->resend($data['email'], $request->ip());

        return redirect()->route('verification.notice')
            ->withInput($data)
            ->with('success', 'Nếu tài khoản đủ điều kiện, email xác thực sẽ được gửi. Vui lòng kiểm tra hộp thư.');
    }

// Kiểm tra email đúng định dạng rồi gọi service sendLink().

    public function sendResetLink(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => 'required|email:rfc,dns',
        ], [
            'email.required' => 'Vui lòng nhập Email.',
            'email.email' => 'Email không đúng định dạng.',
        ]);

        $this->passwordReset->sendLink($data['email']);

        return back()->with('success', 'Nếu email đã đăng ký trong hệ thống, '
            . 'liên kết đặt lại mật khẩu đã được gửi đến hộp thư của bạn.');
    }




    public function showResetPassword(Request $request, String $token): View|RedirectResponse
    {
        $email = $request->query('email');
        if (!is_string($email) || !$this->passwordReset->hasValidToken($email, $token)) {
            return $this->invalidResetLink();
        }

        return $this->authView('reset-password', compact('token', 'email'));
    }


    
    public function resetPassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => 'required|string|min:8|max:255|confirmed',
        ], [
            'email.required' => 'Email không hợp lệ.',
            'email.email' => 'Email không đúng định dạng.',
            'password.required' => 'Vui lòng nhập mật khẩu mới.',
            'password.min' => 'Mật khẩu mới phải có ít nhất 8 ký tự.',
            'password.confirmed' => 'Mật khẩu nhập lại không khớp.',
        ]);

        if (!$this->passwordReset->reset($data['email'], $data['token'], $data['password'])) {
            return $this->invalidResetLink();
        }

        return redirect()->route('login')->with('success', 'Đặt lại mật khẩu thành công. Vui lòng đăng nhập.');
    }



    private function invalidResetLink(): RedirectResponse
    {
        return redirect()->route('password.request')->withErrors([
            'email' => 'Liên kết đặt lại mật khẩu không hợp lệ hoặc đã hết hạn.',
        ]);
    }



    private function authView(string $page, array $data = []): View
    {
        $danhMucs = DanhMuc::query()->where('TrangThai', 'HoatDong')->get();

        return view('user.account.' . $page, ['danhMucs' => $danhMucs] + $data);
    }
}
