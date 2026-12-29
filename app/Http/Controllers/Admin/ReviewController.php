<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DanhGia;
use App\Services\SystemLogService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

// Quyền chỉ dành cho Admin được kiểm tra ở routes/admin/review.php.
class ReviewController extends Controller
{
    // DANH SÁCH ĐÁNH GIÁ
    public function index(Request $request)
    {
        $request->validate([
            'search' => 'nullable|string|max:255',
            'trang_thai' => ['nullable', Rule::in(['HienThi', 'DaAn'])],
            'tu_ngay' => 'nullable|date_format:Y-m-d',
            'den_ngay' => 'nullable|date_format:Y-m-d|after_or_equal:tu_ngay',
        ], [
            'den_ngay.after_or_equal' => 'Ngày kết thúc phải lớn hơn hoặc bằng ngày bắt đầu.',
        ]);

        $search = trim($request->input('search') ?? '');
        $trangThai = $request->input('trang_thai');
        $tuNgay = $request->input('tu_ngay');
        $denNgay = $request->input('den_ngay');

        $reviews = DanhGia::query()
            ->with(['nguoiDung', 'sanPham', 'donHang'])
            ->when($search !== '', fn ($query) => $this->search($query, $search))
            ->when($trangThai, fn ($query) => $query->where('TrangThai', $trangThai))
            // Có thể chọn một trong hai ngày, ngày kết thúc được tính hết ngày
            ->when($tuNgay, fn ($query) => $query->where('NgayTao', '>=', Carbon::parse($tuNgay)))
            ->when($denNgay, fn ($query) => $query->where('NgayTao', '<', Carbon::parse($denNgay)->addDay()))
            ->orderByDesc('NgayTao')
            ->orderByDesc('DanhGiaID')
            ->paginate(10)
            ->withQueryString();

        return view('admin.review', compact(
            'reviews', 'search', 'trangThai', 'tuNgay', 'denNgay'
        ));
    }

    // Tìm theo nội dung, tên sản phẩm, họ tên khách hàng hoặc mã đơn hàng.
    private function search($query, string $search): void
    {
        $query->where(function ($q) use ($search) {
            $q->where('BinhLuan', 'like', "%{$search}%")
                ->orWhereHas('sanPham', fn ($sp) => $sp->where('TenSanPham', 'like', "%{$search}%"))
                ->orWhereHas('nguoiDung', fn ($nd) => $nd->whereRaw("CONCAT_WS(' ', Ho, Ten) LIKE ?", ["%{$search}%"]))
                ->orWhereHas('donHang', fn ($dh) => $dh->where('MaDonHang', 'like', '%' . ltrim($search, '#') . '%'));
        });
    }

    // XEM CHI TIẾT ĐÁNH GIÁ
    public function show($id)
    {
        $review = DanhGia::with(['nguoiDung', 'sanPham', 'donHang'])->find($id);

        if (!$review) {
            return $this->notFound();
        }

        $hoTen = trim(($review->nguoiDung?->Ho ?? '') . ' ' . ($review->nguoiDung?->Ten ?? ''));

        return response()->json([
            'success' => true,
            'data' => [
                'DanhGiaID' => $review->DanhGiaID,
                'MaDonHang' => $review->donHang?->MaDonHang ?? '-',
                'TenSanPham' => $review->sanPham?->TenSanPham ?? '-',
                'HoTen' => $hoTen ?: '-',
                'DiemDanhGia' => (int) $review->DiemDanhGia,
                'BinhLuan' => $review->BinhLuan,
                'NgayTao' => $review->NgayTao?->format('d/m/Y H:i') ?? '-',
                'TrangThai' => $review->TrangThai,
            ],
        ]);
    }

    // ẨN HOẶC HIỆN LẠI ĐÁNH GIÁ
    public function updateStatus(Request $request, $id)
    {
        $data = $request->validate([
            'TrangThai' => ['required', Rule::in(['HienThi', 'DaAn'])],
        ], [
            'TrangThai.required' => 'Vui lòng chọn trạng thái.',
            'TrangThai.in' => 'Trạng thái đánh giá không hợp lệ.',
        ]);

        return DB::transaction(function () use ($id, $data) {
            // Khóa dòng đánh giá trước khi cập nhật
            $review = DanhGia::query()->lockForUpdate()->find($id);

            if (!$review) {
                return $this->notFound();
            }

            if ($review->TrangThai === $data['TrangThai']) {
                return $this->statusResponse($review, 'Trạng thái đánh giá không thay đổi.');
            }

            $before = $review->getAttributes();
            $review->TrangThai = $data['TrangThai'];
            $review->NgayCapNhat = now();
            $review->save();

            $hidden = $review->TrangThai === 'DaAn';
            SystemLogService::ghiNhatKy(
                'DanhGia', 'CapNhat', "DanhGia #{$review->getKey()}",
                ($hidden ? 'Ẩn' : 'Hiện') . " đánh giá #{$review->getKey()}.", null, (int) $review->getKey(),
                'danhgia', $before, $review->getAttributes()
            );

            return $this->statusResponse(
                $review,
                $hidden ? 'Đã ẩn đánh giá thành công.' : 'Đã hiện lại đánh giá thành công.'
            );
        });
    }

    private function statusResponse(DanhGia $review, string $message)
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'TrangThai' => $review->TrangThai,
        ]);
    }

    private function notFound()
    {
        return response()->json(['success' => false, 'message' => 'Không tìm thấy đánh giá.'], 404);
    }
}
