<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MaGiamGia;
use App\Models\CapMaGiamGia;
use App\Services\SystemLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class PromotionController extends Controller
{
    private const STATUSES = [
        'active' => 'Đang hoạt động',
        'upcoming' => 'Sắp diễn ra',
        'expired' => 'Hết hạn',
        'exhausted' => 'Hết lượt nhận',
        'paused' => 'Tạm dừng',
    ];

    /**
     * Hiển thị danh sách mã khuyến mãi và tìm kiếm.
     */
    public function index(Request $request)
    {
        $keyword = trim($request->input('search', ''));
        $statusFilters = ['' => 'Tất cả trạng thái'] + self::STATUSES;
        $status = $request->input('status', '');
        $status = is_string($status) && isset($statusFilters[$status]) ? $status : '';

        $allPromotions = MaGiamGia::orderByDesc('MaGiamGiaID')->get();

        // Đếm số lượt mã đã được cấp và số lượt đã sử dụng.
        $promotionStats = CapMaGiamGia::query()
            ->selectRaw('MaGiamGiaID, COUNT(*) as LuotNhan, SUM(DaSuDung) as LuotDaDung')
            ->groupBy('MaGiamGiaID')
            ->get()
            ->keyBy('MaGiamGiaID');

        // Trạng thái của từng mã, ví dụ: [5 => 'active', 4 => 'expired'].
        $promotionStatuses = $allPromotions->mapWithKeys(fn ($promotion) => [
            $promotion->MaGiamGiaID => $this->statusOf(
                $promotion,
                (int) $promotionStats->get($promotion->MaGiamGiaID)?->LuotNhan
            ),
        ]);

        $promotions = $allPromotions
            ->when($keyword !== '', fn ($list) => $list->filter(
                fn ($promotion) => mb_stripos($promotion->MaCode, $keyword) !== false
                    || (ctype_digit($keyword) && $promotion->MaGiamGiaID === (int) $keyword)
            ))
            ->when($status !== '', fn ($list) => $list->filter(
                fn ($promotion) => $promotionStatuses[$promotion->MaGiamGiaID] === $status
            ))
            ->values();

        $statistics = [
            'total' => $allPromotions->count(),
            'active' => $promotionStatuses->filter(fn ($key) => $key === 'active')->count(),
            'used' => (int) $promotionStats->sum('LuotDaDung'),
        ];

        return view('admin.promotion', compact(
            'promotions', 'promotionStats', 'promotionStatuses', 'statusFilters', 'status', 'statistics', 'keyword'
        ));
    }

    /**
     * Thêm mã khuyến mãi.
     */
    public function store(Request $request)
    {
        $promotion = MaGiamGia::create($this->promotionData($request) + ['SoLuongDaCap' => 0]);

        SystemLogService::ghiNhatKy(
            'KhuyenMai', 'Them', "KhuyenMai #{$promotion->getKey()}",
            "Thêm mã khuyến mãi {$promotion->MaCode}.", null,
            (int) $promotion->getKey(), 'magiamgia', null, $promotion->getAttributes()
        );

        return $this->backToList('success', 'Tạo mã khuyến mãi thành công.');
    }

    /**
     * Cập nhật mã khuyến mãi.
     */
    public function update(Request $request, int $id)
    {
        $promotion = MaGiamGia::findOrFail($id);
        $data = $this->promotionData($request, $promotion);

        // Không cho giảm số lượng phát hành thấp hơn số mã đã cấp.
        if ((int) $data['SoLuongPhatHanh'] < (int) $promotion->SoLuongDaCap) {
            return back()->withInput()->withErrors([
                'SoLuongPhatHanh' => 'Số lượng phát hành không được nhỏ hơn số mã đã cấp.',
            ]);
        }

        $before = $promotion->getAttributes();
        $promotion->update($data);

        // Chỉ ghi nhật ký khi có thông tin thật sự thay đổi.
        if ($promotion->wasChanged()) {
            SystemLogService::ghiNhatKy(
                'KhuyenMai', 'CapNhat', "KhuyenMai #{$id}",
                "Cập nhật mã khuyến mãi {$promotion->MaCode}.", null,
                $id, 'magiamgia', $before, $promotion->getAttributes()
            );
        }

        return $this->backToList('success', 'Cập nhật mã khuyến mãi thành công.');
    }

    /**
     * Xóa mã khuyến mãi chưa được cấp cho khách hàng.
     */
    public function destroy(int $id)
    {
        $promotion = MaGiamGia::findOrFail($id);

        if (CapMaGiamGia::where('MaGiamGiaID', $id)->exists()) {
            return $this->backToList('error', 'Mã đã được cấp cho khách hàng nên không thể xóa.');
        }

        $before = $promotion->getAttributes();
        $promotion->delete();
        SystemLogService::ghiNhatKy(
            'KhuyenMai', 'Xoa', "KhuyenMai #{$id}", "Xóa mã khuyến mãi #{$id}.",
            null, $id, 'magiamgia', $before, null
        );

        return $this->backToList('success', 'Xóa mã khuyến mãi thành công.');
    }

    /**
     * Xác định trạng thái hiện tại của mã.
     */
    private function statusOf(MaGiamGia $promotion, int $issued): string
    {
        $today = now()->toDateString();

        return match (true) {
            $promotion->TrangThai !== 'HoatDong' => 'paused',
            $today < Carbon::parse($promotion->NgayBatDau)->toDateString() => 'upcoming',
            $today > Carbon::parse($promotion->NgayHetHan)->toDateString() => 'expired',
            $issued >= (int) $promotion->SoLuongPhatHanh => 'exhausted',
            default => 'active',
        };
    }

    /**
     * Kiểm tra và chuẩn bị dữ liệu, dùng chung cho thêm và sửa.
     */
    private function promotionData(Request $request, ?MaGiamGia $promotion = null): array
    {
        $data = $request->validate([
            // Khi sửa, bỏ qua chính mã đang sửa để không bị báo trùng.
            'MaCode' => [
                'required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('magiamgia', 'MaCode')->ignore($promotion?->MaGiamGiaID, 'MaGiamGiaID'),
            ],
            'GiaTriGiam' => 'required|numeric|min:1|max:100',
            'GiaTriDonHangToiThieu' => 'required|numeric|min:0',
            'NgayBatDau' => 'required|date_format:Y-m-d',
            'NgayHetHan' => 'required|date_format:Y-m-d|after_or_equal:NgayBatDau',
            'SoLuongPhatHanh' => 'required|integer|min:1',
            'TrangThai' => 'required|in:HoatDong,TamAn,TamDung',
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

        // Mã luôn viết hoa, áp dụng từ đầu ngày bắt đầu đến hết ngày kết thúc.
        return array_replace($data, [
            'MaCode' => strtoupper($data['MaCode']),
            'NgayBatDau' => $data['NgayBatDau'].' 00:00:00',
            'NgayHetHan' => $data['NgayHetHan'].' 23:59:59',
            'LoaiGiamGia' => 'PhanTram',
        ]);
    }

    private function backToList(string $type, string $message)
    {
        return redirect()->route('admin.promotion.index')->with($type, $message);
    }
}
