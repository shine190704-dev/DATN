<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DonHang;
use App\Models\NguoiDung;
use App\Queries\Admin\OrderQueries;
use App\Services\CreateAdminOrder;
use App\Services\OrderStatusService;
use App\Services\EditCodOrder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Quản lý đơn hàng: kiểm tra quyền và dữ liệu, rồi gọi đúng file xử lý.
// Xem -> OrderQueries, tạo đơn -> CreateAdminOrder, sửa đơn -> EditCodOrder, đổi trạng thái -> OrderStatusService.
class OrderController extends Controller
{
    // Danh sách tỉnh/thành để chọn địa chỉ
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

    public function __construct(private readonly OrderQueries $queries)
    {
    }

    // Kiểm tra quyền: phải là Admin hoặc nhân viên đang hoạt động. Trả về ID người đang thao tác.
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

    // Danh sách đơn hàng, có tìm kiếm và lọc
    public function index(Request $request)
    {
        $this->authorizeOrderManager();

        $data = $this->queries->list(
            $request->query('payment_method', ''),
            $request->input('status', 'all'),
            $request->input('search', '')
        );

        return view('admin.order', $data + ['provinces' => self::PROVINCES]);
    }

    // Xem chi tiết một đơn hàng (popup)
    public function show($id)
    {
        $this->authorizeOrderManager();

        $data = $this->queries->details($id);
        if ($data === null) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy đơn hàng.',
            ], 404);
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    // Sửa đơn COD: người nhận, địa chỉ, sản phẩm, bỏ mã giảm giá. Chỉ Admin được sửa.
    public function editCod(Request $request, int $id, EditCodOrder $edit)
    {
        $adminId = $this->authorizeOrderManager();
        $data = $request->validate([
            'TenNguoiNhan' => ['required', 'string', 'max:150'],
            'SoDienThoaiNguoiNhan' => ['required', 'regex:/^0[0-9]{9}$/'],
            'DiaChi' => ['required', 'string', 'max:225'],
            'ThanhPho' => ['required', Rule::in(self::PROVINCES)],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.BienTheID' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.SoLuong' => ['required', 'integer', 'min:1', 'max:10000'],
            'removePromotion' => ['boolean'],
            'preview' => ['required', 'boolean'],
            'previewToken' => ['nullable', 'string', 'size:64'],
        ], [
            'TenNguoiNhan.required' => 'Vui lòng nhập tên người nhận.',
            'TenNguoiNhan.max' => 'Tên người nhận không được vượt quá 150 ký tự.',
            'SoDienThoaiNguoiNhan.required' => 'Vui lòng nhập số điện thoại người nhận.',
            'SoDienThoaiNguoiNhan.regex' => 'Số điện thoại phải có 10 chữ số và bắt đầu bằng số 0.',
            'DiaChi.required' => 'Vui lòng nhập địa chỉ nhận hàng.',
            'DiaChi.max' => 'Địa chỉ không được vượt quá 225 ký tự.',
            'ThanhPho.required' => 'Vui lòng chọn tỉnh/thành phố.',
            'ThanhPho.in' => 'Tỉnh/thành phố không hợp lệ.',
            'items.required' => 'Đơn hàng phải có ít nhất một sản phẩm.',
            'items.max' => 'Đơn hàng không được vượt quá 100 sản phẩm.',
            'items.*.BienTheID.*' => 'Sản phẩm không hợp lệ hoặc bị trùng biến thể.',
            'items.*.SoLuong.*' => 'Số lượng mỗi sản phẩm phải từ 1 đến 10.000.',
        ]);
        return response()->json(['success' => true, 'data' => $edit->save($id, $data, $adminId, (bool) $data['preview'])]);
    }

    // Đổi trạng thái đơn: xác nhận, đang giao, đã giao, hủy
    public function updateStatus(
        Request $request,
        $id,
        OrderStatusService $orderStatusService
    ) {
        $adminId = $this->authorizeOrderManager();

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

        $order = DonHang::where('DonHangID', $id)->visibleToAdmin()->first();

        if (!$order) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy đơn hàng.',
            ], 404);
        }

        $actor = session('AdminVaiTro') === 'Admin'
            ? 'admin'
            : 'nhan_vien';

        try {

            // Service kiểm tra thứ tự trạng thái, trừ kho và lưu đơn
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
                'DaXacNhan' =>
                    'Đã xác nhận đơn hàng thành công.',

                'DangGiao' =>
                    'Đơn hàng đã chuyển sang trạng thái đang giao.',

                'DaGiao' =>
                    'Đã cập nhật giao hàng thành công.',

                'DaHuy' =>
                    'Đã hủy đơn hàng thành công.',
            ];

            return response()->json([
                'success' => true,
                'message' => $messages[$validated['TrangThai']],
                'TrangThai' => $validated['TrangThai'],
            ]);

        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {

            report($e);

            return response()->json([
                'success' => false,
                'message' =>
                    'Không thể xử lý đơn hàng. Vui lòng thử lại.',
            ], 500);
        }
    }

    // Tìm khách hàng khi tạo đơn
    public function searchCustomers(Request $request)
    {
        $this->authorizeOrderManager();

        $data = $request->validate(['search' => 'required|string|max:100']);

        return response()->json([
            'success' => true,
            'data' => $this->queries->searchCustomers(trim($data['search'])),
        ]);
    }

    // Tìm sản phẩm khi tạo hoặc sửa đơn
    public function searchProducts(Request $request)
    {
        $this->authorizeOrderManager();

        $data = $request->validate(['search' => 'nullable|string|max:200']);

        return response()->json([
            'success' => true,
            'data' => $this->queries->searchProducts(trim($data['search'] ?? '')),
        ]);
    }

    // Lấy lại mã bảo mật của form khi trang mở quá lâu
    public function csrfToken(Request $request)
    {
        if (!$request->session()->has('AdminNguoiDungID')) {
            return response()->json([
                'success' => false,
                'message' => 'Phiên quản trị đã hết hạn. Vui lòng đăng nhập lại.',
            ], 401)->header('Cache-Control', 'no-store, private');
        }

        $this->authorizeOrderManager();

        return response()->json([
            'success' => true,
            'csrfToken' => $request->session()->token(),
        ])->header('Cache-Control', 'no-store, private');
    }

    // Danh sách yêu cầu đổi hàng được phép tạo đơn đổi
    public function replacementOptions()
    {
        $this->authorizeOrderManager();
        abort_unless(DonHang::supportsReplacement(), 503, 'Cần áp dụng cấu trúc đơn thay thế trước khi xử lý tiếp.');

        return response()->json([
            'success' => true,
            'data' => $this->queries->replacementOptions(),
        ]);
    }

    // Tạo đơn mua hộ khách hoặc đơn đổi hàng
    public function store(Request $request, CreateAdminOrder $createOrder)
    {
        $adminId = $this->authorizeOrderManager();

        // Đơn đổi hàng phải gắn với một yêu cầu đổi trả
        $exchange = $request->input('LoaiDonHang') === DonHang::TYPE_EXCHANGE;
        abort_if($exchange && !DonHang::supportsReplacement(), 503, 'Cần áp dụng cấu trúc đơn thay thế trước khi xử lý tiếp.');

        $data = $request->validate([
            'LoaiDonHang' => ['sometimes', Rule::in([DonHang::TYPE_PURCHASE, DonHang::TYPE_EXCHANGE])],
            'YeuCauDoiTraID' => [Rule::requiredIf($exchange), Rule::prohibitedIf(!$exchange), 'integer', 'min:1'],
            'NguoiDungID' => ['nullable', 'integer', 'min:1'],
            'TenNguoiNhan' => [Rule::excludeIf($exchange), 'required', 'string', 'max:150'],
            'SoDienThoaiNguoiNhan' => [Rule::excludeIf($exchange), 'required', 'regex:/^0[0-9]{9}$/'],
            'DiaChi' => [Rule::excludeIf($exchange), 'required', 'string', 'max:225'],
            'ThanhPho' => [Rule::excludeIf($exchange), 'required', Rule::in(self::PROVINCES)],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.BienTheID' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.SoLuong' => ['required', 'integer', 'min:1', 'max:10000'],
        ], [
            'TenNguoiNhan.required' => 'Vui lòng nhập tên người nhận.',
            'TenNguoiNhan.max' => 'Tên người nhận không được vượt quá 150 ký tự.',
            'SoDienThoaiNguoiNhan.required' => 'Vui lòng nhập số điện thoại người nhận.',
            'SoDienThoaiNguoiNhan.regex' => 'Số điện thoại phải có 10 chữ số và bắt đầu bằng số 0.',
            'DiaChi.required' => 'Vui lòng nhập địa chỉ nhận hàng.',
            'ThanhPho.required' => 'Vui lòng chọn tỉnh/thành phố.',
            'ThanhPho.in' => 'Tỉnh/thành phố không hợp lệ.',
            'items.required' => 'Vui lòng chọn ít nhất một sản phẩm.',
            'items.min' => 'Vui lòng chọn ít nhất một sản phẩm.',
            'items.*.BienTheID.distinct' => 'Sản phẩm bị trùng biến thể.',
            'items.*.SoLuong.min' => 'Số lượng sản phẩm phải lớn hơn 0.',
        ]);

        try {
            $result = $createOrder->create($data, $adminId);

            return response()->json([
                'success' => true,
                'message' => 'Tạo đơn hàng thành công.',
                'data' => $result,
            ], 201);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Không thể tạo đơn hàng. Vui lòng thử lại.',
            ], 500);
        }
    }
}
