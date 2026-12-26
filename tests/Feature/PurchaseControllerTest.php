<?php

namespace Tests\Feature;

use App\Models\BienThe;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class PurchaseControllerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));

        Schema::create('nguoidung', function (Blueprint $table): void {
            $table->increments('NguoiDungID');
            $table->string('Ho');
            $table->string('Ten');
            $table->string('VaiTro');
            $table->string('TrangThai');
        });
        Schema::create('nhacungcap', function (Blueprint $table): void {
            $table->increments('NhaCungCapID');
            $table->string('TenNhaCungCap');
            $table->string('TrangThai');
        });
        Schema::create('danhmuc', function (Blueprint $table): void {
            $table->increments('DanhMucID');
            $table->string('TenDanhMuc');
            $table->string('TrangThai');
        });
        Schema::create('thuonghieu', function (Blueprint $table): void {
            $table->increments('ThuongHieuID');
            $table->string('MaThuongHieu');
            $table->string('TenThuongHieu');
            $table->string('TrangThai');
        });
        Schema::create('sanpham', function (Blueprint $table): void {
            $table->increments('SanPhamID');
            $table->string('TenSanPham');
            $table->string('MaSKU')->unique();
            $table->decimal('Gia', 12, 0);
            $table->unsignedInteger('DaBan')->default(0);
            $table->string('TrangThai');
            $table->foreignId('NhaCungCapID')->constrained('nhacungcap', 'NhaCungCapID');
            $table->foreignId('DanhMucID')->constrained('danhmuc', 'DanhMucID');
            $table->foreignId('ThuongHieuID')->constrained('thuonghieu', 'ThuongHieuID');
        });
        Schema::create('bienthe', function (Blueprint $table): void {
            $table->increments('BienTheID');
            $table->string('MaSKU')->unique();
            $table->string('MauSac');
            $table->string('KichThuoc');
            $table->decimal('GiaBienThe', 12, 0);
            $table->decimal('GiaVon', 12, 0)->default(0);
            $table->unsignedInteger('SoLuong');
            $table->unsignedInteger('SoLuongTamGiu')->default(0);
            $table->foreignId('SanPhamID')->constrained('sanpham', 'SanPhamID');
        });
        Schema::create('phieunhaphang', function (Blueprint $table): void {
            $table->increments('PhieuNhapHangID');
            $table->string('MaPhieuNhapHang', 50)->unique();
            $table->string('TrangThai');
            $table->decimal('TongTien', 14, 0);
            $table->dateTime('NgayNhapHang');
            $table->text('GhiChu')->nullable();
            $table->foreignId('NhaCungCapID')->constrained('nhacungcap', 'NhaCungCapID');
            $table->foreignId('NguoiTaoID')->constrained('nguoidung', 'NguoiDungID');
        });
        Schema::create('chitietphieunhaphang', function (Blueprint $table): void {
            $table->increments('ChiTietPhieuNhapHangID');
            $table->unsignedInteger('SoLuongNhap');
            $table->decimal('GiaNhap', 14, 0);
            $table->decimal('ThanhTien', 14, 0);
            $table->foreignId('PhieuNhapHangID')->constrained('phieunhaphang', 'PhieuNhapHangID');
            $table->foreignId('BienTheID')->constrained('bienthe', 'BienTheID');
        });

        DB::table('nguoidung')->insert([
            'Ho' => 'Nguyễn', 'Ten' => 'An', 'VaiTro' => 'Admin', 'TrangThai' => 'HoatDong',
        ]);
        DB::table('nhacungcap')->insert([
            ['TenNhaCungCap' => 'Dollie', 'TrangThai' => 'HoatDong'],
            ['TenNhaCungCap' => 'Nhà cung cấp khác', 'TrangThai' => 'HoatDong'],
            ['TenNhaCungCap' => 'Nhà cung cấp ngừng bán', 'TrangThai' => 'NgungHoatDong'],
        ]);
        DB::table('danhmuc')->insert(['TenDanhMuc' => 'Thú bông', 'TrangThai' => 'HoatDong']);
        DB::table('thuonghieu')->insert([
            'MaThuongHieu' => 'DOL', 'TenThuongHieu' => 'Dollie', 'TrangThai' => 'HoatDong',
        ]);
        DB::table('sanpham')->insert([
            'TenSanPham' => 'Thỏ bông', 'MaSKU' => 'DOL-SP001', 'Gia' => 200000, 'DaBan' => 4,
            'TrangThai' => 'HoatDong', 'NhaCungCapID' => 1, 'DanhMucID' => 1, 'ThuongHieuID' => 1,
        ]);
        $variant = [
            'MaSKU' => 'DOL-SP001-T30', 'SanPhamID' => 1, 'MauSac' => 'Trắng', 'KichThuoc' => '30cm',
            'GiaBienThe' => 200000, 'GiaVon' => 100000, 'SoLuong' => 18, 'SoLuongTamGiu' => 2,
        ];
        DB::table('bienthe')->insert([
            $variant,
            array_replace($variant, ['MaSKU' => 'DOL-SP001-T40', 'KichThuoc' => '40cm', 'SoLuong' => 0]),
        ]);
    }

    public function test_existing_products_are_received_and_appear_in_receipt_detail(): void
    {
        $this->freezeSecond();
        $this->withoutVite();
        $page = $this->withSession($this->adminSession())->get(route('admin.purchase.index'))->assertOk()
            ->assertSee('<input type="text" value="Nguyễn An" readonly>', false);
        $this->assertSame(1, preg_match('~id="purchaseData">\s*(.*?)\s*</script>~s', $page->getContent(), $matches));
        $form = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);

        $payload = $this->payload([$this->existingLine(), $this->existingLine(2)], $form['requestId']);
        $result = $this->postJson($form['storeUrl'], $payload)->assertCreated()->assertJsonPath('success', true);
        $receiptId = $result->json('PhieuNhapHangID');

        $this->assertDatabaseHas('phieunhaphang', [
            'PhieuNhapHangID' => $receiptId, 'TrangThai' => 'DaNhap', 'TongTien' => 720000,
            'NgayNhapHang' => now()->toDateTimeString(), 'NguoiTaoID' => 1, 'NhaCungCapID' => 1,
        ]);
        $this->assertDatabaseCount('chitietphieunhaphang', 2);
        $this->assertDatabaseHas('chitietphieunhaphang', [
            'PhieuNhapHangID' => $receiptId, 'BienTheID' => 1, 'SoLuongNhap' => 3,
            'GiaNhap' => 120000, 'ThanhTien' => 360000,
        ]);
        $this->assertDatabaseHas('bienthe', [
            'BienTheID' => 1, 'SoLuong' => 21, 'SoLuongTamGiu' => 2, 'GiaBienThe' => 200000,
        ]);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => 2, 'SoLuong' => 3, 'GiaBienThe' => 200000]);
        $this->assertDatabaseHas('sanpham', ['SanPhamID' => 1, 'DaBan' => 4]);
        $this->getJson(route('admin.purchase.show', $receiptId))->assertOk()
            ->assertJsonPath('phieuNhap.chiTiets.0.TenSanPham', 'Thỏ bông');
    }

    public function test_purchase_success_message_appears_only_on_the_next_page_load(): void
    {
        $this->withoutVite();
        $this->withSession($this->adminSession());
        $payload = $this->payload([$this->existingLine()]);
        $url = route('admin.purchase.index');

        $this->postJson(route('admin.purchase.store'), $payload)->assertCreated();
        $this->get($url)->assertOk()->assertSee('id="purchaseSuccess"', false)
            ->assertSeeText('Nhập hàng thành công!');
        $this->get($url)->assertOk()->assertDontSee('id="purchaseSuccess"', false);

        $this->postJson(route('admin.purchase.store'), $payload)->assertOk();
        $this->get($url)->assertSeeText('đã được lưu trước đó.')->assertDontSeeText('Nhập hàng thành công!');
    }

    public function test_new_product_is_created_unpublished_with_multiple_received_variants(): void
    {
        $payload = $this->payload([$this->newLine(), $this->newLine('50cm')]);
        $this->withSession($this->adminSession())->postJson(route('admin.purchase.store'), $payload)->assertCreated();

        $this->assertDatabaseCount('sanpham', 2);
        $this->assertDatabaseHas('sanpham', [
            'SanPhamID' => 2, 'MaSKU' => 'DOL-SP002', 'TenSanPham' => 'Gấu bông', 'TrangThai' => 'ChuaMoBan',
            'Gia' => 0, 'DaBan' => 0, 'NhaCungCapID' => 1, 'DanhMucID' => 1, 'ThuongHieuID' => 1,
        ]);
        foreach (['DOL-SP002-H30', 'DOL-SP002-H50'] as $sku) {
            $this->assertDatabaseHas('bienthe', [
                'MaSKU' => $sku, 'SanPhamID' => 2, 'GiaBienThe' => 0,
                'SoLuong' => 5, 'SoLuongTamGiu' => 0,
            ]);
        }
        $this->assertDatabaseCount('chitietphieunhaphang', 2);
        $this->assertDatabaseHas('phieunhaphang', ['TongTien' => 500000]);
    }

    public function test_retried_request_returns_same_receipt_without_changing_stock_twice(): void
    {
        $payload = $this->payload([$this->existingLine(), $this->newLine()]);
        $this->withSession($this->adminSession());
        $activeReceipt = $this->postJson(route('admin.purchase.store'), $payload)->assertCreated();
        $this->postJson(route('admin.purchase.store'), $payload)->assertOk()
            ->assertJsonPath('PhieuNhapHangID', $activeReceipt->json('PhieuNhapHangID'))
            ->assertJsonPath('MaPhieuNhapHang', $activeReceipt->json('MaPhieuNhapHang'));
        $this->postJson(route('admin.purchase.store'), array_replace($payload, ['NhaCungCapID' => 2]))
            ->assertConflict();

        $this->assertDatabaseCount('phieunhaphang', 1);
        $this->assertDatabaseCount('chitietphieunhaphang', 2);
        $this->assertDatabaseCount('sanpham', 2);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => 1, 'SoLuong' => 21]);

        $secondReceipt = $this->postJson(route('admin.purchase.store'), $this->payload([$this->existingLine()]))
            ->assertCreated();
        $this->assertNotSame($activeReceipt->json('MaPhieuNhapHang'), $secondReceipt->json('MaPhieuNhapHang'));
        $this->assertDatabaseCount('phieunhaphang', 2);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => 1, 'SoLuong' => 24]);
    }

    public function test_failure_on_last_line_rolls_back_receipt_product_and_previous_stock_update(): void
    {
        DB::table('bienthe')->where('BienTheID', 2)->update(['SoLuong' => 4_294_967_295]);

        $payload = $this->payload([$this->existingLine(), $this->newLine(), $this->existingLine(2)]);
        $this->withSession($this->adminSession())->postJson(route('admin.purchase.store'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertDatabaseCount('phieunhaphang', 0);
        $this->assertDatabaseCount('chitietphieunhaphang', 0);
        $this->assertDatabaseCount('sanpham', 1);
        $this->assertDatabaseCount('bienthe', 2);
        $this->assertDatabaseHas('bienthe', ['BienTheID' => 1, 'SoLuong' => 18]);
    }

    public function test_invalid_lines_and_supplier_are_rejected(): void
    {
        $this->withSession($this->adminSession());
        $route = route('admin.purchase.store');

        $this->postJson($route, $this->payload([$this->existingLine(), $this->existingLine()]))
            ->assertUnprocessable()->assertJsonValidationErrors('items.1.BienTheID');
        $this->postJson($route, $this->payload([$this->newLine(), $this->newLine('30CM')]))
            ->assertUnprocessable()->assertJsonValidationErrors('items.1.MauSac');
        $this->postJson($route, array_replace($this->payload([$this->existingLine()]), ['NhaCungCapID' => 2]))
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.BienTheID');
        $this->postJson($route, array_replace($this->payload([$this->newLine()]), ['NhaCungCapID' => 3]))
            ->assertUnprocessable()->assertJsonValidationErrors('NhaCungCapID');
        $this->postJson($route, $this->payload([array_replace($this->newLine(), ['DanhMucID' => 99])]))
            ->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->postJson($route, $this->payload([array_replace($this->existingLine(), ['SoLuongNhap' => 0])]))
            ->assertUnprocessable()->assertJsonValidationErrors('items.0.SoLuongNhap');
        $this->postJson($route, $this->payload([array_replace($this->existingLine(), [
            'SoLuongNhap' => 1_000_000, 'GiaNhap' => 999_999_999_999,
        ])]))->assertUnprocessable()->assertJsonValidationErrors('items');

        $this->assertDatabaseCount('phieunhaphang', 0);
        $this->assertDatabaseCount('sanpham', 1);
    }

    public function test_large_stock_updates_without_overflow_or_loss_of_precision(): void
    {
        DB::table('bienthe')->where('BienTheID', 1)->update(['SoLuong' => 4_000_000_000]);
        $payload = $this->payload([array_replace($this->existingLine(), [
            'SoLuongNhap' => 1, 'GiaNhap' => 999_999_999_999,
        ])]);

        $this->withSession($this->adminSession())->postJson(route('admin.purchase.store'), $payload)->assertCreated();
        $this->assertDatabaseHas('bienthe', ['BienTheID' => 1, 'SoLuong' => 4_000_000_001]);
        $this->assertDatabaseHas('chitietphieunhaphang', ['BienTheID' => 1, 'GiaNhap' => 999_999_999_999]);
    }

    public function test_latest_receipt_supplies_import_price_and_keeps_older_receipts(): void
    {
        $this->withSession($this->adminSession());
        $this->assertNull(BienThe::findOrFail(1)->lastImportDetail);

        foreach ([120000, 90000] as $price) {
            $this->postJson(route('admin.purchase.store'), $this->payload([
                array_replace($this->existingLine(), ['GiaNhap' => $price]),
            ]))->assertCreated();
        }

        $this->assertSame(90000, (int) BienThe::findOrFail(1)->lastImportDetail->GiaNhap);
        $this->assertSame([120000, 90000], DB::table('chitietphieunhaphang')->orderBy('ChiTietPhieuNhapHangID')
            ->pluck('GiaNhap')->map(fn ($price) => (int) $price)->all());
    }

    public function test_receipt_with_many_lines_creates_a_single_system_log(): void
    {
        Schema::create('nhatkyhethong', function (Blueprint $table): void {
            $table->increments('NhatKyHeThongID');
            foreach (['PhanHe', 'HanhDong', 'DoiTuong', 'MoTa', 'DuLieuCu', 'DuLieuMoi'] as $column) {
                $table->text($column)->nullable();
            }
            $table->unsignedInteger('DoiTuongID')->nullable();
            $table->dateTime('NgayTao');
            $table->unsignedInteger('NguoiThaoTacID');
        });

        $payload = $this->payload([$this->existingLine(), $this->newLine(), $this->newLine('50cm')]);
        $this->withSession($this->adminSession())->postJson(route('admin.purchase.store'), $payload)->assertCreated();

        $this->assertDatabaseCount('nhatkyhethong', 1);
        $this->assertDatabaseHas('nhatkyhethong', ['PhanHe' => 'NhapHang', 'HanhDong' => 'Them', 'DoiTuongID' => 1]);
    }

    public function test_unauthenticated_request_cannot_receive_stock(): void
    {
        $this->postJson(route('admin.purchase.store'), $this->payload([$this->existingLine()]))->assertForbidden();
        $this->assertDatabaseCount('phieunhaphang', 0);
    }

    private function adminSession(): array
    {
        return ['AdminNguoiDungID' => 1, 'AdminVaiTro' => 'Admin'];
    }

    private function payload(array $items, ?string $requestId = null): array
    {
        return ['requestId' => $requestId ?? (string) Str::uuid(), 'NhaCungCapID' => 1, 'items' => $items];
    }

    private function existingLine(int $id = 1): array
    {
        return ['type' => 'existing', 'BienTheID' => $id, 'SoLuongNhap' => 3, 'GiaNhap' => 120000];
    }

    private function newLine(string $size = '30cm'): array
    {
        return [
            'type' => 'new', 'TenSanPham' => 'Gấu bông', 'MauSac' => 'Hồng', 'KichThuoc' => $size,
            'DanhMucID' => 1, 'ThuongHieuID' => 1, 'SoLuongNhap' => 5, 'GiaNhap' => 50000,
        ];
    }
}
