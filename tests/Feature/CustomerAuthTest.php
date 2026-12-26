<?php

namespace Tests\Feature;

use App\Models\NguoiDung;
use Egulias\EmailValidator\EmailValidator;
use Egulias\EmailValidator\Validation\RFCValidation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CustomerAuthTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            '2026_09_11_073125_create_nguoidung_table.php',
            '2026_09_12_000000_add_ngaysinh_to_nguoidung_table.php',
            '2026_12_10_000000_add_email_verification_to_nguoidung.php',
        ] as $migration) {
            (require database_path('migrations/' . $migration))->up();
        }

        Schema::create('danhmuc', function (Blueprint $table): void {
            $table->increments('DanhMucID');
            $table->string('TenDanhMuc');
            $table->string('TrangThai');
        });

        // Giữ kiểm tra cú pháp email và bỏ tra cứu DNS trong môi trường kiểm thử.
        $this->mock(EmailValidator::class)->shouldReceive('isValid')
            ->andReturnUsing(fn ($email) => (new EmailValidator())->isValid($email, new RFCValidation()));
    }

    public function test_customer_registers_verifies_email_logs_in_and_logs_out(): void
    {
        $email = 'an@example.test';
        $password = 'customer-password';

        $this->post(route('register.submit'), [
            'name' => 'Nguyễn Văn An',
            'email' => $email,
            'phone' => '0912345678',
            'birthday' => '2000-01-01',
            'password' => $password,
        ])->assertRedirect(route('verification.notice'));

        $user = NguoiDung::query()->where('Email', $email)->firstOrFail();
        $this->assertSame('Nguyễn Văn', $user->Ho);
        $this->assertSame('An', $user->Ten);
        $this->assertTrue(Hash::check($password, $user->MatKhau));
        $this->assertNull($user->NgayXacThucEmail);

        $this->post(route('login.submit'), compact('email', 'password'))
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('PendingVerificationID', $user->getKey())
            ->assertSessionMissing('NguoiDungID');

        $this->get($this->lastEmailLink('Dollie - Xác thực tài khoản', $email))
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('verified', true)
            ->assertSessionMissing('PendingVerificationID');
        $this->assertNotNull($user->refresh()->NgayXacThucEmail);

        $this->post(route('login.submit'), compact('email', 'password'))
            ->assertRedirect(route('home'))
            ->assertSessionHas('NguoiDungID', $user->getKey());

        $this->post(route('logout'))->assertRedirect(route('home'))->assertSessionMissing('NguoiDungID');
    }

    public function test_resending_verification_respects_the_original_countdown_without_showing_a_429_page(): void
    {
        $this->freezeSecond();
        $email = ['email' => 'mai@example.test'];
        $notice = route('verification.notice');
        $resend = route('verification.resend');
        $transport = Mail::mailer('array')->getSymfonyTransport();

        $this->post(route('register.submit'), $email + [
            'name' => 'Nguyễn Mai', 'phone' => '0912345678',
            'birthday' => '2000-01-01', 'password' => 'customer-password',
        ])->assertRedirect($notice);
        $this->assertCount(1, $transport->messages());

        $this->travel(20)->seconds();
        $this->post($resend, $email)->assertRedirect($notice)->assertSessionHas('error');
        $this->get($notice)->assertOk()->assertSee('data-retry-after="40"', false);
        $this->assertCount(1, $transport->messages());

        $this->travel(40)->seconds();
        $this->get($notice)->assertOk()->assertSee('data-retry-after="0"', false);
        $this->post($resend, $email)->assertRedirect($notice)->assertSessionHas('success');
        $this->assertCount(2, $transport->messages());
        $this->post($resend, $email)->assertRedirect($notice)->assertSessionHas('error');
        $this->assertCount(2, $transport->messages());
    }

    public function test_authentication_routes_have_independent_request_limits(): void
    {
        // Cùng IP vẫn được dùng chức năng khác khi một chức năng đã hết lượt.
        foreach (['register.submit' => 5, 'login.submit' => 5, 'password.email' => 3] as $route => $limit) {
            for ($attempt = 0; $attempt < $limit; $attempt++) {
                $this->post(route($route), [])->assertRedirect()->assertSessionHasErrors();
            }
            $this->post(route($route), [])->assertStatus(429)->assertHeader('Retry-After');
        }

        $verify = route('verification.verify', ['id' => 1, 'hash' => 'invalid']);
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->get($verify)->assertRedirect(route('verification.notice'));
        }
        $this->get($verify)->assertStatus(429);

        $resend = route('verification.resend');
        $email = ['email' => 'unknown@example.test'];
        $this->post($resend, $email)->assertRedirect(route('verification.notice'))->assertSessionHas('success');
        $this->post($resend, $email)->assertRedirect(route('verification.notice'))->assertSessionHas('error');
        $this->postJson($resend, $email)->assertStatus(429)->assertHeader('Retry-After');
        $this->assertCount(0, Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_password_reset_sends_a_link_and_consumes_the_token_once(): void
    {
        $user = NguoiDung::query()->create([
            'Ho' => 'Nguyễn Văn',
            'Ten' => 'An',
            'Email' => 'an@example.test',
            'SoDienThoai' => '0912345678',
            'MatKhau' => Hash::make('old-password'),
            'VaiTro' => 'KhachHang',
            'TrangThai' => 'HoatDong',
        ]);
        $transport = Mail::mailer('array')->getSymfonyTransport();

        $unknown = $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'unknown@example.test'])
            ->assertRedirect(route('password.request'))->assertSessionHas('success');
        $message = $unknown->getSession()->get('success');
        $this->assertCount(0, $transport->messages());

        $this->from(route('password.request'))->post(route('password.email'), ['email' => $user->Email])
            ->assertRedirect(route('password.request'))->assertSessionHas('success', $message);

        $link = $this->lastEmailLink('Dollie - Yêu cầu đặt lại mật khẩu', $user->Email);
        $token = basename(parse_url($link, PHP_URL_PATH));
        $this->assertTrue(Hash::check($token, $user->refresh()->MaDatLaiMatKhau));
        $this->get($link)->assertOk()->assertViewIs('user.account.reset-password');

        $payload = [
            'email' => $user->Email,
            'token' => $token,
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ];
        $this->post(route('password.update'), $payload)->assertRedirect(route('login'));
        $this->assertTrue(Hash::check('new-password', $user->refresh()->MatKhau));
        $this->assertNull($user->MaDatLaiMatKhau);

        $this->post(route('password.update'), $payload)
            ->assertRedirect(route('password.request'))->assertSessionHasErrors('email');
    }

    private function lastEmailLink(string $subject, string $recipient): string
    {
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertCount(1, $transport->messages());
        $email = $transport->messages()->last()->getOriginalMessage();
        $this->assertSame($subject, $email->getSubject());
        $this->assertSame($recipient, $email->getTo()[0]->getAddress());
        $this->assertSame(1, preg_match('/href="([^"]+)"/', $email->getHtmlBody(), $matches));

        return html_entity_decode($matches[1]);
    }
}
