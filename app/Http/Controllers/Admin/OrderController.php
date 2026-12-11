<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DonHang;
use App\Models\ChiTietDonHang;
use App\Models\NguoiDung;
use App\Services\OrderStatusService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
    | Danh sách tỉnh/thành phố
    |--------------------------------------------------------------------------
    */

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

        $this->excludeCancelledPayOSOrders($query, 'dh');

        // Lọc trạng thái
        $status = $request->input('status', 'all');

        if (
            !is_string($status) ||
            !array_key_exists($status, self::STATUS_GROUPS)
        ) {
            $status = 'all';
        }

        if ($status !== 'all') {
            $query->whereIn(
                'dh.TrangThai',
                self::STATUS_GROUPS[$status]
            );
        }

        if ($status === 'new') {
            $this->excludeUnpaidPayOSOrders($query, 'dh');
        }

        // Tìm kiếm đơn hàng
        $search = $request->input('search', '');
        $keyword = is_string($search) ? trim($search) : '';

        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('dh.MaDonHang', 'like', "%{$keyword}%")
                    ->orWhere('dh.TenNguoiNhan', 'like', "%{$keyword}%")
                    ->orWhere('dh.SoDienThoaiNguoiNhan', 'like', "%{$keyword}%")
                    ->orWhere('nd.Ho', 'like', "%{$keyword}%")
                    ->orWhere('nd.Ten', 'like', "%{$keyword}%")
                    ->orWhere('nd.Email', 'like', "%{$keyword}%")
                    ->orWhereRaw(
                        "CONCAT_WS(' ', nd.Ho, nd.Ten) LIKE ?",
                        ["%{$keyword}%"]
                    );
            });
        }

        // Sắp xếp và phân trang
        $orders = $query
            ->orderByDesc('dh.NgayTao')
            ->orderByDesc('dh.DonHangID')
            ->paginate(10)
            ->withQueryString();

        // Thống kê số lượng đơn hàng
        $allCountQuery = DonHang::query();
        $this->excludeCancelledPayOSOrders($allCountQuery);
        $counts = ['all' => $allCountQuery->count()];

        foreach (self::STATUS_GROUPS as $key => $statuses) {
            $countQuery = DonHang::whereIn(
                'TrangThai',
                $statuses
            );
            $this->excludeCancelledPayOSOrders($countQuery);

            if ($key === 'new') {
                $this->excludeUnpaidPayOSOrders($countQuery);
            }

            $counts[$key] = $countQuery->count();
        }

        $provinces = self::PROVINCES;

        return view('admin.order', compact(
                    'orders',
                    'counts',
                    'status',
                    'keyword',
                    'provinces'
         ));
        }

    private function excludeCancelledPayOSOrders($query, string $tableAlias = ''): void
    {
        $paymentMethodColumn = $tableAlias
            ? $tableAlias . '.PhuongThucThanhToan'
            : 'PhuongThucThanhToan';
        $paymentStatusColumn = $tableAlias
            ? $tableAlias . '.TrangThaiThanhToan'
            : 'TrangThaiThanhToan';

        $query->where(function ($paymentQuery) use (
            $paymentMethodColumn,
            $paymentStatusColumn
        ): void {
            $paymentQuery
                ->whereRaw(
                    "LOWER(TRIM(COALESCE({$paymentMethodColumn}, ''))) <> ?",
                    ['payos']
                )
                ->orWhereNull($paymentStatusColumn)
                ->orWhere($paymentStatusColumn, '<>', DonHang::CANCELLED_PAYMENT);
        });
    }

    private function excludeUnpaidPayOSOrders($query, string $tableAlias = ''): void
    {
        $paymentMethodColumn = $tableAlias
            ? $tableAlias . '.PhuongThucThanhToan'
            : 'PhuongThucThanhToan';
        $paymentStatusColumn = $tableAlias
            ? $tableAlias . '.TrangThaiThanhToan'
            : 'TrangThaiThanhToan';

        $query->where(function ($paymentQuery) use (
            $paymentMethodColumn,
            $paymentStatusColumn
        ): void {
            $paymentQuery
                ->whereRaw(
                    "LOWER(TRIM(COALESCE({$paymentMethodColumn}, ''))) <> ?",
                    ['payos']
                )
                ->orWhereIn($paymentStatusColumn, DonHang::PAID_STATUSES);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | 2. Chi tiết đơn hàng
    |--------------------------------------------------------------------------
    */

    public function show($id)
    {
        $this->authorizeOrderManager();

        // Lấy thông tin đơn hàng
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
                'message' => 'Không tìm thấy đơn hàng.',
            ], 404);
        }

        if (
            strtolower(trim((string) $order->PhuongThucThanhToan)) === 'payos' &&
            $order->TrangThaiThanhToan === DonHang::CANCELLED_PAYMENT
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy đơn hàng.',
            ], 404);
        }

        // Tên khách hàng
        $order->TenKhachHang = trim(
            ($order->Ho ?? '') . ' ' . ($order->Ten ?? '')
        ) ?: $order->TenNguoiNhan;

        // Lấy thông tin người tạo đơn hàng
        $creator = NguoiDung::where(
            'NguoiDungID',
            $order->NguoiTaoDonID
        )->first(['Ho', 'Ten', 'VaiTro']);

        $order->TenNguoiTao = $creator
            ? trim($creator->Ho . ' ' . $creator->Ten)
            : null;

        $order->VaiTroNguoiTao = $creator?->VaiTro;

        // Xác định đơn hàng có được đặt hộ hay không
        $order->DatHo =
            $order->NguoiDungID === null ||
            (int) $order->NguoiDungID !==
            (int) $order->NguoiTaoDonID;

        // Lấy danh sách sản phẩm
        $items = ChiTietDonHang::where('DonHangID', $id)
            ->orderBy('ChiTietDonHangID')
            ->get()
            ->map(function ($item) {

                $item->ThanhTien =
                    $item->SoLuong *
                    $item->GiaTaiThoiDiemMua;

                return $item;
            });

        // Tổng tiền sản phẩm
        $subtotal = $items->sum('ThanhTien');

        // Số tiền giảm giá
        $discount = isset($order->SoTienGiam)
            ? (float) $order->SoTienGiam
            : null;

        // Phí vận chuyển
        $shippingFee = $discount !== null
            ? (float) $order->TongTien - $subtotal + $discount
            : null;

        // Kiểm tra phương thức thanh toán
        $paymentMethod = strtolower(trim((string) $order->PhuongThucThanhToan));
        $isCOD = $paymentMethod === 'cod';
        $isPayOS = $paymentMethod === 'payos';

        $isPaid = in_array(
            $order->TrangThaiThanhToan,
            DonHang::PAID_STATUSES,
            true
        );

        // Xác định thao tác được phép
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

            // COD hoặc Online chưa thanh toán
            $canCancel = $isPayOS
                ? in_array($order->TrangThaiThanhToan, DonHang::UNPAID_STATUSES, true)
                : !$isPaid;
            if ($isCOD || $canCancel) {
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

        return response()->json([
            'success' => true,
            'data' => [
                'order' => $order,
                'items' => $items,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'shippingFee' => $shippingFee,
                'total' => $order->TongTien,
                'paymentMethodLabel' => $isPayOS ? 'Online' : null,
                'paymentStatusLabel' => $isPayOS ? DonHang::payOSPaymentLabel($order->TrangThaiThanhToan) : null,
                'paymentDeadline' => $isPayOS ? DonHang::formatPaymentDeadline($order->ThoiHanThanhToan ?? null) : null,
                'actions' => $actions,
            ],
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

        // Kiểm tra dữ liệu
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

        // Kiểm tra đơn hàng tồn tại
        $order = DonHang::where('DonHangID', $id)->first();

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy đơn hàng.',
            ], 404);
        }

        // Xác định người thực hiện
        $actor = session('AdminVaiTro') === 'Admin'
            ? 'admin'
            : 'nhan_vien';

        try {

            // Gọi service xử lý nghiệp vụ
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
                        'Vui lòng kiểm tra trạng thái, thanh toán và tồn kho.',
                ], 422);
            }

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
                'message' => $messages[$validated['TrangThai']],
                'TrangThai' => $validated['TrangThai'],
            ]);

        } catch (\Throwable $e) {

            report($e);

            return response()->json([
                'success' => false,
                'message' =>
                    'Không thể xử lý đơn hàng. Vui lòng thử lại.',
            ], 500);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 4. Tìm kiếm khách hàng đã có tài khoản
    |--------------------------------------------------------------------------
    */

    public function searchCustomers(Request $request)
    {
        $this->authorizeOrderManager();

        $data = $request->validate([
            'search' => 'required|string|max:100',
        ]);

        $keyword = trim($data['search']);
        $fullName = DB::connection()->getDriverName() === 'sqlite'
            ? "Ho || ' ' || Ten"
            : "CONCAT(Ho, ' ', Ten)";

        // Chỉ tìm khách hàng đang hoạt động
        $customers = NguoiDung::where('VaiTro', 'KhachHang')
            ->where('TrangThai', 'HoatDong')
            ->where(function ($q) use ($keyword, $fullName) {

                $q->where('Email', $keyword)
                    ->orWhere('SoDienThoai', $keyword)
                    ->orWhereRaw("$fullName LIKE ?", ["%{$keyword}%"]);

            })
            ->limit(10)
            ->get([
                'NguoiDungID',
                'Ho',
                'Ten',
                'Email',
                'SoDienThoai',
            ]);

        return response()->json([
            'success' => true,
            'data' => $customers,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | 5. Tìm kiếm sản phẩm và biến thể
    |--------------------------------------------------------------------------
    */

    public function searchProducts(Request $request)
    {
        $this->authorizeOrderManager();

        $data = $request->validate([
            'search' => 'nullable|string|max:200',
        ]);

        $keyword = trim($data['search'] ?? '');

        // Tồn kho khả dụng
        $available =
            'CAST(bt.SoLuong AS SIGNED) -
             COALESCE(bt.SoLuongTamGiu, 0)';

        $products = DB::table('bienthe as bt')

            ->join(
                'sanpham as sp',
                'sp.SanPhamID',
                '=',
                'bt.SanPhamID'
            )

            // Chỉ lấy sản phẩm đang mở bán
            ->where('sp.TrangThai', 'HoatDong')

            // Chỉ hiển thị sản phẩm có ảnh đại diện để có thể lưu đơn hàng
            ->whereExists(function ($q) {
                $q->selectRaw('1')
                    ->from('hinhanhsanpham as ha')
                    ->whereColumn('ha.SanPhamID', 'sp.SanPhamID')
                    ->where('ha.AnhDaiDien', 1)
                    ->whereNotNull('ha.DuongDanAnh')
                    ->where('ha.DuongDanAnh', '!=', '');
            })

            // Giá bán phải hợp lệ
            ->where('bt.GiaBienThe', '>', 0)

            // Chỉ lấy sản phẩm còn hàng
            ->whereRaw("($available) > 0")

            // Tìm kiếm theo tên sản phẩm hoặc SKU
            ->when($keyword !== '', function ($q) use ($keyword) {

                $q->where(function ($q) use ($keyword) {

                    $q->where(
                        'sp.TenSanPham',
                        'like',
                        "%{$keyword}%"
                    )
                    ->orWhere(
                        'bt.MaSKU',
                        'like',
                        "%{$keyword}%"
                    )
                    ->orWhere(
                        'sp.MaSKU',
                        'like',
                        "%{$keyword}%"
                    );

                });

            })

            ->select(
                'bt.BienTheID',
                'bt.SanPhamID',
                'bt.MaSKU',
                'bt.MauSac',
                'bt.KichThuoc',
                'bt.GiaBienThe',
                'sp.TenSanPham'
            )

            ->selectRaw(
                "GREATEST($available, 0) as SoLuongCoTheBan"
            )

            // Lấy ảnh đại diện sản phẩm
            ->selectSub(function ($q) {

                $q->from('hinhanhsanpham as ha')
                    ->select('ha.DuongDanAnh')
                    ->whereColumn(
                        'ha.SanPhamID',
                        'sp.SanPhamID'
                    )
                    ->where('ha.AnhDaiDien', 1)
                    ->orderBy('ha.HinhAnhSanPhamID')
                    ->limit(1);

            }, 'HinhAnh')

            ->orderBy('sp.TenSanPham')
            ->orderBy('bt.BienTheID')
            ->limit(50)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $products,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | 6. Tạo đơn hàng hộ khách hàng
    |--------------------------------------------------------------------------
    */

    public function store(Request $request)
    {
        // Lấy ID Admin hoặc nhân viên đang đăng nhập
        $adminId = $this->authorizeOrderManager();

        /*
        |--------------------------------------------------------------------------
        | Kiểm tra dữ liệu đầu vào
        |--------------------------------------------------------------------------
        */

        $data = $request->validate([

            'NguoiDungID' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'TenNguoiNhan' => [
                'required',
                'string',
                'max:150',
            ],

            'SoDienThoaiNguoiNhan' => [
                'required',
                'regex:/^0[0-9]{9}$/',
            ],

            'DiaChi' => [
                'required',
                'string',
                'max:225',
            ],

            'ThanhPho' => [
                'required',
                Rule::in(self::PROVINCES),
            ],

            'items' => [
                'required',
                'array',
                'min:1',
                'max:100',
            ],

            'items.*.BienTheID' => [
                'required',
                'integer',
                'min:1',
                'distinct',
            ],

            'items.*.SoLuong' => [
                'required',
                'integer',
                'min:1',
                'max:10000',
            ],

        ], [

            'TenNguoiNhan.required' =>
                'Vui lòng nhập tên người nhận.',

            'TenNguoiNhan.max' =>
                'Tên người nhận không được vượt quá 150 ký tự.',

            'SoDienThoaiNguoiNhan.required' =>
                'Vui lòng nhập số điện thoại người nhận.',

            'SoDienThoaiNguoiNhan.regex' =>
                'Số điện thoại phải có 10 chữ số và bắt đầu bằng số 0.',

            'DiaChi.required' =>
                'Vui lòng nhập địa chỉ nhận hàng.',

            'ThanhPho.required' =>
                'Vui lòng chọn tỉnh/thành phố.',

            'ThanhPho.in' =>
                'Tỉnh/thành phố không hợp lệ.',

            'items.required' =>
                'Vui lòng chọn ít nhất một sản phẩm.',

            'items.min' =>
                'Vui lòng chọn ít nhất một sản phẩm.',

            'items.*.BienTheID.distinct' =>
                'Sản phẩm bị trùng biến thể.',

            'items.*.SoLuong.min' =>
                'Số lượng sản phẩm phải lớn hơn 0.',

        ]);

        /*
        |--------------------------------------------------------------------------
        | Ghép địa chỉ nhận hàng
        |--------------------------------------------------------------------------
        */

        $address =
            trim($data['DiaChi']) .
            ', ' .
            $data['ThanhPho'];

        if (Str::length($address) > 225) {

            throw ValidationException::withMessages([
                'DiaChi' =>
                    'Địa chỉ đầy đủ không được vượt quá 225 ký tự.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Tính phí vận chuyển
        |--------------------------------------------------------------------------
        |
        | TP.HCM: Miễn phí
        | Tỉnh/thành khác: 35.000đ
        |
        */

        $normalizedCity = Str::lower(
            Str::ascii(
                trim($data['ThanhPho'])
            )
        );

        $shippingFee =
            $normalizedCity === 'thanh pho ho chi minh'
                ? 0
                : 35000;

        /*
        |--------------------------------------------------------------------------
        | Bắt đầu giao dịch
        |--------------------------------------------------------------------------
        */

        try {

            $result = DB::transaction(function () use (
                $data,
                $adminId,
                $address,
                $shippingFee
            ) {

                /*
                |--------------------------------------------------------------------------
                | Kiểm tra khách hàng
                |--------------------------------------------------------------------------
                */

                // Khách chưa có tài khoản: NULL
                // Khách đã có tài khoản: NguoiDungID
                $customerId = $data['NguoiDungID'] ?? null;

                if ($customerId !== null) {

                    $customer = NguoiDung::where(
                        'NguoiDungID',
                        $customerId
                    )
                    ->where('VaiTro', 'KhachHang')
                    ->where('TrangThai', 'HoatDong')
                    ->lockForUpdate()
                    ->first();

                    if (!$customer) {

                        throw ValidationException::withMessages([
                            'NguoiDungID' =>
                                'Tài khoản khách hàng không hợp lệ.',
                        ]);
                    }
                }

                /*
                |--------------------------------------------------------------------------
                | Chuẩn bị danh sách sản phẩm
                |--------------------------------------------------------------------------
                */

                $items = collect($data['items'])
                    ->sortBy('BienTheID');

                $details = [];

                $subtotal = 0;

                /*
                |--------------------------------------------------------------------------
                | Kiểm tra sản phẩm và tồn kho
                |--------------------------------------------------------------------------
                */

                foreach ($items as $item) {

                    // Khóa biến thể để tránh bán vượt tồn kho
                    $variant = DB::table('bienthe')
                        ->where(
                            'BienTheID',
                            $item['BienTheID']
                        )
                        ->lockForUpdate()
                        ->first();

                    if (!$variant) {

                        throw ValidationException::withMessages([
                            'items' =>
                                'Không tìm thấy biến thể sản phẩm.',
                        ]);
                    }

                    // Kiểm tra sản phẩm
                    $product = DB::table('sanpham')
                        ->where(
                            'SanPhamID',
                            $variant->SanPhamID
                        )
                        ->lockForUpdate()
                        ->first();

                    if (
                        !$product ||
                        $product->TrangThai !== 'HoatDong' ||
                        $variant->GiaBienThe <= 0
                    ) {

                        throw ValidationException::withMessages([
                            'items' =>
                                'Có sản phẩm không còn mở bán hoặc giá không hợp lệ.',
                        ]);
                    }

                    // Số lượng khách muốn mua
                    $qty = (int) $item['SoLuong'];

                    // Tồn kho khả dụng
                    $available =
                        (int) $variant->SoLuong -
                        (int) $variant->SoLuongTamGiu;

                    if ($qty > $available) {

                        throw ValidationException::withMessages([
                            'items' =>
                                $product->TenSanPham .
                                ' không đủ tồn kho khả dụng.',
                        ]);
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Lấy ảnh đại diện
                    |--------------------------------------------------------------------------
                    */

                    $image = DB::table('hinhanhsanpham')
                        ->where(
                            'SanPhamID',
                            $product->SanPhamID
                        )
                        ->where('AnhDaiDien', 1)
                        ->orderBy('HinhAnhSanPhamID')
                        ->value('DuongDanAnh');

                    if (!$image) {

                        throw ValidationException::withMessages([
                            'items' =>
                                $product->TenSanPham .
                                ' chưa có ảnh đại diện.',
                        ]);
                    }

                    /*
                    |--------------------------------------------------------------------------
                    | Tính tiền sản phẩm
                    |--------------------------------------------------------------------------
                    */

                    // Lấy giá trực tiếp từ CSDL
                    $price = (int) $variant->GiaBienThe;

                    $subtotal += $price * $qty;

                    /*
                    |--------------------------------------------------------------------------
                    | Chuẩn bị chi tiết đơn hàng
                    |--------------------------------------------------------------------------
                    */

                    $details[] = [

                        'BienTheID' =>
                            $variant->BienTheID,

                        'SanPhamID' =>
                            $product->SanPhamID,

                        'TenSanPham' =>
                            $product->TenSanPham,

                        'MauSac' =>
                            $variant->MauSac,

                        'KichThuoc' =>
                            $variant->KichThuoc,

                        'HinhAnh' =>
                            $image,

                        'SoLuong' =>
                            $qty,

                        'GiaTaiThoiDiemMua' =>
                            $price,
                    ];

                    /*
                    |--------------------------------------------------------------------------
                    | Tạm giữ tồn kho
                    |--------------------------------------------------------------------------
                    |
                    | Chỉ tăng SoLuongTamGiu.
                    | Không trừ SoLuong thực tế.
                    |
                    */

                    DB::table('bienthe')
                        ->where(
                            'BienTheID',
                            $variant->BienTheID
                        )
                        ->update([
                            'SoLuongTamGiu' =>
                                (int) $variant->SoLuongTamGiu +
                                $qty,
                        ]);
                }

                /*
                |--------------------------------------------------------------------------
                | Tính tổng tiền đơn hàng
                |--------------------------------------------------------------------------
                */

                $total = $subtotal + $shippingFee;

                if ($total > 999999999999) {

                    throw ValidationException::withMessages([
                        'items' =>
                            'Tổng tiền vượt giới hạn cho phép.',
                    ]);
                }

                /*
                |--------------------------------------------------------------------------
                | Tạo đơn hàng
                |--------------------------------------------------------------------------
                */

                $id = DB::table('donhang')->insertGetId([

                    // Khách hàng có thể không có tài khoản
                    'NguoiDungID' =>
                        $customerId,

                    // Người tạo đơn là Admin hoặc nhân viên
                    'NguoiTaoDonID' =>
                        $adminId,

                    'MaDonHang' =>
                        '',

                    'TongTien' =>
                        $total,

                    'TenNguoiNhan' =>
                        trim($data['TenNguoiNhan']),

                    'SoDienThoaiNguoiNhan' =>
                        $data['SoDienThoaiNguoiNhan'],

                    'DiaChiNhanHang' =>
                        $address,

                    'TrangThai' =>
                        'Chờ xác nhận',

                    // Đơn đặt hộ sử dụng COD
                    'PhuongThucThanhToan' =>
                        'cod',

                    'TrangThaiThanhToan' =>
                        'Chưa thanh toán',

                    // Chưa áp dụng mã giảm giá
                    'MaGiamGiaID' =>
                        null,

                    'SoTienGiam' =>
                        0,

                    'NgayTao' =>
                        now(),

                    'NgayCapNhat' =>
                        now(),
                ]);

                /*
                |--------------------------------------------------------------------------
                | Sinh mã đơn hàng
                |--------------------------------------------------------------------------
                */

                $code = 'DH' . str_pad(
                    (string) $id,
                    3,
                    '0',
                    STR_PAD_LEFT
                );

                DB::table('donhang')
                    ->where('DonHangID', $id)
                    ->update([
                        'MaDonHang' => $code,
                    ]);

                /*
                |--------------------------------------------------------------------------
                | Lưu chi tiết đơn hàng
                |--------------------------------------------------------------------------
                */

                foreach ($details as &$detail) {
                    $detail['DonHangID'] = $id;
                }

                unset($detail);

                DB::table('chitietdonhang')
                    ->insert($details);

                /*
                |--------------------------------------------------------------------------
                | Trả về thông tin đơn hàng vừa tạo
                |--------------------------------------------------------------------------
                */

                return [
                    'DonHangID' => $id,
                    'MaDonHang' => $code,
                    'subtotal' => $subtotal,
                    'shippingFee' => $shippingFee,
                    'total' => $total,
                ];

            }, 3);

            // Tạo đơn hàng thành công
            return response()->json([
                'success' => true,
                'message' => 'Tạo đơn hàng thành công.',
                'data' => $result,
            ], 201);

        } catch (ValidationException $e) {

            // Trả về lỗi kiểm tra dữ liệu
            throw $e;

        } catch (\Throwable $e) {

            // Transaction tự động hoàn tác khi có lỗi
            report($e);

            return response()->json([
                'success' => false,
                'message' =>
                    'Không thể tạo đơn hàng. Vui lòng thử lại.',
            ], 500);
        }
    }
}
