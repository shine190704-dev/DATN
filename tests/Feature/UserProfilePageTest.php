<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserProfilePageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('danhmuc');
        Schema::dropIfExists('nguoidung');

        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('Ho');
            $table->string('Ten');
            $table->string('Email');
            $table->string('SoDienThoai');
            $table->date('NgaySinh')->nullable();
            $table->string('VaiTro');
            $table->string('TrangThai');
            $table->string('MatKhau');
        });

        Schema::create('danhmuc', function (Blueprint $table): void {
            $table->increments('DanhMucID');
            $table->string('TenDanhMuc');
            $table->string('TrangThai');
        });

        DB::table('nguoidung')->insert([
            'NguoiDungID' => 1,
            'Ho' => 'Nguyen Van',
            'Ten' => 'An',
            'Email' => 'an@example.test',
            'SoDienThoai' => '0912345678',
            'VaiTro' => 'KhachHang',
            'TrangThai' => 'HoatDong',
            'MatKhau' => bcrypt('current-password'),
        ]);
    }

    public function test_profile_page_contains_personal_info_and_both_modals(): void
    {
        $this->withSession(['NguoiDungID' => 1])
            ->get(route('profile'))
            ->assertOk()
            ->assertSee('id="profileEditModal"', false)
            ->assertSee('id="profilePasswordModal"', false)
            ->assertSee('id="profileEditForm"', false)
            ->assertSee('id="profilePasswordForm"', false)
            ->assertSee('id="SoDienThoaiError"', false)
            ->assertDontSee('Vai trò')
            ->assertSee('Nguyen Van An');
    }

    public function test_legacy_edit_and_password_pages_redirect_to_profile(): void
    {
        $this->withSession(['NguoiDungID' => 1])
            ->get(route('profile.edit'))
            ->assertRedirect(route('profile'));

        $this->withSession(['NguoiDungID' => 1])
            ->get(route('password.edit'))
            ->assertRedirect(route('profile'));
    }

    public function test_customer_password_requires_eight_characters(): void
    {
        $this->withSession(['NguoiDungID' => 1])
            ->post(route('account.password.update'), [
                'current_password' => 'current-password',
                'new_password' => 'short12',
                'new_password_confirmation' => 'short12',
            ])
            ->assertSessionHasErrors('new_password');
    }

    public function test_profile_validation_uses_short_field_specific_messages(): void
    {
        $this->from(route('profile'))
            ->withSession(['NguoiDungID' => 1])
            ->put(route('profile.update'), [
                'HoTen' => '',
                'SoDienThoai' => '123',
                'Email' => 'invalid',
                'NgaySinh' => now()->addDay()->toDateString(),
            ])
            ->assertRedirect(route('profile'))
            ->assertSessionHas('errors', function ($errors): bool {
                return $errors->first('HoTen') === 'Họ và tên không hợp lệ.'
                    && $errors->first('SoDienThoai') === 'Số điện thoại không hợp lệ.'
                    && $errors->first('Email') === 'Email không hợp lệ.'
                    && $errors->first('NgaySinh') === 'Ngày sinh không hợp lệ.';
            });
    }
}
