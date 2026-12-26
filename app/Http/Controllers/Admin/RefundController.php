<?php

namespace App\Http\Controllers\Admin;


use App\Http\Controllers\Controller;
use App\Models\BienThe;
use App\Models\ChiTietYeuCauDoiTra;
use App\Models\DonHang;
use App\Models\NguoiDung;
use App\Models\YeuCauDoiTra;
use App\Services\SystemLogService;
use App\Services\ReturnWorkflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class RefundController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Trạng thái và loại yêu cầu đổi trả
    |--------------------------------------------------------------------------
    */

    private const STATUS_TABS = [
        'pending' => YeuCauDoiTra::STATUS_PENDING,
        'approved' => YeuCauDoiTra::STATUS_APPROVED,
        'received' => YeuCauDoiTra::STATUS_RECEIVED,
        'completed' => YeuCauDoiTra::STATUS_COMPLETED,
        'rejected' => YeuCauDoiTra::STATUS_REJECTED,
    ];
    private const REQUEST_TYPES = ['DoiHang' => 'Đổi hàng', 'TraHang' => 'Trả hàng hoàn tiền'];
    private const STOCK_SHORTAGE_NOTE = 'Chuyển sang hoàn tiền do không đủ tồn kho để đổi hàng.';

    /*
    |--------------------------------------------------------------------------
    | Kiểm tra quyền quản trị
    |--------------------------------------------------------------------------
    */

    // Admin và Nhân viên đang hoạt động được xem và xử lý yêu cầu đổi trả.
    // ID trả về dùng để lưu người xử lý và ghi nhật ký theo tài khoản đã được xác minh.
    private function authorizeRefundManager(): int
    {
        $adminId = session('AdminNguoiDungID');
        $role = session('AdminVaiTro');

        if (
            !$adminId ||
            !in_array($role, ['Admin', 'NhanVien'], true)
        ) {
            abort(403, 'Bạn không có quyền truy cập chức năng này.');
        }

        $admin = NguoiDung::where('NguoiDungID', $adminId)
            ->where('TrangThai', 'HoatDong')
            ->where('VaiTro', $role)
            ->first();

        if (!$admin) {
            abort(403, 'Tài khoản không hợp lệ hoặc đã bị vô hiệu hóa.');
        }

        return (int) $admin->NguoiDungID;
    }

    /*
    |--------------------------------------------------------------------------
    | 1. Danh sách yêu cầu đổi trả
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $this->authorizeRefundManager();

        $query = $this->refundQuery()
            ->whereNotIn('yc.TrangThai', YeuCauDoiTra::STATUS_VALUES[YeuCauDoiTra::STATUS_CANCELED]);
        // Thống kê cùng phạm vi với tab Tất cả, không phụ thuộc bộ lọc danh sách.
        $statisticsByType = (clone $query)->select('yc.LoaiYeuCau')
            ->selectRaw('COUNT(*) as total')->groupBy('yc.LoaiYeuCau')->pluck('total', 'LoaiYeuCau');
        $statistics = [
            'total' => $statisticsByType->sum(),
            'exchange' => $statisticsByType->get('DoiHang', 0),
            'return' => $statisticsByType->get('TraHang', 0),
            'refunded' => (int) (clone $query)->where('yc.LoaiYeuCau', 'TraHang')
                ->where('yc.TrangThai', YeuCauDoiTra::STATUS_COMPLETED)
                ->whereNotNull('yc.NgayHoanTat')->sum('yc.SoTienHoan'),
        ];
        $statusLabels = ['all' => 'Tất cả'] + array_map(
            fn (string $code) => YeuCauDoiTra::STATUS_LABELS[$code],
            self::STATUS_TABS
        );
        $requestTypes = self::REQUEST_TYPES;
        $status = $request->query('status', 'all');
        $status = is_string($status) && isset($statusLabels[$status]) ? $status : 'all';
        $type = $request->query('type', 'all');
        $type = is_string($type) && isset($requestTypes[$type]) ? $type : 'all';
        $keyword = $request->query('search');
        $keyword = is_string($keyword) ? trim($keyword) : '';
        $filters = ['status' => $status, 'type' => $type, 'search' => $keyword];

        if ($type !== 'all') {
            $query->where('yc.LoaiYeuCau', $type);
        }

        // Tìm kiếm
        if ($keyword !== '') {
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
                    $q->orWhere(
                        'yc.YeuCauDoiTraID',
                        (int) $matches[1]
                    );
                }
            });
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
            ->paginate(10)
            ->appends($filters);

        return view('admin.refund', compact(
            'refunds',
            'counts',
            'statistics',
            'status',
            'type',
            'keyword',
            'filters',
            'statusClasses',
            'statusLabels',
            'requestTypes'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | 2. Chi tiết yêu cầu đổi trả - Dùng cho popup
    |--------------------------------------------------------------------------
    */

    public function show($id, ReturnWorkflow $workflow)
    {
        $this->authorizeRefundManager();

        $hasReplacementLink = DonHang::hasReplacementLink();
        $refund = $this->refundQuery()
            ->when($hasReplacementLink, fn ($query) => $query->with('donThayTheHieuLuc'))
            ->leftJoin('nguoidung as nv', 'yc.NguoiXuLyID', '=', 'nv.NguoiDungID')
            ->addSelect('nv.Ho as HoNguoiXuLy', 'nv.Ten as TenNguoiXuLy')
            ->where('yc.YeuCauDoiTraID', $id)
            ->first();

        if (!$refund) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy yêu cầu đổi trả.'
            ], 404);
        }

        // Tạo mã yêu cầu hiển thị
        $refund->MaYeuCau = 'YC' . str_pad(
            $refund->YeuCauDoiTraID,
            3,
            '0',
            STR_PAD_LEFT
        );

        // Tên khách hàng
        $refund->TenKhachHang = trim(
            ($refund->Ho ?? '') . ' ' . ($refund->Ten ?? '')
        );

        // Tên người xử lý
        $refund->TenNguoiXuLy = trim(
            ($refund->HoNguoiXuLy ?? '') . ' ' .
            ($refund->TenNguoiXuLy ?? '')
        );
        $refund->LoaiYeuCauLabel = self::REQUEST_TYPES[$refund->LoaiYeuCau] ?? $refund->LoaiYeuCau;
        $status = YeuCauDoiTra::canonicalStatus($refund->TrangThai);
        $refund->TrangThaiChuan = $status;
        $refund->TrangThaiLabel = YeuCauDoiTra::STATUS_LABELS[$status] ?? $refund->TrangThai;
        $refund->CanProcess = $status === YeuCauDoiTra::STATUS_PENDING;
        $refund->CanReceive = $status === YeuCauDoiTra::STATUS_APPROVED
            && $refund->chiTiets->isNotEmpty()
            && $refund->chiTiets->every(fn (ChiTietYeuCauDoiTra $line) => $this->belongsToOrder($line, $refund));

        $exchange = $refund->LoaiYeuCau === 'DoiHang';
        $replacement = $hasReplacementLink ? $refund->donThayTheHieuLuc : null;
        $receivedLines = $refund->chiTiets->filter(fn ($line) => $line->SoLuongDaNhan > 0);
        $approvalStock = $exchange && $refund->CanProcess
            ? $workflow->stockForExchange($refund, $refund->chiTiets, 'SoLuongDoiTra') : [];
        $receivedStock = $exchange && $status === YeuCauDoiTra::STATUS_RECEIVED && !$replacement
            ? $workflow->stockForExchange($refund, $receivedLines, 'SoLuongDaNhan') : [];
        $refund->CanApprove = $refund->CanProcess && (!$exchange || $workflow->hasEnoughStock($approvalStock));
        $refund->CanConvert = !$replacement && $workflow->hasStockShortage($approvalStock + $receivedStock);
        $refund->CanCreateReplacement = false;
        $refund->CanCompleteReturn = false;
        $refund->SettlementError = null;
        $amounts = [];
        if ($exchange && $refund->CanProcess && !$refund->CanApprove && !$refund->CanConvert) {
            $refund->SettlementError = 'Chưa xác định được tồn kho của biến thể gốc.';
        }
        // Chỉ chuẩn bị thao tác tiếp theo sau khi đã nhận hàng và chưa có đơn thay thế còn hiệu lực.
        if ($status === YeuCauDoiTra::STATUS_RECEIVED && !$replacement) {
            try {
                $original = DonHang::query()->findOrFail($refund->DonHangID);
                $workflow->verifyReceived($original, $refund, $receivedLines);
                if ($exchange) {
                    if ($workflow->hasEnoughStock($receivedStock)) {
                        $refund->CanCreateReplacement = DonHang::supportsReplacement();
                        if (!$refund->CanCreateReplacement) {
                            $workflow->invalid('Cần áp dụng cấu trúc đơn thay thế trước khi tạo đơn đổi hàng.');
                        }
                    } elseif (!$refund->CanConvert) {
                        $workflow->invalid('Chưa xác định được tồn kho của biến thể gốc.');
                    }
                } elseif ($refund->LoaiYeuCau === 'TraHang') {
                    if (!in_array($original->TrangThaiThanhToan, DonHang::PAID_STATUSES, true)) {
                        $workflow->invalid('Cần đối soát thanh toán của đơn gốc trước khi hoàn tiền.');
                    }
                    $amounts = $workflow->quote($original, $receivedLines);
                    $refund->CanCompleteReturn = true;
                }
            } catch (ValidationException $e) {
                $refund->SettlementError = $e->getMessage();
            }
        }
        $refund->ReplacementCode = $replacement?->MaDonHang;
        $refund->ReplacementUrl = $replacement ? route('admin.order.index', ['don_hang' => $replacement->getKey()]) : null;
        // doi_hang mở sẵn popup tạo đơn và chọn yêu cầu này. Đơn chỉ được lưu sau khi gửi form.
        $refund->ReplacementCreateUrl = $refund->CanCreateReplacement ? route('admin.order.index', ['doi_hang' => $refund->getKey()]) : null;
        $refund->RefundQuote = $refund->CanCompleteReturn ? array_sum($amounts) : null;

        $items = $refund->chiTiets->map(function (ChiTietYeuCauDoiTra $line) use ($refund, $receivedStock, $approvalStock, $amounts) {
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
                'TonKhoDoiHang' => $receivedStock[$line->ChiTietYeuCauDoiTraID] ?? null,
                'TonKhoChapThuan' => $approvalStock[$line->getKey()] ?? null,
                'TienHoanDuKien' => $amounts[$line->getKey()] ?? null,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $refund->attributesToArray() + ['ChiTiets' => $items],
        ]);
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

    /*
    |--------------------------------------------------------------------------
    | 3. Duyệt yêu cầu đổi trả
    |--------------------------------------------------------------------------
    */

    public function approve($id, ReturnWorkflow $workflow)
    {
        $adminId = $this->authorizeRefundManager();

        try {
            DB::transaction(function () use (
                $id,
                $adminId,
                $workflow
            ) {

                $refund = $this->lockRefund($id, YeuCauDoiTra::STATUS_PENDING);
                $before = $refund->getAttributes();

                if ($refund->LoaiYeuCau === 'DoiHang') {
                    $lines = $workflow->refundLines($refund, true);
                    $stock = $workflow->stockForExchange($refund, $lines, 'SoLuongDoiTra', true);
                    if (!$workflow->hasEnoughStock($stock)) {
                        $workflow->invalid($workflow->hasStockShortage($stock)
                            ? 'Không đủ tồn kho để đổi hàng. Hãy chuyển yêu cầu sang hoàn tiền.'
                            : 'Chưa xác định được tồn kho của biến thể gốc.');
                    }
                }
                $refund->TrangThai = YeuCauDoiTra::STATUS_APPROVED;
                $refund->NgayXuLy = now();
                $refund->NguoiXuLyID = $adminId;

                if (!$refund->save()) {
                    throw new RuntimeException('Không thể xác nhận yêu cầu đổi trả.');
                }
                if (SystemLogService::supportsDetails()) {
                    $this->logRefund($refund, YeuCauDoiTra::STATUS_APPROVED, 'Xác nhận yêu cầu đổi trả.', $adminId, $before);
                }
            });

            return redirect()
                ->route('admin.refund.index')
                ->with(
                    'success',
                    'Đã xác nhận yêu cầu. Hướng dẫn gửi hàng đã hiển thị cho khách hàng.'
                );

        } catch (\Symfony\Component\HttpKernel\Exception\HttpException | ValidationException $e) {
            throw $e;

        } catch (\Throwable $e) {
            report($e);

            return back()->with(
                'error',
                'Không thể xác nhận yêu cầu đổi trả. Vui lòng thử lại.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | 4. Từ chối yêu cầu đổi trả
    |--------------------------------------------------------------------------
    */

    public function reject(Request $request, $id)
    {
        $adminId = $this->authorizeRefundManager();

        $validated = $request->validate([
            'GhiChuXuLy' => 'required|string|max:225',
        ], [
            'GhiChuXuLy.required' => 'Vui lòng nhập lý do từ chối.',
            'GhiChuXuLy.max' => 'Lý do từ chối không được vượt quá 225 ký tự.',
        ]);

        try {
            DB::transaction(function () use (
                $id,
                $adminId,
                $validated
            ) {

                $refund = $this->lockRefund($id, YeuCauDoiTra::STATUS_PENDING);
                $before = $refund->getAttributes();

                $refund->TrangThai = YeuCauDoiTra::STATUS_REJECTED;
                $refund->GhiChuXuLy = $validated['GhiChuXuLy'];
                $refund->NgayXuLy = now();
                $refund->NguoiXuLyID = $adminId;

                if (!$refund->save()) {
                    throw new RuntimeException('Không thể từ chối yêu cầu đổi trả.');
                }
                if (SystemLogService::supportsDetails()) {
                    $this->logRefund($refund, YeuCauDoiTra::STATUS_REJECTED, 'Từ chối yêu cầu đổi trả.', $adminId, $before);
                }
            });

            return redirect()
                ->route('admin.refund.index')
                ->with(
                    'success',
                    'Đã từ chối yêu cầu đổi trả.'
                );

        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;

        } catch (\Throwable $e) {
            report($e);

            return back()->with(
                'error',
                'Không thể từ chối yêu cầu. Vui lòng thử lại.'
            );
        }
    }

    public function convertToReturn($id, ReturnWorkflow $workflow)
    {
        $adminId = $this->authorizeRefundManager();
        $hasReplacementLink = DonHang::hasReplacementLink();

        DB::transaction(function () use ($id, $workflow, $adminId, $hasReplacementLink) {
            [, $refund] = $workflow->lockContext((int) $id);
            $status = YeuCauDoiTra::canonicalStatus($refund->TrangThai);
            if ($refund->LoaiYeuCau !== 'DoiHang' || !in_array($status, [YeuCauDoiTra::STATUS_PENDING, YeuCauDoiTra::STATUS_RECEIVED], true)
                || ($hasReplacementLink && $refund->donThayTheHieuLuc()->lockForUpdate()->first())) {
                $workflow->invalid('Yêu cầu không thể chuyển sang trả hàng ở trạng thái hiện tại.');
            }

            $pending = $status === YeuCauDoiTra::STATUS_PENDING;
            $lines = $pending ? $workflow->refundLines($refund, true) : $workflow->receivedLines($refund, true);
            $stock = $workflow->stockForExchange($refund, $lines, $pending ? 'SoLuongDoiTra' : 'SoLuongDaNhan', true);
            if (!$workflow->hasStockShortage($stock)) {
                $workflow->invalid($workflow->hasEnoughStock($stock)
                    ? 'Tồn kho hiện đủ để đổi hàng. Hãy tải lại chi tiết yêu cầu.'
                    : 'Chưa xác định được tồn kho của biến thể gốc.');
            }

            $before = $refund->getAttributes();
            $refund->LoaiYeuCau = 'TraHang';
            if ($pending) {
                $refund->TrangThai = YeuCauDoiTra::STATUS_APPROVED;
            }
            $refund->GhiChuXuLy = self::STOCK_SHORTAGE_NOTE;
            $refund->NgayXuLy = now();
            $refund->NguoiXuLyID = $adminId;
            if (!$refund->save()) {
                throw new RuntimeException('Không thể lưu thao tác chuyển sang hoàn tiền.');
            }
            $this->logRefund($refund, 'ChuyenTraHang', self::STOCK_SHORTAGE_NOTE, $adminId, $before);
        }, 3);

        return redirect()->route('admin.refund.index')->with('success', 'Đã chuyển yêu cầu sang trả hàng hoàn tiền.');
    }

    public function completeReturn(Request $request, $id, ReturnWorkflow $workflow)
    {
        $adminId = $this->authorizeRefundManager();
        $hasReplacementLink = DonHang::hasReplacementLink();
        $data = $request->validate(['SoTienHoan' => 'required|integer|min:0']);
        $originalId = $workflow->originalId((int) $id);

        DB::transaction(function () use ($id, $data, $workflow, $adminId, $originalId, $hasReplacementLink) {
            [$original, $refund] = $workflow->lockContext((int) $id, $originalId);
            if ($refund->LoaiYeuCau !== 'TraHang' || YeuCauDoiTra::canonicalStatus($refund->TrangThai) !== YeuCauDoiTra::STATUS_RECEIVED
                || ($hasReplacementLink && $refund->donThayTheHieuLuc()->lockForUpdate()->first())) {
                $workflow->invalid('Chỉ hoàn thành yêu cầu trả hàng đã nhận và chưa hoàn thành.');
            }
            if (!in_array($original->TrangThaiThanhToan, DonHang::PAID_STATUSES, true)) {
                $workflow->invalid('Cần đối soát thanh toán của đơn gốc trước khi hoàn tiền.');
            }
            $lines = $workflow->receivedLines($refund, true);
            $workflow->verifyReceived($original, $refund, $lines, true);
            $amounts = $workflow->quote($original, $lines, true);
            $total = array_sum($amounts);
            if ((int) $data['SoTienHoan'] !== $total) {
                $workflow->invalid('Số tiền xác nhận phải khớp số tiền hoàn theo hàng thực nhận. Hãy kiểm tra lại trước khi hoàn thành.');
            }

            $before = $refund->getAttributes() + ['ChiTiets' => $lines->map->getAttributes()->values()->all()];
            $workflow->applySales($lines);
            foreach ($lines as $line) {
                $line->SoTienHoan = $amounts[$line->getKey()];
                if (!$line->save()) {
                    throw new RuntimeException('Không thể ghi nhận tiền hoàn theo dòng.');
                }
            }
            $refund->SoTienHoan = $total;
            $workflow->finish($refund);
            $this->logRefund($refund, 'HoanTien', "Đã xác nhận hoàn thực tế $total đồng.", $adminId, $before,
                $lines->map->getAttributes()->values()->all());
        }, 3);

        return redirect()->route('admin.refund.index')->with('success', 'Đã ghi nhận hoàn tiền và hoàn thành yêu cầu.');
    }

    public function receive(Request $request, $id, ReturnWorkflow $workflow)
    {
        $adminId = $this->authorizeRefundManager();
        $data = $request->validate([
            'ChiTiets' => ['required', 'array', 'list', 'min:1'],
            'ChiTiets.*' => ['required', 'array:ChiTietYeuCauDoiTraID,SoLuongDaNhan,SoLuongNhapLai,DuDieuKienNhapLai,GhiChu'],
            'ChiTiets.*.ChiTietYeuCauDoiTraID' => ['required', 'integer', 'min:1', 'distinct'],
            'ChiTiets.*.SoLuongDaNhan' => ['required', 'integer', 'min:0'],
            'ChiTiets.*.SoLuongNhapLai' => ['required', 'integer', 'min:0'],
            'ChiTiets.*.DuDieuKienNhapLai' => ['required', 'boolean'],
            'ChiTiets.*.GhiChu' => ['nullable', 'string', 'max:1000'],
        ], [], [
            'ChiTiets' => 'danh sách sản phẩm nhận về',
            'ChiTiets.*.ChiTietYeuCauDoiTraID' => 'mã dòng đổi trả',
            'ChiTiets.*.SoLuongDaNhan' => 'số lượng thực nhận',
            'ChiTiets.*.SoLuongNhapLai' => 'số lượng đủ điều kiện nhập lại',
            'ChiTiets.*.DuDieuKienNhapLai' => 'tình trạng hàng nhận',
            'ChiTiets.*.GhiChu' => 'ghi chú tình trạng',
        ]);

        DB::transaction(function () use ($id, $data, $adminId, $workflow) {
            [, $refund] = $workflow->lockContext((int) $id);
            abort_unless(YeuCauDoiTra::canonicalStatus($refund->TrangThai) === YeuCauDoiTra::STATUS_APPROVED, 422,
                'Thao tác không phù hợp với trạng thái hiện tại của yêu cầu đổi trả.');
            $lines = $refund->chiTiets()->with([
                'chiTietDonHang' => fn ($items) => $items->orderBy('ChiTietDonHangID')->lockForUpdate(),
            ])
                ->orderBy('ChiTietYeuCauDoiTraID')->lockForUpdate()->get()->keyBy('ChiTietYeuCauDoiTraID');
            $before = $refund->getAttributes() + ['ChiTiets' => $lines->map->getAttributes()->values()->all()];

            if ($lines->isEmpty() || $lines->count() !== count($data['ChiTiets'])) {
                throw ValidationException::withMessages(['ChiTiets' => 'Cần ghi nhận đủ các dòng sản phẩm thuộc yêu cầu này.']);
            }
            $receivedTotal = array_sum(array_column($data['ChiTiets'], 'SoLuongDaNhan'));
            if ($receivedTotal < 1) {
                throw ValidationException::withMessages(['ChiTiets' => 'Phải có ít nhất một sản phẩm thực tế được nhận.']);
            }

            $variantIds = collect($data['ChiTiets'])->where('SoLuongNhapLai', '>', 0)
                ->map(fn (array $input) => $lines->get((int) $input['ChiTietYeuCauDoiTraID'])?->chiTietDonHang?->BienTheID)
                ->filter()->unique()->values()->all();

            // Khóa biến thể theo cùng thứ tự với luồng cập nhật tồn kho đơn hàng.
            $variants = $variantIds === [] ? collect() : BienThe::query()->whereKey($variantIds)
                ->orderBy('BienTheID')->lockForUpdate()->get()->keyBy('BienTheID');

            foreach ($data['ChiTiets'] as $index => $input) {
                $line = $lines->get((int) $input['ChiTietYeuCauDoiTraID']);
                if (!$line || !$this->belongsToOrder($line, $refund)) {
                    throw ValidationException::withMessages(['ChiTiets' => 'Có dòng sản phẩm không thuộc yêu cầu hoặc đơn hàng gốc.']);
                }

                $received = (int) $input['SoLuongDaNhan'];
                $restock = (int) $input['SoLuongNhapLai'];
                if ($received > (int) $line->SoLuongDoiTra) {
                    throw ValidationException::withMessages([
                        "ChiTiets.$index.SoLuongDaNhan" => 'Số lượng thực nhận không được vượt số lượng yêu cầu đổi trả.',
                    ]);
                }
                if ($restock > $received || ($restock > 0 && !$input['DuDieuKienNhapLai'])) {
                    throw ValidationException::withMessages([
                        "ChiTiets.$index.SoLuongNhapLai" => 'Chỉ ghi nhận nhập lại những sản phẩm đủ điều kiện bán lại và đã thực nhận.',
                    ]);
                }

                if ($restock > 0) {
                    $item = $line->chiTietDonHang;
                    $variant = $variants->get($item->BienTheID);
                    if (!$variant || ($item->SanPhamID !== null && (int) $variant->SanPhamID !== (int) $item->SanPhamID)) {
                        throw ValidationException::withMessages([
                            "ChiTiets.$index.SoLuongNhapLai" => 'Không xác định được biến thể gốc để nhập lại kho cho ' . $item->TenSanPham . '.',
                        ]);
                    }

                    $variant->SoLuong = (int) $variant->SoLuong + $restock;
                }

                if (!$line->fill([
                    'SoLuongDaNhan' => $received,
                    'SoLuongNhapLai' => $restock,
                    'GhiChu' => $input['GhiChu'] ?? null,
                ])->save()) {
                    throw new RuntimeException('Không thể lưu kết quả kiểm tra hàng trả về.');
                }
            }

            $stockChanges = [];
            foreach ($variants as $variant) {
                $stockBefore = (int) $variant->getOriginal('SoLuong');
                if (!$variant->save()) {
                    throw new RuntimeException('Không thể cập nhật tồn kho hàng trả về.');
                }
                $stockChanges[] = sprintf('Biến thể #%d: %d → %d', $variant->BienTheID, $stockBefore, $variant->SoLuong);
            }

            $refund->TrangThai = YeuCauDoiTra::STATUS_RECEIVED;
            if (!$refund->save()) {
                throw new RuntimeException('Không thể cập nhật trạng thái yêu cầu đổi trả.');
            }

            $restockTotal = array_sum(array_column($data['ChiTiets'], 'SoLuongNhapLai'));
            $description = "Đã nhận $receivedTotal sản phẩm, nhập lại kho $restockTotal sản phẩm.";
            if ($stockChanges !== []) {
                $description .= ' ' . implode('; ', $stockChanges) . '.';
            }

            $this->logRefund($refund, YeuCauDoiTra::STATUS_RECEIVED, $description, $adminId, $before,
                $lines->map->getAttributes()->values()->all());
        }, 3);

        return redirect()->route('admin.refund.index')->with('success', 'Đã ghi nhận hàng trả về và kết quả kiểm tra.');
    }

    private function logRefund(YeuCauDoiTra $refund, string $action, string $description, int $adminId, array $before, array $lines = []): void
    {
        $after = $refund->getAttributes();
        if ($lines !== []) {
            $after['ChiTiets'] = $lines;
        }
        $id = (int) $refund->getKey();
        $code = sprintf('YC%03d', $id);
        if (!SystemLogService::ghiNhatKy('DoiTra', $action, $code, $description, $adminId, $id, 'yeucaudoitra', $before, $after)) {
            throw new RuntimeException('Không thể ghi nhật ký đổi trả.');
        }
    }

    private function lockRefund($id, string $status): YeuCauDoiTra
    {
        $refund = YeuCauDoiTra::query()->lockForUpdate()->find($id);
        abort_if(!$refund, 404, 'Không tìm thấy yêu cầu đổi trả.');
        abort_unless(
            YeuCauDoiTra::canonicalStatus($refund->TrangThai) === $status,
            422,
            'Thao tác không phù hợp với trạng thái hiện tại của yêu cầu đổi trả.'
        );

        return $refund;
    }

    private function belongsToOrder(ChiTietYeuCauDoiTra $line, YeuCauDoiTra $refund): bool
    {
        return $line->chiTietDonHang !== null
            && (int) $line->chiTietDonHang->DonHangID === (int) $refund->DonHangID;
    }
}
