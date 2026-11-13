<?php

namespace App\Services;


use App\Models\DonHang;
use App\Models\NhatKyHeThong;
use Illuminate\Support\Facades\DB;

class OrderStatusService
{
    public function change(
        int $donHangID,
        string $newStatus,
        string $actor,
        ?string $note = null,
        ?int $nguoiDungID = null
    ): bool {
        return DB::transaction(function () use (
            $donHangID,
            $newStatus,
            $actor,
            $note,
            $nguoiDungID
        ) {
            $order = DonHang::query()->from('DonHang')
                ->where('DonHangID', $donHangID)
                ->lockForUpdate()
                ->first();

            if (!$order) {
                return false;
            }

            if ($actor === 'khach_hang') {
                if (
                    $nguoiDungID === null ||
                    (int) $order->NguoiDungID !== $nguoiDungID
                ) {
                    return false;
                }

                if ($newStatus === 'DaHuy' && !in_array($order->TrangThai, [
                    'MoiTao',
                    'ChoXacNhan',
                    'Chờ xác nhận',
                ], true)) {
                    return false;
                }

                if ($newStatus === 'HoanThanh' && !in_array($order->TrangThai, [
                    'DaGiao',
                    'Đã giao',
                    'DangGiao',
                    'DangGiaoHang',
                    'Đang giao hàng',
                ], true)) {
                    return false;
                }
            }

            $updates = [
                'TrangThai' => $newStatus,
                'NgayCapNhat' => now(),
            ];

            if (
                $actor === 'khach_hang' &&
                $newStatus === 'HoanThanh' &&
                strtolower(trim((string) $order->PhuongThucThanhToan)) === 'cod' &&
                in_array($order->TrangThaiThanhToan, [
                    'ChuaThanhToan',
                    'Chưa thanh toán',
                ], true)
            ) {
                $updates['TrangThaiThanhToan'] = 'DaThanhToan';
                $updates['ThoiGianThanhToan'] = now();
            }

            DonHang::query()->from('DonHang')
                ->where('DonHangID', $donHangID)
                ->update($updates);

            if (DB::getSchemaBuilder()->hasTable('NhatKyHeThong')) {
                NhatKyHeThong::query()->from('NhatKyHeThong')->insert([
                    'PhanHe' => 'DonHang',
                    'HanhDong' => $newStatus,
                    'DoiTuong' => 'DonHangID: ' . $donHangID,
                    'MoTa' => $note ?? 'Thay đổi trạng thái đơn hàng',
                    'NgayTao' => now(),
                    'NguoiThaoTacID' => $nguoiDungID,
                ]);
            }

            return true;
        });
    }
}
