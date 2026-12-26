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

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));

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
            ['NguoiDungID' => 1, 'VaiTro' => 'Admin', 'TrangThai' => 'HoatDong'],
            ['NguoiDungID' => 2, 'VaiTro' => 'NhanVien', 'TrangThai' => 'HoatDong'],
            ['NguoiDungID' => 3, 'VaiTro' => 'NhanVien', 'TrangThai' => 'DaKhoa'],
        ]);
    }

    public function test_employee_can_search_and_view_suppliers_without_editing_them(): void
    {
        $supplier = $this->validSupplierData(['TrangThai' => 'HoatDong']);
        $id = DB::table('nhacungcap')->insertGetId($supplier);
        DB::table('nhacungcap')->insert($this->validSupplierData([
            'TenNhaCungCap' => 'Cơ sở khác', 'SoDienThoai' => '0900000001', 'Email' => 'other@example.test',
        ]));
        $this->withoutVite()->withSession(['AdminNguoiDungID' => 2, 'AdminVaiTro' => 'NhanVien']);

        $this->get(route('admin.supplier.index', ['search' => $supplier['SoDienThoai']]))->assertOk()
            ->assertSee($supplier['TenNhaCungCap'])->assertDontSee('Cơ sở khác')
            ->assertDontSee('id="btnAddSupplier"', false)
            ->assertDontSee('data-supplier-action="edit"', false)
            ->assertDontSee('data-supplier-action="delete"', false)
            ->assertDontSee('id="supplierPageConfig"', false);
        $this->getJson(route('admin.supplier.show', $id))->assertOk()->assertJsonPath('data.NhaCungCapID', $id);
        $this->postJson(route('admin.supplier.store'), $supplier)->assertForbidden();
        $this->putJson(route('admin.supplier.update', $id), $supplier)->assertForbidden();
        $this->deleteJson(route('admin.supplier.destroy', $id))->assertForbidden();
        $this->assertDatabaseHas('nhacungcap', ['NhaCungCapID' => $id, ...$supplier]);
    }

    public function test_supplier_reads_require_an_active_management_account_with_a_matching_role(): void
    {
        $this->get(route('admin.supplier.index'))->assertForbidden();

        foreach ([[2, 'Admin'], [3, 'NhanVien']] as [$id, $role]) {
            $this->withSession(['AdminNguoiDungID' => $id, 'AdminVaiTro' => $role]);
            $this->get(route('admin.supplier.index'))->assertForbidden();
            $this->getJson(route('admin.supplier.show', 1))->assertForbidden();
        }
    }

    public function test_admin_still_sees_supplier_management_controls(): void
    {
        DB::table('nhacungcap')->insert($this->validSupplierData(['TrangThai' => 'HoatDong']));
        $this->withoutVite()->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin']);

        $this->get(route('admin.supplier.index'))->assertOk()
            ->assertSee('id="btnAddSupplier"', false)
            ->assertSee('data-supplier-action="edit"', false)
            ->assertSee('data-supplier-action="delete"', false);
    }

    public function test_supplier_phone_must_have_seven_to_fifteen_digits(): void
    {
        $session = [
            'AdminNguoiDungID' => 1,
            'AdminVaiTro' => 'Admin',
        ];

        foreach ([
            '123456',
            '1234567890123456',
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

        foreach (['1234567', '0123456789', '123456789012345'] as $index => $phone) {
            $this->withSession($session)
                ->postJson(route('admin.supplier.store'), $this->validSupplierData([
                    'TenNhaCungCap' => "Nhà cung cấp $index",
                    'Email' => "supplier$index@gmail.com",
                    'SoDienThoai' => $phone,
                ]))
                ->assertCreated()
                ->assertJsonPath('data.SoDienThoai', $phone);
        }

        $this->assertDatabaseCount('nhacungcap', 3);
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
