<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DanhGia;
use App\Models\NguoiDung;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Carbon\Carbon;

class ReviewController extends Controller
{
    /* =========================================================
       KIỂM TRA QUYỀN TRUY CẬP
    ========================================================= */

    private function checkAccess()
    {
        $adminId = session('AdminNguoiDungID');
        $adminRole = session('AdminVaiTro');

        if (!$adminId || !in_array($adminRole, ['Admin', 'NhanVien'], true)) {
            return false;
        }

        return NguoiDung::query()
            ->where('NguoiDungID', $adminId)
            ->where('VaiTro', $adminRole)
            ->where('TrangThai', 'HoatDong')
            ->exists();
    }


    /* =========================================================
       DANH SÁCH ĐÁNH GIÁ
    ========================================================= */

    public function index(Request $request)
    {
        // Kiểm tra quyền truy cập
        if (!$this->checkAccess()) {
            return redirect()->route('admin.login');
        }

        // Kiểm tra dữ liệu bộ lọc
        $request->validate([
            'search' => ['nullable', 'string', 'max:255'],

            'trang_thai' => [
                'nullable',
                Rule::in(['HienThi', 'DaAn']),
            ],

            'thoi_gian' => [
                'nullable',
                Rule::in([
                    'today',
                    'yesterday',
                    '7days',
                    '30days',
                    '90days',
                    'custom',
                ]),
            ],

            'tu_ngay' => [
                'nullable',
                'required_if:thoi_gian,custom',
                'date_format:Y-m-d',
            ],

            'den_ngay' => [
                'nullable',
                'required_if:thoi_gian,custom',
                'date_format:Y-m-d',
                'after_or_equal:tu_ngay',
            ],
        ], [
            'tu_ngay.required_if' => 'Vui lòng chọn ngày bắt đầu.',
            'den_ngay.required_if' => 'Vui lòng chọn ngày kết thúc.',
            'den_ngay.after_or_equal' =>
                'Ngày kết thúc phải lớn hơn hoặc bằng ngày bắt đầu.',
        ]);


        /* =====================================================
           LẤY THAM SỐ TÌM KIẾM VÀ BỘ LỌC
        ===================================================== */

        $search = trim($request->input('search', '') ?? '');

        $trangThai = $request->input('trang_thai');

        $thoiGian = $request->input('thoi_gian');

        $tuNgay = $request->input('tu_ngay');

        $denNgay = $request->input('den_ngay');


        /* =====================================================
           TRUY VẤN DANH SÁCH ĐÁNH GIÁ
        ===================================================== */

        $query = DanhGia::query()
            ->with([
                'nguoiDung',
                'sanPham',
                'donHang',
            ]);


        /* =====================================================
           TÌM KIẾM
        ===================================================== */

        if ($search !== '') {

            $query->where(function ($q) use ($search) {

                // Tìm theo nội dung bình luận
                $q->where(
                    'BinhLuan',
                    'like',
                    '%' . $search . '%'
                );

                // Tìm theo tên sản phẩm
                $q->orWhereHas('sanPham', function ($sp) use ($search) {

                    $sp->where(
                        'TenSanPham',
                        'like',
                        '%' . $search . '%'
                    );

                });

                // Tìm theo họ tên khách hàng
                $q->orWhereHas('nguoiDung', function ($nd) use ($search) {

                    $nd->where(function ($name) use ($search) {

                        $name->where(
                            'Ho',
                            'like',
                            '%' . $search . '%'
                        )

                        ->orWhere(
                            'Ten',
                            'like',
                            '%' . $search . '%'
                        )

                        ->orWhereRaw(
                            "CONCAT_WS(' ', Ho, Ten) LIKE ?",
                            ['%' . $search . '%']
                        );

                    });

                });

                // Tìm theo mã đơn hàng
                $q->orWhereHas('donHang', function ($dh) use ($search) {

                    $maDonHang = ltrim($search, '#');

                    $dh->where(
                        'MaDonHang',
                        'like',
                        '%' . $maDonHang . '%'
                    );

                });

            });

        }


        /* =====================================================
           LỌC THEO TRẠNG THÁI
        ===================================================== */

        if ($trangThai) {

            $query->where(
                'TrangThai',
                $trangThai
            );

        }


        /* =====================================================
           LỌC THEO THỜI GIAN
        ===================================================== */

        $now = now();

        switch ($thoiGian) {

            // Hôm nay
            case 'today':

                $query->whereBetween('NgayTao', [
                    $now->copy()->startOfDay(),
                    $now->copy()->endOfDay(),
                ]);

                break;


            // Hôm qua
            case 'yesterday':

                $query->whereBetween('NgayTao', [
                    $now->copy()->subDay()->startOfDay(),
                    $now->copy()->subDay()->endOfDay(),
                ]);

                break;


            // 7 ngày gần đây
            case '7days':

                $query->whereBetween('NgayTao', [
                    $now->copy()->subDays(6)->startOfDay(),
                    $now,
                ]);

                break;


            // 30 ngày gần đây
            case '30days':

                $query->whereBetween('NgayTao', [
                    $now->copy()->subDays(29)->startOfDay(),
                    $now,
                ]);

                break;


            // 90 ngày gần đây
            case '90days':

                $query->whereBetween('NgayTao', [
                    $now->copy()->subDays(89)->startOfDay(),
                    $now,
                ]);

                break;


            // Khoảng thời gian tùy chọn
            case 'custom':

                if ($tuNgay && $denNgay) {

                    $query->whereBetween('NgayTao', [
                        Carbon::parse($tuNgay)->startOfDay(),
                        Carbon::parse($denNgay)->endOfDay(),
                    ]);

                }

                break;

        }


        /* =====================================================
           SẮP XẾP VÀ PHÂN TRANG
        ===================================================== */

        $reviews = $query
            ->orderByDesc('NgayTao')
            ->orderByDesc('DanhGiaID')
            ->paginate(10)
            ->withQueryString();


        /* =====================================================
           TRẢ VỀ VIEW
        ===================================================== */

        return view('admin.review', [
            'reviews' => $reviews,
            'search' => $search,
            'trangThai' => $trangThai,
            'thoiGian' => $thoiGian,
            'tuNgay' => $tuNgay,
            'denNgay' => $denNgay,
        ]);
    }


    /* =========================================================
       XEM CHI TIẾT ĐÁNH GIÁ
    ========================================================= */

    public function show($id)
    {
        // Kiểm tra quyền truy cập
        if (!$this->checkAccess()) {

            return response()->json([
                'success' => false,
                'message' => 'Bạn không có quyền truy cập.',
            ], 403);

        }


        // Lấy thông tin đánh giá
        $review = DanhGia::query()
            ->with([
                'nguoiDung',
                'sanPham',
                'donHang',
            ])
            ->find($id);


        // Kiểm tra đánh giá tồn tại
        if (!$review) {

            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy đánh giá.',
            ], 404);

        }


        // Ghép họ tên khách hàng
        $hoTen = trim(
            ($review->nguoiDung?->Ho ?? '') . ' ' .
            ($review->nguoiDung?->Ten ?? '')
        );


        // Trả về thông tin chi tiết
        return response()->json([
            'success' => true,

            'data' => [

                'DanhGiaID' => $review->DanhGiaID,

                'MaDonHang' =>
                    $review->donHang?->MaDonHang ?? '-',

                'TenSanPham' =>
                    $review->sanPham?->TenSanPham ?? '-',

                'HoTen' =>
                    $hoTen ?: '-',

                'DiemDanhGia' =>
                    (int) $review->DiemDanhGia,

                'BinhLuan' =>
                    $review->BinhLuan,

                'NgayTao' =>
                    $review->NgayTao
                        ? Carbon::parse($review->NgayTao)
                            ->format('d/m/Y H:i')
                        : '-',

                'TrangThai' =>
                    $review->TrangThai,

            ],
        ]);
    }


    /* =========================================================
       CẬP NHẬT TRẠNG THÁI ĐÁNH GIÁ
    ========================================================= */

    public function updateStatus(Request $request, $id)
    {
        // Kiểm tra quyền truy cập
        if (!$this->checkAccess()) {

            return response()->json([
                'success' => false,
                'message' => 'Bạn không có quyền thực hiện thao tác này.',
            ], 403);

        }


        /* =====================================================
           KIỂM TRA TRẠNG THÁI
        ===================================================== */

        $data = $request->validate([
            'TrangThai' => [
                'required',
                Rule::in([
                    'HienThi',
                    'DaAn',
                ]),
            ],
        ], [
            'TrangThai.required' =>
                'Vui lòng chọn trạng thái.',

            'TrangThai.in' =>
                'Trạng thái đánh giá không hợp lệ.',
        ]);


        /* =====================================================
           CẬP NHẬT TRẠNG THÁI
        ===================================================== */

        return DB::transaction(function () use ($id, $data) {

            // Khóa dòng đánh giá trước khi cập nhật
            $review = DanhGia::query()
                ->where('DanhGiaID', $id)
                ->lockForUpdate()
                ->first();


            // Kiểm tra đánh giá tồn tại
            if (!$review) {

                return response()->json([
                    'success' => false,
                    'message' => 'Không tìm thấy đánh giá.',
                ], 404);

            }


            // Không cập nhật nếu trạng thái không thay đổi
            if ($review->TrangThai === $data['TrangThai']) {

                return response()->json([
                    'success' => true,
                    'message' => 'Trạng thái đánh giá không thay đổi.',
                    'TrangThai' => $review->TrangThai,
                ]);

            }


            // Cập nhật trạng thái
            $review->TrangThai = $data['TrangThai'];

            $review->NgayCapNhat = now();

            $review->save();


            // Thông báo kết quả
            $message = $review->TrangThai === 'DaAn'
                ? 'Đã ẩn đánh giá thành công.'
                : 'Đã hiện lại đánh giá thành công.';


            return response()->json([
                'success' => true,
                'message' => $message,
                'TrangThai' => $review->TrangThai,
            ]);

        });
    }
}