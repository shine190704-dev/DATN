<?php

namespace App\Services;

use App\Models\NhatKyHeThong;
use App\Models\NguoiDung;
use Illuminate\Support\Facades\Schema;

class SystemLogService
{
    private const AUDIT_FIELDS = [
        'donhang' => ['TrangThai', 'TrangThaiThanhToan', 'LoaiDonHang', 'YeuCauDoiTraID', 'TongTien', 'PhiVanChuyen', 'SoTienGiam', 'SanPhams'],
        'yeucaudoitra' => ['TrangThai', 'LoaiYeuCau', 'DonHangID', 'SoTienHoan', 'NguoiXuLyID', 'NgayXuLy', 'NgayHoanTat', 'ChiTiets'],
        'danhmuc' => ['TenDanhMuc', 'TrangThai'],
        'thuonghieu' => ['TenThuongHieu', 'MaThuongHieu', 'TrangThai'],
        'nhacungcap' => ['TenNhaCungCap', 'TrangThai'],
        'magiamgia' => ['MaCode', 'LoaiGiamGia', 'GiaTriGiam', 'GiaTriDonHangToiThieu', 'NgayBatDau', 'NgayHetHan', 'SoLuongPhatHanh', 'TrangThai'],
        'sanpham' => ['TenSanPham', 'MaSKU', 'Gia', 'TrangThai', 'NoiBat', 'DanhMucID', 'ThuongHieuID', 'NhaCungCapID'],
        'bienthe' => ['MaSKU', 'SanPhamID', 'MauSac', 'KichThuoc', 'GiaBienThe', 'GiaVon', 'SoLuong', 'SoLuongTamGiu', 'LuongTonKhoThap'],
        'hinhanhsanpham' => ['SanPhamID', 'AnhDaiDien'],
        'phieunhaphang' => ['MaPhieuNhapHang', 'TrangThai', 'TongTien', 'NhaCungCapID'],
        'chitietphieunhaphang' => ['PhieuNhapHangID', 'BienTheID', 'SoLuongNhap', 'GiaNhap', 'ThanhTien'],
        'danhgia' => ['TrangThai', 'SanPhamID', 'DiemDanhGia'],
        'nguoidung' => ['Ho', 'Ten', 'VaiTro', 'TrangThai', 'DaDoiMatKhau', 'TrangThaiPhien'],
    ];

    // Thông tin liên hệ chỉ được báo là có thay đổi, không lưu nội dung vào nhật ký.
    private const PRIVATE_FIELDS = [
        'nhacungcap' => ['SoDienThoai', 'Email', 'DiaChi'],
        'nguoidung' => ['SoDienThoai', 'Email', 'NgaySinh'],
    ];

    public static function supportsDetails(): bool
    {
        return Schema::hasColumns('nhatkyhethong', ['DoiTuongID', 'DuLieuCu', 'DuLieuMoi']);
    }

    // Tra vai trò và trạng thái hiện tại theo ID tài khoản. Nơi gọi kiểm tra thêm quyền cần thiết của từng thao tác.
    public static function activeActor(?int $id): ?NguoiDung
    {
        if (!$id) {
            return null;
        }

        return NguoiDung::query()->whereKey($id)->whereIn('VaiTro', ['Admin', 'NhanVien'])
            ->where('TrangThai', 'HoatDong')->first();
    }

    public static function snapshot(string $table, ?array $attributes): ?array
    {
        if ($attributes === null) {
            return null;
        }

        // Chỉ lưu trường nghiệp vụ đã duyệt. Không ghi nội dung yêu cầu hoặc thông tin liên hệ.
        $snapshot = array_intersect_key($attributes, array_flip(self::AUDIT_FIELDS[$table] ?? []));
        if (($attributes['ThongTinRiengDaDoi'] ?? false) === true) {
            $snapshot['ThongTinRiengDaDoi'] = true;
        }
        if (isset($snapshot['SanPhams'])) {
            $fields = array_flip(['BienTheID', 'TenSanPham', 'MauSac', 'KichThuoc', 'SoLuong']);
            $snapshot['SanPhams'] = array_map(fn (array $line) => array_intersect_key($line, $fields), $snapshot['SanPhams']);
        }
        if (isset($snapshot['ChiTiets'])) {
            $fields = array_flip(['ChiTietYeuCauDoiTraID', 'SoLuongDaNhan', 'SoLuongNhapLai', 'SoTienHoan']);
            $snapshot['ChiTiets'] = array_map(fn (array $line) => array_intersect_key($line, $fields), $snapshot['ChiTiets']);
        }

        return $snapshot;
    }

    /**
     * Ghi nhật ký thao tác của Admin và Nhân viên.
     */
    public static function ghiNhatKy(
        string $phanHe,
        string $hanhDong,
        string $doiTuong,
        string $moTa,
        ?int $nguoiThaoTacID = null,
        ?int $doiTuongID = null,
        ?string $bang = null,
        ?array $duLieuCu = null,
        ?array $duLieuMoi = null
    ): bool {

        // 1. Lấy ID người đang đăng nhập quản trị
        $nguoiThaoTacID = $nguoiThaoTacID
            ?? session('AdminNguoiDungID');

        // Không ghi nhật ký của khách hàng
        if (!Schema::hasTable('nhatkyhethong') || !self::activeActor($nguoiThaoTacID)) {
            return false;
        }

        // 3. Lưu nhật ký hệ thống
        $log = [
            'PhanHe' => $phanHe,
            'HanhDong' => $hanhDong,
            'DoiTuong' => $doiTuong,
            'MoTa' => $moTa,
            'NgayTao' => now(),
            'NguoiThaoTacID' => $nguoiThaoTacID,
        ];
        if ($bang !== null && self::supportsDetails()) {
            if ($duLieuCu !== null && $duLieuMoi !== null) {
                foreach (self::PRIVATE_FIELDS[$bang] ?? [] as $field) {
                    if (($duLieuCu[$field] ?? null) != ($duLieuMoi[$field] ?? null)) {
                        $duLieuMoi['ThongTinRiengDaDoi'] = true;
                    }
                }
            }
            $log += [
                'DoiTuongID' => $doiTuongID,
                'DuLieuCu' => self::snapshot($bang, $duLieuCu),
                'DuLieuMoi' => self::snapshot($bang, $duLieuMoi),
            ];
        }

        return (new NhatKyHeThong($log))->save();
    }
}
