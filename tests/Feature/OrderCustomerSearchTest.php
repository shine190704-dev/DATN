<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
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
            $table->dateTime('NgayCapNhat')->nullable();
            $table->string('MaDatLaiMatKhau')->nullable();
            $table->dateTime('ThoiGianHetHanMaDatLaiMatKhau')->nullable();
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
            ->assertViewHas('statistics', ['total' => 2, 'active' => 1, 'locked' => 1, 'new' => 0])
            ->assertSee('Tổng khách hàng')
            ->assertSee('Đang hoạt động');

        $this->assertSame(1, $response->viewData('customers')->total());
    }

    public function test_customers_can_be_filtered_by_registration_date(): void
    {
        $this->travelTo('2026-12-20 10:00:00');
        $this->withoutVite()->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin']);
        DB::table('nguoidung')->where('NguoiDungID', 2)->update(['NgayTao' => '2026-11-30 23:59:59']);
        DB::table('nguoidung')->where('NguoiDungID', 3)->update(['NgayTao' => '2026-12-05 23:59:59']);
        $ids = fn (array $filters) => $this->get(route('admin.customer.index', $filters))->assertOk()
            ->assertViewHas('statistics', ['total' => 2, 'active' => 1, 'locked' => 1, 'new' => 1])
            ->viewData('customers')->pluck('NguoiDungID')->all();

        $this->assertSame([3, 2], $ids([]));
        $this->assertSame([3], $ids(['tu_ngay' => '2026-12-01']));
        $this->assertSame([2], $ids(['den_ngay' => '2026-11-30']));
        $this->assertSame([3], $ids(['tu_ngay' => '2026-12-05', 'den_ngay' => '2026-12-05']));
        $this->assertSame([], $ids(['tu_ngay' => '2026-12-01', 'status' => 'HoatDong']));

        $this->get(route('admin.customer.index', ['tu_ngay' => '2026-12-01', 'den_ngay' => '2026-11-01']))
            ->assertOk()->assertSee('không được sau')->assertSee('Khách hàng mới');
        $this->get(route('admin.customer.index', ['tu_ngay' => 'abc']))->assertOk()->assertSee('Ngày đăng ký không hợp lệ.');
        $this->get(route('admin.customer.index', ['tu_ngay' => ['x']]))->assertOk()->assertSee('Ngày đăng ký không hợp lệ.');
    }

    public function test_customer_list_can_be_searched_by_phone(): void
    {
        // SQLite dùng khi test chưa có hàm CONCAT_WS của MySQL.
        DB::connection()->getPdo()->sqliteCreateFunction('CONCAT_WS', fn ($glue, ...$parts) => implode($glue, $parts));
        $this->withoutVite()->withSession(['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin']);
        $ids = fn (string $search) => $this->get(route('admin.customer.index', ['search' => $search]))
            ->assertOk()->viewData('customers')->pluck('NguoiDungID')->all();

        foreach (['0911111111', '0911', '0911 111 111', '0911.111.111', '0911-111-111'] as $phone) {
            $this->assertSame([2], $ids($phone), $phone);
        }
        $this->assertSame([], $ids('0999999999'));
        $this->assertSame([], $ids('0900000000')); // Số của Admin không hiện trong danh sách khách hàng
        $this->assertSame([2], $ids('Van An'));
        $this->assertSame([3], $ids('KH003'));
    }

    public function test_locked_customer_is_logged_out_on_the_next_request(): void
    {
        Route::middleware('web')->any('/thu-khoa', fn () => 'vao duoc');
        Route::middleware('web')->get('/admin/thu-khoa', fn () => 'vao duoc');
        Route::middleware('web')->get('/thu-payos', fn () => 'vao duoc')->name('payos.return');
        Route::getRoutes()->refreshNameLookups();
        $session = [
            'NguoiDungID' => 2, 'Ho' => 'Nguyen Van', 'VaiTro' => 'KhachHang', 'shopping_cart' => [1 => 1],
            'AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin',
        ];

        // Khách đang hoạt động và khách chưa đăng nhập dùng bình thường.
        $this->get('/thu-khoa')->assertOk();
        $this->withSession($session)->get('/thu-khoa')->assertOk()->assertSessionHas('NguoiDungID', 2);

        // Admin khóa bằng chức năng thật.
        $this->patchJson(route('admin.customer.updateStatus', 2), ['TrangThai' => 'DaKhoa'])->assertOk();

        // Trang quản trị và trang payOS trả về không bị chặn.
        $this->get('/admin/thu-khoa')->assertOk()->assertSessionHas('NguoiDungID', 2);
        $this->get('/thu-payos')->assertOk()->assertSessionHas('NguoiDungID', 2);

        // Mở trang thì về đăng nhập, phiên Admin trên cùng trình duyệt vẫn còn.
        $this->get('/thu-khoa')->assertRedirect(route('login'))
            ->assertSessionHas('error', 'Tài khoản của bạn đã bị khóa hoặc không còn hoạt động.')
            ->assertSessionMissing('NguoiDungID')->assertSessionMissing('Ho')->assertSessionMissing('shopping_cart')
            ->assertSessionHas('AdminNguoiDungID', 1);
        $this->get('/thu-khoa')->assertOk();

        // Thao tác bằng JavaScript nhận thông báo dạng JSON.
        $this->withSession($session)->postJson('/thu-khoa')->assertUnauthorized()
            ->assertJsonPath('success', false)->assertSessionMissing('NguoiDungID');

        // Tài khoản không còn tồn tại cũng bị đăng xuất.
        $this->withSession(['NguoiDungID' => 999])->get('/thu-khoa')->assertRedirect(route('login'));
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
