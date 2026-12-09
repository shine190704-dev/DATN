<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class EmployeeControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('nguoidung');
        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('Ho');
            $table->string('Ten');
            $table->string('Email');
            $table->string('SoDienThoai');
            $table->string('VaiTro');
            $table->string('TrangThai');
            $table->dateTime('NgayTao')->nullable();
        });

        DB::table('nguoidung')->insert([
            [
                'NguoiDungID' => 1,
                'Ho' => 'Admin',
                'Ten' => 'Test',
                'Email' => 'admin@example.test',
                'SoDienThoai' => '0900000000',
                'VaiTro' => 'Admin',
                'TrangThai' => 'HoatDong',
            ],
            [
                'NguoiDungID' => 2,
                'Ho' => 'Nguyen Van',
                'Ten' => 'An',
                'Email' => 'an@example.test',
                'SoDienThoai' => '0911111111',
                'VaiTro' => 'NhanVien',
                'TrangThai' => 'HoatDong',
            ],
            [
                'NguoiDungID' => 3,
                'Ho' => 'Tran',
                'Ten' => 'Binh',
                'Email' => 'binh@example.test',
                'SoDienThoai' => '0922222222',
                'VaiTro' => 'NhanVien',
                'TrangThai' => 'HoatDong',
            ],
        ]);
    }

    public function test_employee_search_matches_name_email_phone_and_employee_code(): void
    {
        $this->withSession([
            'AdminNguoiDungID' => 1,
            'AdminVaiTro' => 'Admin',
        ]);

        foreach ([
            'Van An',
            'an@example.test',
            '0911111111',
            'NV002',
            '002',
        ] as $keyword) {
            $this->get(route('admin.employee.index', ['keyword' => $keyword]))
                ->assertOk()
                ->assertSee('NV002')
                ->assertDontSee('NV003');
        }

        $this->get(route('admin.employee.index', ['keyword' => '00']))
            ->assertOk()
            ->assertSee('NV002')
            ->assertSee('NV003');
    }
}
