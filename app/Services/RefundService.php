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

// Xử lý đổi trả bên admin. Các bước: Chờ xử lý -> Đã duyệt -> Đã nhận hàng -> Hoàn thành.
// Phần tính tồn kho, tiền hoàn và số đã bán nằm ở ReturnWorkflow vì trang đơn hàng cũng dùng.
class RefundService
{
    // Các tab trạng thái trên trang đổi trả
    public const STATUS_TABS = [
        'pending' => YeuCauDoiTra::STATUS_PENDING,
        'approved' => YeuCauDoiTra::STATUS_APPROVED,
        'received' => YeuCauDoiTra::STATUS_RECEIVED,
        'completed' => YeuCauDoiTra::STATUS_COMPLETED,
        'rejected' => YeuCauDoiTra::STATUS_REJECTED,
    ];
    // Hai loại yêu cầu
    public const REQUEST_TYPES = ['DoiHang' => 'Đổi hàng', 'TraHang' => 'Trả hàng hoàn tiền'];
    // Ghi chú tự động khi hết hàng để đổi
    private const STOCK_SHORTAGE_NOTE = 'Chuyển sang hoàn tiền do không đủ tồn kho để đổi hàng.';

    public function __construct(private ReturnWorkflow $workflow) {}

    // =========================================
    // 1. DANH SÁCH YÊU CẦU ĐỔI TRẢ
    // =========================================

    // Lấy danh sách, có tìm kiếm và lọc
    public function list(string $status, string $type, string $keyword): array
    {
        // Lấy tất cả yêu cầu, trừ yêu cầu khách đã hủy
        $query = $this->refundQuery()
            ->whereNotIn('yc.TrangThai', YeuCauDoiTra::STATUS_VALUES[YeuCauDoiTra::STATUS_CANCELED]);

        // Tính 4 ô thống kê trước khi lọc, nên lọc hay tìm kiếm không làm số thay đổi
        $statistics = $this->statistics($query);

        // Lọc theo loại: đổi hàng hoặc trả hàng
        if ($type !== 'all') {
            $query->where('yc.LoaiYeuCau', $type);
        }
        // Tìm theo từ khóa
        if ($keyword !== '') {
            $this->search($query, $keyword);
        }

        // Đếm số yêu cầu của từng trạng thái để hiện trên các tab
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

        // Lọc theo tab đang chọn
        if ($status !== 'all') {
            $query->whereIn('yc.TrangThai', YeuCauDoiTra::STATUS_VALUES[self::STATUS_TABS[$status]]);
        }

        // Mới nhất lên đầu, 10 dòng mỗi trang
        $refunds = $query
            ->orderByDesc('yc.NgayYeuCau')
            ->orderByDesc('yc.YeuCauDoiTraID')
            ->paginate(10);

        return compact('refunds', 'counts', 'statistics', 'statusClasses');
    }

    // Tính 4 ô thống kê ở đầu trang
    private function statistics(Builder $query): array
    {
        // Đếm số yêu cầu theo từng loại. clone là sao ra một bản để đếm, giữ nguyên câu truy vấn gốc
        $byType = (clone $query)->select('yc.LoaiYeuCau')
            ->selectRaw('COUNT(*) as total')->groupBy('yc.LoaiYeuCau')->pluck('total', 'LoaiYeuCau');

        return [
            // Tổng yêu cầu
            'total' => $byType->sum(),
            // Số yêu cầu đổi hàng
            'exchange' => $byType->get('DoiHang', 0),
            // Số yêu cầu trả hàng
            'return' => $byType->get('TraHang', 0),
            // Tổng tiền đã hoàn: chỉ cộng yêu cầu trả hàng đã hoàn thành
            'refunded' => (int) (clone $query)->where('yc.LoaiYeuCau', 'TraHang')
                ->where('yc.TrangThai', YeuCauDoiTra::STATUS_COMPLETED)
                ->whereNotNull('yc.NgayHoanTat')->sum('yc.SoTienHoan'),
        ];
    }

    // Tìm theo mã đơn, tên, số điện thoại, email, lý do hoặc mã yêu cầu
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

            // Gõ YC001 thì lấy số 1 để tìm
            if (preg_match('/^YC0*(\d+)$/i', $keyword, $matches)) {
                $q->orWhere('yc.YeuCauDoiTraID', (int) $matches[1]);
            }
        });
    }

    // Câu truy vấn gốc: yêu cầu kèm đơn hàng, khách hàng và sản phẩm đổi trả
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

    // Lấy thông tin một yêu cầu để hiện trong popup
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

        // Thêm tên hiển thị, đơn đổi hàng (nếu có) và các nút được bấm
        $this->addLabels($refund);
        $replacement = $hasReplacementLink ? $refund->donThayTheHieuLuc : null;
        [$approvalStock, $receivedStock, $amounts] = $this->addActions($refund, $replacement);

        $refund->ReplacementCode = $replacement?->MaDonHang;
        $refund->ReplacementUrl = $replacement ? route('admin.order.index', ['don_hang' => $replacement->getKey()]) : null;
        // Đường dẫn mở sẵn popup tạo đơn đổi hàng, bấm lưu thì đơn mới được tạo
        $refund->ReplacementCreateUrl = $refund->CanCreateReplacement ? route('admin.order.index', ['doi_hang' => $refund->getKey()]) : null;
        // Số tiền dự kiến hoàn cho khách
        $refund->RefundQuote = $refund->CanCompleteReturn ? array_sum($amounts) : null;

        // Danh sách sản phẩm kèm tồn kho và tiền hoàn dự kiến
        $items = $refund->chiTiets->map(fn (ChiTietYeuCauDoiTra $line) => $this->lineData($line, $refund) + [
            'TonKhoDoiHang' => $receivedStock[$line->getKey()] ?? null,
            'TonKhoChapThuan' => $approvalStock[$line->getKey()] ?? null,
            'TienHoanDuKien' => $amounts[$line->getKey()] ?? null,
        ]);

        return $refund->attributesToArray() + ['ChiTiets' => $items];
    }

    // Thêm mã yêu cầu, tên khách, người xử lý và trạng thái tiếng Việt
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

    // Xem yêu cầu đang ở bước nào để giao diện hiện đúng nút (CanApprove là được duyệt...)
    private function addActions(YeuCauDoiTra $refund, ?DonHang $replacement): array
    {
        $exchange = $refund->LoaiYeuCau === 'DoiHang';
        $pending = $refund->TrangThaiChuan === YeuCauDoiTra::STATUS_PENDING;
        // Đã nhận hàng và chưa có đơn đổi hàng thì mới được làm bước cuối
        $readyToFinish = $refund->TrangThaiChuan === YeuCauDoiTra::STATUS_RECEIVED && !$replacement;
        $receivedLines = $refund->chiTiets->filter(fn ($line) => $line->SoLuongDaNhan > 0);

        // Đổi hàng thì xem kho còn đủ không: lúc duyệt và lúc tạo đơn đổi
        $approvalStock = $exchange && $pending
            ? $this->workflow->stockForExchange($refund, $refund->chiTiets, 'SoLuongDoiTra') : [];
        $receivedStock = $exchange && $readyToFinish
            ? $this->workflow->stockForExchange($refund, $receivedLines, 'SoLuongDaNhan') : [];

        // Nút duyệt, từ chối, nhận hàng và chuyển sang hoàn tiền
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
        // Bước cuối: đổi hàng thì tạo đơn mới, trả hàng thì tính tiền hoàn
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

    // Kho còn đủ hàng thì cho tạo đơn đổi hàng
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

    // Thông tin một dòng sản phẩm trong popup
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

    // Chờ xử lý -> Đã duyệt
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

            // Lưu trạng thái mới, ngày duyệt và người duyệt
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

    // Chờ xử lý -> Từ chối, có lưu lý do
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
    // 5. NHẬN HÀNG VÀ NHẬP LẠI KHO
    // =========================================

    // Đã duyệt -> Đã nhận hàng. Hàng còn bán được thì cộng lại vào kho
    public function receive(int $id, array $inputs, int $adminId): void
    {
        DB::transaction(function () use ($id, $inputs, $adminId) {
            [, $refund] = $this->workflow->lockContext($id);
            $this->checkStatus($refund, YeuCauDoiTra::STATUS_APPROVED);
            $lines = $this->workflow->refundLines($refund, true)->keyBy('ChiTietYeuCauDoiTraID');
            $before = $this->withLines($refund, $lines);

            // Phải nhập đủ các sản phẩm và nhận ít nhất 1 món
            if ($lines->isEmpty() || $lines->count() !== count($inputs)) {
                $this->fail('ChiTiets', 'Cần ghi nhận đủ các dòng sản phẩm thuộc yêu cầu này.');
            }
            $receivedTotal = array_sum(array_column($inputs, 'SoLuongDaNhan'));
            if ($receivedTotal < 1) {
                $this->fail('ChiTiets', 'Phải có ít nhất một sản phẩm thực tế được nhận.');
            }

            $variants = $this->lockRestockVariants($inputs, $lines);
            // Xử lý từng sản phẩm khách gửi về
            foreach ($inputs as $index => $input) {
                $line = $lines->get((int) $input['ChiTietYeuCauDoiTraID']);
                $this->checkReceivedLine($line, $refund, $input, $index);

                $restock = (int) $input['SoLuongNhapLai'];
                if ($restock > 0) {
                    // Cộng lại kho, ví dụ: kho 5 + nhập lại 2 = 7
                    $variant = $this->restockVariant($line, $variants, $index);
                    $variant->SoLuong = (int) $variant->SoLuong + $restock;
                }

                // Lưu số lượng đã nhận, số nhập lại kho và ghi chú
                $line->fill([
                    'SoLuongDaNhan' => (int) $input['SoLuongDaNhan'],
                    'SoLuongNhapLai' => $restock,
                    'GhiChu' => $input['GhiChu'] ?? null,
                ]);
                $this->save($line, 'Không thể lưu kết quả kiểm tra hàng trả về.');
            }
            $stockChanges = $this->saveStock($variants);

            // Chuyển trạng thái và ghi nhật ký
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

    // Khóa các biến thể sắp cộng kho, tránh hai người sửa cùng lúc
    private function lockRestockVariants(array $inputs, Collection $lines): Collection
    {
        $ids = collect($inputs)->where('SoLuongNhapLai', '>', 0)
            ->map(fn (array $input) => $lines->get((int) $input['ChiTietYeuCauDoiTraID'])?->chiTietDonHang?->BienTheID)
            ->filter()->unique()->values()->all();

        return $ids === [] ? collect() : BienThe::query()->whereKey($ids)
            ->orderBy('BienTheID')->lockForUpdate()->get()->keyBy('BienTheID');
    }

    // Số nhận không vượt số khách yêu cầu, số nhập kho không vượt số đã nhận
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

    // Tìm đúng biến thể khách đã mua để cộng lại kho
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

    // Lưu tồn kho mới, trả về nội dung ghi nhật ký, ví dụ: Biến thể #5: 3 → 5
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

    // Đã nhận hàng -> Hoàn thành
    public function completeReturn(int $id, int $confirmedAmount, int $adminId): void
    {
        $hasReplacementLink = DonHang::hasReplacementLink();
        $originalId = $this->workflow->originalId($id);

        DB::transaction(function () use ($id, $confirmedAmount, $adminId, $originalId, $hasReplacementLink) {
            [$original, $refund] = $this->workflow->lockContext($id, $originalId);
            // Phải là yêu cầu trả hàng, đã nhận hàng và đơn gốc đã thanh toán
            if ($refund->LoaiYeuCau !== 'TraHang'
                || YeuCauDoiTra::canonicalStatus($refund->TrangThai) !== YeuCauDoiTra::STATUS_RECEIVED
                || ($hasReplacementLink && $this->hasReplacement($refund))) {
                $this->workflow->invalid('Chỉ hoàn thành yêu cầu trả hàng đã nhận và chưa hoàn thành.');
            }
            $this->checkPaid($original);

            // Tính lại tiền hoàn theo số hàng đã nhận, phải khớp số tiền admin xác nhận
            $lines = $this->workflow->receivedLines($refund, true);
            $this->workflow->verifyReceived($original, $refund, $lines, true);
            $amounts = $this->workflow->quote($original, $lines, true);
            $total = array_sum($amounts);
            if ($confirmedAmount !== $total) {
                $this->workflow->invalid('Số tiền xác nhận phải khớp số tiền hoàn theo hàng thực nhận. Hãy kiểm tra lại trước khi hoàn thành.');
            }

            $before = $this->withLines($refund, $lines);
            $this->workflow->applySales($lines); // trừ số đã bán
            // Lưu tiền hoàn của từng sản phẩm và tổng tiền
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

    // Khách muốn đổi hàng nhưng kho không đủ thì chuyển sang hoàn tiền
    public function convertToReturn(int $id, int $adminId): void
    {
        $hasReplacementLink = DonHang::hasReplacementLink();

        DB::transaction(function () use ($id, $adminId, $hasReplacementLink) {
            [, $refund] = $this->workflow->lockContext($id);
            $status = YeuCauDoiTra::canonicalStatus($refund->TrangThai);
            // Phải là yêu cầu đổi hàng, đang chờ xử lý hoặc đã nhận hàng
            if ($refund->LoaiYeuCau !== 'DoiHang'
                || !in_array($status, [YeuCauDoiTra::STATUS_PENDING, YeuCauDoiTra::STATUS_RECEIVED], true)
                || ($hasReplacementLink && $this->hasReplacement($refund))) {
                $this->workflow->invalid('Yêu cầu không thể chuyển sang trả hàng ở trạng thái hiện tại.');
            }

            // Kho còn đủ thì không cho chuyển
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
            // Đang chờ xử lý thì duyệt luôn, đã nhận hàng thì giữ nguyên trạng thái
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

    // Lấy yêu cầu đang chờ xử lý và khóa lại, tránh hai người xử lý cùng lúc
    private function lockPending(int $id): YeuCauDoiTra
    {
        $refund = YeuCauDoiTra::query()->lockForUpdate()->find($id);
        abort_if(!$refund, 404, 'Không tìm thấy yêu cầu đổi trả.');
        $this->checkStatus($refund, YeuCauDoiTra::STATUS_PENDING);

        return $refund;
    }

    // Yêu cầu phải đang ở đúng trạng thái mới được làm tiếp
    private function checkStatus(YeuCauDoiTra $refund, string $status): void
    {
        abort_unless(YeuCauDoiTra::canonicalStatus($refund->TrangThai) === $status, 422,
            'Thao tác không phù hợp với trạng thái hiện tại của yêu cầu đổi trả.');
    }

    // Đơn gốc đã thanh toán thì mới được hoàn tiền
    private function checkPaid(DonHang $original): void
    {
        if (!in_array($original->TrangThaiThanhToan, DonHang::PAID_STATUSES, true)) {
            $this->workflow->invalid('Cần đối soát thanh toán của đơn gốc trước khi hoàn tiền.');
        }
    }

    // Yêu cầu đã có đơn đổi hàng chưa
    private function hasReplacement(YeuCauDoiTra $refund): bool
    {
        return $refund->donThayTheHieuLuc()->lockForUpdate()->first() !== null;
    }

    // Sản phẩm đổi trả có đúng là của đơn hàng này không
    private function belongsToOrder(ChiTietYeuCauDoiTra $line, YeuCauDoiTra $refund): bool
    {
        return $line->chiTietDonHang !== null
            && (int) $line->chiTietDonHang->DonHangID === (int) $refund->DonHangID;
    }

    // Lưu vào cơ sở dữ liệu, không lưu được thì báo lỗi
    private function save(Model $model, string $error): void
    {
        if (!$model->save()) {
            throw new RuntimeException($error);
        }
    }

    // Báo lỗi ở đúng ô nhập trên giao diện
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    // Gom yêu cầu và sản phẩm lại để ghi nhật ký
    private function withLines(YeuCauDoiTra $refund, Collection $lines): array
    {
        return $refund->getAttributes() + ['ChiTiets' => $lines->map->getAttributes()->values()->all()];
    }

    // Ghi nhật ký: ai xử lý, dữ liệu trước và sau
    private function log(YeuCauDoiTra $refund, string $action, string $description, int $adminId, array $before, ?Collection $lines = null): void
    {
        $after = $lines ? $this->withLines($refund, $lines) : $refund->getAttributes();
        if (!SystemLogService::ghiNhatKy('DoiTra', $action, $this->workflow->code($refund), $description,
            $adminId, (int) $refund->getKey(), 'yeucaudoitra', $before, $after)) {
            throw new RuntimeException('Không thể ghi nhật ký đổi trả.');
        }
    }
}
