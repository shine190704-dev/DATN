<?php

namespace App\Http\Controllers\Admin;


use App\Http\Controllers\Controller;
use App\Models\NguoiDung;
use App\Models\YeuCauDoiTra;
use App\Services\RefundService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

// Controller kiểm tra quyền và dữ liệu gửi lên, phần xử lý nằm ở RefundService.
class RefundController extends Controller
{
    public function __construct(private RefundService $refunds) {}

    /*
    |--------------------------------------------------------------------------
    | Kiểm tra quyền quản trị
    |--------------------------------------------------------------------------
    */

    // Admin và Nhân viên đang hoạt động được xem và xử lý yêu cầu đổi trả.
    // ID trả về dùng để lưu người xử lý và ghi nhật ký theo tài khoản đã được xác minh.
    private function authorizeRefundManager(): int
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
    | 1. Danh sách yêu cầu đổi trả
    |--------------------------------------------------------------------------
    */
        //kiểm tra quyền quản trị trước khi hiển thị danh sách yêu cầu đổi trả
    public function index(Request $request)
    {
        $this->authorizeRefundManager();

        $statusLabels = ['all' => 'Tất cả'] + array_map(
            fn (string $code) => YeuCauDoiTra::STATUS_LABELS[$code],
            RefundService::STATUS_TABS
        );
        $requestTypes = RefundService::REQUEST_TYPES;
        $status = $request->query('status', 'all');
        $status = is_string($status) && isset($statusLabels[$status]) ? $status : 'all';
        $type = $request->query('type', 'all');
        $type = is_string($type) && isset($requestTypes[$type]) ? $type : 'all';
        $keyword = $request->query('search');
        $keyword = is_string($keyword) ? trim($keyword) : '';
        $filters = ['status' => $status, 'type' => $type, 'search' => $keyword];

        $data = $this->refunds->list($status, $type, $keyword);
        $data['refunds']->appends($filters);

        return view('admin.refund', $data + compact(
            'status',
            'type',
            'keyword',
            'filters',
            'statusLabels',
            'requestTypes'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | 2. Chi tiết yêu cầu đổi trả - Dùng cho popup
    |--------------------------------------------------------------------------
    */

    public function show($id)
    {
        $this->authorizeRefundManager();

        $data = $this->refunds->details((int) $id);
        if (!$data) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy yêu cầu đổi trả.'
            ], 404);
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    /*
    |--------------------------------------------------------------------------
    | 3. Duyệt yêu cầu đổi trả
    |--------------------------------------------------------------------------
    */

    public function approve($id)
    {
        $adminId = $this->authorizeRefundManager();

        try {
            $this->refunds->approve((int) $id, $adminId);
        } catch (HttpException | ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Không thể xác nhận yêu cầu đổi trả. Vui lòng thử lại.');
        }

        return $this->backToList('Đã xác nhận yêu cầu đổi trả.');
    }

    /*
    |--------------------------------------------------------------------------
    | 4. Từ chối yêu cầu đổi trả
    |--------------------------------------------------------------------------
    */

    public function reject(Request $request, $id)
    {
        $adminId = $this->authorizeRefundManager();

        $validated = $request->validate([
            'GhiChuXuLy' => 'required|string|max:225',
        ], [
            'GhiChuXuLy.required' => 'Vui lòng nhập lý do từ chối.',
            'GhiChuXuLy.max' => 'Lý do từ chối không được vượt quá 225 ký tự.',
        ]);

        try {
            $this->refunds->reject((int) $id, $validated['GhiChuXuLy'], $adminId);
        } catch (HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Không thể từ chối yêu cầu. Vui lòng thử lại.');
        }

        return $this->backToList('Đã từ chối yêu cầu đổi trả.');
    }

    /*
    |--------------------------------------------------------------------------
    | 5. Nhận hàng trả về và nhập lại kho
    |--------------------------------------------------------------------------
    */

    public function receive(Request $request, $id)
    {
        $adminId = $this->authorizeRefundManager();
        $data = $request->validate([
            'ChiTiets' => ['required', 'array', 'list', 'min:1'],
            'ChiTiets.*' => ['required', 'array:ChiTietYeuCauDoiTraID,SoLuongDaNhan,SoLuongNhapLai,DuDieuKienNhapLai,GhiChu'],
            'ChiTiets.*.ChiTietYeuCauDoiTraID' => ['required', 'integer', 'min:1', 'distinct'],
            'ChiTiets.*.SoLuongDaNhan' => ['required', 'integer', 'min:0'],
            'ChiTiets.*.SoLuongNhapLai' => ['required', 'integer', 'min:0'],
            'ChiTiets.*.DuDieuKienNhapLai' => ['required', 'boolean'],
            'ChiTiets.*.GhiChu' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'ChiTiets' => 'danh sách sản phẩm nhận về',
            'ChiTiets.*.ChiTietYeuCauDoiTraID' => 'mã dòng đổi trả',
            'ChiTiets.*.SoLuongDaNhan' => 'số lượng thực nhận',
            'ChiTiets.*.SoLuongNhapLai' => 'số lượng đủ điều kiện nhập lại',
            'ChiTiets.*.DuDieuKienNhapLai' => 'tình trạng hàng nhận',
            'ChiTiets.*.GhiChu' => 'ghi chú tình trạng',
        ]);

        $this->refunds->receive((int) $id, $data['ChiTiets'], $adminId);

        return $this->backToList('Đã ghi nhận hàng trả về và kết quả kiểm tra.');
    }

    /*
    |--------------------------------------------------------------------------
    | 6. Hoàn tiền và hoàn thành yêu cầu trả hàng
    |--------------------------------------------------------------------------
    */

    public function completeReturn(Request $request, $id)
    {
        $adminId = $this->authorizeRefundManager();
        $data = $request->validate(['SoTienHoan' => 'required|integer|min:0']);

        $this->refunds->completeReturn((int) $id, (int) $data['SoTienHoan'], $adminId);

        return $this->backToList('Đã ghi nhận hoàn tiền và hoàn thành yêu cầu.');
    }

    /*
    |--------------------------------------------------------------------------
    | 7. Hết hàng để đổi: chuyển sang trả hàng hoàn tiền
    |--------------------------------------------------------------------------
    */

    public function convertToReturn($id)
    {
        $adminId = $this->authorizeRefundManager();

        $this->refunds->convertToReturn((int) $id, $adminId);

        return $this->backToList('Đã chuyển yêu cầu sang trả hàng hoàn tiền.');
    }

    private function backToList(string $message)
    {
        return redirect()->route('admin.refund.index')->with('success', $message);
    }
}
