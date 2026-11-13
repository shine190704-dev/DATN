<?php

namespace App\Http\Controllers\Admin;


use App\Http\Controllers\Controller;
use App\Models\NguoiDung;
use App\Models\YeuCauHoanTien;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RefundController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Trạng thái yêu cầu hoàn tiền
    |--------------------------------------------------------------------------
    */

    private const STATUS_PENDING = 'ChoXuLy';
    private const STATUS_APPROVED = 'DaDuyet';
    private const STATUS_REJECTED = 'TuChoi';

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
            !in_array($role, ['Admin', 'NhanVien'], true)
        ) {
            abort(403, 'Bạn không có quyền truy cập chức năng này.');
        }

        $admin = NguoiDung::where('NguoiDungID', $adminId)
            ->where('TrangThai', 'HoatDong')
            ->whereIn('VaiTro', ['Admin', 'NhanVien'])
            ->first();

        if (!$admin) {
            abort(403, 'Tài khoản không hợp lệ hoặc đã bị vô hiệu hóa.');
        }

        return (int) $admin->NguoiDungID;
    }

    /*
    |--------------------------------------------------------------------------
    | 1. Danh sách yêu cầu hoàn tiền
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $this->authorizeRefundManager();

        $query = DB::table('yeucauhoantien as yc')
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

        // Lọc trạng thái
        $status = $request->input('status', 'all');

        if ($status === 'pending') {
            $query->where(
                'yc.TrangThai',
                self::STATUS_PENDING
            );
        } elseif ($status === 'approved') {
            $query->where(
                'yc.TrangThai',
                self::STATUS_APPROVED
            );
        } elseif ($status === 'rejected') {
            $query->where(
                'yc.TrangThai',
                self::STATUS_REJECTED
            );
        }

        // Tìm kiếm
        if ($request->filled('search')) {
            $keyword = trim($request->input('search'));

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
                        'yc.YeuCauHoanTienID',
                        (int) $matches[1]
                    );
                }
            });
        }

        // Sắp xếp và phân trang
        $refunds = $query
            ->orderByDesc('yc.NgayYeuCau')
            ->paginate(10)
            ->withQueryString();

        // Thống kê số lượng yêu cầu
        $counts = [
            'all' => YeuCauHoanTien::count(),

            'pending' => YeuCauHoanTien::where(
                'TrangThai',
                self::STATUS_PENDING
            )->count(),

            'approved' => YeuCauHoanTien::where(
                'TrangThai',
                self::STATUS_APPROVED
            )->count(),

            'rejected' => YeuCauHoanTien::where(
                'TrangThai',
                self::STATUS_REJECTED
            )->count(),
        ];

        return view('admin.refund', compact(
            'refunds',
            'counts',
            'status'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | 2. Chi tiết yêu cầu hoàn tiền - Dùng cho popup
    |--------------------------------------------------------------------------
    */

    public function show($id)
    {
        $this->authorizeRefundManager();

        $refund = DB::table('yeucauhoantien as yc')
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
                'yc.YeuCauHoanTienID',
                $id
            )
            ->first();

        if (!$refund) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy yêu cầu hoàn tiền.'
            ], 404);
        }

        // Tạo mã yêu cầu hiển thị
        $refund->MaYeuCau = 'YC' . str_pad(
            $refund->YeuCauHoanTienID,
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

        return response()->json([
            'success' => true,
            'data' => $refund
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | 3. Duyệt yêu cầu hoàn tiền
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

                $refund = YeuCauHoanTien::where(
                    'YeuCauHoanTienID',
                    $id
                )->lockForUpdate()->first();

                if (!$refund) {
                    abort(404, 'Không tìm thấy yêu cầu hoàn tiền.');
                }

                // Chỉ xử lý yêu cầu đang chờ
                if ($refund->TrangThai !== self::STATUS_PENDING) {
                    abort(422, 'Yêu cầu này đã được xử lý trước đó.');
                }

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
                    'Đã duyệt yêu cầu hoàn tiền thành công.'
                );

        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;

        } catch (\Throwable $e) {
            report($e);

            return back()->with(
                'error',
                'Không thể duyệt yêu cầu hoàn tiền. Vui lòng thử lại.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 4. Từ chối yêu cầu hoàn tiền
    |--------------------------------------------------------------------------
    */

    public function reject(Request $request, $id)
    {
        $adminId = $this->authorizeRefundManager();

        $validated = $request->validate([
            'GhiChuXuLy' => 'required|string|max:225',
        ], [
            'GhiChuXuLy.required' => 'Vui lòng nhập lý do từ chối.',
            'GhiChuXuLy.max' => 'Ghi chú không được vượt quá 225 ký tự.',
        ]);

        try {
            DB::transaction(function () use (
                $id,
                $adminId,
                $validated
            ) {

                $refund = YeuCauHoanTien::where(
                    'YeuCauHoanTienID',
                    $id
                )->lockForUpdate()->first();

                if (!$refund) {
                    abort(404, 'Không tìm thấy yêu cầu hoàn tiền.');
                }

                // Không cho phép xử lý lại yêu cầu đã duyệt hoặc từ chối
                if ($refund->TrangThai !== self::STATUS_PENDING) {
                    abort(422, 'Yêu cầu này đã được xử lý trước đó.');
                }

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
                    'Đã từ chối yêu cầu hoàn tiền.'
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
}
