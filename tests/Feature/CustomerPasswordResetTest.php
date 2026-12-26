<?php

namespace Tests\Feature;

use App\Services\CustomerPasswordResetService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class CustomerPasswordResetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));

        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            foreach (['Ho', 'Ten', 'Email', 'MatKhau', 'TrangThai', 'MaDatLaiMatKhau'] as $column) {
                $table->string($column)->nullable();
            }
            $table->dateTime('ThoiGianHetHanMaDatLaiMatKhau')->nullable();
            $table->dateTime('NgayCapNhat')->nullable();
        });
        DB::table('nguoidung')->insert(['Ho' => 'Phạm', 'Ten' => 'Khách', 'Email' => 'khach@example.test',
            'MatKhau' => Hash::make('mat-khau-cu'), 'TrangThai' => 'HoatDong']);
    }

    public function test_mail_failure_is_reported_without_breaking_the_page(): void
    {
        Exceptions::fake();
        Mail::shouldReceive('send')->once()->andThrow(new RuntimeException('Máy chủ email lỗi'));

        app(CustomerPasswordResetService::class)->sendLink('khach@example.test');

        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_emailed_token_changes_the_password_only_once(): void
    {
        $link = null;
        Mail::shouldReceive('send')->once()->andReturnUsing(function ($view, $data) use (&$link): void {
            $link = $data['link'];
        });
        $service = app(CustomerPasswordResetService::class);
        $service->sendLink('khach@example.test');
        $token = basename(parse_url($link, PHP_URL_PATH));

        $this->assertFalse($service->reset('khach@example.test', 'sai-ma', 'mat-khau-moi'));
        $this->assertTrue($service->reset('khach@example.test', $token, 'mat-khau-moi'));
        $this->assertFalse($service->reset('khach@example.test', $token, 'mat-khau-khac'));
        $this->assertTrue(Hash::check('mat-khau-moi', DB::table('nguoidung')->value('MatKhau')));
    }
}
