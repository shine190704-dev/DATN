<?php

namespace App\Http\Controllers\user\Account;


use App\Models\DanhMuc;
use App\Models\ChiTietDonHang;
use App\Models\DanhGia;
use App\Models\NguoiDung;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReviewController extends Controller
{
    /**
     * ========================================
     * TRANG ĐÁNH GIÁ CỦA TÔI
     * ========================================
     */
    public function index(Request $request)
    {
        // Kiểm tra đăng nhập
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $userId = (int) session('NguoiDungID');
        $search = trim((string) $request->query('search', ''));
        $activeReviewTab = $request->query('tab', 'pending');
        if (!in_array($activeReviewTab, ['pending', 'reviewed'], true)) {
            $activeReviewTab = 'pending';
        }


        // ========================================
        // SẢN PHẨM CHƯA ĐÁNH GIÁ
        // ========================================

        $pendingReviews = ChiTietDonHang::query()->from('chitietdonhang as ct')

            ->join(
                'donhang as dh',
                'dh.DonHangID',
                '=',
                'ct.DonHangID'
            )

            ->where(
                'dh.NguoiDungID',
                $userId
            )

            // Chỉ đơn hàng đã hoàn thành
            ->where(
                'dh.TrangThai',
                'HoanThanh'
            )

            // Chỉ lấy một dòng đại diện cho mỗi sản phẩm trong đơn hàng
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('chitietdonhang as ct2')
                    ->whereColumn('ct2.DonHangID', 'ct.DonHangID')
                    ->whereColumn('ct2.SanPhamID', 'ct.SanPhamID')
                    ->whereColumn('ct2.ChiTietDonHangID', '<', 'ct.ChiTietDonHangID');
            })

            // Chưa có đánh giá
            ->whereNotExists(function ($query) {

                $query->select(DB::raw(1))

                    ->from('danhgia as dg')

                    ->whereColumn(
                        'dg.DonHangID',
                        'ct.DonHangID'
                    )

                    ->whereColumn(
                        'dg.SanPhamID',
                        'ct.SanPhamID'
                    )

                    ->whereColumn(
                        'dg.NguoiDungID',
                        'dh.NguoiDungID'
                    );

            })

            ->select(
                'ct.ChiTietDonHangID',
                'ct.DonHangID',
                'ct.SanPhamID',
                'ct.TenSanPham',
                'ct.HinhAnh',

                'dh.MaDonHang',
                'dh.NgayCapNhat as NgayNhan'
            )

            ->orderByDesc(
                'ct.DonHangID'
            )

            ->get();


        // ========================================
        // SẢN PHẨM ĐÃ ĐÁNH GIÁ
        // ========================================

        $firstOrderItems = ChiTietDonHang::query()
            ->selectRaw('MIN(ChiTietDonHangID) as ChiTietDonHangID, DonHangID, SanPhamID')
            ->groupBy('DonHangID', 'SanPhamID');

        $reviewedReviews = DanhGia::query()->from('danhgia as dg')

            ->join(
                'donhang as dh',
                'dh.DonHangID',
                '=',
                'dg.DonHangID'
            )

            ->join(
                'sanpham as sp',
                'sp.SanPhamID',
                '=',
                'dg.SanPhamID'
            )

            ->leftJoinSub(
                $firstOrderItems,
                'first_ct',
                function ($join) {
                    $join->on('first_ct.DonHangID', '=', 'dg.DonHangID')
                        ->on('first_ct.SanPhamID', '=', 'dg.SanPhamID');
                }
            )

            ->leftJoin(
                'chitietdonhang as ct',
                'ct.ChiTietDonHangID',
                '=',
                'first_ct.ChiTietDonHangID'
            )

            ->where(
                'dg.NguoiDungID',
                $userId
            )

            ->select(
                'dg.DanhGiaID',

                'dg.DiemDanhGia as SoSao',

                'dg.BinhLuan as NoiDung',

                'dg.TrangThai',

                'dg.NgayTao',

                'dg.SanPhamID',

                'dg.DonHangID',

                'dh.MaDonHang',

                'dh.NgayCapNhat as NgayNhan',

                'sp.TenSanPham',

                'ct.HinhAnh',
            )

            ->orderByDesc(
                'dg.DanhGiaID'
            )

            ->get();


        // ========================================
        // ĐẾM
        // ========================================

        $pendingCount =
            $pendingReviews->count();

        $reviewedCount =
            $reviewedReviews->count();

        if ($search !== '') {
            $needle = Str::lower($search);
            $matches = fn ($item) => str_contains(Str::lower(implode(' ', [
                $item->TenSanPham,
                $item->MaDonHang,
                $item->NoiDung ?? '',
            ])), $needle);

            $pendingReviews = $pendingReviews->filter($matches)->values();
            $reviewedReviews = $reviewedReviews->filter($matches)->values();
        }


        // ========================================
        // USER
        // ========================================

        $user = NguoiDung::query()->from('nguoidung')
            ->where(
                'NguoiDungID',
                $userId
            )
            ->first();


        // ========================================
        // DANH MỤC
        // ========================================

        $danhMucs = DanhMuc::query()
            ->get();


        // ========================================
        // VIEW
        // ========================================

        return view(
            'user.account.reviews',
            [
                'pendingReviews' =>
                    $pendingReviews,

                'reviewedReviews' =>
                    $reviewedReviews,

                'pendingCount' =>
                    $pendingCount,

                'reviewedCount' =>
                    $reviewedCount,

                'search' =>
                    $search,

                'activeReviewTab' =>
                    $activeReviewTab,

                'user' =>
                    $user,

                'danhMucs' =>
                    $danhMucs,
            ]
        );
    }


    /**
     * ========================================
     * LƯU ĐÁNH GIÁ
     * ========================================
     */
    public function store(Request $request)
    {
        // Kiểm tra đăng nhập
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $userId = (int) session('NguoiDungID');


        // ========================================
        // VALIDATE
        // ========================================

        $data = $request->validate(
            [
                'SanPhamID' => [
                    'required',
                    'integer',
                ],

                'DonHangID' => [
                    'required',
                    'integer',
                ],

                'DiemDanhGia' => [
                    'required',
                    'integer',
                    'min:1',
                    'max:5',
                ],

                'BinhLuan' => [
                    'required',
                    'string',
                    'max:500',
                ],
            ],
            [
                'SanPhamID.required' =>
                    'Sản phẩm không hợp lệ.',

                'SanPhamID.integer' =>
                    'Sản phẩm không hợp lệ.',

                'DonHangID.required' =>
                    'Đơn hàng không hợp lệ.',

                'DonHangID.integer' =>
                    'Đơn hàng không hợp lệ.',

                'DiemDanhGia.required' =>
                    'Vui lòng chọn số sao.',

                'DiemDanhGia.integer' =>
                    'Số sao không hợp lệ.',

                'DiemDanhGia.min' =>
                    'Vui lòng chọn từ 1 đến 5 sao.',

                'DiemDanhGia.max' =>
                    'Vui lòng chọn từ 1 đến 5 sao.',

                'BinhLuan.required' =>
                    'Vui lòng nhập bình luận.',

                'BinhLuan.max' =>
                    'Bình luận tối đa 500 ký tự.',
            ]
        );


        // ========================================
        // KIỂM TRA SẢN PHẨM CÓ THUỘC ĐƠN HÀNG
        // CỦA NGƯỜI DÙNG HAY KHÔNG
        // ========================================

        $error = DB::transaction(function () use ($data, $userId) {
            $order = DB::table('donhang')
                ->where('DonHangID', $data['DonHangID'])
                ->where('NguoiDungID', $userId)
                ->where('TrangThai', 'HoanThanh')
                ->lockForUpdate()
                ->first();

            if (!$order) {
                return 'Sản phẩm không thuộc đơn hàng của bạn hoặc đơn hàng chưa hoàn thành.';
            }

            $item = DB::table('chitietdonhang')
                ->where('DonHangID', $order->DonHangID)
                ->where('SanPhamID', $data['SanPhamID'])
                ->orderBy('ChiTietDonHangID')
                ->first(['SanPhamID', 'DonHangID']);

            if (!$item) {
                return 'Sản phẩm không thuộc đơn hàng của bạn hoặc đơn hàng chưa hoàn thành.';
            }

            $alreadyReviewed = DB::table('danhgia')
                ->where('NguoiDungID', $userId)
                ->where('SanPhamID', $item->SanPhamID)
                ->where('DonHangID', $item->DonHangID)
                ->exists();

            if ($alreadyReviewed) {
                return 'Bạn đã đánh giá sản phẩm này rồi.';
            }

            DB::table('danhgia')->insert([
                'DiemDanhGia' => (int) $data['DiemDanhGia'],
                'BinhLuan' => $data['BinhLuan'],
                'TrangThai' => 'HienThi',
                'NgayTao' => now(),
                'NgayCapNhat' => now(),
                'NguoiDungID' => $userId,
                'SanPhamID' => $item->SanPhamID,
                'DonHangID' => $item->DonHangID,
            ]);

            return null;
        });

        if ($error !== null) {
            return back()
                ->withInput()
                ->withErrors(['DiemDanhGia' => $error]);
        }


        // ========================================
        // THÔNG BÁO
        // ========================================

        return redirect()
            ->route('reviews.index')
            ->with(
                'success',
                'Đánh giá sản phẩm đã được gửi thành công.'
            );
    }
}
