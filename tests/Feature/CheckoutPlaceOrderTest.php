<?php

namespace Tests\Feature;

use App\Services\CheckoutOrderLimit;
use App\Services\PayOSService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CheckoutPlaceOrderTest extends TestCase
{
    private const ATTEMPT = '3f0c1d52-5d0e-4c0b-9d0a-0a4b8a1f2c11';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-26 12:00:00');
        $this->withoutVite();
        $this->createTables();

        DB::table('nguoidung')->insert([
            ['NguoiDungID' => 1, 'Ho' => 'Nguyễn', 'Ten' => 'An', 'Email' => 'a@example.com', 'TrangThai' => 'HoatDong'],
            ['NguoiDungID' => 2, 'Ho' => 'Trần', 'Ten' => 'Bình', 'Email' => 'b@example.com', 'TrangThai' => 'HoatDong'],
        ]);
        DB::table('diachinguoidung')->insert([
            $this->address(1, 1, 'Thành phố Hồ Chí Minh', 1),
            $this->address(2, 1, 'Tỉnh Tây Ninh', 0),
            $this->address(3, 2, 'Thành phố Hà Nội', 1),
        ]);
        DB::table('sanpham')->insert([
            ['SanPhamID' => 1, 'TenSanPham' => 'Gấu bông', 'TrangThai' => 'HoatDong'],
            ['SanPhamID' => 2, 'TenSanPham' => 'Thỏ bông', 'TrangThai' => 'HoatDong'],
            ['SanPhamID' => 3, 'TenSanPham' => 'Cua ngừng bán', 'TrangThai' => 'NgungHoatDong'],
        ]);
        DB::table('hinhanhsanpham')->insert([
            ['SanPhamID' => 1, 'DuongDanAnh' => 'gau.png', 'AnhDaiDien' => 1],
            ['SanPhamID' => 1, 'DuongDanAnh' => 'gau-phu.png', 'AnhDaiDien' => 0],
        ]);
        DB::table('bienthe')->insert([
            $this->variant(1, 1, 100000, 10, 2),
            $this->variant(2, 2, 50000, 3, 1),
            $this->variant(3, 3, 70000, 5, 0),
        ]);
        DB::table('magiamgia')->insert([
            $this->coupon(1, 'GIAM10', '2026-12-01', '2026-12-31'),
            $this->coupon(2, 'HETHAN', '2026-11-01', '2026-11-30'),
            $this->coupon(3, 'CHUANHAN', '2026-12-01', '2026-12-31'),
            $this->coupon(4, 'DADUNG', '2026-12-01', '2026-12-31'),
            $this->coupon(5, 'DONLON', '2026-12-26', '2026-12-26', 9000000),
        ]);
        DB::table('capmagiamgia')->insert([
            ['NguoiDungID' => 1, 'MaGiamGiaID' => 1, 'DaSuDung' => 0],
            ['NguoiDungID' => 1, 'MaGiamGiaID' => 4, 'DaSuDung' => 1],
            ['NguoiDungID' => 1, 'MaGiamGiaID' => 5, 'DaSuDung' => 0],
            ['NguoiDungID' => 2, 'MaGiamGiaID' => 3, 'DaSuDung' => 0],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_cod_order_from_cart_reserves_stock_saves_details_and_clears_cart(): void
    {
        $this->placeOrder(['DiaChiNguoiDungID' => 2], [1 => 2, 2 => 1])
            ->assertRedirect(route('checkout.success', ['maDonHang' => 'DH001']))
            ->assertSessionMissing('shopping_cart');

        $order = DB::table('donhang')->first();
        $this->assertSame(
            ['DH001', 285000, 35000, 0, 'Chờ xác nhận', 'Chưa thanh toán', 'cod'],
            [$order->MaDonHang, (int) $order->TongTien, (int) $order->PhiVanChuyen, (int) $order->SoTienGiam,
                $order->TrangThai, $order->TrangThaiThanhToan, $order->PhuongThucThanhToan],
        );
        $this->assertSame([1, 1], [(int) $order->NguoiDungID, (int) $order->NguoiTaoDonID]);
        $this->assertSame('1 Đường A, Tỉnh Tây Ninh', $order->DiaChiNhanHang);
        $this->assertSame(['An', '0900000000'], [$order->TenNguoiNhan, $order->SoDienThoaiNguoiNhan]);
        $this->assertNull($order->ThoiHanThanhToan);
        $this->assertNull($order->MaThanhToan);
        $this->assertNull($order->MaGiamGiaID);

        $details = DB::table('chitietdonhang')->orderBy('BienTheID')->get();
        $this->assertSame([1, 2], $details->pluck('BienTheID')->map(intval(...))->all());
        $this->assertSame([2, 1], $details->pluck('SoLuong')->map(intval(...))->all());
        $this->assertSame([100000, 50000], $details->pluck('GiaTaiThoiDiemMua')->map(intval(...))->all());
        $this->assertSame(['gau.png', null], $details->pluck('HinhAnh')->all());
        $this->assertSame(['Gấu bông', 'Thỏ bông'], $details->pluck('TenSanPham')->all());

        $this->assertStock(1, 10, 4);
        $this->assertStock(2, 3, 2);
        $this->assertStock(3, 5, 0);
    }

    public function test_buy_now_orders_only_that_variant_and_keeps_the_cart(): void
    {
        $this->placeOrder(['BienTheID' => 1, 'SoLuong' => 3], [2 => 1])
            ->assertRedirect(route('checkout.success', ['maDonHang' => 'DH001']))
            ->assertSessionHas('shopping_cart', [2 => 1]);

        $this->assertSame(300000, (int) DB::table('donhang')->value('TongTien'));
        $this->assertSame(0, (int) DB::table('donhang')->value('PhiVanChuyen'));
        $this->assertSame(1, DB::table('chitietdonhang')->count());
        $this->assertStock(1, 10, 5);
        $this->assertStock(2, 3, 1);
    }

    public function test_insufficient_stock_rolls_back_every_reservation_and_keeps_the_cart(): void
    {
        $this->placeOrder(['MaCode' => 'GIAM10'], [1 => 2, 2 => 3])
            ->assertRedirect(route('checkout.index'))
            ->assertSessionHasErrors(['order' => 'Đặt hàng thất bại: Sản phẩm "Thỏ bông" không đủ số lượng để đặt. Số lượng có thể mua hiện tại: 2, số lượng cần mua: 3.'])
            ->assertSessionHas('shopping_cart', [1 => 2, 2 => 3]);

        $this->assertNoOrder();
        $this->assertSame(0, (int) DB::table('capmagiamgia')->where('MaGiamGiaID', 1)->value('DaSuDung'));
    }

    public function test_empty_or_unavailable_items_and_foreign_address_are_rejected(): void
    {
        $empty = 'Giỏ hàng trống, không thể đặt hàng.';
        $this->placeOrder([], [])->assertSessionHasErrors(['items' => $empty]);
        $this->placeOrder(['BienTheID' => 3], [1 => 1])->assertSessionHasErrors(['items' => $empty]);
        $this->placeOrder(['DiaChiNguoiDungID' => 3], [1 => 1])
            ->assertSessionHasErrors(['DiaChiNguoiDungID' => 'Địa chỉ không hợp lệ.']);
        $this->placeOrder(['PhuongThucThanhToan' => 'the'], [1 => 1])
            ->assertSessionHasErrors(['PhuongThucThanhToan' => 'Phương thức thanh toán không hợp lệ.']);

        $this->assertNoOrder();
    }

    public function test_coupon_discounts_the_subtotal_and_is_marked_used(): void
    {
        $this->placeOrder(['DiaChiNguoiDungID' => 2, 'MaCode' => ' giam10 '], [1 => 2])
            ->assertRedirect(route('checkout.success', ['maDonHang' => 'DH001']));

        $order = DB::table('donhang')->first();
        $this->assertSame([215000, 20000, 1], [(int) $order->TongTien, (int) $order->SoTienGiam, (int) $order->MaGiamGiaID]);
        $used = DB::table('capmagiamgia')->where('MaGiamGiaID', 1)->first();
        $this->assertSame(1, (int) $used->DaSuDung);
        $this->assertNotNull($used->NgaySuDung);
    }

    public function test_invalid_coupons_are_rejected_when_ordering(): void
    {
        foreach ([
            'KHONGCO' => 'Mã khuyến mãi không hợp lệ, chưa đến hạn hoặc đã hết hạn.',
            'HETHAN' => 'Mã khuyến mãi không hợp lệ, chưa đến hạn hoặc đã hết hạn.',
            'CHUANHAN' => 'Bạn chưa nhận mã khuyến mãi này.',
            'DADUNG' => 'Mã khuyến mãi này đã được sử dụng.',
            'DONLON' => 'Đơn hàng chưa đạt giá trị tối thiểu để sử dụng mã này.',
        ] as $code => $message) {
            $this->placeOrder(['MaCode' => $code], [1 => 1])->assertSessionHasErrors(['MaCode' => $message]);
        }

        $this->assertNoOrder();
    }

    public function test_coupon_used_elsewhere_after_the_first_check_stops_the_order(): void
    {
        $this->mock(CheckoutOrderLimit::class)->shouldReceive('assertCanCreate')->once()
            ->andReturnUsing(fn () => DB::table('capmagiamgia')->where('MaGiamGiaID', 1)->update(['DaSuDung' => 1]));

        $this->placeOrder(['MaCode' => 'GIAM10'], [1 => 1])
            ->assertSessionHasErrors(['order' => 'Đặt hàng thất bại: Mã khuyến mãi này đã được sử dụng.']);
        $this->assertNoOrder();
    }

    public function test_apply_coupon_returns_the_discount_or_the_reason(): void
    {
        $apply = fn (string $code) => $this->withSession(['NguoiDungID' => 1])
            ->postJson(route('checkout.applyCoupon'), ['MaCode' => $code, 'Subtotal' => 200000])->assertOk();

        $this->postJson(route('checkout.applyCoupon'), [])->assertJson(['success' => false, 'message' => 'Vui lòng đăng nhập.']);
        $apply('giam10')->assertJson([
            'success' => true, 'message' => 'Áp dụng mã giảm giá thành công!',
            'MaGiamGiaID' => 1, 'MaCode' => 'GIAM10', 'GiaTriGiam' => 10, 'SoTienGiam' => 20000,
        ]);

        foreach ([
            'HETHAN' => 'Mã giảm giá không hợp lệ hoặc đã hết hạn.',
            'CHUANHAN' => 'Bạn cần nhận mã khuyến mãi trước khi sử dụng.',
            'DADUNG' => 'Mã khuyến mãi này đã được sử dụng.',
            'DONLON' => 'Đơn hàng cần tối thiểu 9.000.000 VND để dùng mã này.',
        ] as $code => $message) {
            $apply($code)->assertExactJson(['success' => false, 'message' => $message]);
        }
    }

    public function test_payos_order_redirects_to_the_payment_link_and_returning_opens_the_order(): void
    {
        $this->mock(PayOSService::class)->shouldReceive('createPaymentLink')->once()
            ->with(1, 200000, 'Don hang', now()->addMinutes(15)->getTimestamp())
            ->andReturn((object) ['checkoutUrl' => 'https://pay.payos.vn/web/abc']);

        $this->placeOrder(['PhuongThucThanhToan' => 'payos', 'payos_attempt' => self::ATTEMPT], [1 => 2])
            ->assertRedirect('https://pay.payos.vn/web/abc')
            ->assertSessionMissing('shopping_cart');

        $order = DB::table('donhang')->first();
        $this->assertSame('1', (string) $order->MaThanhToan);
        $this->assertSame('2026-12-26 12:15:00', $order->ThoiHanThanhToan);

        $this->get(route('checkout.index', ['payos_attempt' => self::ATTEMPT]))
            ->assertRedirect(route('order.index', ['payment' => 1]));
    }

    public function test_payos_failure_keeps_the_order_and_shows_the_success_page(): void
    {
        $this->mock(PayOSService::class)->shouldReceive('createPaymentLink')->once()
            ->andThrow(new \RuntimeException('PayOS lỗi'));

        $this->placeOrder(['PhuongThucThanhToan' => 'payos', 'payos_attempt' => self::ATTEMPT], [1 => 1])
            ->assertRedirect(route('checkout.success', ['maDonHang' => 'DH001']))
            ->assertSessionMissing('payos.checkout');

        $this->assertSame(1, DB::table('donhang')->count());
        $this->assertStock(1, 10, 3);

        $this->get(route('checkout.success', ['maDonHang' => 'DH001']))->assertOk()
            ->assertSee('Đơn hàng chưa thanh toán')->assertDontSee('Đặt hàng thành công')
            ->assertSee(route('payos.continue', 1));

        // Bấm "Thanh toán ngay" khi chưa có link thì tạo link mới, vẫn giữ hạn cũ.
        $payOS = $this->mock(PayOSService::class);
        $payOS->shouldReceive('getPaymentLink')->once()->andThrow(new \RuntimeException('Không có link'));
        $payOS->shouldReceive('createPaymentLink')->once()
            ->with(1, 100000, 'Don hang', now()->addMinutes(15)->getTimestamp())
            ->andReturn((object) ['checkoutUrl' => 'https://pay.payos.vn/web/moi']);
        $this->get(route('payos.continue', 1))->assertRedirect('https://pay.payos.vn/web/moi');

        $this->travelTo(now()->addMinutes(16));
        $this->get(route('checkout.success', ['maDonHang' => 'DH001']))->assertOk()
            ->assertSee('Đơn hàng đã quá hạn thanh toán.')->assertDontSee(route('payos.continue', 1));
    }

    public function test_payment_page_error_is_shown_when_payos_is_still_down(): void
    {
        $payOS = $this->mock(PayOSService::class);
        $payOS->shouldReceive('createPaymentLink')->twice()->andThrow(new \RuntimeException('PayOS lỗi'));
        $payOS->shouldReceive('getPaymentLink')->once()->andThrow(new \RuntimeException('PayOS lỗi'));

        $this->placeOrder(['PhuongThucThanhToan' => 'payos'], [1 => 1]);
        $this->get(route('payos.continue', 1))->assertRedirect(route('order.index'))->assertSessionHas('error');
    }

    public function test_cod_success_page_is_unchanged(): void
    {
        $this->placeOrder([], [1 => 1]);
        $this->get(route('checkout.success', ['maDonHang' => 'DH001']))->assertOk()
            ->assertSee('Đặt hàng thành công!')->assertDontSee('Thanh toán ngay');
    }

    public function test_database_errors_are_hidden_from_the_customer(): void
    {
        Schema::drop('chitietdonhang');

        $this->placeOrder([], [1 => 1])
            ->assertSessionHasErrors(['order' => 'Hệ thống đang bận, vui lòng thử lại.'])
            ->assertSessionHas('shopping_cart', [1 => 1]);
        $this->assertSame(0, DB::table('donhang')->count());
        $this->assertStock(1, 10, 2);
    }

    public function test_discontinued_item_sends_the_customer_back_to_the_cart_with_a_notice(): void
    {
        $this->placeOrder([], [1 => 2, 3 => 1])->assertRedirect(route('cart.index'));
        $this->assertNoOrder();

        $this->get(route('cart.index'))->assertOk()
            ->assertSee('Đã bỏ 1 sản phẩm ngừng bán khỏi giỏ hàng.')
            ->assertSessionHas('shopping_cart', [1 => 2]);
        $this->placeOrder([], session('shopping_cart'))->assertRedirect(route('checkout.success', ['maDonHang' => 'DH001']));
    }

    public function test_order_limit_message_is_shown_and_nothing_is_saved(): void
    {
        foreach (range(1, 3) as $time) {
            $this->placeOrder(['BienTheID' => 1], [])->assertSessionHasNoErrors();
        }

        $this->placeOrder(['BienTheID' => 1], [])->assertSessionHasErrors([
            'order' => 'Bạn đã có 3 đơn hàng đang chờ xác nhận. Vui lòng chờ cửa hàng xử lý hoặc hủy đơn hàng trước khi tiếp tục đặt hàng.',
        ]);
        $this->assertSame(3, DB::table('donhang')->count());
        $this->assertStock(1, 10, 5);
    }

    public function test_checkout_page_shows_cart_or_buy_now_items_with_totals(): void
    {
        $open = fn (array $query = []) => $this->withSession(['NguoiDungID' => 1, 'shopping_cart' => [1 => 2, 2 => 1]])
            ->get(route('checkout.index', $query))->assertOk();

        $open()->assertSee('Gấu bông')->assertSee('Thỏ bông')->assertSee('images/gau.png')
            ->assertViewHas('subtotal', 250000)->assertViewHas('shippingFee', 0)->assertViewHas('total', 250000);

        DB::table('diachinguoidung')->where('DiaChiNguoiDungID', 1)->delete();
        $open(['BienTheID' => 2, 'SoLuong' => 2])->assertSee('Thỏ bông')->assertDontSee('Gấu bông')
            ->assertViewHas('subtotal', 100000)->assertViewHas('shippingFee', 35000)->assertViewHas('total', 135000);
    }

    public function test_adding_an_address_from_checkout_returns_to_the_same_checkout(): void
    {
        $this->withSession(['NguoiDungID' => 1]);
        $buyNow = ['BienTheID' => 2, 'SoLuong' => 2];
        $address = ['TenNguoiNhan' => 'An', 'SoDienThoai' => '0911111111', 'DiaChi' => '2 Đường B', 'ThanhPho' => 'Tỉnh Tây Ninh'];

        // Bấm "Thêm địa chỉ mới" mở popup ngay trên trang, không sang trang khác
        $this->get(route('checkout.index', $buyNow))->assertOk()
            ->assertSee('data-address-add', false)
            ->assertSee('id="addressFormDialog"', false)
            ->assertDontSee('data-has-error', false)
            ->assertSee('name="return_to" value="checkout"', false)
            ->assertSee('name="BienTheID" value="2"', false)
            ->assertSee('name="SoLuong" value="2"', false);
        $this->post(route('address.store'), $address + ['return_to' => 'checkout'] + $buyNow)
            ->assertRedirect(route('checkout.index', $buyNow));
        $this->assertSame(1, DB::table('diachinguoidung')->where('SoDienThoai', '0911111111')->count());

        $this->get(route('address.index'))->assertOk()->assertDontSee('name="return_to"', false);
        $this->post(route('address.store'), $address)->assertRedirect(route('address.index'));
    }

    public function test_checkout_address_popup_shows_why_the_address_was_not_saved(): void
    {
        $checkout = route('checkout.index', ['BienTheID' => 2, 'SoLuong' => 2]);
        $address = ['DiaChiNguoiDungID' => '', 'TenNguoiNhan' => 'An', 'SoDienThoai' => '0911111111', 'DiaChi' => '2 Đường B', 'ThanhPho' => 'Tỉnh Tây Ninh', 'return_to' => 'checkout'];
        $submit = fn (array $data) => $this->withSession(['NguoiDungID' => 1])->followingRedirects()
            ->from($checkout)->post(route('address.store'), $data)->assertOk();

        $submit(['SoDienThoai' => '123'] + $address)
            ->assertSee('data-has-error', false)
            ->assertSee('value="123"', false)
            ->assertSee('Số điện thoại phải gồm 10 số và bắt đầu bằng số 0.');

        // Lỗi đặt hàng thì không mở popup địa chỉ
        $this->from($checkout)->post(route('checkout.placeOrder'), ['PhuongThucThanhToan' => 'cod'])
            ->assertSessionHasErrors('DiaChiNguoiDungID');
        $this->get($checkout)->assertOk()->assertDontSee('data-has-error', false);

        foreach (range(4, 6) as $id) {
            DB::table('diachinguoidung')->insert($this->address($id, 1, 'Tỉnh Tây Ninh', 0));
        }

        $submit($address)->assertSee('Bạn chỉ được lưu tối đa 5 địa chỉ.')->assertDontSee('data-address-add', false);
        $this->assertSame(5, DB::table('diachinguoidung')->where('NguoiDungID', 1)->count());
    }

    public function test_guest_cannot_place_an_order(): void
    {
        $this->post(route('checkout.placeOrder'), [])->assertRedirect(route('login'));
    }

    private function placeOrder(array $data, array $cart)
    {
        return $this->withSession(['NguoiDungID' => 1, 'shopping_cart' => $cart])
            ->from(route('checkout.index'))
            ->post(route('checkout.placeOrder'), $data + ['DiaChiNguoiDungID' => 1, 'PhuongThucThanhToan' => 'cod']);
    }

    private function assertStock(int $id, int $stock, int $reserved): void
    {
        $variant = DB::table('bienthe')->where('BienTheID', $id)->first();
        $this->assertSame([$stock, $reserved], [(int) $variant->SoLuong, (int) $variant->SoLuongTamGiu]);
    }

    private function assertNoOrder(): void
    {
        $this->assertSame(0, DB::table('donhang')->count());
        $this->assertSame(0, DB::table('chitietdonhang')->count());
        $this->assertStock(1, 10, 2);
        $this->assertStock(2, 3, 1);
    }

    private function address(int $id, int $userId, string $city, int $default): array
    {
        return ['DiaChiNguoiDungID' => $id, 'NguoiDungID' => $userId, 'TenNguoiNhan' => 'An', 'SoDienThoai' => '0900000000',
            'DiaChi' => '1 Đường A', 'ThanhPho' => $city, 'MacDinh' => $default];
    }

    private function variant(int $id, int $productId, int $price, int $stock, int $reserved): array
    {
        return ['BienTheID' => $id, 'SanPhamID' => $productId, 'MauSac' => 'Nâu', 'KichThuoc' => '30cm',
            'GiaBienThe' => $price, 'SoLuong' => $stock, 'SoLuongTamGiu' => $reserved];
    }

    private function coupon(int $id, string $code, string $from, string $to, int $minimum = 0): array
    {
        return ['MaGiamGiaID' => $id, 'MaCode' => $code, 'TrangThai' => 'HoatDong', 'GiaTriGiam' => 10,
            'GiaTriDonHangToiThieu' => $minimum, 'NgayBatDau' => $from, 'NgayHetHan' => $to];
    }

    private function createTables(): void
    {
        $tables = [
            'nguoidung' => ['NguoiDungID', ['Ho', 'Ten', 'Email', 'SoDienThoai', 'TrangThai'], []],
            'diachinguoidung' => ['DiaChiNguoiDungID', ['TenNguoiNhan', 'SoDienThoai', 'DiaChi', 'ThanhPho', 'NgayTao', 'NgayCapNhat'], ['NguoiDungID', 'MacDinh']],
            'danhmuc' => ['DanhMucID', ['TenDanhMuc', 'TrangThai'], []],
            'sanpham' => ['SanPhamID', ['TenSanPham', 'TrangThai'], []],
            'hinhanhsanpham' => ['HinhAnhSanPhamID', ['DuongDanAnh'], ['SanPhamID', 'AnhDaiDien']],
            'bienthe' => ['BienTheID', ['MauSac', 'KichThuoc'], ['SanPhamID', 'GiaBienThe', 'SoLuong', 'SoLuongTamGiu']],
            'magiamgia' => ['MaGiamGiaID', ['MaCode', 'TrangThai', 'NgayBatDau', 'NgayHetHan'], ['GiaTriGiam', 'GiaTriDonHangToiThieu']],
            'capmagiamgia' => ['CapMaGiamGiaID', ['NgaySuDung'], ['NguoiDungID', 'MaGiamGiaID', 'DaSuDung']],
            'donhang' => ['DonHangID',
                ['MaDonHang', 'TenNguoiNhan', 'SoDienThoaiNguoiNhan', 'DiaChiNhanHang', 'TrangThai', 'PhuongThucThanhToan',
                    'TrangThaiThanhToan', 'MaThanhToan', 'ThoiHanThanhToan', 'NgayTao', 'NgayCapNhat'],
                ['NguoiDungID', 'NguoiTaoDonID', 'TongTien', 'PhiVanChuyen', 'SoTienGiam', 'MaGiamGiaID']],
            'chitietdonhang' => ['ChiTietDonHangID', ['TenSanPham', 'MauSac', 'KichThuoc', 'HinhAnh'],
                ['DonHangID', 'BienTheID', 'SanPhamID', 'SoLuong', 'GiaTaiThoiDiemMua']],
        ];

        foreach ($tables as $name => [$key, $strings, $integers]) {
            Schema::dropIfExists($name);
            Schema::create($name, function (Blueprint $table) use ($key, $strings, $integers): void {
                $table->increments($key);
                array_map(fn ($column) => $table->string($column)->nullable(), $strings);
                array_map(fn ($column) => $table->integer($column)->nullable(), $integers);
            });
        }
    }
}
