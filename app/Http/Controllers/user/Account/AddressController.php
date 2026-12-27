<?php

namespace App\Http\Controllers\user\Account;

use App\Http\Controllers\Controller;
use App\Models\DanhMuc;
use App\Models\DiaChiNguoiDung;
use App\Models\NguoiDung;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AddressController extends Controller
{
    private const MAX_ADDRESSES = 5;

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
        'Thành phố Cần Thơ',
    ];

    // Hiển thị sổ địa chỉ, địa chỉ mặc định nằm trên cùng. Thêm, sửa, xóa đều mở popup ở trang này.
    public function index()
    {
        if (!$user = $this->currentUser()) {
            return $this->redirectToLogin();
        }

        $addresses = $this->addressesOf($user)
            ->orderByDesc('MacDinh')
            ->orderByDesc('DiaChiNguoiDungID')
            ->get();

        return view('user.account.addresses', [
            'user' => $user,
            'addresses' => $addresses,
            'provinces' => self::PROVINCES,
            'danhMucs' => $this->categories(),
        ]);
    }

    // Lưu địa chỉ mới
    public function store(Request $request)
    {
        if (!$user = $this->currentUser()) {
            return $this->redirectToLogin();
        }

        $data = $this->validateAddress($request);
        $count = $this->addressesOf($user)->count();

        if ($count >= self::MAX_ADDRESSES) {
            return back()
                ->withInput()
                ->with('error', 'Bạn chỉ được lưu tối đa 5 địa chỉ.');
        }

        // Địa chỉ đầu tiên luôn là mặc định
        $isDefault = $count === 0 || $request->boolean('MacDinh');

        DB::transaction(function () use ($user, $data, $isDefault) {
            $address = DiaChiNguoiDung::create([
                ...$data,
                'NguoiDungID' => $user->NguoiDungID,
                'MacDinh' => 0,
                'NgayTao' => now(),
                'NgayCapNhat' => now(),
            ]);

            if ($isDefault) {
                $this->makeDefault($address);
            }
        });

        // Khách thêm địa chỉ từ trang thanh toán thì quay lại trang đó
        if ($request->return_to === 'checkout') {
            return redirect()
                ->route('checkout.index', [
                    'BienTheID' => $request->BienTheID,
                    'SoLuong' => $request->SoLuong ?? 1,
                ])
                ->with('success', 'Lưu địa chỉ thành công.');
        }

        return $this->backToList('Thêm địa chỉ thành công.');
    }

    // Lưu địa chỉ sau khi sửa
    public function update(Request $request, $id)
    {
        if (!$user = $this->currentUser()) {
            return $this->redirectToLogin();
        }

        $address = $this->findAddress($user, $id);
        $data = $this->validateAddress($request);

        DB::transaction(function () use ($request, $address, $data) {
            $address->update([...$data, 'NgayCapNhat' => now()]);

            // Không chọn thì giữ nguyên, vì khách luôn phải có một địa chỉ mặc định
            if ($request->boolean('MacDinh')) {
                $this->makeDefault($address);
            }
        });

        return $this->backToList('Cập nhật địa chỉ thành công.');
    }

    // Đặt địa chỉ làm mặc định
    public function setDefault($id)
    {
        if (!$user = $this->currentUser()) {
            return $this->redirectToLogin();
        }

        $address = $this->findAddress($user, $id);

        DB::transaction(fn () => $this->makeDefault($address));

        return $this->backToList('Đã đặt địa chỉ mặc định.');
    }

    // Xóa địa chỉ
    public function destroy($id)
    {
        if (!$user = $this->currentUser()) {
            return $this->redirectToLogin();
        }

        $address = $this->findAddress($user, $id);

        if ($this->addressesOf($user)->count() <= 1) {
            return back()->with('error', 'Không thể xóa địa chỉ cuối cùng.');
        }

        DB::transaction(function () use ($user, $address) {
            $address->delete();

            // Vừa xóa địa chỉ mặc định thì chọn địa chỉ mới nhất còn lại thay thế
            if ($address->MacDinh == 1) {
                $this->makeDefault($this->addressesOf($user)->orderByDesc('DiaChiNguoiDungID')->first());
            }
        });

        return $this->backToList('Đã xóa địa chỉ.');
    }

    // =========================
    // CÁC HÀM DÙNG CHUNG
    // =========================

    // Khách đang đăng nhập. Trả về null nếu chưa đăng nhập hoặc tài khoản không còn.
    private function currentUser(): ?NguoiDung
    {
        $user = NguoiDung::find(session('NguoiDungID'));

        if (!$user) {
            session()->forget('NguoiDungID');
        }

        return $user;
    }

    private function redirectToLogin()
    {
        return redirect()
            ->route('login')
            ->with('error', 'Vui lòng đăng nhập để dùng sổ địa chỉ.');
    }

    private function backToList(string $message)
    {
        return redirect()->route('address.index')->with('success', $message);
    }

    // Danh mục hiện trên thanh menu
    private function categories()
    {
        return DanhMuc::where('TrangThai', 'HoatDong')->get();
    }

    private function addressesOf(NguoiDung $user)
    {
        return DiaChiNguoiDung::where('NguoiDungID', $user->NguoiDungID);
    }

    // Tìm địa chỉ của đúng khách này, địa chỉ của người khác thì báo lỗi 403
    private function findAddress(NguoiDung $user, $id): DiaChiNguoiDung
    {
        $address = $this->addressesOf($user)->where('DiaChiNguoiDungID', $id)->first();

        abort_unless($address, 403, 'Bạn không có quyền với địa chỉ này.');

        return $address;
    }

    // Bỏ mặc định của mọi địa chỉ, rồi đặt địa chỉ này làm mặc định
    private function makeDefault(DiaChiNguoiDung $address): void
    {
        DiaChiNguoiDung::where('NguoiDungID', $address->NguoiDungID)
            ->update(['MacDinh' => 0, 'NgayCapNhat' => now()]);

        DiaChiNguoiDung::whereKey($address->DiaChiNguoiDungID)->update(['MacDinh' => 1]);
    }

    // Kiểm tra dữ liệu, dùng cho cả thêm và sửa
    private function validateAddress(Request $request): array
    {
        $data = $request->validate([
            'TenNguoiNhan' => ['required', 'string', 'max:200'],
            'SoDienThoai' => ['required', 'string', 'regex:/^0[0-9]{9}$/'],
            'DiaChi' => ['required', 'string', 'max:225'],
            'ThanhPho' => ['required', 'string', 'max:100'],
            'MacDinh' => ['nullable', 'boolean'],
        ], [
            'TenNguoiNhan.required' => 'Vui lòng nhập tên người nhận.',
            'SoDienThoai.required' => 'Vui lòng nhập số điện thoại.',
            'SoDienThoai.regex' => 'Số điện thoại phải gồm 10 số và bắt đầu bằng số 0.',
            'DiaChi.required' => 'Vui lòng nhập địa chỉ.',
            'ThanhPho.required' => 'Vui lòng chọn tỉnh/thành phố.',
        ]);

        // Mặc định được xử lý riêng bằng makeDefault()
        unset($data['MacDinh']);

        return $data;
    }
}
