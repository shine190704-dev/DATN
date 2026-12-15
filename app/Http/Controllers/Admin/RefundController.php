<?php

namespace App\Http\Controllers\Admin;


use App\Http\Controllers\Controller;
use App\Models\NguoiDung;
use App\Models\YeuCauDoiTra;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RefundController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Trạng thái và loại yêu cầu đổi trả
    |--------------------------------------------------------------------------
    */

    private const STATUS_APPROVED = 'DaDuyet';
    private const STATUS_REJECTED = 'TuChoi';
    private const STATUS_FILTERS = [
        'pending' => YeuCauDoiTra::PENDING_STATUSES,
        'approved' => [self::STATUS_APPROVED, 'Đã duyệt'],
        'rejected' => [self::STATUS_REJECTED, 'Đã từ chối'],
        'canceled' => ['DaHuy', 'Đã hủy'],
    ];
    private const STATUS_LABELS = [
        'all' => 'Tất cả',
        'pending' => 'Chờ xử lý',
        'approved' => 'Đã duyệt',
        'rejected' => 'Đã từ chối',
        'canceled' => 'Đã hủy',
    ];
    private const REQUEST_TYPES = ['DoiHang' => 'Đổi hàng', 'TraHang' => 'Trả hàng'];

    /*
    |--------------------------------------------------------------------------
    | Kiểm tra quyền quản trị
    |--------------------------------------------------------------------------
    */

    private function authorizeRefundManager(): int
    {
        $adminId = session('AdminNguoiDungID');
        $role = session('AdminVaiTro');

        if (
            !$adminId ||
            $role !== 'Admin'
        ) {
            abort(403, 'Bạn không có quyền truy cập chức năng này.');
        }

        $admin = NguoiDung::where('NguoiDungID', $adminId)
            ->where('TrangThai', 'HoatDong')
            ->where('VaiTro', 'Admin')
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

    public function index(Request $request)
    {
        $this->authorizeRefundManager();

        $query = DB::table('yeucaudoitra as yc')
            ->leftJoin(
                'donhang as dh',
                'yc.DonHangID',
                '=',
                'dh.DonHangID'
            )
            ->leftJoin(
                'nguoidung as nd',
                'yc.NguoiDungID',
                '=',
                'nd.NguoiDungID'
            )
            ->select(
                'yc.*',
                'dh.MaDonHang',
                'dh.TenNguoiNhan',
                'dh.SoDienThoaiNguoiNhan',
                'dh.TongTien',
                'dh.PhuongThucThanhToan',
                'dh.TrangThaiThanhToan',
                'nd.Ho',
                'nd.Ten',
                'nd.Email'
            );

        $statusLabels = self::STATUS_LABELS;
        $requestTypes = self::REQUEST_TYPES;
        $status = $request->query('status', 'all');
        $status = is_string($status) && isset($statusLabels[$status]) ? $status : 'all';
        $type = $request->query('type', 'all');
        $type = is_string($type) && isset($requestTypes[$type]) ? $type : 'all';
        $keyword = $request->query('search');
        $keyword = is_string($keyword) ? trim($keyword) : '';
        $filters = ['status' => $status, 'type' => $type, 'search' => $keyword];

        if ($type !== 'all') {
            $query->where('yc.LoaiYeuCau', $type);
        }

        // Tìm kiếm
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {

                $q->where('dh.MaDonHang', 'like', "%{$keyword}%")
                    ->orWhere('dh.TenNguoiNhan', 'like', "%{$keyword}%")
                    ->orWhere('dh.SoDienThoaiNguoiNhan', 'like', "%{$keyword}%")
                    ->orWhere('nd.Ho', 'like', "%{$keyword}%")
                    ->orWhere('nd.Ten', 'like', "%{$keyword}%")
                    ->orWhere('nd.Email', 'like', "%{$keyword}%")
                    ->orWhere('yc.LyDo', 'like', "%{$keyword}%");

                // Tìm theo mã yêu cầu YC001, YC002...
                if (preg_match('/^YC0*(\d+)$/i', $keyword, $matches)) {
                    $q->orWhere(
                        'yc.YeuCauDoiTraID',
                        (int) $matches[1]
                    );
                }
            });
        }

        // Số trên mỗi tab áp dụng cùng từ khóa và loại yêu cầu.
        $totals = (clone $query)->select('yc.TrangThai')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('yc.TrangThai')
            ->pluck('total', 'TrangThai');
        $counts = ['all' => $totals->sum()];
        $statusClasses = [];

        foreach (self::STATUS_FILTERS as $tab => $statuses) {
            $counts[$tab] = $totals->only($statuses)->sum();
            $statusClasses += array_fill_keys($statuses, $tab);
        }

        if ($status !== 'all') {
            $query->whereIn('yc.TrangThai', self::STATUS_FILTERS[$status]);
        }

        $refunds = $query
            ->orderByDesc('yc.NgayYeuCau')
            ->orderByDesc('yc.YeuCauDoiTraID')
            ->paginate(10)
            ->appends($filters);

        return view('admin.refund', compact(
            'refunds',
            'counts',
            'status',
            'type',
            'keyword',
            'filters',
            'statusClasses',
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

        $refund = DB::table('yeucaudoitra as yc')
            ->leftJoin(
                'donhang as dh',
                'yc.DonHangID',
                '=',
                'dh.DonHangID'
            )
            ->leftJoin(
                'nguoidung as nd',
                'yc.NguoiDungID',
                '=',
                'nd.NguoiDungID'
            )
            ->leftJoin(
                'nguoidung as nv',
                'yc.NguoiXuLyID',
                '=',
                'nv.NguoiDungID'
            )
            ->select(
                'yc.*',

                'dh.MaDonHang',
                'dh.TenNguoiNhan',
                'dh.SoDienThoaiNguoiNhan',
                'dh.DiaChiNhanHang',
                'dh.TongTien',
                'dh.PhuongThucThanhToan',
                'dh.TrangThaiThanhToan',

                'nd.Ho',
                'nd.Ten',
                'nd.Email',

                'nv.Ho as HoNguoiXuLy',
                'nv.Ten as TenNguoiXuLy'
            )
            ->where(
                'yc.YeuCauDoiTraID',
                $id
            )
            ->first();

        if (!$refund) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy yêu cầu đổi trả.'
            ], 404);
        }

        // Tạo mã yêu cầu hiển thị
        $refund->MaYeuCau = 'YC' . str_pad(
            $refund->YeuCauDoiTraID,
            3,
            '0',
            STR_PAD_LEFT
        );

        // Tên khách hàng
        $refund->TenKhachHang = trim(
            ($refund->Ho ?? '') . ' ' . ($refund->Ten ?? '')
        );

        // Tên người xử lý
        $refund->TenNguoiXuLy = trim(
            ($refund->HoNguoiXuLy ?? '') . ' ' .
            ($refund->TenNguoiXuLy ?? '')
        );
        $refund->LoaiYeuCauLabel = self::REQUEST_TYPES[$refund->LoaiYeuCau] ?? $refund->LoaiYeuCau;
        $refund->CanProcess = in_array($refund->TrangThai, YeuCauDoiTra::PENDING_STATUSES, true);

        return response()->json([
            'success' => true,
            'data' => $refund
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | 3. Duyệt yêu cầu đổi trả
    |--------------------------------------------------------------------------
    */

    public function approve(Request $request, $id)
    {
        $adminId = $this->authorizeRefundManager();

        $validated = $request->validate([
            'GhiChuXuLy' => 'nullable|string|max:225',
        ], [
            'GhiChuXuLy.max' => 'Ghi chú không được vượt quá 225 ký tự.',
        ]);

        try {
            DB::transaction(function () use (
                $id,
                $adminId,
                $validated
            ) {

                $refund = $this->lockPendingRefund($id);

                $refund->TrangThai = self::STATUS_APPROVED;
                $refund->GhiChuXuLy = $validated['GhiChuXuLy'] ?? null;
                $refund->NgayXuLy = now();
                $refund->NguoiXuLyID = $adminId;

                $refund->save();
            });

            return redirect()
                ->route('admin.refund.index')
                ->with(
                    'success',
                    'Đã duyệt yêu cầu đổi trả. Cửa hàng sẽ liên hệ khách hàng để thực hiện đổi trả.'
                );

        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;

        } catch (\Throwable $e) {
            report($e);

            return back()->with(
                'error',
                'Không thể duyệt yêu cầu đổi trả. Vui lòng thử lại.'
            );
        }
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
            DB::transaction(function () use (
                $id,
                $adminId,
                $validated
            ) {

                $refund = $this->lockPendingRefund($id);

                $refund->TrangThai = self::STATUS_REJECTED;
                $refund->GhiChuXuLy = $validated['GhiChuXuLy'];
                $refund->NgayXuLy = now();
                $refund->NguoiXuLyID = $adminId;

                $refund->save();
            });

            return redirect()
                ->route('admin.refund.index')
                ->with(
                    'success',
                    'Đã từ chối yêu cầu đổi trả.'
                );

        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;

        } catch (\Throwable $e) {
            report($e);

            return back()->with(
                'error',
                'Không thể từ chối yêu cầu. Vui lòng thử lại.'
            );
        }
    }

    private function lockPendingRefund($id): YeuCauDoiTra
    {
        $refund = YeuCauDoiTra::query()->lockForUpdate()->find($id);
        abort_if(!$refund, 404, 'Không tìm thấy yêu cầu đổi trả.');
        abort_unless(
            in_array($refund->TrangThai, YeuCauDoiTra::PENDING_STATUSES, true),
            422,
            'Chỉ có thể xử lý yêu cầu đổi trả đang chờ xử lý.'
        );

        return $refund;
    }
}
