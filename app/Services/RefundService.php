<?php

namespace App\Services;

use App\Models\BienThe;
use App\Models\ChiTietYeuCauDoiTra;
use App\Models\DonHang;
use App\Models\YeuCauDoiTra;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

// Xử lý nghiệp vụ đổi trả bên admin: danh sách, chi tiết, duyệt, từ chối, nhận hàng và hoàn tiền.
// Phần tính tồn kho để đổi, tiền hoàn và số đã bán nằm ở ReturnWorkflow vì trang đơn hàng cũng dùng.
class RefundService
{
    public const STATUS_TABS = [
        'pending' => YeuCauDoiTra::STATUS_PENDING,
        'approved' => YeuCauDoiTra::STATUS_APPROVED,
        'received' => YeuCauDoiTra::STATUS_RECEIVED,
        'completed' => YeuCauDoiTra::STATUS_COMPLETED,
        'rejected' => YeuCauDoiTra::STATUS_REJECTED,
    ];
    public const REQUEST_TYPES = ['DoiHang' => 'Đổi hàng', 'TraHang' => 'Trả hàng hoàn tiền'];
    private const STOCK_SHORTAGE_NOTE = 'Chuyển sang hoàn tiền do không đủ tồn kho để đổi hàng.';

    public function __construct(private ReturnWorkflow $workflow) {}

    // =========================================
    // 1. DANH SÁCH YÊU CẦU ĐỔI TRẢ
    // =========================================
    public function list(string $status, string $type, string $keyword): array
    {
        $query = $this->refundQuery()
            ->whereNotIn('yc.TrangThai', YeuCauDoiTra::STATUS_VALUES[YeuCauDoiTra::STATUS_CANCELED]);

        // Thống kê cùng phạm vi với tab Tất cả, không phụ thuộc bộ lọc danh sách.
        $statistics = $this->statistics($query);

        if ($type !== 'all') {
            $query->where('yc.LoaiYeuCau', $type);
        }
        if ($keyword !== '') {
            $this->search($query, $keyword);
        }

        // Số trên mỗi tab áp dụng cùng từ khóa và loại yêu cầu.
        $totals = (clone $query)->select('yc.TrangThai')
            ->selectRaw('COUNT(*) as total')
            ->groupBy('yc.TrangThai')
            ->pluck('total', 'TrangThai');
        $counts = ['all' => $totals->sum()];
        $statusClasses = [];
        foreach (self::STATUS_TABS as $tab => $code) {
            $statuses = YeuCauDoiTra::STATUS_VALUES[$code];
            $counts[$tab] = $totals->only($statuses)->sum();
            $statusClasses += array_fill_keys($statuses, $tab);
        }

        if ($status !== 'all') {
            $query->whereIn('yc.TrangThai', YeuCauDoiTra::STATUS_VALUES[self::STATUS_TABS[$status]]);
        }

        $refunds = $query
            ->orderByDesc('yc.NgayYeuCau')
            ->orderByDesc('yc.YeuCauDoiTraID')
            ->paginate(10);

        return compact('refunds', 'counts', 'statistics', 'statusClasses');
    }

    private function statistics(Builder $query): array
    {
        $byType = (clone $query)->select('yc.LoaiYeuCau')
            ->selectRaw('COUNT(*) as total')->groupBy('yc.LoaiYeuCau')->pluck('total', 'LoaiYeuCau');

        return [
            'total' => $byType->sum(),
            'exchange' => $byType->get('DoiHang', 0),
            'return' => $byType->get('TraHang', 0),
            'refunded' => (int) (clone $query)->where('yc.LoaiYeuCau', 'TraHang')
                ->where('yc.TrangThai', YeuCauDoiTra::STATUS_COMPLETED)
                ->whereNotNull('yc.NgayHoanTat')->sum('yc.SoTienHoan'),
        ];
    }

    private function search(Builder $query, string $keyword): void
    {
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
                $q->orWhere('yc.YeuCauDoiTraID', (int) $matches[1]);
            }
        });
    }

    private function refundQuery(): Builder
    {
        return YeuCauDoiTra::query()->from('yeucaudoitra as yc')
            ->leftJoin('donhang as dh', 'yc.DonHangID', '=', 'dh.DonHangID')
            ->leftJoin('nguoidung as nd', 'yc.NguoiDungID', '=', 'nd.NguoiDungID')
            ->with(['chiTiets' => fn ($lines) => $lines->with('chiTietDonHang')->orderBy('ChiTietYeuCauDoiTraID')])
            ->select([
                'yc.*', 'dh.MaDonHang', 'dh.TenNguoiNhan', 'dh.SoDienThoaiNguoiNhan',
                'dh.DiaChiNhanHang', 'dh.TongTien', 'dh.PhuongThucThanhToan', 'dh.TrangThaiThanhToan',
                'nd.Ho', 'nd.Ten', 'nd.Email',
            ]);
    }

    // =========================================
    // 2. CHI TIẾT YÊU CẦU ĐỔI TRẢ (POPUP)
    // =========================================
    public function details(int $id): ?array
    {
        $hasReplacementLink = DonHang::hasReplacementLink();
        $refund = $this->refundQuery()
            ->when($hasReplacementLink, fn ($query) => $query->with('donThayTheHieuLuc'))
            ->leftJoin('nguoidung as nv', 'yc.NguoiXuLyID', '=', 'nv.NguoiDungID')
            ->addSelect('nv.Ho as HoNguoiXuLy', 'nv.Ten as TenNguoiXuLy')
            ->where('yc.YeuCauDoiTraID', $id)
            ->first();
        if (!$refund) {
            return null;
        }

        $this->addLabels($refund);
        $replacement = $hasReplacementLink ? $refund->donThayTheHieuLuc : null;
        [$approvalStock, $receivedStock, $amounts] = $this->addActions($refund, $replacement);

        $refund->ReplacementCode = $replacement?->MaDonHang;
        $refund->ReplacementUrl = $replacement ? route('admin.order.index', ['don_hang' => $replacement->getKey()]) : null;
        // doi_hang mở sẵn popup tạo đơn và chọn yêu cầu này. Đơn chỉ được lưu sau khi gửi form.
        $refund->ReplacementCreateUrl = $refund->CanCreateReplacement ? route('admin.order.index', ['doi_hang' => $refund->getKey()]) : null;
        $refund->RefundQuote = $refund->CanCompleteReturn ? array_sum($amounts) : null;

        $items = $refund->chiTiets->map(fn (ChiTietYeuCauDoiTra $line) => $this->lineData($line, $refund) + [
            'TonKhoDoiHang' => $receivedStock[$line->getKey()] ?? null,
            'TonKhoChapThuan' => $approvalStock[$line->getKey()] ?? null,
            'TienHoanDuKien' => $amounts[$line->getKey()] ?? null,
        ]);

        return $refund->attributesToArray() + ['ChiTiets' => $items];
    }

    // Mã yêu cầu, tên khách, người xử lý và tên trạng thái để hiển thị.
    private function addLabels(YeuCauDoiTra $refund): void
    {
        $status = YeuCauDoiTra::canonicalStatus($refund->TrangThai);

        $refund->MaYeuCau = $this->workflow->code($refund);
        $refund->TenKhachHang = trim(($refund->Ho ?? '') . ' ' . ($refund->Ten ?? ''));
        $refund->TenNguoiXuLy = trim(($refund->HoNguoiXuLy ?? '') . ' ' . ($refund->TenNguoiXuLy ?? ''));
        $refund->LoaiYeuCauLabel = self::REQUEST_TYPES[$refund->LoaiYeuCau] ?? $refund->LoaiYeuCau;
        $refund->TrangThaiChuan = $status;
        $refund->TrangThaiLabel = YeuCauDoiTra::STATUS_LABELS[$status] ?? $refund->TrangThai;
    }

    // Gắn các cờ Can... để giao diện biết cần hiện nút nào.
    private function addActions(YeuCauDoiTra $refund, ?DonHang $replacement): array
    {
        $exchange = $refund->LoaiYeuCau === 'DoiHang';
        $pending = $refund->TrangThaiChuan === YeuCauDoiTra::STATUS_PENDING;
        // Chỉ chuẩn bị thao tác tiếp theo sau khi đã nhận hàng và chưa có đơn thay thế còn hiệu lực.
        $readyToFinish = $refund->TrangThaiChuan === YeuCauDoiTra::STATUS_RECEIVED && !$replacement;
        $receivedLines = $refund->chiTiets->filter(fn ($line) => $line->SoLuongDaNhan > 0);

        $approvalStock = $exchange && $pending
            ? $this->workflow->stockForExchange($refund, $refund->chiTiets, 'SoLuongDoiTra') : [];
        $receivedStock = $exchange && $readyToFinish
            ? $this->workflow->stockForExchange($refund, $receivedLines, 'SoLuongDaNhan') : [];

        $refund->CanProcess = $pending;
        $refund->CanReceive = $refund->TrangThaiChuan === YeuCauDoiTra::STATUS_APPROVED
            && $refund->chiTiets->isNotEmpty()
            && $refund->chiTiets->every(fn (ChiTietYeuCauDoiTra $line) => $this->belongsToOrder($line, $refund));
        $refund->CanApprove = $pending && (!$exchange || $this->workflow->hasEnoughStock($approvalStock));
        $refund->CanConvert = !$replacement && $this->workflow->hasStockShortage($approvalStock + $receivedStock);
        $refund->CanCreateReplacement = false;
        $refund->CanCompleteReturn = false;
        $refund->SettlementError = null;
        $amounts = [];

        if ($exchange && $pending && !$refund->CanApprove && !$refund->CanConvert) {
            $refund->SettlementError = 'Chưa xác định được tồn kho của biến thể gốc.';
        }
        if ($readyToFinish) {
            try {
                $original = DonHang::query()->findOrFail($refund->DonHangID);
                $this->workflow->verifyReceived($original, $refund, $receivedLines);
                if ($exchange) {
                    $this->checkCanReplace($refund, $receivedStock);
                } elseif ($refund->LoaiYeuCau === 'TraHang') {
                    $this->checkPaid($original);
                    $amounts = $this->workflow->quote($original, $receivedLines);
                    $refund->CanCompleteReturn = true;
                }
            } catch (ValidationException $e) {
                $refund->SettlementError = $e->getMessage();
            }
        }

        return [$approvalStock, $receivedStock, $amounts];
    }

    private function checkCanReplace(YeuCauDoiTra $refund, array $stock): void
    {
        if ($this->workflow->hasEnoughStock($stock)) {
            $refund->CanCreateReplacement = DonHang::supportsReplacement();
            if (!$refund->CanCreateReplacement) {
                $this->workflow->invalid('Cần áp dụng cấu trúc đơn thay thế trước khi tạo đơn đổi hàng.');
            }
        } elseif (!$refund->CanConvert) {
            $this->workflow->invalid('Chưa xác định được tồn kho của biến thể gốc.');
        }
    }

    private function lineData(ChiTietYeuCauDoiTra $line, YeuCauDoiTra $refund): array
    {
        $item = $this->belongsToOrder($line, $refund) ? $line->chiTietDonHang : null;

        return [
            'ChiTietYeuCauDoiTraID' => $line->ChiTietYeuCauDoiTraID,
            'ChiTietDonHangID' => $line->ChiTietDonHangID,
            'TenSanPham' => $item?->TenSanPham,
            'HinhAnh' => $item?->HinhAnh ? asset('images/' . $item->HinhAnh) : null,
            'MauSac' => $item?->MauSac,
            'KichThuoc' => $item?->KichThuoc,
            'SoLuongDaMua' => $item?->SoLuong,
            'GiaTaiThoiDiemMua' => $item?->GiaTaiThoiDiemMua,
            'SoLuongDoiTra' => (int) $line->SoLuongDoiTra,
            'SoLuongDaNhan' => (int) $line->SoLuongDaNhan,
            'SoLuongNhapLai' => (int) $line->SoLuongNhapLai,
            'SoTienHoan' => $line->SoTienHoan,
            'GhiChu' => $line->GhiChu,
        ];
    }

    // =========================================
    // 3. DUYỆT YÊU CẦU
    // =========================================
    public function approve(int $id, int $adminId): void
    {
        DB::transaction(function () use ($id, $adminId) {
            $refund = $this->lockPending($id);
            $before = $refund->getAttributes();

            // Đổi hàng thì kho phải còn đủ đúng biến thể khách đã mua.
            if ($refund->LoaiYeuCau === 'DoiHang') {
                $lines = $this->workflow->refundLines($refund, true);
                $stock = $this->workflow->stockForExchange($refund, $lines, 'SoLuongDoiTra', true);
                if (!$this->workflow->hasEnoughStock($stock)) {
                    $this->workflow->invalid($this->workflow->hasStockShortage($stock)
                        ? 'Không đủ tồn kho để đổi hàng. Hãy chuyển yêu cầu sang hoàn tiền.'
                        : 'Chưa xác định được tồn kho của biến thể gốc.');
                }
            }

            $refund->TrangThai = YeuCauDoiTra::STATUS_APPROVED;
            $refund->NgayXuLy = now();
            $refund->NguoiXuLyID = $adminId;
            $this->save($refund, 'Không thể xác nhận yêu cầu đổi trả.');

            if (SystemLogService::supportsDetails()) {
                $this->log($refund, YeuCauDoiTra::STATUS_APPROVED, 'Xác nhận yêu cầu đổi trả.', $adminId, $before);
            }
        });
    }

    // =========================================
    // 4. TỪ CHỐI YÊU CẦU
    // =========================================
    public function reject(int $id, string $reason, int $adminId): void
    {
        DB::transaction(function () use ($id, $reason, $adminId) {
            $refund = $this->lockPending($id);
            $before = $refund->getAttributes();

            $refund->TrangThai = YeuCauDoiTra::STATUS_REJECTED;
            $refund->GhiChuXuLy = $reason;
            $refund->NgayXuLy = now();
            $refund->NguoiXuLyID = $adminId;
            $this->save($refund, 'Không thể từ chối yêu cầu đổi trả.');

            if (SystemLogService::supportsDetails()) {
                $this->log($refund, YeuCauDoiTra::STATUS_REJECTED, 'Từ chối yêu cầu đổi trả.', $adminId, $before);
            }
        });
    }

    // =========================================
    // 5. NHẬN HÀNG VÀ NHẬP LẠI KHO khi trả hàng hoặc đổi hàng về
    // =========================================
    public function receive(int $id, array $inputs, int $adminId): void
    {
        DB::transaction(function () use ($id, $inputs, $adminId) {
            [, $refund] = $this->workflow->lockContext($id);
            $this->checkStatus($refund, YeuCauDoiTra::STATUS_APPROVED);
            $lines = $this->workflow->refundLines($refund, true)->keyBy('ChiTietYeuCauDoiTraID');
            $before = $this->withLines($refund, $lines);

            if ($lines->isEmpty() || $lines->count() !== count($inputs)) {
                $this->fail('ChiTiets', 'Cần ghi nhận đủ các dòng sản phẩm thuộc yêu cầu này.');
            }
            $receivedTotal = array_sum(array_column($inputs, 'SoLuongDaNhan'));
            if ($receivedTotal < 1) {
                $this->fail('ChiTiets', 'Phải có ít nhất một sản phẩm thực tế được nhận.');
            }

            $variants = $this->lockRestockVariants($inputs, $lines);
            foreach ($inputs as $index => $input) {
                $line = $lines->get((int) $input['ChiTietYeuCauDoiTraID']);
                $this->checkReceivedLine($line, $refund, $input, $index);

                $restock = (int) $input['SoLuongNhapLai'];
                if ($restock > 0) {
                    // Cộng hàng còn bán được vào kho.
                    $variant = $this->restockVariant($line, $variants, $index);
                    $variant->SoLuong = (int) $variant->SoLuong + $restock;
                }

                $line->fill([
                    'SoLuongDaNhan' => (int) $input['SoLuongDaNhan'],
                    'SoLuongNhapLai' => $restock,
                    'GhiChu' => $input['GhiChu'] ?? null,
                ]);
                $this->save($line, 'Không thể lưu kết quả kiểm tra hàng trả về.');
            }
            $stockChanges = $this->saveStock($variants);

            $refund->TrangThai = YeuCauDoiTra::STATUS_RECEIVED;
            $this->save($refund, 'Không thể cập nhật trạng thái yêu cầu đổi trả.');

            $restockTotal = array_sum(array_column($inputs, 'SoLuongNhapLai'));
            $description = "Đã nhận $receivedTotal sản phẩm, nhập lại kho $restockTotal sản phẩm.";
            if ($stockChanges !== []) {
                $description .= ' ' . implode('; ', $stockChanges) . '.';
            }
            $this->log($refund, YeuCauDoiTra::STATUS_RECEIVED, $description, $adminId, $before, $lines);
        }, 3);
    }

    // Khóa biến thể theo cùng thứ tự với luồng cập nhật tồn kho đơn hàng.
    private function lockRestockVariants(array $inputs, Collection $lines): Collection
    {
        $ids = collect($inputs)->where('SoLuongNhapLai', '>', 0)
            ->map(fn (array $input) => $lines->get((int) $input['ChiTietYeuCauDoiTraID'])?->chiTietDonHang?->BienTheID)
            ->filter()->unique()->values()->all();

        return $ids === [] ? collect() : BienThe::query()->whereKey($ids)
            ->orderBy('BienTheID')->lockForUpdate()->get()->keyBy('BienTheID');
    }

    private function checkReceivedLine(?ChiTietYeuCauDoiTra $line, YeuCauDoiTra $refund, array $input, int $index): void
    {
        if (!$line || !$this->belongsToOrder($line, $refund)) {
            $this->fail('ChiTiets', 'Có dòng sản phẩm không thuộc yêu cầu hoặc đơn hàng gốc.');
        }

        $received = (int) $input['SoLuongDaNhan'];
        $restock = (int) $input['SoLuongNhapLai'];
        if ($received > (int) $line->SoLuongDoiTra) {
            $this->fail("ChiTiets.$index.SoLuongDaNhan", 'Số lượng thực nhận không được vượt số lượng yêu cầu đổi trả.');
        }
        if ($restock > $received || ($restock > 0 && !$input['DuDieuKienNhapLai'])) {
            $this->fail("ChiTiets.$index.SoLuongNhapLai", 'Chỉ ghi nhận nhập lại những sản phẩm đủ điều kiện bán lại và đã thực nhận.');
        }
    }

    private function restockVariant(ChiTietYeuCauDoiTra $line, Collection $variants, int $index): BienThe
    {
        $item = $line->chiTietDonHang;
        $variant = $variants->get($item->BienTheID);
        if (!$variant || ($item->SanPhamID !== null && (int) $variant->SanPhamID !== (int) $item->SanPhamID)) {
            $this->fail("ChiTiets.$index.SoLuongNhapLai",
                'Không xác định được biến thể gốc để nhập lại kho cho ' . $item->TenSanPham . '.');
        }

        return $variant;
    }

    // Lưu tồn kho mới và trả về nội dung thay đổi để ghi nhật ký.
    private function saveStock(Collection $variants): array
    {
        $changes = [];
        foreach ($variants as $variant) {
            $stockBefore = (int) $variant->getOriginal('SoLuong');
            $this->save($variant, 'Không thể cập nhật tồn kho hàng trả về.');
            $changes[] = sprintf('Biến thể #%d: %d → %d', $variant->BienTheID, $stockBefore, $variant->SoLuong);
        }

        return $changes;
    }

    // =========================================
    // 6. HOÀN TIỀN VÀ HOÀN THÀNH YÊU CẦU TRẢ HÀNG
    // =========================================
    public function completeReturn(int $id, int $confirmedAmount, int $adminId): void
    {
        $hasReplacementLink = DonHang::hasReplacementLink();
        $originalId = $this->workflow->originalId($id);

        DB::transaction(function () use ($id, $confirmedAmount, $adminId, $originalId, $hasReplacementLink) {
            [$original, $refund] = $this->workflow->lockContext($id, $originalId);
            if ($refund->LoaiYeuCau !== 'TraHang'
                || YeuCauDoiTra::canonicalStatus($refund->TrangThai) !== YeuCauDoiTra::STATUS_RECEIVED
                || ($hasReplacementLink && $this->hasReplacement($refund))) {
                $this->workflow->invalid('Chỉ hoàn thành yêu cầu trả hàng đã nhận và chưa hoàn thành.');
            }
            $this->checkPaid($original);

            // Tính tiền hoàn theo hàng thực nhận, số tiền xác nhận phải khớp.
            $lines = $this->workflow->receivedLines($refund, true);
            $this->workflow->verifyReceived($original, $refund, $lines, true);
            $amounts = $this->workflow->quote($original, $lines, true);
            $total = array_sum($amounts);
            if ($confirmedAmount !== $total) {
                $this->workflow->invalid('Số tiền xác nhận phải khớp số tiền hoàn theo hàng thực nhận. Hãy kiểm tra lại trước khi hoàn thành.');
            }

            $before = $this->withLines($refund, $lines);
            $this->workflow->applySales($lines); // trừ số đã bán
            foreach ($lines as $line) {
                $line->SoTienHoan = $amounts[$line->getKey()];
                $this->save($line, 'Không thể ghi nhận tiền hoàn theo dòng.');
            }
            $refund->SoTienHoan = $total;
            $this->workflow->finish($refund); // chuyển sang Hoàn thành
            $this->log($refund, 'HoanTien', "Đã xác nhận hoàn thực tế $total đồng.", $adminId, $before, $lines);
        }, 3);
    }

    // =========================================
    // 7. HẾT HÀNG ĐỂ ĐỔI: CHUYỂN SANG TRẢ HÀNG
    // =========================================
    public function convertToReturn(int $id, int $adminId): void
    {
        $hasReplacementLink = DonHang::hasReplacementLink();

        DB::transaction(function () use ($id, $adminId, $hasReplacementLink) {
            [, $refund] = $this->workflow->lockContext($id);
            $status = YeuCauDoiTra::canonicalStatus($refund->TrangThai);
            if ($refund->LoaiYeuCau !== 'DoiHang'
                || !in_array($status, [YeuCauDoiTra::STATUS_PENDING, YeuCauDoiTra::STATUS_RECEIVED], true)
                || ($hasReplacementLink && $this->hasReplacement($refund))) {
                $this->workflow->invalid('Yêu cầu không thể chuyển sang trả hàng ở trạng thái hiện tại.');
            }

            // Chỉ cho chuyển khi thật sự thiếu hàng.
            $pending = $status === YeuCauDoiTra::STATUS_PENDING;
            $lines = $pending ? $this->workflow->refundLines($refund, true) : $this->workflow->receivedLines($refund, true);
            $stock = $this->workflow->stockForExchange($refund, $lines, $pending ? 'SoLuongDoiTra' : 'SoLuongDaNhan', true);
            if (!$this->workflow->hasStockShortage($stock)) {
                $this->workflow->invalid($this->workflow->hasEnoughStock($stock)
                    ? 'Tồn kho hiện đủ để đổi hàng. Hãy tải lại chi tiết yêu cầu.'
                    : 'Chưa xác định được tồn kho của biến thể gốc.');
            }

            $before = $refund->getAttributes();
            $refund->LoaiYeuCau = 'TraHang'; // đổi sang trả hàng hoàn tiền
            if ($pending) {
                $refund->TrangThai = YeuCauDoiTra::STATUS_APPROVED;
            }
            $refund->GhiChuXuLy = self::STOCK_SHORTAGE_NOTE;
            $refund->NgayXuLy = now();
            $refund->NguoiXuLyID = $adminId;
            $this->save($refund, 'Không thể lưu thao tác chuyển sang hoàn tiền.');
            $this->log($refund, 'ChuyenTraHang', self::STOCK_SHORTAGE_NOTE, $adminId, $before);
        }, 3);
    }

    // =========================================
    // HÀM DÙNG CHUNG
    // =========================================

    // Khóa yêu cầu để hai nhân viên không xử lý cùng lúc.
    private function lockPending(int $id): YeuCauDoiTra
    {
        $refund = YeuCauDoiTra::query()->lockForUpdate()->find($id);
        abort_if(!$refund, 404, 'Không tìm thấy yêu cầu đổi trả.');
        $this->checkStatus($refund, YeuCauDoiTra::STATUS_PENDING);

        return $refund;
    }

    private function checkStatus(YeuCauDoiTra $refund, string $status): void
    {
        abort_unless(YeuCauDoiTra::canonicalStatus($refund->TrangThai) === $status, 422,
            'Thao tác không phù hợp với trạng thái hiện tại của yêu cầu đổi trả.');
    }

    private function checkPaid(DonHang $original): void
    {
        if (!in_array($original->TrangThaiThanhToan, DonHang::PAID_STATUSES, true)) {
            $this->workflow->invalid('Cần đối soát thanh toán của đơn gốc trước khi hoàn tiền.');
        }
    }

    private function hasReplacement(YeuCauDoiTra $refund): bool
    {
        return $refund->donThayTheHieuLuc()->lockForUpdate()->first() !== null;
    }

    private function belongsToOrder(ChiTietYeuCauDoiTra $line, YeuCauDoiTra $refund): bool
    {
        return $line->chiTietDonHang !== null
            && (int) $line->chiTietDonHang->DonHangID === (int) $refund->DonHangID;
    }

    private function save(Model $model, string $error): void
    {
        if (!$model->save()) {
            throw new RuntimeException($error);
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    // Dữ liệu yêu cầu kèm các dòng sản phẩm để ghi nhật ký trước và sau khi xử lý.
    private function withLines(YeuCauDoiTra $refund, Collection $lines): array
    {
        return $refund->getAttributes() + ['ChiTiets' => $lines->map->getAttributes()->values()->all()];
    }

    private function log(YeuCauDoiTra $refund, string $action, string $description, int $adminId, array $before, ?Collection $lines = null): void
    {
        $after = $lines ? $this->withLines($refund, $lines) : $refund->getAttributes();
        if (!SystemLogService::ghiNhatKy('DoiTra', $action, $this->workflow->code($refund), $description,
            $adminId, (int) $refund->getKey(), 'yeucaudoitra', $before, $after)) {
            throw new RuntimeException('Không thể ghi nhật ký đổi trả.');
        }
    }
}
