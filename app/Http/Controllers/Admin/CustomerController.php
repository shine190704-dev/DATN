<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NguoiDung;
use App\Services\SystemLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CustomerController extends Controller
{
    // ========================================
    // 1. KIỂM TRA QUYỀN TRUY CẬP
    // ========================================

    // Danh sách và chi tiết khách hàng cho phép Admin hoặc Nhân viên đang hoạt động.
    private function checkAccess($adminOnly = false)
    {
        $userId = session('AdminNguoiDungID');
        $role = session('AdminVaiTro');

        if (!$userId || !in_array($role, ['Admin', 'NhanVien'], true)) {
            abort(403, 'Bạn không có quyền truy cập.');
        }

        // Vai trò trong phiên phải còn khớp với vai trò thực tế của người thao tác.
        $user = NguoiDung::where('NguoiDungID', $userId)
            ->where('VaiTro', $role)
            ->where('TrangThai', 'HoatDong')
            ->first();

        if (!$user) {
            abort(403, 'Tài khoản không hợp lệ hoặc đã bị khóa.');
        }

        if ($adminOnly && $user->VaiTro !== 'Admin') {
            abort(403, 'Chỉ Admin mới có quyền thực hiện thao tác này.');
        }

        return $user;
    }

    // ========================================
    // 2. DANH SÁCH KHÁCH HÀNG
    // ========================================

    public function index(Request $request)
    {
        $this->checkAccess();

        $request->validate([
            'search' => ['nullable', 'string', 'max:200'],
            'status' => [
                'nullable',
                Rule::in(['HoatDong', 'DaKhoa'])
            ],
        ]);

        $keyword = trim($request->input('search') ?? '');
        $status = $request->input('status');

        // Khoảng ngày đăng ký. Ngày sai thì báo lỗi và không lọc theo ngày.
        $dateValidator = Validator::make($request->only('tu_ngay', 'den_ngay'), [
            'tu_ngay' => ['nullable', 'date_format:Y-m-d'],
            'den_ngay' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $dateError = null;
        $tuNgay = $denNgay = null;

        if ($dateValidator->fails()) {
            $dateError = 'Ngày đăng ký không hợp lệ.';
        } else {
            $tuNgay = $request->input('tu_ngay');
            $denNgay = $request->input('den_ngay');

            if ($tuNgay && $denNgay && $tuNgay > $denNgay) {
                $dateError = '"Từ ngày" không được sau "Đến ngày".';
            }
        }

        // Thống kê tất cả khách hàng, độc lập với tìm kiếm và bộ lọc.
        $customerCounts = NguoiDung::query()->where('VaiTro', 'KhachHang')
            ->select('TrangThai')->selectRaw('COUNT(*) as total')
            ->groupBy('TrangThai')->pluck('total', 'TrangThai');
        $statistics = [
            'total' => $customerCounts->sum(),
            'active' => $customerCounts->get('HoatDong', 0),
            'locked' => $customerCounts->get('DaKhoa', 0),
            'new' => NguoiDung::query()->newCustomersThisMonth()->count(),
        ];

        // Chỉ lấy tài khoản khách hàng
        $query = NguoiDung::query()
            ->select([
                'NguoiDungID',
                'Ho',
                'Ten',
                'Email',
                'SoDienThoai',
                'NgaySinh',
                'TrangThai',
                'NgayTao',
            ])
            ->where('VaiTro', 'KhachHang');

        // Tìm kiếm khách hàng
        if ($keyword !== '') {

            // Số điện thoại nhập có dấu cách, dấu chấm hoặc gạch ngang vẫn tìm được, ví dụ 0912 345 678
            $digits = preg_replace('/[\s.\-]/', '', $keyword);
            $phone = ctype_digit($digits) ? $digits : $keyword;

            $query->where(function ($q) use ($keyword, $phone) {

                $q->where('Ho', 'like', "%{$keyword}%")
                    ->orWhere('Ten', 'like', "%{$keyword}%")
                    ->orWhereRaw(
                        "CONCAT_WS(' ', Ho, Ten) LIKE ?",
                        ["%{$keyword}%"]
                    )
                    ->orWhere('Email', 'like', "%{$keyword}%")
                    ->orWhere('SoDienThoai', 'like', "%{$phone}%");

                // Tìm theo ID
                if (ctype_digit($keyword)) {
                    $q->orWhere('NguoiDungID', $keyword);
                }

                // Tìm theo mã KH, ví dụ KH002
                if (preg_match('/^KH(\d+)$/i', $keyword, $matches)) {
                    $q->orWhere('NguoiDungID', (int) $matches[1]);
                }
            });
        }

        // Lọc trạng thái tài khoản
        if ($status) {
            $query->where('TrangThai', $status);
        }

        // Lọc theo ngày đăng ký, gồm cả ngày bắt đầu và ngày kết thúc
        if (!$dateError) {
            $query
                ->when($tuNgay, fn ($q) => $q->where('NgayTao', '>=', Carbon::parse($tuNgay)))
                ->when($denNgay, fn ($q) => $q->where('NgayTao', '<', Carbon::parse($denNgay)->addDay()));
        }

        // Sắp xếp và phân trang
        $customers = $query
            ->orderByDesc('NgayTao')
            ->orderByDesc('NguoiDungID')
            ->paginate(10)
            ->withQueryString();

        return view('admin.customer', compact(
            'customers',
            'statistics',
            'keyword',
            'status',
            'tuNgay',
            'denNgay',
            'dateError'
        ));
    }

    // ========================================
    // 3. XEM CHI TIẾT KHÁCH HÀNG
    // ========================================

    public function show($id)
    {
        $this->checkAccess();

        $customer = NguoiDung::where('NguoiDungID', $id)
            ->where('VaiTro', 'KhachHang')
            ->firstOrFail();

        return response()->json([
            'success' => true,

            'data' => [
                'NguoiDungID' => $customer->NguoiDungID,

                'MaKhachHang' => 'KH' . str_pad(
                    $customer->NguoiDungID,
                    3,
                    '0',
                    STR_PAD_LEFT
                ),

                'Ho' => $customer->Ho,

                'Ten' => $customer->Ten,

                'HoTen' => trim(
                    $customer->Ho . ' ' . $customer->Ten
                ),

                'Email' => $customer->Email,

                'SoDienThoai' => $customer->SoDienThoai,

                'NgaySinh' => $customer->NgaySinh,

                'NgayTao' => $customer->NgayTao,

                'TrangThai' => $customer->TrangThai,
            ],
        ]);
    }

    // ========================================
    // 4. KHÓA / MỞ KHÓA TÀI KHOẢN
    // ========================================

    public function updateStatus(Request $request, $id)
    {
        // Cả khóa và mở khóa dùng route này. Chỉ Admin được thay đổi trạng thái, kể cả khi gửi PATCH trực tiếp.
        $this->checkAccess(true);

        $validated = $request->validate([
            'TrangThai' => [
                'required',
                Rule::in(['HoatDong', 'DaKhoa'])
            ],
        ]);

        return DB::transaction(function () use ($validated, $id) {

            // Endpoint này chỉ được tác động vào tài khoản KhachHang, kể cả khi ID gửi lên thuộc tài khoản khác.
            $customer = NguoiDung::where('NguoiDungID', $id)
                ->where('VaiTro', 'KhachHang')
                ->lockForUpdate()
                ->firstOrFail();

            $newStatus = $validated['TrangThai'];
            $before = $customer->getAttributes();

            // Không cập nhật nếu trạng thái không thay đổi
            if ($customer->TrangThai === $newStatus) {

                return response()->json([
                    'success' => true,
                    'message' => 'Trạng thái tài khoản không thay đổi.',
                    'data' => [
                        'NguoiDungID' => $customer->NguoiDungID,
                        'TrangThai' => $customer->TrangThai,
                    ],
                ]);
            }

            // Cập nhật trạng thái
            $customer->TrangThai = $newStatus;
            $customer->NgayCapNhat = now();

            // Vô hiệu hóa mã đặt lại mật khẩu khi khóa
            if ($newStatus === 'DaKhoa') {
                $customer->MaDatLaiMatKhau = null;
                $customer->ThoiGianHetHanMaDatLaiMatKhau = null;
            }

            $customer->save();
            $action = $newStatus === 'DaKhoa' ? 'Khoa' : 'MoKhoa';
            SystemLogService::ghiNhatKy(  //ghi lại nhật ký
                'KhachHang', $action, "KhachHang #{$customer->getKey()}",
                ($action === 'Khoa' ? 'Khóa' : 'Mở khóa')
                    . " tài khoản khách hàng #{$customer->getKey()}.", null,
                (int) $customer->getKey(), 'nguoidung', $before, $customer->getAttributes()
            );

            return response()->json([
                'success' => true,

                'message' => $newStatus === 'DaKhoa'
                    ? 'Khóa tài khoản khách hàng thành công.'
                    : 'Mở khóa tài khoản khách hàng thành công.',

                'data' => [
                    'NguoiDungID' => $customer->NguoiDungID,
                    'TrangThai' => $customer->TrangThai,
                ],
            ]);
        });
    }
}
