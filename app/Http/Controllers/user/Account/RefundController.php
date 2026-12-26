<?php

namespace App\Http\Controllers\user\Account;

use App\Http\Controllers\Controller;
use App\Models\ChiTietDonHang;
use App\Models\DanhMuc;
use App\Models\DonHang;
use App\Models\LichSuDonHang;
use App\Models\NguoiDung;
use App\Models\YeuCauDoiTra;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class RefundController extends Controller
{
    private const REFUND_DAYS = 7;
    private const MAX_IMAGES = 5;
    private const EVIDENCE_PATH_LIMIT = 225;
    private const DELIVERED_STATUSES = ['DaGiao', 'Đã giao', 'Đã giao thành công'];
    private const REQUEST_TYPES = ['DoiHang' => 'Đổi hàng', 'TraHang' => 'Trả hàng hoàn tiền'];
    private const REASONS = [
        'Sản phẩm bị lỗi',
        'Giao sai sản phẩm',
        'Sai màu sắc hoặc kích thước',
        'Sản phẩm bị hư hỏng',
        'Khác',
    ];
    private const INELIGIBLE_ORDER = 'Đơn hàng này không đủ điều kiện đổi trả (đã có yêu cầu, chưa giao hoặc đã quá hạn).';

    public function index(Request $request)
    {
        return $this->renderRequests($request);
    }

    public function show(Request $request, $id)
    {
        return $this->renderRequests($request, (int) $id);
    }

    private function renderRequests(Request $request, ?int $id = null)
    {
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $userId = (int) session('NguoiDungID');
        $search = trim((string) $request->query('search', ''));

        $refund = YeuCauDoiTra::query()->from('yeucaudoitra as yc')
            ->join('donhang as dh', 'dh.DonHangID', '=', 'yc.DonHangID')
            ->with('chiTiets.chiTietDonHang')
            ->where('yc.NguoiDungID', $userId)
            ->orderByDesc('yc.YeuCauDoiTraID')
            ->select([
                'yc.YeuCauDoiTraID',
                'yc.LoaiYeuCau',
                'yc.LyDo',
                'yc.MoTa',
                'yc.AnhMinhChung',
                'yc.VideoMinhChung',
                'yc.TrangThai',
                'yc.GhiChuXuLy',
                'yc.NgayYeuCau',
                'dh.MaDonHang',
            ]);

        if ($id !== null) {
            $refund->where('yc.YeuCauDoiTraID', $id);
        }

        $requests = $refund->get()->each(function ($r) {
            $r->MaYeuCau = 'YC' . str_pad($r->YeuCauDoiTraID, 3, '0', STR_PAD_LEFT);
        });
        abort_if($id !== null && $requests->isEmpty(), 404);

        if ($id === null && $search !== '') {
            $needle = Str::lower($search);
            $requests = $requests->filter(function ($r) use ($needle) {
                $products = $r->chiTiets
                    ->map(fn ($detail) => $detail->chiTietDonHang?->TenSanPham)
                    ->filter()->implode(' ');
                $text = Str::lower(implode(' ', [
                    $r->MaYeuCau,
                    $r->MaDonHang,
                    self::REQUEST_TYPES[$r->LoaiYeuCau] ?? $r->LoaiYeuCau,
                    $r->LyDo,
                    $r->MoTa,
                    $products,
                ]));

                return str_contains($text, $needle);
            })->values();
        }

        $eligibleOrders = $this->eligibleOrders($userId);
        $preselect = $request->query('order');
        $notice = null;

        if ($preselect && (!is_scalar($preselect) || !$eligibleOrders->contains('DonHangID', (int) $preselect))) {
            $notice = self::INELIGIBLE_ORDER;
            $preselect = null;
        }

        $user = NguoiDung::query()->where('NguoiDungID', $userId)->first();
        $danhMucs = DanhMuc::query()->get();

        return view('user.account.refund', [
            'requests' => $requests,
            'eligibleOrders' => $eligibleOrders,
            'preselect' => $preselect,
            'notice' => $notice,
            'search' => $search,
            'refundDays' => self::REFUND_DAYS,
            'requestTypes' => self::REQUEST_TYPES,
            'user' => $user,
            'danhMucs' => $danhMucs,
        ]);
    }

    public function store(Request $request)
    {
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $userId = (int) session('NguoiDungID');
        $data = $request->validate([
            'DonHangID' => ['required', 'integer'],
            'ChiTiets' => ['required', 'array', 'min:1'],
            'ChiTiets.*' => ['required', 'array:ChiTietDonHangID,SoLuongDoiTra'],
            'ChiTiets.*.ChiTietDonHangID' => ['required', 'integer', 'min:1', 'distinct'],
            'ChiTiets.*.SoLuongDoiTra' => ['required', 'integer', 'min:1'],
            'LoaiYeuCau' => ['required', 'string', Rule::in(array_keys(self::REQUEST_TYPES))],
            'LyDo' => ['nullable', 'string', 'max:100', Rule::in(self::REASONS)],
            'MoTa' => ['required', 'string', 'max:1000'],
            'AnhMinhChung' => ['required', 'array', 'min:1', 'max:' . self::MAX_IMAGES],
            'AnhMinhChung.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'VideoMinhChung' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime,video/webm', 'max:20480'],
        ], [
            'DonHangID.required' => 'Vui lòng chọn đơn hàng.',
            'DonHangID.integer' => 'Đơn hàng không hợp lệ.',
            'ChiTiets.required' => 'Đơn hàng này không còn sản phẩm đủ điều kiện đổi trả.',
            'ChiTiets.array' => 'Danh sách sản phẩm đổi trả không hợp lệ.',
            'ChiTiets.min' => 'Đơn hàng này không còn sản phẩm đủ điều kiện đổi trả.',
            'ChiTiets.*.required' => 'Dòng sản phẩm đổi trả không hợp lệ.',
            'ChiTiets.*.array' => 'Dòng sản phẩm đổi trả không hợp lệ.',
            'ChiTiets.*.ChiTietDonHangID.distinct' => 'Mỗi dòng sản phẩm chỉ được chọn một lần.',
            'ChiTiets.*.ChiTietDonHangID.*' => 'Sản phẩm đổi trả không hợp lệ.',
            'ChiTiets.*.SoLuongDoiTra.*' => 'Số lượng đổi trả phải là số nguyên từ 1 trở lên.',
            'LoaiYeuCau.required' => 'Vui lòng chọn loại yêu cầu.',
            'LoaiYeuCau.in' => 'Loại yêu cầu không hợp lệ.',
            'LyDo.in' => 'Lý do đổi trả không hợp lệ.',
            'MoTa.required' => 'Vui lòng nhập mô tả chi tiết.',
            'MoTa.max' => 'Mô tả tối đa 1000 ký tự.',
            'AnhMinhChung.required' => 'Vui lòng thêm ít nhất 1 ảnh minh chứng.',
            'AnhMinhChung.min' => 'Vui lòng thêm ít nhất 1 ảnh minh chứng.',
            'AnhMinhChung.max' => 'Chỉ được tải tối đa ' . self::MAX_IMAGES . ' ảnh.',
            'AnhMinhChung.*.image' => 'Tệp tải lên phải là ảnh.',
            'AnhMinhChung.*.mimes' => 'Ảnh phải có dạng JPG, PNG hoặc WebP.',
            'AnhMinhChung.*.max' => 'Mỗi ảnh tối đa 5 MB.',
            'AnhMinhChung.*.uploaded' => 'Tải ảnh lên thất bại, ảnh có thể quá lớn.',
            'VideoMinhChung.mimetypes' => 'Video phải có dạng MP4, MOV hoặc WebM.',
            'VideoMinhChung.max' => 'Video tối đa 20 MB.',
            'VideoMinhChung.uploaded' => 'Tải video lên thất bại, video có thể quá lớn.',
        ]);

        $order = $this->eligibleOrders($userId, (int) $data['DonHangID'])->first();
        if (!$order) {
            throw ValidationException::withMessages(['DonHangID' => self::INELIGIBLE_ORDER]);
        }

        $paths = [];
        $videoPath = null;

        try {
            foreach ($data['AnhMinhChung'] as $file) {
                $path = $this->evidencePath($file);
                $paths[] = $path;
                $this->storeEvidence($file, $path);
            }

            if (!empty($data['VideoMinhChung'])) {
                $videoPath = $this->evidencePath($data['VideoMinhChung']);
                $this->storeEvidence($data['VideoMinhChung'], $videoPath);
            }

            $imagePaths = json_encode($paths, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (strlen($imagePaths) > self::EVIDENCE_PATH_LIMIT) {
                throw ValidationException::withMessages(['AnhMinhChung' => 'Đường dẫn ảnh vượt quá giới hạn lưu trữ.']);
            }

            if ($videoPath !== null && strlen($videoPath) > self::EVIDENCE_PATH_LIMIT) {
                throw ValidationException::withMessages(['VideoMinhChung' => 'Đường dẫn video vượt quá giới hạn lưu trữ.']);
            }

            DB::transaction(function () use ($order, $userId, $data, $imagePaths, $videoPath) {
                // Khóa đơn hàng để các lần gửi cho cùng một đơn được kiểm tra lần lượt.
                $order = $this->eligibleOrderQuery($userId)
                    ->whereKey($order->DonHangID)
                    ->lockForUpdate()
                    ->first();

                if (!$order || !$this->withinRefundWindow($order, $this->deliveredDates([$order->DonHangID]))) {
                    throw ValidationException::withMessages(['DonHangID' => self::INELIGIBLE_ORDER]);
                }

                $refund = YeuCauDoiTra::query()
                    ->where('DonHangID', $order->DonHangID)
                    ->lockForUpdate()
                    ->first(['YeuCauDoiTraID']);

                if ($refund) {
                    throw ValidationException::withMessages(['DonHangID' => 'Đơn hàng này đã có yêu cầu đổi trả.']);
                }

                $items = $this->orderItems([$order->DonHangID])
                    ->whereKey(array_column($data['ChiTiets'], 'ChiTietDonHangID'))
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('ChiTietDonHangID');

                $details = [];
                foreach ($data['ChiTiets'] as $detail) {
                    $item = $items->get((int) $detail['ChiTietDonHangID']);
                    if (!$item) {
                        throw ValidationException::withMessages(['ChiTiets' => 'Có sản phẩm không thuộc đơn hàng đã chọn.']);
                    }

                    $quantity = (int) $detail['SoLuongDoiTra'];
                    if ($quantity > $this->remainingQuantity($item)) {
                        throw ValidationException::withMessages([
                            'ChiTiets' => 'Số lượng đổi trả vượt quá số lượng còn đủ điều kiện của ' . $item->TenSanPham . '.',
                        ]);
                    }

                    $details[] = [
                        'ChiTietDonHangID' => $item->ChiTietDonHangID,
                        'SoLuongDoiTra' => $quantity,
                        'SoLuongDaNhan' => 0,
                        'SoLuongNhapLai' => 0,
                        'SoTienHoan' => null,
                        'GhiChu' => null,
                    ];
                }

                $refund = new YeuCauDoiTra([
                    'LoaiYeuCau' => $data['LoaiYeuCau'],
                    'LyDo' => $data['LyDo'] ?? null,
                    'MoTa' => $data['MoTa'],
                    'AnhMinhChung' => $imagePaths,
                    'VideoMinhChung' => $videoPath,
                    'SoTienHoan' => null,
                    'TrangThai' => YeuCauDoiTra::STATUS_PENDING,
                    'GhiChuXuLy' => null,
                    'NgayYeuCau' => now(),
                    'NgayXuLy' => null,
                    'NgayHoanTat' => null,
                    'DonHangID' => $order->DonHangID,
                    'NguoiDungID' => $userId,
                    'NguoiXuLyID' => null,
                ]);

                if (!$refund->save()) {
                    throw new RuntimeException('Không thể lưu yêu cầu đổi trả.');
                }

                foreach ($details as $detail) {
                    if (!$refund->chiTiets()->make($detail)->save()) {
                        throw new RuntimeException('Không thể lưu chi tiết yêu cầu đổi trả.');
                    }
                }
            });
        } catch (Throwable $e) {
            if ($videoPath !== null) {
                $paths[] = $videoPath;
            }

            if ($paths !== []) {
                Storage::disk('public')->delete($paths);
            }

            throw $e;
        }

        return redirect()->route('refund.index')
            ->with('success', 'Đã gửi yêu cầu đổi trả. Cửa hàng sẽ xử lý trong thời gian sớm nhất.');
    }

    public function cancel($id)
    {
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $userId = (int) session('NguoiDungID');
        $refund = YeuCauDoiTra::query()
            ->whereKey((int) $id)
            ->where('NguoiDungID', $userId)
            ->whereIn('TrangThai', YeuCauDoiTra::PENDING_STATUSES)
            ->update(['TrangThai' => 'DaHuy']);

        if ($refund === 0) {
            return redirect()->route('refund.index')
                ->with('error', 'Không thể hủy yêu cầu này. Chỉ yêu cầu của bạn đang chờ xử lý mới có thể hủy.');
        }

        return redirect()->route('refund.index')->with('success', 'Đã hủy yêu cầu đổi trả.');
    }

    private function evidencePath(UploadedFile $file): string
    {
        // Tên ngắn để JSON chứa đủ 5 đường dẫn trong cột VARCHAR(225).
        return 'refunds/' . Str::random(24) . '.' . $file->extension();
    }

    private function storeEvidence(UploadedFile $file, string $path): void
    {
        if (Storage::disk('public')->putFileAs(dirname($path), $file, basename($path)) === false) {
            throw new RuntimeException('Không thể lưu tệp minh chứng.');
        }
    }

    private function eligibleOrderQuery(int $userId): Builder
    {
        return DonHang::query()
            ->where('NguoiDungID', $userId)
            ->when(DonHang::supportsReplacement(), fn (Builder $query) => $query->where('LoaiDonHang', DonHang::TYPE_PURCHASE))
            ->whereIn('TrangThai', [...self::DELIVERED_STATUSES, 'HoanThanh', 'Hoàn thành']);
    }

    private function eligibleOrders(int $userId, ?int $id = null): Collection
    {
        $orders = $this->eligibleOrderQuery($userId)
            ->whereNotIn('DonHangID', YeuCauDoiTra::query()->select('DonHangID'))
            ->when($id !== null, fn (Builder $query) => $query->whereKey($id))
            ->orderByDesc('DonHangID')
            ->get(['DonHangID', 'MaDonHang', 'NgayCapNhat']);

        if ($orders->isEmpty()) {
            return $orders;
        }

        $deliveredAt = $this->deliveredDates($orders->modelKeys());
        $orders = $orders->filter(fn (DonHang $o) => $this->withinRefundWindow($o, $deliveredAt));

        if ($id !== null || $orders->isEmpty()) {
            return $orders;
        }

        $itemsByOrder = $this->orderItems($orders->modelKeys())->get()
            ->groupBy('DonHangID');

        return $orders->filter(fn (DonHang $o) => $itemsByOrder->get($o->DonHangID, collect())
            ->contains(fn (ChiTietDonHang $item) => $this->remainingQuantity($item) > 0)
        )->map(function (DonHang $o) use ($itemsByOrder) {
            $items = $itemsByOrder->get($o->DonHangID);
            $tenSp = $items->pluck('TenSanPham')->unique()->implode(', ');
            $o->Nhan = Str::limit($o->MaDonHang . ' - ' . $tenSp, 70);
            $o->setRelation('refundItems', $items->each(function (ChiTietDonHang $item) {
                $item->SoLuongConDoiTra = $this->remainingQuantity($item);
            }));

            return $o;
        })->values();
    }

    private function orderItems(array $orderIds): Builder
    {
        return ChiTietDonHang::query()
            ->whereIn('DonHangID', $orderIds)
            ->withSum('chiTietYeuCauDoiTras as SoLuongDaYeuCau', 'SoLuongDoiTra')
            ->orderBy('ChiTietDonHangID');
    }

    private function remainingQuantity(ChiTietDonHang $item): int
    {
        return max(0, (int) $item->SoLuong - (int) $item->SoLuongDaYeuCau);
    }

    private function deliveredDates(array $ids): Collection
    {
        if (!Schema::hasTable('lichsudonhang')) {
            return collect();
        }

        return LichSuDonHang::query()
            ->whereIn('DonHangID', $ids)
            ->whereIn('TrangThaiMoi', self::DELIVERED_STATUSES)
            ->groupBy('DonHangID')
            ->selectRaw('DonHangID, MAX(NgayCapNhat) as GiaoLuc')
            ->pluck('GiaoLuc', 'DonHangID');
    }

    private function withinRefundWindow(DonHang $o, Collection $deliveredAt): bool
    {
        $at = $deliveredAt->get($o->DonHangID) ?? $o->NgayCapNhat;
        if (!$at) {
            return false;
        }

        $at = Carbon::parse($at);
        $now = now();

        return $at->lessThanOrEqualTo($now) && $at->addDays(self::REFUND_DAYS)->greaterThan($now);
    }
}
