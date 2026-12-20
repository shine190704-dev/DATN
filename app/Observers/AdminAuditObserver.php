<?php

namespace App\Observers;

use App\Models\BienThe;
use App\Models\ChiTietPhieuNhapHang;
use App\Models\DanhGia;
use App\Models\DanhMuc;
use App\Models\HinhAnhSanPham;
use App\Models\MaGiamGia;
use App\Models\NguoiDung;
use App\Models\NhaCungCap;
use App\Models\PhieuNhapHang;
use App\Models\SanPham;
use App\Models\ThuongHieu;
use App\Services\SystemLogService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use RuntimeException;

class AdminAuditObserver
{
    private const SECTIONS = [
        'category' => ['DanhMuc', [DanhMuc::class]],
        'brand' => ['ThuongHieu', [ThuongHieu::class]],
        'supplier' => ['NhaCungCap', [NhaCungCap::class]],
        'promotion' => ['KhuyenMai', [MaGiamGia::class]],
        'product' => ['SanPham', [SanPham::class, BienThe::class, HinhAnhSanPham::class]],
        'purchase' => ['NhapHang', [PhieuNhapHang::class, ChiTietPhieuNhapHang::class, SanPham::class, BienThe::class]],
        'review' => ['DanhGia', [DanhGia::class]],
        'customer' => ['KhachHang', [NguoiDung::class]],
        'employee' => ['NhanVien', [NguoiDung::class]],
        'account' => ['TaiKhoan', [NguoiDung::class]],
    ];

    public static function register(): void
    {
        $models = array_unique(array_merge(...array_column(self::SECTIONS, 1)));
        foreach ($models as $model) {
            $model::observe(self::class);
        }
    }

    // Xác định phân hệ theo tên route và HTTP method để middleware chỉ áp dụng cho các thao tác ghi đã đăng ký.
    public static function section(Request $request): ?array
    {
        $route = explode('.', $request->route()?->getName() ?? '', 3);

        return $route[0] === 'admin' && in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            ? (self::SECTIONS[$route[1] ?? ''] ?? null)
            : null;
    }

    public function created(Model $model): void
    {
        $this->write($model, 'Them', null, $model->getAttributes());
    }

    public function updated(Model $model): void
    {
        $table = $model->getTable();
        $old = SystemLogService::snapshot($table, $model->getRawOriginal());
        $new = SystemLogService::snapshot($table, $model->getAttributes());
        $changes = $model->getChanges();
        $passwordChanged = array_key_exists('MatKhau', $changes);
        $privateChanges = array_diff_key($changes, $new, array_flip([
            'NgayCapNhat', 'updated_at', 'MatKhau', 'MaDatLaiMatKhau', 'ThoiGianHetHanMaDatLaiMatKhau',
        ]));

        if ($privateChanges !== []) {
            $new['ThongTinRiengDaDoi'] = true;
        }
        if ($passwordChanged) {
            $new['DaDoiMatKhau'] = true;
        }
        if ($old != $new) {
            $this->write($model, $passwordChanged ? 'DoiMatKhau' : 'CapNhat', $old, $new);
        }
    }

    public function deleted(Model $model): void
    {
        $this->write($model, 'Xoa', $model->getAttributes(), null);
    }

    private function write(Model $model, string $action, ?array $old, ?array $new): void
    {
        $section = self::section(request());
        if (!$section || !in_array($model::class, $section[1], true) || !SystemLogService::supportsDetails()) {
            return;
        }

        $id = (int) $model->getKey();
        $label = class_basename($model) . ' #' . $id;
        if (!SystemLogService::ghiNhatKy($section[0], $action, $label, match ($action) {
            'Them' => "Thêm $label.",
            'Xoa' => "Xóa $label.",
            'DoiMatKhau' => "Đổi mật khẩu $label.",
            default => "Cập nhật $label.",
        }, doiTuongID: $id, bang: $model->getTable(), duLieuCu: $old, duLieuMoi: $new)) {
            throw new RuntimeException('Không thể ghi nhật ký thao tác quản trị.');
        }
    }
}
