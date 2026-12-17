# Đơn hàng thay thế và hoàn tiền Dollie

Ba migration đã được kiểm thử trên schema MySQL tạm và áp dụng vào `dolliedb` ngày 16/12/2026, Batch 18. Kết nối đã xác minh là MySQL 9.1.0 tại `127.0.0.1:3306`, CSDL `dolliedb`.

## Thuộc tính mới

| Bảng | Thuộc tính | Kiểu | Cho phép NULL | Mặc định | Ý nghĩa |
| --- | --- | --- | --- | --- | --- |
| `donhang` | `LoaiDonHang` | `VARCHAR(30)` | Không | `MuaHang` | `MuaHang` hoặc `DoiHang`. |
| `donhang` | `YeuCauDoiTraID` | `INT UNSIGNED` | Có | `NULL` | Khóa ngoại đến `yeucaudoitra.YeuCauDoiTraID`. |
| `donhang` | `YeuCauDoiTraDangHieuLucID` | `INT UNSIGNED`, `VIRTUAL GENERATED` | Có | Tính theo biểu thức | Mang ID yêu cầu khi là đơn đổi hàng chưa hủy, còn lại là `NULL`. |
| `donhang` | `PhiVanChuyen` | `DECIMAL(12,0)` | Không | `0` | Phí giao hàng của đơn. |
| `nhatkyhethong` | `DoiTuongID` | `INT UNSIGNED` | Có | `NULL` | ID đối tượng của thao tác, dùng cùng `PhanHe` và `DoiTuong`. |
| `nhatkyhethong` | `DuLieuCu` | `JSON` | Có | `NULL` | Trạng thái nghiệp vụ trước thay đổi đã lọc thông tin nhạy cảm. |
| `nhatkyhethong` | `DuLieuMoi` | `JSON` | Có | `NULL` | Trạng thái nghiệp vụ sau thay đổi đã lọc thông tin nhạy cảm. |

`DoiTuongID` được dùng độc lập với quan hệ khóa ngoại để lưu được lịch sử sau khi đối tượng bị xóa. Các giá trị JSON của 47 nhật ký cũ vẫn là `NULL`.

| Ràng buộc | Bảng | Quy tắc |
| --- | --- | --- |
| `donhang_yeucaudoitra_fk` | `donhang` | `YeuCauDoiTraID` tham chiếu `yeucaudoitra.YeuCauDoiTraID`, `ON DELETE RESTRICT`, `ON UPDATE NO ACTION`. |
| `donhang_yeucaudoitra_idx` | `donhang` | Index thường trên `YeuCauDoiTraID`. |
| `donhang_doihang_hieuluc_unique` | `donhang` | Unique index trên `YeuCauDoiTraDangHieuLucID`. Một yêu cầu có tối đa một đơn thay thế chưa hủy, kể cả đơn đã hoàn thành. |
| `donhang_loai_yeucau_check` | `donhang` | Đơn `MuaHang` có liên kết yêu cầu bằng `NULL`, đơn `DoiHang` có liên kết yêu cầu. |
| `donhang_doihang_khong_thu_tien_check` | `donhang` | Đơn `DoiHang` có `TongTien`, `PhiVanChuyen`, `SoTienGiam` bằng 0, `TrangThaiThanhToan = KhongPhatSinh`, `PhuongThucThanhToan = DoiHang`, `MaThanhToan` và `MaGiaoDich` bằng `NULL`. |

## SQL MySQL

Đây là SQL mô tả cấu trúc liên kết đơn thay thế đã áp dụng.

```sql
ALTER TABLE donhang
  ADD COLUMN LoaiDonHang VARCHAR(30) NOT NULL DEFAULT 'MuaHang',
  ADD COLUMN YeuCauDoiTraID INT UNSIGNED NULL,
  ADD COLUMN YeuCauDoiTraDangHieuLucID INT UNSIGNED
    GENERATED ALWAYS AS (
      CASE WHEN LoaiDonHang = 'DoiHang' AND TrangThai NOT IN ('DaHuy', 'Đã hủy')
        THEN YeuCauDoiTraID END
    ) VIRTUAL,
  ADD INDEX donhang_yeucaudoitra_idx (YeuCauDoiTraID),
  ADD UNIQUE INDEX donhang_doihang_hieuluc_unique (YeuCauDoiTraDangHieuLucID),
  ADD CONSTRAINT donhang_yeucaudoitra_fk FOREIGN KEY (YeuCauDoiTraID)
    REFERENCES yeucaudoitra (YeuCauDoiTraID) ON DELETE RESTRICT,
  ADD CONSTRAINT donhang_loai_yeucau_check CHECK (
    (LoaiDonHang = 'MuaHang' AND YeuCauDoiTraID IS NULL)
    OR (LoaiDonHang = 'DoiHang' AND YeuCauDoiTraID IS NOT NULL)
  );
```

## Quan hệ ERD

```mermaid
erDiagram
    DONHANG ||--o{ YEUCAUDOITRA : "đơn gốc qua yeucaudoitra.DonHangID"
    YEUCAUDOITRA o|--o{ DONHANG : "lịch sử thay thế qua donhang.YeuCauDoiTraID"
    YEUCAUDOITRA ||--o{ CHITIETYEUCAUDOITRA : "các dòng đổi trả"
    CHITIETDONHANG ||--o{ CHITIETYEUCAUDOITRA : "khớp dòng đơn gốc"
    BIENTHE o|--o{ CHITIETDONHANG : "biến thể đã đặt"
```

Đơn thay thế thực hiện theo tỷ lệ 1:1, đúng sản phẩm và từng biến thể của đơn gốc. Số lượng theo từng biến thể phải khớp số lượng thực nhận. Nhiều dòng cùng biến thể được cộng nhu cầu trước khi đối chiếu tồn khả dụng. Đơn thay thế có giá trị thanh toán bằng 0 và phí vận chuyển bằng 0, sử dụng quy trình tạm giữ và xác nhận trừ kho hiện có.

Tiền hoàn phân bổ giảm giá theo giá trị hàng trong đơn gốc, dùng giá lúc mua và số lượng thực nhận. Phần giảm được làm tròn theo tổng lũy kế để hoàn đủ tất cả các dòng sẽ khớp tiền hàng ròng. Phí giao hàng ban đầu không nằm trong phép tính. Số tiền hoàn đã xác nhận được trừ khỏi doanh thu trong kỳ `NgayHoanTat`.

Số bán ròng tính từ dòng đơn hoàn thành, gồm đơn thay thế, rồi trừ số lượng thực nhận của yêu cầu hoàn thành. `SanPham.DaBan` nhận phần chênh lệch mới trong giao dịch. Dữ liệu lịch sử không được tái tính hoặc ghi đè khi triển khai. Yêu cầu cũ có hàng nhập lại nhưng thiếu nhật ký nhận hàng phải được đối soát trước khi hoàn tất hoặc tạo đơn thay thế.

## Sao lưu và đối soát

Bản sao lưu đầy đủ trước khi áp dụng migration nằm tại `E:\DATN\storage\app\private\backups\dolliedb-final-before-order-refund-update-20261216-160144-dd13a4.sql`, kích thước 77.902 byte, chứa cấu trúc và dữ liệu của 29 bảng. SHA-256 là `a3cdb8ec6ab949e150813632cdadb0039ae2d7a166aa77fa193739b45d620ff2`.

Bản sao lưu dùng khóa toàn bộ bảng trong lúc dump do CSDL có cả InnoDB và MyISAM. Tệp được lưu trong thư mục private đã được Git bỏ qua. Cấu trúc bản sao lưu được kiểm tra có đủ 29 lệnh tạo bảng và dấu kết thúc dump.

26 đơn cũ đều có chi tiết và phí khôi phục hợp lệ theo công thức `TongTien + SoTienGiam - SUM(SoLuong * GiaTaiThoiDiemMua)`. Có 4 đơn phí 0 đ và 22 đơn phí 35.000 đ. Sau cập nhật, đối chiếu tất cả 26 đơn cho kết quả khớp công thức.

Đối chiếu hàm băm trên toàn bộ cột cũ của `donhang`, `nhatkyhethong`, `chitietdonhang`, `yeucaudoitra` trước và sau migration cho kết quả giống nhau, bao gồm tổng tiền và mốc cập nhật cũ. Chỉ bảng `migrations` tăng 3 bản ghi.

| Bảng | Trước migration | Sau migration |
| --- | --- | --- |
| `bienthe` | 66 | 66 |
| `cache` | 2 | 2 |
| `cache_locks` | 0 | 0 |
| `capmagiamgia` | 4 | 4 |
| `chitietdonhang` | 30 | 30 |
| `chitietphieunhaphang` | 1 | 1 |
| `chitietyeucaudoitra` | 5 | 5 |
| `danhgia` | 2 | 2 |
| `danhmuc` | 4 | 4 |
| `danhsachyeuthich` | 6 | 6 |
| `diachinguoidung` | 9 | 9 |
| `donhang` | 26 | 26 |
| `failed_jobs` | 0 | 0 |
| `hinhanhsanpham` | 66 | 66 |
| `job_batches` | 0 | 0 |
| `jobs` | 0 | 0 |
| `lichsudonhang` | 38 | 38 |
| `magiamgia` | 5 | 5 |
| `migrations` | 59 | 62 |
| `nguoidung` | 14 | 14 |
| `nhacungcap` | 2 | 2 |
| `nhatkyhethong` | 47 | 47 |
| `password_reset_tokens` | 0 | 0 |
| `phieunhaphang` | 1 | 1 |
| `sanpham` | 22 | 22 |
| `sessions` | 4 | 4 |
| `thuonghieu` | 2 | 2 |
| `users` | 0 | 0 |
| `yeucaudoitra` | 6 | 6 |

## Migration đã thực thi

| Migration | Batch | Trạng thái |
| --- | --- | --- |
| `2026_12_16_100000_add_replacement_orders_to_donhang_table` | 18 | Ran |
| `2026_12_16_110000_add_shipping_fee_to_donhang_table` | 18 | Ran |
| `2026_12_16_110100_add_audit_details_to_nhatkyhethong_table` | 18 | Ran |

Migration đơn thay thế dùng lại tệp đã chuẩn bị, điều chỉnh chiều dài `LoaiDonHang` thành 30 trước khi chạy lần đầu. Hai migration mới bổ sung phí vận chuyển và chi tiết nhật ký. Lệnh `migrate:status` sau cập nhật xác nhận cả ba đã chạy.

## Nhật ký quản trị

Các phân hệ danh mục, thương hiệu, nhà cung cấp, khuyến mãi, sản phẩm, nhập hàng, đánh giá, khách hàng, nhân viên và tài khoản dùng `AdminAuditObserver` để ghi ID đối tượng và dữ liệu trước/sau từ sự kiện model. Middleware bao giao dịch cho thao tác quản trị và nhật ký cùng thành công hoặc cùng rollback. Sửa ảnh đại diện dùng sự kiện model để ghi được giá trị cũ/mới.

Đơn hàng và đổi trả ghi nhật ký trực tiếp trong transaction đang xử lý, tránh thêm một observer ghi trùng. Luồng đăng nhập/đăng xuất quản trị ghi trạng thái phiên bằng nhãn nghiệp vụ. Thao tác đổi mật khẩu chỉ ghi dấu đã đổi mật khẩu. Snapshot được lọc theo danh sách trường được phép, các trường liên hệ và nội dung tự do chỉ có dấu cho biết đã thay đổi.

## File cập nhật trong lượt nâng cấp CSDL

| Nhóm | Đường dẫn |
| --- | --- |
| Migration | `database/migrations/2026_12_16_100000_add_replacement_orders_to_donhang_table.php` |
| Migration | `database/migrations/2026_12_16_110000_add_shipping_fee_to_donhang_table.php` |
| Migration | `database/migrations/2026_12_16_110100_add_audit_details_to_nhatkyhethong_table.php` |
| Model | `app/Models/DonHang.php` |
| Model | `app/Models/YeuCauDoiTra.php` |
| Model | `app/Models/NhatKyHeThong.php` |
| Dịch vụ | `app/Services/SystemLogService.php` |
| Dịch vụ | `app/Services/OrderStatusService.php` |
| Observer | `app/Observers/AdminAuditObserver.php` |
| Middleware | `app/Http/Middleware/AdminAuditTransaction.php` |
| Đăng ký | `app/Providers/AppServiceProvider.php` |
| Đăng ký | `bootstrap/app.php` |
| Controller | `app/Http/Controllers/Admin/AdminAuthController.php` |
| Controller | `app/Http/Controllers/Admin/OrderController.php` |
| Controller | `app/Http/Controllers/Admin/RefundController.php` |
| Controller | `app/Http/Controllers/Admin/ProductController.php` |
| Controller | `app/Http/Controllers/user/CheckoutController.php` |
| Giao diện | `resources/views/admin/order.blade.php` |
| Giao diện | `resources/views/user/account/orders.blade.php` |
| Giao diện | `resources/views/user/account/order-tracking.blade.php` |
| JavaScript | `resources/js/admin/order.js` |
| Kiểm thử | `tests/Feature/AdminRefundControllerTest.php` |
| Kiểm thử | `tests/Feature/SystemLogControllerTest.php` |
| Báo cáo | `docs/doi-tra-don-thay-the.md` |

## Kết quả kiểm thử và giới hạn

- Nhóm 47 bài kiểm thử liên quan đạt, 710 assertions, chạy SQLite `:memory:`. Có ca kiểm tra dữ liệu trước/sau, tránh ghi trùng khi cập nhật cùng giá trị và lọc mật khẩu/token.
- Cả ba migration đã chạy trên schema MySQL `dollie_schema_test_5a4a40e843` lấy cấu trúc từ schema hiện tại và dùng dữ liệu giả lập. Đã kiểm tra phí vận chuyển, bảo toàn nhật ký cũ, khóa ngoại, chặn đơn thay thế đang hoạt động bị trùng và cho tạo lại sau khi hủy.
- Kiểm thử nghiệp vụ trên MySQL tạm xác nhận phí đơn COD 0 đ/35.000 đ, đơn thay thế có tổng tiền và phí bằng 0, mã thanh toán bằng `NULL`, ghi snapshot đã lọc dữ liệu riêng và chặn gửi lại tạo đơn thay thế.
- Kiểm thử ảnh đại diện sản phẩm trên MySQL tạm xác nhận một ảnh đại diện được chọn và nhật ký trước/sau tương ứng được lưu.
- MySQL tạm đã kiểm tra các CHECK ràng buộc chặn đơn thay thế có phí hoặc thanh toán payOS. Trạng thái hủy chuẩn và trạng thái hủy tiếng Việt đều giải phóng khóa chống trùng.
- Kiểm tra cú pháp PHP, JavaScript, Blade qua render trong các ca kiểm thử, `git diff --check` và `npm run build` đạt.
- Bộ kiểm thử toàn dự án gồm 102 bài có 99 bài đạt, 2 failure và 1 error. `ExampleTest` thiếu bảng `danhmuc` trong schema test. Hai ca `OrderStatusServiceTest::test_customer_receipt_updates_sales_and_cod_payment_and_histories` và `OrderStatusServiceTest::test_system_auto_completes_after_seven_days_and_only_once` kỳ vọng nhật ký cho khách/hệ thống, còn code hiện có chỉ ghi nhật ký quản trị cho Admin/Nhân viên. Đây là các vấn đề kiểm thử còn tồn tại đã ghi nhận trước lượt nâng cấp.
- Chưa chạy kiểm thử tải đồng thời nhiều kết nối. Schema MySQL tạm vẫn được giữ để đối soát kết quả, chỉ chứa dữ liệu giả lập.
