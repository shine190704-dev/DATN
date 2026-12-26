<?php

namespace App\Support;

use App\Models\NhatKyHeThong;
use Illuminate\Support\Str;

class SystemLogPresenter
{
    public const MODULES = [
        'DonHang' => 'Đơn hàng', 'DoiTra' => 'Đổi trả', 'DanhMuc' => 'Danh mục',
        'ThuongHieu' => 'Thương hiệu', 'NhaCungCap' => 'Nhà cung cấp',
        'KhuyenMai' => 'Khuyến mãi', 'SanPham' => 'Sản phẩm', 'NhapHang' => 'Nhập hàng',
        'DanhGia' => 'Đánh giá', 'KhachHang' => 'Khách hàng', 'NhanVien' => 'Nhân viên',
        'TaiKhoan' => 'Tài khoản',
    ];

    public const ACTIONS = [
        'Them' => 'Thêm mới', 'CapNhat' => 'Cập nhật', 'Xoa' => 'Xóa',
        'DangNhap' => 'Đăng nhập', 'DangXuat' => 'Đăng xuất', 'DoiMatKhau' => 'Đổi mật khẩu',
        'TaoDonHang' => 'Tạo đơn hàng', 'DaXacNhan' => 'Xác nhận', 'DangGiao' => 'Đang giao',
        'DaGiao' => 'Đã giao', 'DaHuy' => 'Hủy', 'HoanThanh' => 'Hoàn thành',
        'DaDuyet' => 'Chấp thuận', 'TuChoi' => 'Từ chối', 'DaNhanHang' => 'Đã nhận hàng',
        'ChuyenTraHang' => 'Chuyển sang trả hàng', 'HoanTien' => 'Hoàn tiền',
        'TaoDonThayThe' => 'Tạo đơn thay thế', 'Khoa' => 'Khóa', 'MoKhoa' => 'Mở khóa',
        'create' => 'Thêm mới', 'update' => 'Cập nhật', 'delete' => 'Xóa',
    ];

    public const ROLES = ['Admin' => 'Admin', 'NhanVien' => 'Nhân viên'];

    private const TARGETS = self::MODULES + [
        'BienThe' => 'Biến thể', 'HinhAnhSanPham' => 'Hình ảnh sản phẩm',
        'MaGiamGia' => 'Mã giảm giá', 'PhieuNhapHang' => 'Phiếu nhập hàng',
        'ChiTietPhieuNhapHang' => 'Chi tiết phiếu nhập hàng', 'NguoiDung' => 'Tài khoản',
    ];

    // Chỉ đưa các trường nghiệp vụ đã biết ra HTML, kể cả khi đọc nhật ký cũ.
    private const FIELDS = [
        'TrangThai' => 'Trạng thái', 'TrangThaiThanhToan' => 'Thanh toán',
        'LoaiDonHang' => 'Loại đơn hàng', 'DonHangID' => 'ID đơn hàng',
        'YeuCauDoiTraID' => 'ID yêu cầu đổi trả', 'LoaiYeuCau' => 'Loại yêu cầu',
        'TongTien' => 'Tổng tiền', 'PhiVanChuyen' => 'Phí vận chuyển', 'SoTienGiam' => 'Số tiền giảm',
        'SoTienHoan' => 'Số tiền hoàn', 'NguoiXuLyID' => 'ID người xử lý',
        'NgayXuLy' => 'Ngày xử lý', 'NgayHoanTat' => 'Ngày hoàn tất',
        'TenDanhMuc' => 'Tên danh mục', 'TenThuongHieu' => 'Tên thương hiệu',
        'MaThuongHieu' => 'Mã thương hiệu', 'TenNhaCungCap' => 'Tên nhà cung cấp',
        'MaCode' => 'Mã khuyến mãi', 'LoaiGiamGia' => 'Loại giảm giá', 'GiaTriGiam' => 'Giá trị giảm',
        'GiaTriDonHangToiThieu' => 'Giá trị đơn tối thiểu', 'NgayBatDau' => 'Ngày bắt đầu',
        'NgayHetHan' => 'Ngày hết hạn', 'SoLuongPhatHanh' => 'Số lượng phát hành',
        'TenSanPham' => 'Tên sản phẩm', 'MaSKU' => 'Mã SKU', 'Gia' => 'Giá bán',
        'NoiBat' => 'Nổi bật', 'DanhMucID' => 'ID danh mục', 'ThuongHieuID' => 'ID thương hiệu',
        'NhaCungCapID' => 'ID nhà cung cấp', 'SanPhamID' => 'ID sản phẩm',
        'MauSac' => 'Màu sắc', 'KichThuoc' => 'Kích thước', 'GiaBienThe' => 'Giá biến thể',
        'GiaVon' => 'Giá vốn', 'SoLuong' => 'Số lượng', 'SoLuongTamGiu' => 'Số lượng tạm giữ',
        'LuongTonKhoThap' => 'Ngưỡng tồn kho thấp', 'AnhDaiDien' => 'Ảnh đại diện',
        'MaPhieuNhapHang' => 'Mã phiếu nhập', 'PhieuNhapHangID' => 'ID phiếu nhập',
        'BienTheID' => 'ID biến thể', 'SoLuongNhap' => 'Số lượng nhập',
        'GiaNhap' => 'Giá nhập', 'ThanhTien' => 'Thành tiền', 'DiemDanhGia' => 'Điểm đánh giá',
        'Ho' => 'Họ', 'Ten' => 'Tên',
        'VaiTro' => 'Vai trò', 'TrangThaiPhien' => 'Trạng thái phiên',
        'DaDoiMatKhau' => 'Đã đổi mật khẩu', 'ThongTinRiengDaDoi' => 'Đã cập nhật thông tin khác',
    ];

    private const VALUES = self::ROLES + [
        'KhachHang' => 'Khách hàng', 'HoatDong' => 'Hoạt động', 'NgungHoatDong' => 'Ngừng hoạt động',
        'DaKhoa' => 'Đã khóa', 'VoHieuHoa' => 'Vô hiệu hóa', 'ChuaMoBan' => 'Chưa mở bán',
        'HienThi' => 'Hiển thị', 'DaAn' => 'Đã ẩn', 'DaNhap' => 'Đã nhập',
        'TamAn' => 'Tạm ẩn', 'TamDung' => 'Tạm dừng',
        'ChoXacNhan' => 'Chờ xác nhận', 'DaXacNhan' => 'Đã xác nhận', 'DangGiao' => 'Đang giao',
        'DaGiao' => 'Đã giao', 'DaHuy' => 'Đã hủy', 'HoanThanh' => 'Hoàn thành',
        'ChoXuLy' => 'Chờ xử lý', 'DangXuLy' => 'Đang xử lý', 'DaDuyet' => 'Đã chấp thuận',
        'DaNhanHang' => 'Đã nhận hàng', 'TuChoi' => 'Từ chối', 'MuaHang' => 'Mua hàng',
        'DoiHang' => 'Đổi hàng', 'TraHang' => 'Trả hàng', 'HoanTien' => 'Hoàn tiền',
        'ChuaThanhToan' => 'Chưa thanh toán', 'DaThanhToan' => 'Đã thanh toán',
        'ThanhToanMotPhan' => 'Thanh toán một phần', 'KhongPhatSinh' => 'Không phát sinh',
        'HetHanThanhToan' => 'Hết hạn thanh toán', 'HuyThanhToan' => 'Hủy thanh toán',
        'PhanTram' => 'Phần trăm', 'SoTien' => 'Số tiền', 'ChuaDangNhap' => 'Chưa đăng nhập',
        'DangNhap' => 'Đã đăng nhập', 'DaDangXuat' => 'Đã đăng xuất',
    ];

    public static function present(NhatKyHeThong $log, ?string $orderCode): array
    {
        $actor = $log->nguoiThaoTac;
        $target = $orderCode ?? trim($log->DoiTuong ?? '');
        $description = trim($log->MoTa ?? '');

        if (preg_match('/^(\w+) #(\d+)$/', $target, $parts) && isset(self::TARGETS[$parts[1]])) {
            $label = self::TARGETS[$parts[1]];
            $description = str_replace($target, Str::lower($label).' #'.$parts[2], $description);
            $target = $label.' #'.$parts[2];
        }

        if ($log->PhanHe === 'DonHang' && in_array(Str::lower(Str::ascii($description)), [
            '', 'thay doi trang thai don hang', 'khong co',
        ], true)) {
            $description = match ($log->HanhDong) {
                'DaXacNhan' => "Xác nhận đơn hàng $target.",
                'DangGiao' => "Chuyển đơn hàng $target sang đang giao.",
                'DaGiao' => "Xác nhận đã giao đơn hàng $target.",
                'DaHuy' => "Hủy đơn hàng $target.",
                'HoanThanh' => "Hoàn thành đơn hàng $target.",
                default => "Cập nhật trạng thái đơn hàng $target.",
            };
        }

        return [
            'id' => $log->getKey(),
            'time' => $log->NgayTao,
            'name' => trim($actor->Ho.' '.$actor->Ten) ?: 'Tài khoản #'.$log->NguoiThaoTacID,
            'role' => self::ROLES[$actor->VaiTro] ?? '—',
            'module' => self::MODULES[$log->PhanHe] ?? $log->PhanHe,
            'action' => self::ACTIONS[$log->HanhDong] ?? $log->HanhDong,
            'color' => match ($log->HanhDong) {
                'Them', 'create', 'TaoDonHang', 'DaXacNhan', 'DaGiao', 'DaDuyet', 'HoanThanh', 'MoKhoa' => 'success',
                'CapNhat', 'update', 'DangGiao', 'DoiMatKhau' => 'warning',
                'Xoa', 'delete', 'DaHuy', 'TuChoi', 'Khoa' => 'danger',
                'ChuyenTraHang', 'HoanTien', 'TaoDonThayThe' => 'exchange',
                'DangXuat' => 'neutral',
                default => 'default',
            },
            'target' => $target ?: '—',
            'description' => $description ?: '—',
            'summary' => $log->HanhDong === 'DaNhanHang' ? Str::before($description, ' Biến thể #') : $description,
            'changes' => self::changes($log->DuLieuCu ?? [], $log->DuLieuMoi ?? []),
        ];
    }

    private static function changes(array $before, array $after): array
    {
        $old = self::displayFields($before);
        $new = self::displayFields($after);
        $changes = [];
        foreach ($old + $new as $field => $value) {
            if (($old[$field] ?? null) !== ($new[$field] ?? null)) {
                $changes[] = [$field, $old[$field] ?? '—', $new[$field] ?? '—'];
            }
        }

        return $changes;
    }

    private static function displayFields(array $data): array
    {
        $fields = [];
        foreach (self::FIELDS as $key => $label) {
            if (is_scalar($data[$key] ?? null)) {
                $fields[$label] = self::formatValue($key, $data[$key], $data);
            }
        }

        // Ghép theo ID chi tiết để so sánh đúng khi thứ tự dòng đổi trả thay đổi.
        foreach ((array) ($data['ChiTiets'] ?? []) as $line) {
            $id = $line['ChiTietYeuCauDoiTraID'] ?? null;
            if (!is_numeric($id)) {
                continue;
            }
            foreach (['SoLuongDaNhan' => 'Đã nhận', 'SoLuongNhapLai' => 'Nhập lại', 'SoTienHoan' => 'Tiền hoàn'] as $key => $label) {
                if (is_numeric($line[$key] ?? null)) {
                    $fields["Dòng #$id · $label"] = self::formatValue($key, $line[$key], $line);
                }
            }
        }

        // Sản phẩm của đơn hàng, kèm ID biến thể để không trùng tên.
        foreach ((array) ($data['SanPhams'] ?? []) as $line) {
            if (is_numeric($line['BienTheID'] ?? null) && is_numeric($line['SoLuong'] ?? null)) {
                $label = sprintf('Số lượng %s (%s / %s) #%d', $line['TenSanPham'] ?? 'sản phẩm',
                    $line['MauSac'] ?? '—', $line['KichThuoc'] ?? '—', $line['BienTheID']);
                $fields[$label] = (string) $line['SoLuong'];
            }
        }

        return $fields;
    }

    private static function formatValue(string $key, mixed $value, array $data): string
    {
        return match ($key) {
            'NoiBat', 'AnhDaiDien', 'DaDoiMatKhau', 'ThongTinRiengDaDoi' => $value ? 'Có' : 'Không',
            'GiaTriGiam' => ($data['LoaiGiamGia'] ?? '') === 'PhanTram' ? $value.'%' : self::money($value),
            'Gia', 'GiaBienThe', 'GiaVon', 'GiaNhap', 'ThanhTien', 'TongTien', 'PhiVanChuyen',
            'SoTienGiam', 'SoTienHoan', 'GiaTriDonHangToiThieu' => self::money($value),
            'TrangThai', 'TrangThaiThanhToan', 'LoaiDonHang', 'LoaiYeuCau', 'LoaiGiamGia',
            'VaiTro', 'TrangThaiPhien' => self::VALUES[$value] ?? (string) $value,
            default => (string) $value,
        };
    }

    private static function money(mixed $value): string
    {
        return is_numeric($value) ? number_format((float) $value, 0, ',', '.').' ₫' : '—';
    }
}
