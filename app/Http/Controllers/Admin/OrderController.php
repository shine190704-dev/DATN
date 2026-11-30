<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DonHang;
use App\Models\ChiTietDonHang;
use App\Models\NguoiDung;
use App\Services\OrderStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Trạng thái đơn hàng
    |--------------------------------------------------------------------------
    */

    private const STATUS_NEW = 'MoiTao';
    private const STATUS_CONFIRMED = 'DaXacNhan';
    private const STATUS_SHIPPING = 'DangGiao';
    private const STATUS_DELIVERED = 'DaGiao';
    private const STATUS_COMPLETED = 'HoanThanh';
    private const STATUS_CANCELLED = 'DaHuy';

    private const STATUS_GROUPS = [
        'new' => [
            'MoiTao',
            'ChoXacNhan',
            'Chờ xác nhận',
        ],

        'confirmed' => [
            'DaXacNhan',
            'Đã xác nhận',
        ],

        'shipping' => [
            'DangGiao',
            'DangGiaoHang',
            'Đang giao hàng',
        ],

        'delivered' => [
            'DaGiao',
            'Đã giao',
        ],

        'completed' => [
            'HoanThanh',
            'Hoàn thành',
        ],

        'cancelled' => [
            'DaHuy',
            'Đã hủy',
        ],
    ];

    /*
    |--------------------------------------------------------------------------
    | Kiểm tra quyền quản trị
    |--------------------------------------------------------------------------
    */

    private function authorizeOrderManager(): int
    {
        $adminId = session('AdminNguoiDungID');
        $role = session('AdminVaiTro');

        if (
            !$adminId ||
            !in_array($role, ['Admin', 'NhanVien'], true)
        ) {
            abort(403, 'Bạn không có quyền truy cập chức năng này.');
        }

        $admin = NguoiDung::where('NguoiDungID', $adminId)
            ->where('TrangThai', 'HoatDong')
            ->where('VaiTro', $role)
            ->first();

        if (!$admin) {
            abort(403, 'Tài khoản không hợp lệ hoặc đã bị vô hiệu hóa.');
        }

        return (int) $admin->NguoiDungID;
    }

    /*
    |--------------------------------------------------------------------------
    | 1. Danh sách đơn hàng
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $this->authorizeOrderManager();

        // Lấy thông tin đơn hàng và khách hàng
        $query = DB::table('donhang as dh')
            ->leftJoin(
                'nguoidung as nd',
                'dh.NguoiDungID',
                '=',
                'nd.NguoiDungID'
            )
            ->select(
                'dh.*',
                'nd.Ho',
                'nd.Ten',
                'nd.Email'
            );

        // ========================================
        // LỌC TRẠNG THÁI
        // ========================================

        $status = $request->input('status', 'all');

        if (!is_string($status) ||
            !array_key_exists($status, self::STATUS_GROUPS)) {
            $status = 'all';
        }

        if ($status !== 'all') {
            $query->whereIn(
                'dh.TrangThai',
                self::STATUS_GROUPS[$status]
            );
        }

        // ========================================
        // TÌM KIẾM ĐƠN HÀNG
        // ========================================

        $search = $request->input('search', '');
        $keyword = is_string($search) ? trim($search) : '';

        if ($keyword !== '') {

            $query->where(function ($q) use ($keyword) {

                $q->where(
                    'dh.MaDonHang',
                    'like',
                    "%{$keyword}%"
                )
                ->orWhere(
                    'dh.TenNguoiNhan',
                    'like',
                    "%{$keyword}%"
                )
                ->orWhere(
                    'dh.SoDienThoaiNguoiNhan',
                    'like',
                    "%{$keyword}%"
                )
                ->orWhere(
                    'nd.Ho',
                    'like',
                    "%{$keyword}%"
                )
                ->orWhere(
                    'nd.Ten',
                    'like',
                    "%{$keyword}%"
                )
                ->orWhere(
                    'nd.Email',
                    'like',
                    "%{$keyword}%"
                )
                ->orWhereRaw(
                    "CONCAT_WS(' ', nd.Ho, nd.Ten) LIKE ?",
                    ["%{$keyword}%"]
                );
            });
        }

        // ========================================
        // SẮP XẾP VÀ PHÂN TRANG
        // ========================================

        $orders = $query
            ->orderByDesc('dh.NgayTao')
            ->orderByDesc('dh.DonHangID')
            ->paginate(10)
            ->withQueryString();

        // ========================================
        // THỐNG KÊ SỐ LƯỢNG ĐƠN HÀNG
        // ========================================

        $counts = [
            'all' => DonHang::count(),
        ];

        foreach (self::STATUS_GROUPS as $key => $statuses) {

            $counts[$key] = DonHang::whereIn(
                'TrangThai',
                $statuses
            )->count();
        }

        // ========================================
        // TRẢ VỀ VIEW
        // ========================================

        return view('admin.order', compact(
            'orders',
            'counts',
            'status',
            'keyword'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | 2. Chi tiết đơn hàng - Dùng cho popup
    |--------------------------------------------------------------------------
    */

    public function show($id)
    {
        $this->authorizeOrderManager();

        // ========================================
        // LẤY THÔNG TIN ĐƠN HÀNG
        // ========================================

        $order = DB::table('donhang as dh')
            ->leftJoin(
                'nguoidung as nd',
                'dh.NguoiDungID',
                '=',
                'nd.NguoiDungID'
            )
            ->select(
                'dh.*',
                'nd.Ho',
                'nd.Ten',
                'nd.Email'
            )
            ->where('dh.DonHangID', $id)
            ->first();

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy đơn hàng.'
            ], 404);
        }

        // Tên khách hàng
        $order->TenKhachHang = trim(
            ($order->Ho ?? '') . ' ' .
            ($order->Ten ?? '')
        );

        // ========================================
        // LẤY DANH SÁCH SẢN PHẨM
        // ========================================

        $items = ChiTietDonHang::where(
            'DonHangID',
            $id
        )
        ->orderBy('ChiTietDonHangID')
        ->get()
        ->map(function ($item) {

            // Thành tiền của từng sản phẩm
            $item->ThanhTien =
                $item->SoLuong *
                $item->GiaTaiThoiDiemMua;

            return $item;
        });

        // ========================================
        // TÍNH TỔNG TIỀN SẢN PHẨM
        // ========================================

        $subtotal = $items->sum('ThanhTien');

        // Số tiền giảm đã lưu tại thời điểm mua
        $discount = isset($order->SoTienGiam)
            ? (float) $order->SoTienGiam
            : null;

        // Phí vận chuyển được suy ra nếu có đủ dữ liệu
        $shippingFee = $discount !== null
            ? (float) $order->TongTien - $subtotal + $discount
            : null;

        // ========================================
        // KIỂM TRA PHƯƠNG THỨC THANH TOÁN
        // ========================================

        $isCOD = strtolower(
            trim((string) $order->PhuongThucThanhToan)
        ) === 'cod';

        $isPaid = in_array(
            $order->TrangThaiThanhToan,
            ['DaThanhToan', 'Đã thanh toán', 'paid'],
            true
        );

        // ========================================
        // XÁC ĐỊNH CÁC THAO TÁC ĐƯỢC PHÉP
        // ========================================

        $actions = [];

        if (in_array(
            $order->TrangThai,
            self::STATUS_GROUPS['new'],
            true
        )) {

            // COD hoặc Online đã thanh toán
            if ($isCOD || $isPaid) {
                $actions[] = self::STATUS_CONFIRMED;
            }

            // COD hoặc Online chưa thanh toán thành công
            if ($isCOD || !$isPaid) {
                $actions[] = self::STATUS_CANCELLED;
            }

        } elseif (in_array(
            $order->TrangThai,
            self::STATUS_GROUPS['confirmed'],
            true
        )) {

            $actions[] = self::STATUS_SHIPPING;

        } elseif (in_array(
            $order->TrangThai,
            self::STATUS_GROUPS['shipping'],
            true
        )) {

            $actions[] = self::STATUS_DELIVERED;
        }

        // ========================================
        // TRẢ VỀ JSON CHO POPUP
        // ========================================

        return response()->json([
            'success' => true,

            'data' => [
                'order' => $order,
                'items' => $items,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'shippingFee' => $shippingFee,
                'total' => $order->TongTien,
                'actions' => $actions,
            ]
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | 3. Cập nhật trạng thái đơn hàng
    |--------------------------------------------------------------------------
    */

    public function updateStatus(
        Request $request,
        $id,
        OrderStatusService $orderStatusService
    ) {
        $adminId = $this->authorizeOrderManager();

        // ========================================
        // KIỂM TRA DỮ LIỆU
        // ========================================

        $validated = $request->validate([
            'TrangThai' => [
                'required',
                'string',
                'in:DaXacNhan,DangGiao,DaGiao,DaHuy',
            ],

            'GhiChu' => [
                'nullable',
                'string',
                'max:100',
            ],
        ], [
            'TrangThai.required' =>
                'Vui lòng chọn trạng thái đơn hàng.',

            'TrangThai.in' =>
                'Trạng thái đơn hàng không hợp lệ.',

            'GhiChu.max' =>
                'Ghi chú không được vượt quá 100 ký tự.',
        ]);

        // ========================================
        // KIỂM TRA ĐƠN HÀNG TỒN TẠI
        // ========================================

        $order = DonHang::where(
            'DonHangID',
            $id
        )->first();

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy đơn hàng.'
            ], 404);
        }

        // ========================================
        // XÁC ĐỊNH NGƯỜI THỰC HIỆN
        // ========================================

        $actor = session('AdminVaiTro') === 'Admin'
            ? 'admin'
            : 'nhan_vien';

        // ========================================
        // GỌI SERVICE XỬ LÝ NGHIỆP VỤ
        // ========================================

        try {

            $success = $orderStatusService->change(
                (int) $id,
                $validated['TrangThai'],
                $actor,
                $validated['GhiChu'] ?? null,
                $adminId
            );

            if (!$success) {

                return response()->json([
                    'success' => false,
                    'message' =>
                        'Không thể cập nhật trạng thái đơn hàng. ' .
                        'Vui lòng kiểm tra trạng thái, thanh toán và tồn kho.'
                ], 422);
            }

            // Thông báo theo trạng thái
            $messages = [
                self::STATUS_CONFIRMED =>
                    'Đã xác nhận đơn hàng thành công.',

                self::STATUS_SHIPPING =>
                    'Đơn hàng đã chuyển sang trạng thái đang giao.',

                self::STATUS_DELIVERED =>
                    'Đã cập nhật giao hàng thành công.',

                self::STATUS_CANCELLED =>
                    'Đã hủy đơn hàng thành công.',
            ];

            return response()->json([
                'success' => true,

                'message' =>
                    $messages[$validated['TrangThai']],

                'TrangThai' => $validated['TrangThai'],
            ]);

        } catch (\Throwable $e) {

            report($e);

            return response()->json([
                'success' => false,
                'message' =>
                    'Không thể xử lý đơn hàng. Vui lòng thử lại.'
            ], 500);
        }
    }
}
