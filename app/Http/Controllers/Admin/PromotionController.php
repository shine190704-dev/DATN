<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MaGiamGia;
use App\Models\CapMaGiamGia;
use App\Models\SanPham;
use App\Services\SystemLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class PromotionController extends Controller
{
    private const STATUS_FILTERS = [
        '' => 'Tất cả trạng thái',
        'active' => 'Đang hoạt động',
        'upcoming' => 'Sắp diễn ra',
        'expired' => 'Hết hạn',
        'exhausted' => 'Hết lượt nhận',
        'paused' => 'Tạm dừng',
    ];

    private const STATUS_PRESENTATION = [
        'active' => ['label' => 'Đang hoạt động', 'class' => 'promotion-status-active'],
        'upcoming' => ['label' => 'Sắp diễn ra', 'class' => 'promotion-status-upcoming'],
        'expired' => ['label' => 'Hết hạn', 'class' => 'promotion-status-expired'],
        'exhausted' => ['label' => 'Hết lượt nhận', 'class' => 'promotion-status-exhausted'],
        'paused' => ['label' => 'Tạm dừng', 'class' => 'promotion-status-paused'],
    ];

/**
 * Kiểm tra vai trò Admin trong session nếu hàm được gọi.
 * Hiện các action chưa gọi hàm này. Việc khóa mục trên menu chỉ điều khiển giao diện.
 */
private function authorizeAdmin()
{
    abort_unless(
        session('AdminVaiTro') === 'Admin',
        403,
        'Bạn không có quyền truy cập chức năng này.'
    );
}

    /**
     * Hiển thị danh sách mã khuyến mãi và tìm kiếm.
     */
    public function index(Request $request)
    {
        $keyword = trim($request->input('search', ''));
        $status = $request->input('status', '');
        $status = is_string($status) && array_key_exists($status, self::STATUS_FILTERS)
            ? $status
            : '';

        $allPromotions = MaGiamGia::query()
            ->orderByDesc('MaGiamGiaID')
            ->get();

        // Đếm số lượt mã đã được cấp và số lượt đã sử dụng.
        $promotionStats = CapMaGiamGia::query()
            ->selectRaw('MaGiamGiaID, COUNT(*) as LuotNhan')
            ->selectRaw('SUM(CASE WHEN DaSuDung = 1 THEN 1 ELSE 0 END) as LuotDaDung')
            ->groupBy('MaGiamGiaID')
            ->get()
            ->keyBy('MaGiamGiaID');

        $today = now()->toDateString();
        $promotionStatuses = $allPromotions->mapWithKeys(function ($promotion) use ($promotionStats, $today) {
            $stats = $promotionStats->get($promotion->MaGiamGiaID);
            $issued = (int) ($stats->LuotNhan ?? 0);
            $start = Carbon::parse($promotion->NgayBatDau)->toDateString();
            $end = Carbon::parse($promotion->NgayHetHan)->toDateString();

            $key = match (true) {
                $promotion->TrangThai !== 'HoatDong' => 'paused',
                $today < $start => 'upcoming',
                $today > $end => 'expired',
                $issued >= (int) $promotion->SoLuongPhatHanh => 'exhausted',
                default => 'active',
            };

            return [$promotion->MaGiamGiaID => [
                'key' => $key,
                ...self::STATUS_PRESENTATION[$key],
            ]];
        });

        $promotions = $allPromotions->filter(function ($promotion) use ($keyword, $status, $promotionStatuses) {
            $matchesKeyword = $keyword === ''
                || str_contains(mb_strtolower((string) $promotion->MaCode), mb_strtolower($keyword))
                || (ctype_digit($keyword) && (int) $promotion->MaGiamGiaID === (int) $keyword);

            return $matchesKeyword
                && ($status === '' || $promotionStatuses[$promotion->MaGiamGiaID]['key'] === $status);
        })->values();

        $statistics = [
            'total' => $allPromotions->count(),
            'active' => $promotionStatuses->where('key', 'active')->count(),
            'used' => (int) $promotionStats->sum('LuotDaDung'),
        ];
        $statusFilters = self::STATUS_FILTERS;

        return view('admin.promotion', compact(
            'promotions',
            'promotionStats',
            'promotionStatuses',
            'statusFilters',
            'status',
            'statistics',
            'keyword'
        ));
    }

    /**
     * Thêm mã khuyến mãi.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'MaCode' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9_-]+$/',
                'unique:magiamgia,MaCode',
            ],
            'GiaTriGiam' => [
                'required',
                'numeric',
                'min:1',
                'max:100',
            ],
            'GiaTriDonHangToiThieu' => [
                'required',
                'numeric',
                'min:0',
            ],
            'NgayBatDau' => [
                'required',
                'date_format:Y-m-d',
            ],
            'NgayHetHan' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:NgayBatDau',
            ],
            'SoLuongPhatHanh' => [
                'required',
                'integer',
                'min:1',
            ],
            'TrangThai' => [
                'required',
                Rule::in(['HoatDong', 'TamAn', 'TamDung']),
            ],
        ], [
            'MaCode.required' => 'Vui lòng nhập mã khuyến mãi.',
            'MaCode.unique' => 'Mã khuyến mãi đã tồn tại.',
            'MaCode.regex' => 'Mã chỉ được chứa chữ cái, chữ số, dấu gạch ngang hoặc gạch dưới.',
            'GiaTriGiam.required' => 'Vui lòng nhập phần trăm giảm giá.',
            'GiaTriGiam.min' => 'Phần trăm giảm giá phải lớn hơn 0.',
            'GiaTriGiam.max' => 'Phần trăm giảm giá không được vượt quá 100%.',
            'GiaTriDonHangToiThieu.required' => 'Vui lòng nhập giá trị đơn hàng tối thiểu.',
            'NgayBatDau.required' => 'Vui lòng chọn ngày bắt đầu.',
            'NgayHetHan.required' => 'Vui lòng chọn ngày kết thúc.',
            'NgayHetHan.after_or_equal' => 'Ngày kết thúc phải bằng hoặc sau ngày bắt đầu.',
            'SoLuongPhatHanh.required' => 'Vui lòng nhập số lượng phát hành.',
            'SoLuongPhatHanh.min' => 'Số lượng phát hành phải lớn hơn 0.',
            'TrangThai.required' => 'Vui lòng chọn trạng thái.',
            'TrangThai.in' => 'Trạng thái không hợp lệ.',
        ]);

        $validated['MaCode'] = strtoupper(trim($validated['MaCode']));
        $validated['NgayBatDau'] = Carbon::createFromFormat(
            'Y-m-d',
            $validated['NgayBatDau']
        )->startOfDay()->toDateTimeString();
        $validated['NgayHetHan'] = Carbon::createFromFormat(
            'Y-m-d',
            $validated['NgayHetHan']
        )->endOfDay()->toDateTimeString();
        $validated['LoaiGiamGia'] = 'PhanTram';
        $validated['SoLuongDaCap'] = 0;

        $promotion = MaGiamGia::create($validated);
        SystemLogService::ghiNhatKy(
            'KhuyenMai', 'Them', "KhuyenMai #{$promotion->getKey()}",
            "Thêm mã khuyến mãi {$promotion->MaCode}.", null,
            (int) $promotion->getKey(), 'magiamgia', null, $promotion->getAttributes()
        );

        return redirect()
            ->route('admin.promotion.index')
            ->with('success', 'Tạo mã khuyến mãi thành công.');
    }

    /**
     * Cập nhật mã khuyến mãi.
     */
    public function update(Request $request, int $id)
    {
        $promotion = MaGiamGia::findOrFail($id);

        $validated = $request->validate([
            'MaCode' => [
                'required',
                'string',
                'max:50',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('magiamgia', 'MaCode')
                    ->ignore($promotion->MaGiamGiaID, 'MaGiamGiaID'),
            ],
            'GiaTriGiam' => [
                'required',
                'numeric',
                'min:1',
                'max:100',
            ],
            'GiaTriDonHangToiThieu' => [
                'required',
                'numeric',
                'min:0',
            ],
            'NgayBatDau' => [
                'required',
                'date_format:Y-m-d',
            ],
            'NgayHetHan' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:NgayBatDau',
            ],
            'SoLuongPhatHanh' => [
                'required',
                'integer',
                'min:1',
            ],
            'TrangThai' => [
                'required',
                Rule::in(['HoatDong', 'TamAn', 'TamDung']),
            ],
        ], [
            'MaCode.required' => 'Vui lòng nhập mã khuyến mãi.',
            'MaCode.unique' => 'Mã khuyến mãi đã tồn tại.',
            'MaCode.regex' => 'Mã chỉ được chứa chữ cái, chữ số, dấu gạch ngang hoặc gạch dưới.',
            'GiaTriGiam.min' => 'Phần trăm giảm giá phải lớn hơn 0.',
            'GiaTriGiam.max' => 'Phần trăm giảm giá không được vượt quá 100%.',
            'NgayHetHan.after_or_equal' => 'Ngày kết thúc phải bằng hoặc sau ngày bắt đầu.',
            'SoLuongPhatHanh.min' => 'Số lượng phát hành phải lớn hơn 0.',
            'TrangThai.in' => 'Trạng thái không hợp lệ.',
        ]);

        // Không cho giảm số lượng phát hành thấp hơn số mã đã cấp.
        if (
            (int) $validated['SoLuongPhatHanh']
            < (int) $promotion->SoLuongDaCap
        ) {
            return back()
                ->withInput()
                ->withErrors([
                    'SoLuongPhatHanh' =>
                        'Số lượng phát hành không được nhỏ hơn số mã đã cấp.',
                ]);
        }

        $validated['MaCode'] = strtoupper(trim($validated['MaCode']));
        $validated['NgayBatDau'] = Carbon::createFromFormat(
            'Y-m-d',
            $validated['NgayBatDau']
        )->startOfDay()->toDateTimeString();
        $validated['NgayHetHan'] = Carbon::createFromFormat(
            'Y-m-d',
            $validated['NgayHetHan']
        )->endOfDay()->toDateTimeString();
        $validated['LoaiGiamGia'] = 'PhanTram';

        $before = $promotion->getAttributes();
        $promotion->update($validated);
        $after = $promotion->getAttributes();
        if (SystemLogService::snapshot('magiamgia', $before) !== SystemLogService::snapshot('magiamgia', $after)) {
            SystemLogService::ghiNhatKy(
                'KhuyenMai', 'CapNhat', "KhuyenMai #{$promotion->getKey()}",
                "Cập nhật mã khuyến mãi {$promotion->MaCode}.", null,
                (int) $promotion->getKey(), 'magiamgia', $before, $after
            );
        }

        return redirect()
            ->route('admin.promotion.index')
            ->with('success', 'Cập nhật mã khuyến mãi thành công.');
    }

    /**
     * Xóa mã khuyến mãi chưa được cấp cho khách hàng.
     */
    public function destroy(int $id)
    {
        $promotion = MaGiamGia::findOrFail($id);

        $hasBeenIssued = CapMaGiamGia::where(
            'MaGiamGiaID',
            $promotion->MaGiamGiaID
        )->exists();

        if ($hasBeenIssued) {
            return redirect()
                ->route('admin.promotion.index')
                ->with(
                    'error',
                    'Mã đã được cấp cho khách hàng nên không thể xóa.'
                );
        }

        $before = $promotion->getAttributes();
        $promotion->delete();
        SystemLogService::ghiNhatKy(
            'KhuyenMai', 'Xoa', "KhuyenMai #{$id}", "Xóa mã khuyến mãi #{$id}.",
            null, $id, 'magiamgia', $before, null
        );

        return redirect()
            ->route('admin.promotion.index')
            ->with('success', 'Xóa mã khuyến mãi thành công.');
    }
}
