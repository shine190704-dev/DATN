<?php

namespace App\Http\Controllers\user;

use App\Http\Controllers\Controller;
use App\Models\ChiTietDonHang;
use App\Models\DanhMuc;
use App\Models\DiaChiNguoiDung;
use App\Models\DonHang;
use App\Models\NguoiDung;
use App\Services\CheckoutService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    private const PROVINCES = [
        'Tỉnh Lai Châu',
        'Tỉnh Điện Biên',
        'Tỉnh Sơn La',
        'Tỉnh Lạng Sơn',
        'Tỉnh Cao Bằng',
        'Tỉnh Tuyên Quang',
        'Tỉnh Lào Cai',
        'Tỉnh Thái Nguyên',
        'Tỉnh Phú Thọ',
        'Tỉnh Bắc Ninh',
        'Tỉnh Hưng Yên',
        'Tỉnh Ninh Bình',
        'Tỉnh Thanh Hóa',
        'Tỉnh Nghệ An',
        'Tỉnh Hà Tĩnh',
        'Tỉnh Quảng Trị',
        'Tỉnh Quảng Ngãi',
        'Tỉnh Gia Lai',
        'Tỉnh Khánh Hòa',
        'Tỉnh Đắk Lắk',
        'Tỉnh Lâm Đồng',
        'Tỉnh Đồng Nai',
        'Tỉnh Tây Ninh',
        'Tỉnh Đồng Tháp',
        'Tỉnh Vĩnh Long',
        'Tỉnh An Giang',
        'Tỉnh Cà Mau',
        'Tỉnh Quảng Ninh',
        'Thành phố Hà Nội',
        'Thành phố Hải Phòng',
        'Thành phố Huế',
        'Thành phố Đà Nẵng',
        'Thành phố Hồ Chí Minh',
        'Thành phố Cần Thơ'
    ];

    public function __construct(private CheckoutService $checkout) {}

    // Trang thanh toán, kiểm tra đăng nhập
    public function index(Request $request)
    {
        if (!session()->has('NguoiDungID')) {
            return redirect()->guest(route('login'));
        }

        $nguoiDungID = session('NguoiDungID');

        // Khách bấm quay lại từ trang PayOS: mở đơn vừa đặt, tránh đặt thêm lần nữa.
        $attempt = $request->query('payos_attempt');
        if (is_string($attempt) && Str::isUuid($attempt)) {
            $payment = $request->session()->pull('payos.checkout.' . $attempt);
            if ($payment && $payment['expiresAt'] > now()->timestamp) {
                return redirect()->route('order.index', ['payment' => $payment['orderID']]);
            }
        }

        $user = NguoiDung::query()->where('NguoiDungID', $nguoiDungID)->first();

        if (!$user) {
            session()->forget('NguoiDungID');

            return redirect()->route('login');
        }
        //Lấy địa chỉ của người dùng
        $addresses = DiaChiNguoiDung::query()
            ->where('NguoiDungID', $nguoiDungID)
            ->orderByDesc('MacDinh')
            ->orderByDesc('DiaChiNguoiDungID')
            ->get();

        // Địa chỉ mặc định được xếp đầu tiên nên dùng để tính phí ship ban đầu.
        $items = $this->checkout->getItems($this->selectedCart($request));
        $subtotal = $this->checkout->subtotal($items);
        $shippingFee = $this->checkout->shippingFee($addresses->first()?->ThanhPho);

        return view('user.products.checkout', [
            'user' => $user,
            'addresses' => $addresses,
            'danhMucs' => $this->activeCategories(),
            'provinces' => self::PROVINCES,
            'items' => $items,
            'subtotal' => $subtotal,
            'shippingFee' => $shippingFee,
            'total' => $subtotal + $shippingFee,
        ]);
    }

    // Bấm "Đặt hàng" phải chọn địa chỉ 
    public function placeOrder(Request $request)
    {
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $nguoiDungID = (int) session('NguoiDungID');

        $request->validate(
            [
                'DiaChiNguoiDungID' => 'required|exists:DiaChiNguoiDung,DiaChiNguoiDungID',
                'PhuongThucThanhToan' => 'required|in:cod,payos',
            ],
            [
                'DiaChiNguoiDungID.required' => 'Vui lòng chọn địa chỉ giao hàng.',
                'DiaChiNguoiDungID.exists' => 'Địa chỉ giao hàng không hợp lệ.',
                'PhuongThucThanhToan.required' => 'Vui lòng chọn phương thức thanh toán.',
                'PhuongThucThanhToan.in' => 'Phương thức thanh toán không hợp lệ.',
            ]
        );

        // Địa chỉ phải là của chính khách này.
        $diaChi = DiaChiNguoiDung::query()
            ->where('DiaChiNguoiDungID', $request->DiaChiNguoiDungID)
            ->where('NguoiDungID', $nguoiDungID)
            ->first();

        if (!$diaChi) {
            return back()->withInput()->withErrors(['DiaChiNguoiDungID' => 'Địa chỉ không hợp lệ.']);
        }
        //lấy lại sản phẩm và giá từ cơ sở dữ liệu.
        $cart = $this->selectedCart($request);
        $items = $this->checkout->getItems($cart);

        // Có món vừa ngừng bán: về giỏ hàng để hệ thống bỏ món đó và báo cho khách.
        if (!$request->input('BienTheID') && $items->count() < count($cart)) {
            return redirect()->route('cart.index');
        }

        if ($items->isEmpty()) {
            return back()->withInput()->withErrors(['items' => 'Giỏ hàng trống, không thể đặt hàng.']);
        }
        // gọi CheckoutService::placeOrder().
        try {
            $donHang = $this->checkout->placeOrder(
                $nguoiDungID,
                $diaChi,
                $items,
                $request->PhuongThucThanhToan,
                $request->filled('MaCode') ? $request->input('MaCode') : null,
            );
        } catch (ValidationException $e) {
            // Laravel tự quay lại trang thanh toán và hiện lỗi.
            throw $e;
        } catch (\PDOException $e) {
            // Lỗi cơ sở dữ liệu chỉ ghi vào log, không hiện chi tiết cho khách.
            report($e);

            return back()->withInput()->withErrors(['order' => 'Hệ thống đang bận, vui lòng thử lại.']);
        } catch (\Exception $e) {
            return back()->withInput()->withErrors(['order' => 'Đặt hàng thất bại: ' . $e->getMessage()]);
        }

        // "Mua ngay" không lấy từ giỏ nên giữ nguyên giỏ.
        if (!$request->input('BienTheID')) {
            session()->forget('shopping_cart'); //xóa giỏ sau khi đặt xong
        }

        if ($request->PhuongThucThanhToan === 'payos') {
            $paymentUrl = $this->checkout->createPaymentUrl($donHang);

            if ($paymentUrl) {
                $this->rememberPayOSAttempt($request, $donHang);

                return redirect()->away($paymentUrl);
            }
        }

        return redirect()->route('checkout.success', ['maDonHang' => $donHang->MaDonHang]);
    }

    // Trang đặt hàng thành công
    public function success($maDonHang)
    {
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $donHang = DonHang::query()
            ->where('MaDonHang', $maDonHang)
            ->where('NguoiDungID', session('NguoiDungID'))
            ->first();

        if (!$donHang) {
            abort(404);
        }

        return view('user.products.checkout-success', [
            'donHang' => $donHang,
            'chiTiet' => ChiTietDonHang::query()->where('DonHangID', $donHang->DonHangID)->get(),
            'danhMucs' => $this->activeCategories(),
        ]);
    }

    // Bấm "Áp dụng" mã giảm giá, trả JSON cho JavaScript
    public function applyCoupon(Request $request)
    {
        if (!session()->has('NguoiDungID')) {
            return response()->json(['success' => false, 'message' => 'Vui lòng đăng nhập.']);
        }

        $request->validate([
            'MaCode' => 'required|string',
            'Subtotal' => 'required|numeric',
        ]);

        $subtotal = (float) $request->Subtotal;
        [$maGiamGia, $loi] = $this->checkout->checkCoupon($request->input('MaCode'), (int) session('NguoiDungID'), $subtotal);

        if ($loi) {
            return response()->json([
                'success' => false,
                'message' => match ($loi) {
                    'khong_hop_le' => 'Mã giảm giá không hợp lệ hoặc đã hết hạn.',
                    'chua_nhan' => 'Bạn cần nhận mã khuyến mãi trước khi sử dụng.',
                    'da_dung' => 'Mã khuyến mãi này đã được sử dụng.',
                    'chua_du_tien' => 'Đơn hàng cần tối thiểu '
                        . number_format($maGiamGia->GiaTriDonHangToiThieu, 0, ',', '.')
                        . ' VND để dùng mã này.',
                },
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Áp dụng mã giảm giá thành công!',
            'MaGiamGiaID' => $maGiamGia->MaGiamGiaID,
            'MaCode' => $maGiamGia->MaCode,
            'GiaTriGiam' => $maGiamGia->GiaTriGiam,
            'SoTienGiam' => $this->checkout->discount($maGiamGia, $subtotal),
        ]);
    }

    // Có BienTheID là "Mua ngay" (chỉ 1 món), không có thì lấy giỏ hàng trong session.
    private function selectedCart(Request $request): array
    {
        $bienTheID = $request->input('BienTheID');  //Có mã biến thể trên đường dẫn → Mua ngay

        return $bienTheID
            ? [(int) $bienTheID => max(1, (int) $request->input('SoLuong', 1))]
            : session('shopping_cart', []);
    }

    // Nhớ đơn PayOS vừa tạo để xử lý khi khách bấm quay lại trang thanh toán.
    private function rememberPayOSAttempt(Request $request, DonHang $donHang): void
    {
        $attempt = $request->input('payos_attempt');

        if (!is_string($attempt) || !Str::isUuid($attempt)) {
            return;
        }

        $payments = array_filter(
            $request->session()->get('payos.checkout', []),
            fn ($payment) => $payment['expiresAt'] > now()->timestamp
        );
        $payments[$attempt] = [
            'orderID' => $donHang->DonHangID,
            'expiresAt' => Carbon::parse($donHang->ThoiHanThanhToan)->getTimestamp(),
        ];
        $request->session()->put('payos.checkout', $payments);
    }

    private function activeCategories()
    {
        return DanhMuc::query()->where('TrangThai', 'HoatDong')->get();
    }
}
