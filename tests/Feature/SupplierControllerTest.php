<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SupplierControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('nhacungcap');
        Schema::dropIfExists('nguoidung');

        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('VaiTro');
            $table->string('TrangThai');
        });

        Schema::create('nhacungcap', function (Blueprint $table): void {
            $table->increments('NhaCungCapID');
            $table->string('TenNhaCungCap', 200);
            $table->string('SoDienThoai', 15)->unique();
            $table->string('Email', 150)->unique();
            $table->string('DiaChi', 225);
            $table->string('TrangThai', 30)->nullable();
            $table->dateTime('NgayCapNhat')->nullable();
        });

        DB::table('nguoidung')->insert([
            'NguoiDungID' => 1,
            'VaiTro' => 'Admin',
            'TrangThai' => 'HoatDong',
        ]);
    }

    public function test_supplier_phone_must_be_exactly_ten_digits(): void
    {
        $session = [
            'AdminNguoiDungID' => 1,
            'AdminVaiTro' => 'Admin',
        ];

        foreach ([
            '123456789',
            '12345678901',
            '+123456789',
            '12345abc90',
        ] as $phone) {
            $this->withSession($session)
                ->postJson(route('admin.supplier.store'), $this->validSupplierData([
                    'SoDienThoai' => $phone,
                ]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors('SoDienThoai');
        }

        $this->withSession($session)
            ->postJson(route('admin.supplier.store'), $this->validSupplierData([
                'SoDienThoai' => '0123456789',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.SoDienThoai', '0123456789');

        $this->assertSame(
            '0123456789',
            DB::table('nhacungcap')->value('SoDienThoai')
        );
    }

    public function test_supplier_validation_still_checks_other_fields(): void
    {
        $this->withSession([
            'AdminNguoiDungID' => 1,
            'AdminVaiTro' => 'Admin',
        ])
            ->postJson(route('admin.supplier.store'), $this->validSupplierData([
                'Email' => 'not-an-email',
                'DiaChi' => str_repeat('a', 226),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'Email',
                'DiaChi',
            ]);
    }

    public function test_supplier_email_requires_a_domain_suffix(): void
    {
        $this->withSession([
            'AdminNguoiDungID' => 1,
            'AdminVaiTro' => 'Admin',
        ])
            ->postJson(route('admin.supplier.store'), $this->validSupplierData([
                'Email' => 'supplier@example',
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('Email');
    }

    public function test_supplier_status_cannot_be_deactivated_through_create_or_update(): void
    {
        $session = [
            'AdminNguoiDungID' => 1,
            'AdminVaiTro' => 'Admin',
        ];

        $this->withSession($session)
            ->postJson(route('admin.supplier.store'), $this->validSupplierData([
                'TrangThai' => 'NgungHoatDong',
            ]))
            ->assertCreated()
            ->assertJsonPath('data.TrangThai', 'HoatDong');

        $activeSupplierId = (int) DB::table('nhacungcap')
            ->where('Email', 'supplier@gmail.com')
            ->value('NhaCungCapID');

        $this->withSession($session)
            ->putJson(route('admin.supplier.update', $activeSupplierId), $this->validSupplierData([
                'TenNhaCungCap' => 'Nhà cung cấp đã sửa',
                'TrangThai' => 'NgungHoatDong',
            ]))
            ->assertOk()
            ->assertJsonPath('data.TrangThai', 'HoatDong');

        $legacySupplierId = (int) DB::table('nhacungcap')->insertGetId([
            'TenNhaCungCap' => 'Nhà cung cấp cũ',
            'SoDienThoai' => '0123456789',
            'Email' => 'legacy@gmail.com',
            'DiaChi' => 'Địa chỉ cũ',
            'TrangThai' => 'NgungHoatDong',
        ], 'NhaCungCapID');

        $this->withSession($session)
            ->putJson(route('admin.supplier.update', $legacySupplierId), $this->validSupplierData([
                'TenNhaCungCap' => 'Nhà cung cấp cũ đã sửa',
                'SoDienThoai' => '0123456789',
                'Email' => 'legacy@gmail.com',
                'TrangThai' => 'HoatDong',
            ]))
            ->assertOk()
            ->assertJsonPath('data.TrangThai', 'NgungHoatDong');
    }

    private function validSupplierData(array $overrides = []): array
    {
        return array_merge([
            'TenNhaCungCap' => 'Nhà cung cấp mẫu',
            'SoDienThoai' => '0987654321',
            'Email' => 'supplier@gmail.com',
            'DiaChi' => 'Địa chỉ mẫu',
        ], $overrides);
    }
}
