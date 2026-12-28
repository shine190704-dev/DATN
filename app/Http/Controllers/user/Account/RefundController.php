<?php

namespace App\Http\Controllers\user\Account;

use App\Http\Controllers\Controller;
use App\Models\DanhMuc;
use App\Models\DonHang;
use App\Models\LichSuDonHang;
use App\Models\NguoiDung;
use App\Models\YeuCauDoiTra;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class RefundController extends Controller
{
    // Khách được gửi yêu cầu trong 7 ngày kể từ ngày giao
    private const REFUND_DAYS = 7;
    private const MAX_IMAGES = 5;
    private const REQUEST_TYPES = ['DoiHang' => 'Đổi hàng', 'TraHang' => 'Trả hàng hoàn tiền'];

    // Đơn cũ lưu trạng thái bằng tiếng Việt, đơn mới lưu bằng mã, nên phải tìm cả hai
    private const DELIVERED_STATUSES = ['DaGiao', 'Đã giao', 'Đã giao thành công'];
    private const COMPLETED_STATUSES = ['HoanThanh', 'Hoàn thành'];

    // Trang "Yêu cầu đổi trả": các yêu cầu đã gửi và popup tạo yêu cầu mới
    public function index(Request $request)
    {
        return $this->showPage($request);
    }

    // Xem riêng 1 yêu cầu
    public function show(Request $request, $id)
    {
        return $this->showPage($request, (int) $id);
    }

    // Gửi yêu cầu đổi trả
    public function store(Request $request)
    {
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $userId = (int) session('NguoiDungID');
        $data = $this->validateRequest($request);
        $images = [];
        $video = null;

        try {
            foreach ($data['AnhMinhChung'] as $file) {  //lưu anh và video 
                $images[] = $this->saveFile($file);
            }

            if (!empty($data['VideoMinhChung'])) {
                $video = $this->saveFile($data['VideoMinhChung']);
            }

            DB::transaction(fn () => $this->createRefund($userId, $data, $images, $video));
        } catch (Throwable $e) {
            // Không tạo được yêu cầu thì xóa ảnh, video vừa tải lên
            Storage::disk('public')->delete(array_filter([...$images, $video]));

            throw $e;
        }

        return redirect()->route('refund.index')
            ->with('success', 'Đã gửi yêu cầu đổi trả. Cửa hàng sẽ xử lý trong thời gian sớm nhất.');
    }

    // Hủy yêu cầu, chỉ hủy được yêu cầu của mình và đang chờ xử lý
    public function cancel($id)
    {
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $canceled = YeuCauDoiTra::query()
            ->whereKey((int) $id)
            ->where('NguoiDungID', (int) session('NguoiDungID'))
            ->whereIn('TrangThai', YeuCauDoiTra::PENDING_STATUSES)
            ->update(['TrangThai' => YeuCauDoiTra::STATUS_CANCELED]);

        return $canceled
            ? redirect()->route('refund.index')->with('success', 'Đã hủy yêu cầu đổi trả.')
            : redirect()->route('refund.index')->with('error', 'Không thể hủy yêu cầu này. Chỉ yêu cầu của bạn đang chờ xử lý mới có thể hủy.');
    }

    // =========================
    // CÁC HÀM HỖ TRỢ
    // =========================

    // Có $id là xem riêng 1 yêu cầu, không có là xem tất cả
    private function showPage(Request $request, ?int $id = null)
    {
        if (!session()->has('NguoiDungID')) {
            return redirect()->route('login');
        }

        $userId = (int) session('NguoiDungID');
        $search = trim((string) $request->query('search', ''));
        $requests = $this->sentRequests($userId);

        if ($id !== null) {
            $requests = $requests->where('YeuCauDoiTraID', $id);
            abort_if($requests->isEmpty(), 404);
        } elseif ($search !== '') {
            $requests = $requests->filter(fn ($item) => $this->matchesSearch($item, $search));
        }

        return view('user.account.refund', [
            'user' => NguoiDung::find($userId),
            'danhMucs' => DanhMuc::all(),
            'requests' => $requests->values(),
            'eligibleOrders' => $this->eligibleOrders($userId),
            'search' => $search,
            'refundDays' => self::REFUND_DAYS,
            'requestTypes' => self::REQUEST_TYPES,
        ]);
    }

    // Các yêu cầu khách đã gửi, mới nhất nằm trên cùng
    private function sentRequests(int $userId)
    {
        return YeuCauDoiTra::query()
            ->join('donhang', 'donhang.DonHangID', '=', 'yeucaudoitra.DonHangID')
            ->where('yeucaudoitra.NguoiDungID', $userId)
            ->select('yeucaudoitra.*', 'donhang.MaDonHang')
            ->with('chiTiets.chiTietDonHang')
            ->orderByDesc('yeucaudoitra.YeuCauDoiTraID')
            ->get()
            // Mã hiện cho khách, ví dụ yêu cầu số 5 là YC005
            ->each(fn ($item) => $item->MaYeuCau = sprintf('YC%03d', $item->YeuCauDoiTraID));
    }

    // Tìm theo mã yêu cầu, mã đơn, loại yêu cầu, lý do, mô tả hoặc tên sản phẩm
    private function matchesSearch(YeuCauDoiTra $item, string $search): bool
    {
        $text = implode(' ', [
            $item->MaYeuCau,
            $item->MaDonHang,
            self::REQUEST_TYPES[$item->LoaiYeuCau] ?? $item->LoaiYeuCau,
            $item->LyDo,
            $item->MoTa,
            $item->chiTiets->pluck('chiTietDonHang.TenSanPham')->filter()->implode(' '),
        ]);

        return str_contains(Str::lower($text), Str::lower($search));
    }

    // Kiểm tra Đơn được đổi trả: của khách này, 
    //đã giao chưa quá 7 ngày và chưa gửi yêu cầu lần nào
    private function eligibleOrders(int $userId)
    {
        return DonHang::query()
            ->where('NguoiDungID', $userId)
            ->where('LoaiDonHang', DonHang::TYPE_PURCHASE)  //đã mua hàng
            ->whereIn('TrangThai', [...self::DELIVERED_STATUSES, ...self::COMPLETED_STATUSES])  //trạng thái đã hoan thành
            ->whereNotIn('DonHangID', YeuCauDoiTra::query()->select('DonHangID'))// không trong yc đổi trả
            ->with('chiTiets')
            ->orderByDesc('DonHangID')
            ->get()
            ->filter(fn ($order) => $this->withinRefundDays($order))
            ->values();
    }

    // Đơn giao chưa quá 7 ngày. Không có lịch sử giao thì tính từ lần cập nhật cuối của đơn.
    private function withinRefundDays(DonHang $order): bool
    {
        $deliveredAt = LichSuDonHang::query()
            ->where('DonHangID', $order->DonHangID)
            ->whereIn('TrangThaiMoi', self::DELIVERED_STATUSES)
            ->max('NgayCapNhat') ?? $order->NgayCapNhat;

        if (!$deliveredAt) {
            return false;
        }

        $deliveredAt = Carbon::parse($deliveredAt);

        return $deliveredAt <= now() && $deliveredAt > now()->subDays(self::REFUND_DAYS);
    }

    // Kiểm tra đơn và sản phẩm, rồi lưu yêu cầu vào database
    private function createRefund(int $userId, array $data, array $images, ?string $video): void
    {
        // Khóa đơn hàng, để bấm gửi 2 lần liên tục cũng chỉ tạo 1 yêu cầu
        DonHang::query()->whereKey((int) $data['DonHangID'])->lockForUpdate()->first();

        $order = $this->eligibleOrders($userId)->firstWhere('DonHangID', (int) $data['DonHangID']);

        if (!$order) {
            $this->fail('DonHangID', 'Đơn hàng này không đủ điều kiện đổi trả (đã có yêu cầu, chưa giao hoặc đã quá hạn).');
        }

        foreach ($data['ChiTiets'] as $detail) {
            $item = $order->chiTiets->firstWhere('ChiTietDonHangID', (int) $detail['ChiTietDonHangID']);

            if (!$item) {
                $this->fail('ChiTiets', 'Có sản phẩm không thuộc đơn hàng đã chọn.');
            }

            if ((int) $detail['SoLuongDoiTra'] > $item->SoLuong) {
                $this->fail('ChiTiets', "Số lượng đổi trả vượt quá số lượng còn đủ điều kiện của {$item->TenSanPham}.");
            }
        }

        $refund = YeuCauDoiTra::create([
            'DonHangID' => $order->DonHangID,
            'NguoiDungID' => $userId,
            'LoaiYeuCau' => $data['LoaiYeuCau'],
            'MoTa' => $data['MoTa'],
            'AnhMinhChung' => json_encode($images, JSON_UNESCAPED_SLASHES),
            'VideoMinhChung' => $video,
            'TrangThai' => YeuCauDoiTra::STATUS_PENDING,
            'NgayYeuCau' => now(),
        ]);

        foreach ($data['ChiTiets'] as $detail) {
            $refund->chiTiets()->create([
                'ChiTietDonHangID' => (int) $detail['ChiTietDonHangID'],
                'SoLuongDoiTra' => (int) $detail['SoLuongDoiTra'],
            ]);
        }
    }

    // Dừng lại và báo lỗi ở ô $field trên form
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    // Lưu ảnh hoặc video vào storage/app/public/refunds, trả về đường dẫn.
    // Đặt tên ngắn vì cột AnhMinhChung chứa đường dẫn của cả 5 ảnh.
    private function saveFile(UploadedFile $file): string
    {
        $path = $file->storeAs('refunds', Str::random(24) . '.' . $file->extension(), 'public');

        return $path ?: throw new RuntimeException('Không thể lưu tệp minh chứng.');
    }

    // Kiểm tra dữ liệu khách nhập trong form
    private function validateRequest(Request $request): array
    {
        return $request->validate([
            'DonHangID' => ['required', 'integer'],
            'LoaiYeuCau' => ['required', 'string', Rule::in(array_keys(self::REQUEST_TYPES))],
            'MoTa' => ['required', 'string', 'max:1000'],

            // Các sản phẩm khách chọn đổi trả
            'ChiTiets' => ['required', 'array', 'min:1'],
            'ChiTiets.*' => ['required', 'array:ChiTietDonHangID,SoLuongDoiTra'],
            'ChiTiets.*.ChiTietDonHangID' => ['required', 'integer', 'min:1', 'distinct'],
            'ChiTiets.*.SoLuongDoiTra' => ['required', 'integer', 'min:1'],

            // Minh chứng: 1 đến 5 ảnh, mỗi ảnh tối đa 5 MB. Video không bắt buộc, tối đa 20 MB.
            'AnhMinhChung' => ['required', 'array', 'min:1', 'max:' . self::MAX_IMAGES],
            'AnhMinhChung.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'VideoMinhChung' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime,video/webm', 'max:20480'],
        ], [
            'DonHangID.required' => 'Vui lòng chọn đơn hàng.',
            'DonHangID.integer' => 'Đơn hàng không hợp lệ.',
            'LoaiYeuCau.required' => 'Vui lòng chọn loại yêu cầu.',
            'LoaiYeuCau.in' => 'Loại yêu cầu không hợp lệ.',
            'MoTa.required' => 'Vui lòng nhập mô tả chi tiết.',
            'MoTa.max' => 'Mô tả tối đa 1000 ký tự.',

            'ChiTiets.required' => 'Đơn hàng này không còn sản phẩm đủ điều kiện đổi trả.',
            'ChiTiets.array' => 'Danh sách sản phẩm đổi trả không hợp lệ.',
            'ChiTiets.min' => 'Đơn hàng này không còn sản phẩm đủ điều kiện đổi trả.',
            'ChiTiets.*.required' => 'Dòng sản phẩm đổi trả không hợp lệ.',
            'ChiTiets.*.array' => 'Dòng sản phẩm đổi trả không hợp lệ.',
            'ChiTiets.*.ChiTietDonHangID.distinct' => 'Mỗi dòng sản phẩm chỉ được chọn một lần.',
            'ChiTiets.*.ChiTietDonHangID.*' => 'Sản phẩm đổi trả không hợp lệ.',
            'ChiTiets.*.SoLuongDoiTra.*' => 'Số lượng đổi trả phải là số nguyên từ 1 trở lên.',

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
    }
}
