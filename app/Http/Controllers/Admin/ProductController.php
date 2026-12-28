<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NguoiDung;
use App\Models\SanPham;
use App\Services\ProductService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Kiểm tra quyền và dữ liệu, sau đó gọi ProductService xử lý nghiệp vụ.
class ProductController extends Controller
{
    public function __construct(private ProductService $products) {}

    // =========================================
    // KIỂM TRA QUYỀN QUẢN LÝ SẢN PHẨM
    // =========================================
    // Cho phép Admin và Nhân viên đang hoạt động quản lý sản phẩm theo quyền chung.
    // Route xóa cả sản phẩm áp dụng thêm RequireActiveAdmin trước khi vào destroy().
    private function authorizeProductManager()
    {
        $id = session('AdminNguoiDungID');
        $role = session('AdminVaiTro');

        abort_unless(
            $id && in_array($role, ['Admin', 'NhanVien']),
            403
        );

        // Xác minh vai trò trong session còn khớp tài khoản trong CSDL.
        $user = NguoiDung::query()
            ->where('NguoiDungID', $id)
            ->where('VaiTro', $role)
            ->where('TrangThai', 'HoatDong')
            ->first();

        abort_unless($user, 403);

        return (int) $id;
    }

    // =========================================
    // HIỂN THỊ DANH SÁCH SẢN PHẨM
    // =========================================
    public function index(Request $request)
    {
        $this->authorizeProductManager();

        $keyword = trim((string) $request->query('search', ''));
        $category = $request->query('category', '');
        $status = $request->query('status', '');
        $supplier = $request->query('supplier', '');
        $supplier = is_scalar($supplier) && ctype_digit((string) $supplier)
            ? (string) $supplier
            : '';

        $data = $this->products->list($keyword, $category, $status, $supplier);

        return view('admin.product', $data + compact('keyword', 'category', 'status', 'supplier'));
    }

    // =========================================
    // KIỂM TRA DỮ LIỆU SẢN PHẨM
    // =========================================
    private function validateProduct(Request $request)
    {
        $validated = $request->validate([
            'TenSanPham' => 'required|string|max:200',
            'MoTa' => 'nullable|string',
            'ChatLieu' => 'nullable|string|max:100',
            'DanhMucID' => 'required|integer|exists:danhmuc,DanhMucID',
            'ThuongHieuID' => 'required|integer|exists:thuonghieu,ThuongHieuID',
            'NhaCungCapID' => 'required|integer|exists:nhacungcap,NhaCungCapID',
            'TrangThai' => [
                'required',
                Rule::in([
                    'HoatDong',
                    'ChuaMoBan',
                    'NgungHoatDong'
                ])
            ],
            'variants' => 'required|array|min:1',
            'variants.*.BienTheID' => 'nullable|integer|distinct',
            'variants.*.KichThuoc' => 'required|string|max:50',
            'variants.*.MauSac' => 'required|string|max:50',
            'variants.*.GiaBienThe' => 'required|integer|min:0|max:999999999999',
            'images' => 'nullable|array|max:10',
            'images.*' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            'deleted_images' => 'nullable|array',
            'deleted_images.*' => 'integer|distinct',
            'AnhDaiDienID' => 'nullable|integer',
        ], [
            'TenSanPham.required' => 'Vui lòng nhập tên sản phẩm.',
            'DanhMucID.required' => 'Vui lòng chọn danh mục.',
            'ThuongHieuID.required' => 'Vui lòng chọn thương hiệu.',
            'NhaCungCapID.required' => 'Vui lòng chọn nhà cung cấp.',
            'variants.required' => 'Sản phẩm phải có ít nhất một biến thể.',
            'variants.*.KichThuoc.required' => 'Vui lòng nhập kích thước.',
            'variants.*.MauSac.required' => 'Vui lòng nhập màu sắc.',
            'variants.*.GiaBienThe.required' => 'Vui lòng nhập giá bán biến thể.',
            'images.*.image' => 'File tải lên phải là hình ảnh.',
            'images.*.max' => 'Mỗi hình ảnh không được vượt quá 5MB.'
        ]);

        // Kiểm tra trùng màu sắc và kích thước
        $combinations = [];

        foreach ($validated['variants'] as $variant) {

            $key = json_encode([
                mb_strtolower(trim($variant['MauSac'])),
                mb_strtolower(trim($variant['KichThuoc']))
            ]);

            if (in_array($key, $combinations, true)) {
                throw ValidationException::withMessages([
                    'variants' =>
                        'Không được tạo biến thể trùng màu sắc và kích thước.'
                ]);
            }

            $combinations[] = $key;

            // Sản phẩm đang bán phải có giá hợp lệ
            if (
                $validated['TrangThai'] === 'HoatDong'
                && $variant['GiaBienThe'] <= 0
            ) {
                throw ValidationException::withMessages([
                    'variants' =>
                        'Biến thể của sản phẩm đang bán phải có giá lớn hơn 0.'
                ]);
            }
        }

        return $validated;
    }

    // =========================================
    // THÊM SẢN PHẨM
    // =========================================
    public function store(Request $request)
    {
        $this->authorizeProductManager();

        // Mặc định sản phẩm mới chưa mở bán
        $request->merge(['TrangThai' => $request->input('TrangThai', 'ChuaMoBan')]);

        $validated = $this->validateProduct($request);

        try {
            $this->products->create($validated);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Không thể thêm sản phẩm. Vui lòng thử lại.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Thêm sản phẩm thành công.',
        ]);
    }

    // =========================================
    // LẤY CHI TIẾT SẢN PHẨM
    // =========================================
    public function show(int $id)
    {
        $this->authorizeProductManager();

        return response()->json([
            'success' => true,
            'data' => $this->products->details($id),
        ]);
    }

    // =========================================
    // CẬP NHẬT SẢN PHẨM
    // =========================================
    public function update(Request $request, int $id)
    {
        $this->authorizeProductManager();

        SanPham::findOrFail($id);

        $validated = $this->validateProduct($request);

        try {
            $this->products->update($id, $validated);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Không thể cập nhật sản phẩm. Vui lòng thử lại.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Cập nhật sản phẩm thành công.',
        ]);
    }

    // =========================================
    // XÓA SẢN PHẨM
    // =========================================
    public function destroy(int $id)
    {
        $this->authorizeProductManager();

        SanPham::findOrFail($id);

        try {
            $this->products->delete($id);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Không thể xóa sản phẩm do lỗi hoặc ràng buộc dữ liệu.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Xóa sản phẩm thành công.',
        ]);
    }
}
