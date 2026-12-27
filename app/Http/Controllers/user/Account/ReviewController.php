<?php

namespace App\Http\Controllers\user\Account;

use App\Http\Controllers\Controller;
use App\Models\ChiTietDonHang;
use App\Models\DanhGia;
use App\Models\DanhMuc;
use App\Models\NguoiDung;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReviewController extends Controller
{
    // về trang đăng nhập
    public function index(Request $request)
    {
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }
        //lấy mã khách hàng, tìm kiếm 
        $userId = (int) session('NguoiDungID');  
        $search = trim((string) $request->query('search', ''));
        $tab = $request->query('tab') === 'reviewed' ? 'reviewed' : 'pending';
        //lấy danh sách đánh giá chưa gửi và đã gửi
        $pending = $this->pendingReviews($userId);
        $reviewed = $this->reviewedReviews($userId);
        //trả về view 
        return view('user.account.reviews', [
            'user' => NguoiDung::find($userId),
            'danhMucs' => DanhMuc::all(),
            'search' => $search,
            'activeReviewTab' => $tab,

            // Số trên tab luôn đếm tất cả, danh sách bên dưới thì lọc theo ô tìm kiếm
            'pendingCount' => $pending->count(),
            'reviewedCount' => $reviewed->count(),
            'pendingReviews' => $this->filterBySearch($pending, $search),
            'reviewedReviews' => $this->filterBySearch($reviewed, $search),
        ]);
    }

    // Lưu đánh giá khi khách bấm nút gửi đánh giá
    public function store(Request $request)
    {
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $userId = (int) session('NguoiDungID');

        $data = $request->validate([
            'SanPhamID' => ['required', 'integer'],
            'DonHangID' => ['required', 'integer'],
            'DiemDanhGia' => ['required', 'integer', 'min:1', 'max:5'],
            'BinhLuan' => ['required', 'string', 'max:500'],
        ], [
            'SanPhamID' => 'Sản phẩm không hợp lệ.',
            'DonHangID' => 'Đơn hàng không hợp lệ.',
            'DiemDanhGia.required' => 'Vui lòng chọn số sao.',
            'DiemDanhGia.integer' => 'Số sao không hợp lệ.',
            'DiemDanhGia' => 'Vui lòng chọn từ 1 đến 5 sao.',
            'BinhLuan.required' => 'Vui lòng nhập bình luận.',
            'BinhLuan.max' => 'Bình luận tối đa 500 ký tự.',
        ]);

        $error = DB::transaction(fn () => $this->saveReview($data, $userId));

        if ($error) {
            return back()->withInput()->withErrors(['DiemDanhGia' => $error]);
        }

        return redirect()
            ->route('reviews.index')
            ->with('success', 'Đánh giá sản phẩm đã được gửi thành công.');
    }

    // =========================
    // CÁC HÀM HỖ TRỢ
    // =========================

    // Sản phẩm trong đơn đã hoàn thành mà khách chưa đánh giá
    private function pendingReviews(int $userId)
    {
        return ChiTietDonHang::query()->from('chitietdonhang as ct')
            ->join('donhang as dh', 'dh.DonHangID', '=', 'ct.DonHangID')
            ->where('dh.NguoiDungID', $userId)
            ->where('dh.TrangThai', 'HoanThanh') // chỉ lấy đơn đã hoàn thành

            // Một sản phẩm mua nhiều màu, nhiều size trong cùng đơn thì chỉ lấy 1 dòng
            ->whereIn('ct.ChiTietDonHangID', ChiTietDonHang::query()
                ->selectRaw('MIN(ChiTietDonHangID)')
                ->groupBy('DonHangID', 'SanPhamID'))

            // Chưa có trong bảng đánh giá
            ->whereNotExists(fn ($query) => $query->from('danhgia as dg')
                ->whereColumn('dg.DonHangID', 'ct.DonHangID')
                ->whereColumn('dg.SanPhamID', 'ct.SanPhamID')
                ->whereColumn('dg.NguoiDungID', 'dh.NguoiDungID'))

            ->select('ct.ChiTietDonHangID', 'ct.DonHangID', 'ct.SanPhamID', 'ct.TenSanPham', 'ct.HinhAnh',
                'dh.MaDonHang', 'dh.NgayCapNhat as NgayNhan')
            ->orderByDesc('ct.DonHangID')
            ->orderBy('ct.ChiTietDonHangID')
            ->get();
    }

    // Đánh giá khách đã gửi, mới nhất nằm trên cùng
    private function reviewedReviews(int $userId)
    {
        return DanhGia::query()->from('danhgia as dg')
            ->join('donhang as dh', 'dh.DonHangID', '=', 'dg.DonHangID')
            ->join('sanpham as sp', 'sp.SanPhamID', '=', 'dg.SanPhamID')
            ->where('dg.NguoiDungID', $userId)
            ->select('dg.DanhGiaID', 'dg.DiemDanhGia as SoSao', 'dg.BinhLuan as NoiDung', 'dg.TrangThai',
                'dg.NgayTao', 'dg.SanPhamID', 'dg.DonHangID', 'dh.MaDonHang', 'dh.NgayCapNhat as NgayNhan', 'sp.TenSanPham')

            // Ảnh lấy từ chi tiết đơn, đúng hình lúc khách mua
            ->addSelect(['HinhAnh' => ChiTietDonHang::query()->from('chitietdonhang as ct')
                ->select('ct.HinhAnh')
                ->whereColumn('ct.DonHangID', 'dg.DonHangID')
                ->whereColumn('ct.SanPhamID', 'dg.SanPhamID')
                ->orderBy('ct.ChiTietDonHangID')
                ->limit(1)])
            ->orderByDesc('dg.DanhGiaID')
            ->get();
    }

    // Tìm theo tên sản phẩm, mã đơn hoặc nội dung đánh giá
    private function filterBySearch($items, string $search)
    {
        if ($search === '') {
            return $items;
        }

        return $items->filter(fn ($item) => str_contains(
            Str::lower("{$item->TenSanPham} {$item->MaDonHang} {$item->NoiDung}"),
            Str::lower($search)
        ))->values();
    }

    // Kiểm tra rồi lưu đánh giá vào csdl. Trả về câu báo lỗi, hoặc null nếu lưu thành công.
    private function saveReview(array $data, int $userId): ?string
    {
        // Khóa đơn hàng, để bấm gửi 2 lần liên tục cũng chỉ lưu 1 đánh giá
        $order = DB::table('donhang')
            ->where('DonHangID', $data['DonHangID'])
            ->where('NguoiDungID', $userId)
            ->where('TrangThai', 'HoanThanh')
            ->lockForUpdate()
            ->first();

        $product = ['DonHangID' => (int) $data['DonHangID'], 'SanPhamID' => (int) $data['SanPhamID']];

        if (!$order || !DB::table('chitietdonhang')->where($product)->exists()) {
            return 'Sản phẩm không thuộc đơn hàng của bạn hoặc đơn hàng chưa hoàn thành.';
        }

        if (DB::table('danhgia')->where($product)->where('NguoiDungID', $userId)->exists()) {
            return 'Bạn đã đánh giá sản phẩm này rồi.';
        }

        DB::table('danhgia')->insert([
            ...$product,
            'NguoiDungID' => $userId,
            'DiemDanhGia' => (int) $data['DiemDanhGia'],
            'BinhLuan' => $data['BinhLuan'],
            'TrangThai' => 'HienThi',
            'NgayTao' => now(),
            'NgayCapNhat' => now(),
        ]);

        return null;
    }
}
