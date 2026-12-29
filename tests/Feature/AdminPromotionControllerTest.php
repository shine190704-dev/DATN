<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AdminPromotionControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->travelTo('2026-12-15 10:00:00');
        $this->createSchema();
        DB::table('nguoidung')->insert(['NguoiDungID' => 9, 'Ho' => 'Quản', 'Ten' => 'Trị', 'VaiTro' => 'Admin']);
        $this->withSession(['AdminNguoiDungID' => 9, 'AdminVaiTro' => 'Admin'])
            ->from(route('admin.promotion.index'));
    }

    public function test_list_shows_the_status_of_each_code_and_can_be_filtered(): void
    {
        $this->createPromotion(1, ['MaCode' => 'DANGCHAY', 'NgayBatDau' => '2026-12-15 00:00:00', 'NgayHetHan' => '2026-12-15 23:59:59']);
        $this->createPromotion(2, ['MaCode' => 'SAPTOI', 'NgayBatDau' => '2026-12-16 00:00:00']);
        $this->createPromotion(3, ['MaCode' => 'HETHAN', 'NgayHetHan' => '2026-12-14 23:59:59']);
        $this->createPromotion(4, ['MaCode' => 'HETLUOT', 'SoLuongPhatHanh' => 2]);
        $this->createPromotion(5, ['MaCode' => 'TAMDUNG', 'TrangThai' => 'TamDung']);
        $this->issue(4, 1, used: true);
        $this->issue(4, 2);

        $response = $this->get(route('admin.promotion.index'))->assertOk();
        $response->assertSeeInOrder(['TAMDUNG', 'HETLUOT', '2/2', 'HETHAN', 'SAPTOI', 'DANGCHAY', '0/10']);
        foreach (['active', 'upcoming', 'expired', 'exhausted', 'paused'] as $status) {
            $response->assertSee('class="promotion-status promotion-status-'.$status.'"', false);
        }
        $this->assertSame(['total' => 5, 'active' => 1, 'used' => 1], $response->viewData('statistics'));

        $ids = fn (array $filters) => $this->get(route('admin.promotion.index', $filters))->assertOk()
            ->viewData('promotions')->pluck('MaGiamGiaID')->all();
        $this->assertSame([1], $ids(['status' => 'active']));
        $this->assertSame([2], $ids(['status' => 'upcoming']));
        $this->assertSame([3], $ids(['status' => 'expired']));
        $this->assertSame([4], $ids(['status' => 'exhausted']));
        $this->assertSame([5], $ids(['status' => 'paused']));
        $this->assertSame([5, 4, 3, 2, 1], $ids(['status' => 'khong-co']));
        $this->assertSame([4, 3], $ids(['search' => ' het ']));
        $this->assertSame([3], $ids(['search' => 'het', 'status' => 'expired']));
        $this->assertSame([2], $ids(['search' => '2']));
    }

    public function test_admin_can_create_a_code(): void
    {
        $this->post(route('admin.promotion.store'), $this->payload(['MaCode' => 'tet2027']))
            ->assertRedirect(route('admin.promotion.index'))
            ->assertSessionHas('success', 'Tạo mã khuyến mãi thành công.');

        $this->assertDatabaseHas('magiamgia', [
            'MaCode' => 'TET2027', 'GiaTriGiam' => 10, 'GiaTriDonHangToiThieu' => 200000,
            'NgayBatDau' => '2026-12-20 00:00:00', 'NgayHetHan' => '2026-12-31 23:59:59',
            'SoLuongPhatHanh' => 5, 'SoLuongDaCap' => 0, 'LoaiGiamGia' => 'PhanTram', 'TrangThai' => 'HoatDong',
        ]);
        $this->assertSame(['Thêm mã khuyến mãi TET2027.'], $this->logs());
    }

    public function test_create_and_update_reject_invalid_data_with_vietnamese_messages(): void
    {
        $this->createPromotion(1, ['MaCode' => 'CU']);
        $this->createPromotion(2, ['MaCode' => 'KHAC']);
        $cases = [
            [['MaCode' => ''], 'MaCode', 'Vui lòng nhập mã khuyến mãi.'],
            [['MaCode' => 'KHAC'], 'MaCode', 'Mã khuyến mãi đã tồn tại.'],
            [['MaCode' => 'mã sai'], 'MaCode', 'Mã chỉ được chứa chữ cái, chữ số, dấu gạch ngang hoặc gạch dưới.'],
            [['GiaTriGiam' => ''], 'GiaTriGiam', 'Vui lòng nhập phần trăm giảm giá.'],
            [['GiaTriGiam' => 0], 'GiaTriGiam', 'Phần trăm giảm giá phải lớn hơn 0.'],
            [['GiaTriGiam' => 101], 'GiaTriGiam', 'Phần trăm giảm giá không được vượt quá 100%.'],
            [['GiaTriDonHangToiThieu' => ''], 'GiaTriDonHangToiThieu', 'Vui lòng nhập giá trị đơn hàng tối thiểu.'],
            [['NgayBatDau' => ''], 'NgayBatDau', 'Vui lòng chọn ngày bắt đầu.'],
            [['NgayHetHan' => ''], 'NgayHetHan', 'Vui lòng chọn ngày kết thúc.'],
            [['NgayHetHan' => '2026-12-19'], 'NgayHetHan', 'Ngày kết thúc phải bằng hoặc sau ngày bắt đầu.'],
            [['SoLuongPhatHanh' => ''], 'SoLuongPhatHanh', 'Vui lòng nhập số lượng phát hành.'],
            [['SoLuongPhatHanh' => 0], 'SoLuongPhatHanh', 'Số lượng phát hành phải lớn hơn 0.'],
            [['TrangThai' => ''], 'TrangThai', 'Vui lòng chọn trạng thái.'],
            [['TrangThai' => 'Sai'], 'TrangThai', 'Trạng thái không hợp lệ.'],
        ];

        foreach ($cases as [$changes, $field, $message]) {
            $this->post(route('admin.promotion.store'), $this->payload($changes))
                ->assertSessionHasErrors([$field => $message]);
            $this->put(route('admin.promotion.update', 1), $this->payload($changes))
                ->assertSessionHasErrors([$field => $message]);
        }

        $this->assertSame(['CU', 'KHAC'], DB::table('magiamgia')->orderBy('MaGiamGiaID')->pluck('MaCode')->all());
        $this->assertSame([], $this->logs());
    }

    public function test_admin_can_update_a_code_and_only_real_changes_are_logged(): void
    {
        $this->createPromotion(1, ['MaCode' => 'CU', 'SoLuongDaCap' => 4]);

        $this->put(route('admin.promotion.update', 1), $this->payload(['MaCode' => 'cu', 'SoLuongPhatHanh' => 3]))
            ->assertSessionHasErrors(['SoLuongPhatHanh' => 'Số lượng phát hành không được nhỏ hơn số mã đã cấp.']);
        $this->assertSame([], $this->logs());

        foreach ([1, 2] as $time) {
            $this->put(route('admin.promotion.update', 1), $this->payload(['MaCode' => 'cu', 'SoLuongPhatHanh' => '4']))
                ->assertRedirect(route('admin.promotion.index'))
                ->assertSessionHas('success', 'Cập nhật mã khuyến mãi thành công.');
        }
        $this->assertDatabaseHas('magiamgia', [
            'MaGiamGiaID' => 1, 'MaCode' => 'CU', 'GiaTriGiam' => 10, 'SoLuongPhatHanh' => 4, 'SoLuongDaCap' => 4,
            'NgayBatDau' => '2026-12-20 00:00:00', 'NgayHetHan' => '2026-12-31 23:59:59',
        ]);
        // Lần lưu thứ hai không đổi gì nên không ghi thêm nhật ký
        $this->assertSame(['Cập nhật mã khuyến mãi CU.'], $this->logs());

        $this->put(route('admin.promotion.update', 99), $this->payload())->assertNotFound();
    }

    public function test_only_a_code_that_nobody_received_can_be_deleted(): void
    {
        $this->createPromotion(1);
        $this->createPromotion(2);
        $this->issue(1, 1);

        $this->delete(route('admin.promotion.destroy', 1))
            ->assertRedirect(route('admin.promotion.index'))
            ->assertSessionHas('error', 'Mã đã được cấp cho khách hàng nên không thể xóa.');
        $this->delete(route('admin.promotion.destroy', 2))
            ->assertRedirect(route('admin.promotion.index'))
            ->assertSessionHas('success', 'Xóa mã khuyến mãi thành công.');

        $this->assertSame([1], DB::table('magiamgia')->pluck('MaGiamGiaID')->all());
        $this->assertSame(['Xóa mã khuyến mãi #2.'], $this->logs());
    }

    private function payload(array $changes = []): array
    {
        return array_replace([
            'MaCode' => 'MOI', 'GiaTriGiam' => 10, 'GiaTriDonHangToiThieu' => 200000,
            'NgayBatDau' => '2026-12-20', 'NgayHetHan' => '2026-12-31',
            'SoLuongPhatHanh' => 5, 'TrangThai' => 'HoatDong',
        ], $changes);
    }

    private function createPromotion(int $id, array $changes = []): void
    {
        DB::table('magiamgia')->insert(array_replace([
            'MaGiamGiaID' => $id, 'MaCode' => 'MA'.$id, 'GiaTriGiam' => 20, 'GiaTriDonHangToiThieu' => 0,
            'NgayBatDau' => '2026-12-01 00:00:00', 'NgayHetHan' => '2026-12-31 23:59:59',
            'TrangThai' => 'HoatDong', 'LoaiGiamGia' => 'PhanTram', 'SoLuongPhatHanh' => 10, 'SoLuongDaCap' => 0,
        ], $changes));
    }

    private function issue(int $promotionId, int $customerId, bool $used = false): void
    {
        DB::table('capmagiamgia')->insert([
            'MaGiamGiaID' => $promotionId, 'NguoiDungID' => $customerId, 'DaSuDung' => $used,
        ]);
    }

    private function logs(): array
    {
        return DB::table('nhatkyhethong')->orderBy('NhatKyID')->pluck('MoTa')->all();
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

        Schema::create('magiamgia', function (Blueprint $table): void {
            $table->increments('MaGiamGiaID');
            $table->string('MaCode')->unique();
            $table->decimal('GiaTriGiam', 12, 0);
            $table->decimal('GiaTriDonHangToiThieu', 12, 0)->default(0);
            $table->dateTime('NgayBatDau')->nullable();
            $table->dateTime('NgayHetHan');
            $table->string('TrangThai')->default('HoatDong');
            $table->string('LoaiGiamGia')->default('PhanTram');
            $table->unsignedInteger('SoLuongPhatHanh')->default(0);
            $table->unsignedInteger('SoLuongDaCap')->default(0);
        });

        Schema::create('capmagiamgia', function (Blueprint $table): void {
            $table->increments('CapMaGiamGiaID');
            $table->unsignedInteger('MaGiamGiaID');
            $table->unsignedInteger('NguoiDungID');
            $table->boolean('DaSuDung')->default(false);
        });

        Schema::create('nhatkyhethong', function (Blueprint $table): void {
            $table->increments('NhatKyID');
            foreach (['PhanHe', 'HanhDong', 'DoiTuong', 'MoTa', 'Bang', 'DuLieuCu', 'DuLieuMoi'] as $column) {
                $table->text($column)->nullable();
            }
            $table->dateTime('NgayTao')->nullable();
            $table->unsignedInteger('NguoiThaoTacID')->nullable();
            $table->unsignedInteger('DoiTuongID')->nullable();
        });
    }
}
