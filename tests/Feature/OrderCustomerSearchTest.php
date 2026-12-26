<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OrderCustomerSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));

        Schema::dropIfExists('nguoidung');
        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('Ho');
            $table->string('Ten');
            $table->string('Email');
            $table->string('SoDienThoai');
            $table->string('VaiTro');
            $table->string('TrangThai');
            $table->date('NgaySinh')->nullable();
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
                'VaiTro' => 'KhachHang',
                'TrangThai' => 'HoatDong',
            ],
            [
                'NguoiDungID' => 3,
                'Ho' => 'Tran',
                'Ten' => 'Binh',
                'Email' => 'binh@example.test',
                'SoDienThoai' => '0922222222',
                'VaiTro' => 'KhachHang',
                'TrangThai' => 'DaKhoa',
            ],
        ]);
    }

    public function test_customer_statistics_only_count_customers_and_ignore_list_filter(): void
    {
        $this->withoutVite();
        $this->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin']);

        $response = $this->get(route('admin.customer.index', ['status' => 'DaKhoa']))
            ->assertOk()
            ->assertViewHas('statistics', ['total' => 2, 'active' => 1, 'locked' => 1])
            ->assertSee('Tổng khách hàng')
            ->assertSee('Đang hoạt động');

        $this->assertSame(1, $response->viewData('customers')->total());
    }

    public function test_order_customer_search_finds_active_customers_by_name(): void
    {
        $this->withSession([
            'AdminNguoiDungID' => 1,
            'AdminVaiTro' => 'Admin',
        ]);

        $this->getJson(route('admin.order.searchCustomers', [
            'search' => 'Van An',
        ]))
            ->assertOk()
            ->assertJsonPath('data.0.NguoiDungID', 2)
            ->assertJsonPath('data.0.Ho', 'Nguyen Van')
            ->assertJsonCount(1, 'data');
    }

    public function test_order_csrf_refresh_requires_an_active_management_session(): void
    {
        $url = route('admin.order.csrfToken');
        $this->getJson($url)->assertUnauthorized()->assertJsonMissingPath('csrfToken');
        $this->withSession(['AdminNguoiDungID' => 2, 'AdminVaiTro' => 'KhachHang'])
            ->getJson($url)->assertForbidden()->assertJsonMissingPath('csrfToken');
        $this->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin'])
            ->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        DB::table('nguoidung')->where('NguoiDungID', 1)->update(['TrangThai' => 'DaKhoa']);
        $this->getJson($url)->assertForbidden()->assertJsonMissingPath('csrfToken');
    }

    public function test_refreshed_token_recovers_a_stale_order_form_with_csrf_validation_enabled(): void
    {
        $this->app->bind(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken {
            protected function runningUnitTests()
            {
                return false;
            }
        });
        $this->withSession([
            'AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin',
            '_token' => 'current-session-token',
        ]);

        $this->postJson(route('admin.order.store'), [], ['X-CSRF-TOKEN' => 'stale-page-token'])->assertStatus(419);
        $token = $this->getJson(route('admin.order.csrfToken'))->assertOk()->json('csrfToken');
        $this->assertSame('current-session-token', $token);
        $this->postJson(route('admin.order.store'), [], ['X-CSRF-TOKEN' => $token])
            ->assertUnprocessable()->assertJsonValidationErrors('items');
    }
}
