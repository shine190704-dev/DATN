<?php

namespace App\Services;

use App\Models\YeuCauDoiTra;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OrderReturnStatusService
{
    // Chỉ dựng thông tin hiển thị; trạng thái giao hàng và lịch sử mua vẫn thuộc đơn gốc.
    public function attach(Collection $orders, Collection $items): void
    {
        $originalIds = $orders->reject(fn ($order) => $order->isExchange())->pluck('DonHangID');
        $returns = $originalIds->isEmpty() ? collect() : DB::table('chitietyeucaudoitra as ct')
            ->join('yeucaudoitra as yc', 'yc.YeuCauDoiTraID', '=', 'ct.YeuCauDoiTraID')
            ->join('chitietdonhang as item', 'item.ChiTietDonHangID', '=', 'ct.ChiTietDonHangID')
            ->whereIn('yc.DonHangID', $originalIds)
            ->whereColumn('item.DonHangID', 'yc.DonHangID')
            ->whereIn('yc.LoaiYeuCau', ['DoiHang', 'TraHang'])
            ->select('ct.ChiTietDonHangID', 'ct.SoLuongDoiTra', 'ct.SoLuongDaNhan', 'yc.LoaiYeuCau', 'yc.TrangThai')
            ->get()->groupBy('ChiTietDonHangID');

        foreach ($items as $item) {
            $item->returnStatuses = $this->itemStatuses($returns->get($item->ChiTietDonHangID, collect()));
        }

        $itemsByOrder = $items->groupBy('DonHangID');
        foreach ($orders as $order) {
            $orderItems = $itemsByOrder->get($order->DonHangID, collect());
            $totalQuantity = (int) $orderItems->sum('SoLuong');
            $order->returnStatuses = $orderItems->flatMap(fn ($item) => $item->returnStatuses)
                ->groupBy('label')->map(function ($statuses) use ($totalQuantity) {
                    $summary = $statuses->first();
                    $summary['quantity'] = (int) $statuses->sum('quantity');
                    if ($summary['quantity'] < $totalQuantity) {
                        $summary['label'] .= ' một phần';
                    }
                    return $summary;
                })->values()->all();
        }
    }

    private function itemStatuses(Collection $returns): array
    {
        return $returns->map(function ($line) {
            $status = YeuCauDoiTra::canonicalStatus($line->TrangThai);
            if (!in_array($status, [YeuCauDoiTra::STATUS_APPROVED, YeuCauDoiTra::STATUS_RECEIVED, YeuCauDoiTra::STATUS_COMPLETED], true)) {
                return null;
            }

            $completed = $status === YeuCauDoiTra::STATUS_COMPLETED;
            // Khi đã nhận hàng trả về, dùng số lượng thực nhận, không dùng số khách đề nghị.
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
