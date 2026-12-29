<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReviewControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->createSchema();
    }

    public function test_variants_of_one_product_in_a_completed_order_are_listed_and_reviewed_once(): void
    {
        $this->createUser(1);
        $orderId = $this->createOrder(1, 'HoanThanh');
        $this->createProduct(1);
        $this->createOrderItem($orderId, 1, 'Đen', 'M');
        $this->createOrderItem($orderId, 1, 'Trắng', 'L');

        $response = $this->withSession(['NguoiDungID' => 1])
            ->get(route('reviews.index'));

        $response->assertOk()
            ->assertSee('Sản phẩm 1')
            ->assertDontSee('Kích thước:')
            ->assertDontSee('Màu:');
        $this->assertSame(1, substr_count($response->getContent(), 'data-review-open'));

        $payload = [
            'SanPhamID' => 1,
            'DonHangID' => $orderId,
            'DiemDanhGia' => 5,
            'BinhLuan' => 'Sản phẩm tốt',
        ];

        $this->from(route('reviews.index'))
            ->withSession(['NguoiDungID' => 1])
            ->post(route('reviews.store'), $payload)
            ->assertRedirect(route('reviews.index'));

        $this->assertSame(1, DB::table('danhgia')->count());

        $this->from(route('reviews.index'))
            ->withSession(['NguoiDungID' => 1])
            ->post(route('reviews.store'), $payload)
            ->assertSessionHasErrors('DiemDanhGia');

        $this->assertSame(1, DB::table('danhgia')->count());
    }

    public function test_a_customer_can_review_the_same_product_in_a_different_completed_order(): void
    {
        $this->createUser(1);
        $firstOrderId = $this->createOrder(1, 'HoanThanh');
        $secondOrderId = $this->createOrder(1, 'HoanThanh');
        $this->createProduct(1);
        $this->createOrderItem($firstOrderId, 1);
        $this->createOrderItem($secondOrderId, 1);

        foreach ([$firstOrderId, $secondOrderId] as $orderId) {
            $this->from(route('reviews.index'))
                ->withSession(['NguoiDungID' => 1])
                ->post(route('reviews.store'), [
                    'SanPhamID' => 1,
                    'DonHangID' => $orderId,
                    'DiemDanhGia' => 4,
                    'BinhLuan' => 'Đánh giá đơn '.$orderId,
                ])
                ->assertRedirect(route('reviews.index'));
        }

        $this->assertSame(2, DB::table('danhgia')->count());
    }

    public function test_only_the_owner_of_a_completed_order_can_review_its_products(): void
    {
        $this->createUser(1);
        $this->createUser(2);
        $unfinishedOrderId = $this->createOrder(1, 'DangGiao');
        $anotherUsersOrderId = $this->createOrder(2, 'HoanThanh');
        $this->createProduct(1);
        $this->createOrderItem($unfinishedOrderId, 1);
        $this->createOrderItem($anotherUsersOrderId, 1);

        $response = $this->withSession(['NguoiDungID' => 1])
            ->get(route('reviews.index'));

        $response->assertOk();
        $this->assertSame(0, substr_count($response->getContent(), 'data-review-open'));

        foreach ([$unfinishedOrderId, $anotherUsersOrderId] as $orderId) {
            $this->from(route('reviews.index'))
                ->withSession(['NguoiDungID' => 1])
                ->post(route('reviews.store'), [
                    'SanPhamID' => 1,
                    'DonHangID' => $orderId,
                    'DiemDanhGia' => 5,
                    'BinhLuan' => 'Không được phép',
                ])
                ->assertSessionHasErrors('DiemDanhGia');
        }

        $this->assertSame(0, DB::table('danhgia')->count());
    }

    public function test_customer_sees_hidden_notice_instead_of_hidden_review_comment(): void
    {
        $this->createUser(1);
        $orderId = $this->createOrder(1, 'HoanThanh');
        $this->createProduct(1);
        $this->createOrderItem($orderId, 1);
        DB::table('danhgia')->insert([
            'NguoiDungID' => 1,
            'SanPhamID' => 1,
            'DonHangID' => $orderId,
            'DiemDanhGia' => 4,
            'BinhLuan' => 'Nội dung này đã bị ẩn',
            'TrangThai' => 'DaAn',
            'NgayTao' => now(),
            'NgayCapNhat' => now(),
        ]);

        $this->withSession(['NguoiDungID' => 1])
            ->get(route('reviews.index'))
            ->assertOk()
            ->assertSee('Đánh giá đã bị ẩn')
            ->assertSee('Đánh giá của bạn hiện không được hiển thị công khai trên trang sản phẩm.')
            ->assertSee('Đã ẩn')
            ->assertDontSee('Nội dung này đã bị ẩn');
    }

    public function test_admin_can_hide_and_show_a_review_and_each_change_is_logged(): void
    {
        Schema::create('nhatkyhethong', function (Blueprint $table): void {
            $table->increments('NhatKyID');
            foreach (['PhanHe', 'HanhDong', 'DoiTuong', 'MoTa', 'Bang', 'DuLieuCu', 'DuLieuMoi'] as $column) {
                $table->text($column)->nullable();
            }
            $table->dateTime('NgayTao')->nullable();
            $table->unsignedInteger('NguoiThaoTacID')->nullable();
            $table->unsignedInteger('DoiTuongID')->nullable();
        });
        $this->createUser(1);
        $this->createUser(9);
        DB::table('nguoidung')->where('NguoiDungID', 9)->update(['VaiTro' => 'Admin']);
        $orderId = $this->createOrder(1, 'HoanThanh');
        $this->createProduct(1);
        DB::table('danhgia')->insert([
            'DanhGiaID' => 5, 'NguoiDungID' => 1, 'SanPhamID' => 1, 'DonHangID' => $orderId,
            'DiemDanhGia' => 2, 'BinhLuan' => 'Không ổn', 'TrangThai' => 'HienThi', 'NgayTao' => now(),
        ]);
        $this->withSession(['AdminNguoiDungID' => 9, 'AdminVaiTro' => 'Admin']);
        $change = fn (string $status, int $id = 5) => $this->patchJson(
            route('admin.review.updateStatus', $id), ['TrangThai' => $status]
        );

        $change('DaAn')->assertOk()->assertExactJson([
            'success' => true, 'message' => 'Đã ẩn đánh giá thành công.', 'TrangThai' => 'DaAn',
        ]);
        $this->assertSame('DaAn', DB::table('danhgia')->value('TrangThai'));
        $this->assertNotNull(DB::table('danhgia')->value('NgayCapNhat'));

        $change('DaAn')->assertOk()->assertJsonPath('message', 'Trạng thái đánh giá không thay đổi.');
        $change('HienThi')->assertOk()->assertJsonPath('message', 'Đã hiện lại đánh giá thành công.');
        $this->assertSame('HienThi', DB::table('danhgia')->value('TrangThai'));

        // Chỉ ghi nhật ký khi trạng thái thật sự thay đổi
        $this->assertSame(['Ẩn đánh giá #5.', 'Hiện đánh giá #5.'], DB::table('nhatkyhethong')->pluck('MoTa')->all());
        $this->assertSame([9, 9], DB::table('nhatkyhethong')->pluck('NguoiThaoTacID')->map(fn ($id) => (int) $id)->all());

        $change('SaiTrangThai')->assertUnprocessable()->assertJsonPath('message', 'Trạng thái đánh giá không hợp lệ.');
        $change('DaAn', 999)->assertNotFound()->assertExactJson([
            'success' => false, 'message' => 'Không tìm thấy đánh giá.',
        ]);
    }

    public function test_admin_can_filter_reviews_by_date_range(): void
    {
        foreach ([1, 2, 3, 9] as $id) {
            $this->createUser($id);
        }
        DB::table('nguoidung')->where('NguoiDungID', 9)->update(['VaiTro' => 'Admin']);
        $this->createProduct(1);
        foreach ([1 => '2026-11-30 23:59:59', 2 => '2026-12-05 00:00:00', 3 => '2026-12-05 23:59:59'] as $id => $time) {
            DB::table('danhgia')->insert([
                'DanhGiaID' => $id, 'NguoiDungID' => $id, 'SanPhamID' => 1, 'DonHangID' => $this->createOrder($id, 'HoanThanh'),
                'DiemDanhGia' => 5, 'BinhLuan' => 'Đẹp', 'TrangThai' => 'HienThi', 'NgayTao' => $time,
            ]);
        }
        $this->withSession(['AdminNguoiDungID' => 9, 'AdminVaiTro' => 'Admin']);
        $ids = fn (array $filters) => $this->get(route('admin.review.index', $filters))->assertOk()
            ->viewData('reviews')->pluck('DanhGiaID')->all();

        $this->assertSame([3, 2, 1], $ids([]));
        $this->assertSame([3, 2], $ids(['tu_ngay' => '2026-12-01']));
        $this->assertSame([1], $ids(['den_ngay' => '2026-11-30']));
        $this->assertSame([3, 2], $ids(['tu_ngay' => '2026-12-05', 'den_ngay' => '2026-12-05']));
        $this->assertSame([], $ids(['tu_ngay' => '2026-12-01', 'trang_thai' => 'DaAn']));

        $this->get(route('admin.review.index', ['tu_ngay' => '2026-12-05', 'den_ngay' => '2026-12-01']))
            ->assertSessionHasErrors(['den_ngay' => 'Ngày kết thúc phải lớn hơn hoặc bằng ngày bắt đầu.']);
    }

    public function test_unique_review_migration_uses_customer_product_and_order_ids(): void
    {
        Schema::drop('danhgia');
        Schema::create('danhgia', function (Blueprint $table): void {
            $table->increments('DanhGiaID');
            $table->unsignedInteger('NguoiDungID');
            $table->unsignedInteger('SanPhamID');
            $table->unsignedInteger('DonHangID');
            $table->unique(['DonHangID', 'SanPhamID'], 'uq_danhgia');
        });

        $migration = require database_path('migrations/2026_12_06_000001_update_danhgia_unique_product_order.php');
        $migration->up();

        DB::table('danhgia')->insert([
            'NguoiDungID' => 1,
            'SanPhamID' => 1,
            'DonHangID' => 1,
        ]);
        DB::table('danhgia')->insert([
            'NguoiDungID' => 2,
            'SanPhamID' => 1,
            'DonHangID' => 1,
        ]);

        $this->assertSame(2, DB::table('danhgia')->count());

        try {
            DB::table('danhgia')->insert([
                'NguoiDungID' => 1,
                'SanPhamID' => 1,
                'DonHangID' => 1,
            ]);
            $this->fail('A duplicate review tuple should be rejected.');
        } catch (QueryException) {
            $this->assertSame(2, DB::table('danhgia')->count());
        }
    }

    private function createSchema(): void
    {
        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('Ho');
            $table->string('Ten');
            $table->string('TrangThai')->default('HoatDong');
            $table->string('VaiTro')->default('KhachHang');
        });

        Schema::create('danhmuc', function (Blueprint $table): void {
            $table->increments('DanhMucID');
            $table->string('TenDanhMuc')->nullable();
        });

        Schema::create('donhang', function (Blueprint $table): void {
            $table->increments('DonHangID');
            $table->string('MaDonHang');
            $table->unsignedInteger('NguoiDungID');
            $table->string('TrangThai');
            $table->dateTime('NgayCapNhat')->nullable();
        });

        Schema::create('sanpham', function (Blueprint $table): void {
            $table->increments('SanPhamID');
            $table->string('TenSanPham');
        });

        Schema::create('chitietdonhang', function (Blueprint $table): void {
            $table->increments('ChiTietDonHangID');
            $table->unsignedInteger('DonHangID');
            $table->unsignedInteger('SanPhamID');
            $table->string('TenSanPham');
            $table->string('MauSac')->nullable();
            $table->string('HinhAnh')->nullable();
            $table->string('KichThuoc')->nullable();
        });

        Schema::create('danhgia', function (Blueprint $table): void {
            $table->increments('DanhGiaID');
            $table->unsignedInteger('NguoiDungID');
            $table->unsignedInteger('SanPhamID');
            $table->unsignedInteger('DonHangID');
            $table->unsignedTinyInteger('DiemDanhGia');
            $table->text('BinhLuan');
            $table->string('TrangThai');
            $table->dateTime('NgayTao');
            $table->dateTime('NgayCapNhat')->nullable();
            $table->unique(['NguoiDungID', 'SanPhamID', 'DonHangID'], 'uq_danhgia');
        });
    }

    private function createUser(int $userId): void
    {
        DB::table('nguoidung')->insert([
            'NguoiDungID' => $userId,
            'Ho' => 'Khách',
            'Ten' => 'Hàng '.$userId,
        ]);
    }

    private function createOrder(int $userId, string $status): int
    {
        return (int) DB::table('donhang')->insertGetId([
            'MaDonHang' => 'DH'.uniqid(),
            'NguoiDungID' => $userId,
            'TrangThai' => $status,
            'NgayCapNhat' => now(),
        ]);
    }

    private function createProduct(int $productId): void
    {
        DB::table('sanpham')->insert([
            'SanPhamID' => $productId,
            'TenSanPham' => 'Sản phẩm '.$productId,
        ]);
    }

    private function createOrderItem(
        int $orderId,
        int $productId,
        ?string $color = null,
        ?string $size = null
    ): void {
        DB::table('chitietdonhang')->insert([
            'DonHangID' => $orderId,
            'SanPhamID' => $productId,
            'TenSanPham' => 'Sản phẩm '.$productId,
            'MauSac' => $color,
            'HinhAnh' => null,
            'KichThuoc' => $size,
        ]);
    }
}
