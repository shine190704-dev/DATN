<?php

namespace App\Services;

use App\Models\DonHang;
use App\Models\YeuCauDoiTra;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// Gắn nhãn đổi trả lên đơn hàng, ví dụ: Đang đổi hàng, Đã hoàn tiền một phần.
// Chỉ để hiển thị, không đổi trạng thái đơn, không đụng tới kho hay tiền. Admin và khách dùng chung.
class OrderReturnStatusService
{
    // gắn nhãn vào từng đơn và từng sản phẩm trong đơn
    public function attach(Collection $orders, Collection $items): void
    {
        // Lấy các yêu cầu đổi trả của những đơn này, bỏ qua đơn đổi hàng
        $originalIds = $orders->reject(fn ($order) => $order->isExchange())->pluck('DonHangID');
        $returns = $originalIds->isEmpty() ? collect() : DB::table('chitietyeucaudoitra as ct')
            ->join('yeucaudoitra as yc', 'yc.YeuCauDoiTraID', '=', 'ct.YeuCauDoiTraID')
            ->join('chitietdonhang as item', 'item.ChiTietDonHangID', '=', 'ct.ChiTietDonHangID')
            ->whereIn('yc.DonHangID', $originalIds)
            ->whereColumn('item.DonHangID', 'yc.DonHangID')
            ->whereIn('yc.LoaiYeuCau', ['DoiHang', 'TraHang'])
            ->select('ct.ChiTietDonHangID', 'ct.SoLuongDoiTra', 'ct.SoLuongDaNhan', 'yc.LoaiYeuCau', 'yc.TrangThai')
            ->get()->groupBy('ChiTietDonHangID');

        // Gắn nhãn cho từng sản phẩm
        foreach ($items as $item) {
            $item->returnStatuses = $this->itemStatuses($returns->get($item->ChiTietDonHangID, collect()));
        }

        // Gộp nhãn của các sản phẩm thành nhãn của cả đơn
        $itemsByOrder = $items->groupBy('DonHangID');
        foreach ($orders as $order) {
            $orderItems = $itemsByOrder->get($order->DonHangID, collect());
            $totalQuantity = (int) $orderItems->sum('SoLuong');
            $order->returnStatuses = $orderItems->flatMap(fn ($item) => $item->returnStatuses)
                ->groupBy('label')->map(function ($statuses) use ($totalQuantity) {
                    $summary = $statuses->first();
                    $summary['quantity'] = (int) $statuses->sum('quantity');
                    // Mua 3 mà chỉ trả 1 thì thêm chữ "một phần"
                    if ($summary['quantity'] < $totalQuantity) {
                        $summary['label'] .= ' một phần';
                    }
                    return $summary;
                })->values()->all();
        }
    }

    // Tìm các đơn đã hoàn tiền, dùng cho ô thống kê và bộ lọc của admin
    public function refundedOrderIds(): Builder
    {
        return DB::table('chitietyeucaudoitra as ct')
            ->join('yeucaudoitra as yc', 'yc.YeuCauDoiTraID', '=', 'ct.YeuCauDoiTraID')
            ->join('chitietdonhang as item', 'item.ChiTietDonHangID', '=', 'ct.ChiTietDonHangID')
            ->whereColumn('item.DonHangID', 'yc.DonHangID')
            ->where('yc.LoaiYeuCau', 'TraHang')
            ->whereIn('yc.TrangThai', YeuCauDoiTra::STATUS_VALUES[YeuCauDoiTra::STATUS_COMPLETED])
            ->where('ct.SoLuongDaNhan', '>', 0)
            ->select('yc.DonHangID');
    }

    // Lấy nhãn "Đã hoàn tiền" cho danh sách đơn của admin, chưa hoàn tiền thì trả về null
    public function refundLabel(DonHang $order): ?string
    {
        $refunded = collect($order->returnStatuses)
            ->first(fn ($status) => str_starts_with($status['label'], 'Đã hoàn tiền'));

        return $refunded['label'] ?? null;
    }

    // Tạo nhãn cho một sản phẩm: "Đang" hoặc "Đã" + "đổi hàng" hoặc "hoàn tiền"
    private function itemStatuses(Collection $returns): array
    {
        return $returns->map(function ($line) {
            $status = YeuCauDoiTra::canonicalStatus($line->TrangThai);
            // Yêu cầu chờ xử lý, bị từ chối hoặc đã hủy thì không hiện nhãn
            if (!in_array($status, [YeuCauDoiTra::STATUS_APPROVED, YeuCauDoiTra::STATUS_RECEIVED, YeuCauDoiTra::STATUS_COMPLETED], true)) {
                return null;
            }

            $completed = $status === YeuCauDoiTra::STATUS_COMPLETED;
            // Chưa nhận hàng thì lấy số khách yêu cầu, đã nhận thì lấy số thực nhận
            $quantity = (int) ($status === YeuCauDoiTra::STATUS_APPROVED ? $line->SoLuongDoiTra : $line->SoLuongDaNhan);
            if ($quantity <= 0) {
                return null;
            }

            return [
                'label' => ($completed ? 'Đã ' : 'Đang ') . ($line->LoaiYeuCau === 'DoiHang' ? 'đổi hàng' : 'hoàn tiền'),
                'quantity' => $quantity,
                'completed' => $completed,
            ];
        })->filter()->groupBy('label')->map(function ($statuses) {
            return array_replace($statuses->first(), ['quantity' => (int) $statuses->sum('quantity')]);
        })->values()->all();
    }
}
