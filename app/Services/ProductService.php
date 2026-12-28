<?php

namespace App\Services;

use App\Models\BienThe;
use App\Models\DanhMuc;
use App\Models\HinhAnhSanPham;
use App\Models\SanPham;
use App\Models\ThuongHieu;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// Xử lý nghiệp vụ sản phẩm bên admin: danh sách, chi tiết, thêm, sửa và xóa.
class ProductService
{
    public function __construct(private ProductSku $sku) {}

    // =========================================
    // DANH SÁCH SẢN PHẨM
    // =========================================
    public function list(string $keyword, mixed $category, mixed $status, string $supplier): array
    {
        $statistics = [
            'total' => SanPham::count(),
            'active' => SanPham::where('TrangThai', 'HoatDong')->count(),
            'stopped' => SanPham::where('TrangThai', 'NgungHoatDong')->count(),
            'variants' => BienThe::count(),
        ];

        $products = SanPham::query()
            ->leftJoin('danhmuc as dm', 'sanpham.DanhMucID', '=', 'dm.DanhMucID')
            ->leftJoin('thuonghieu as th', 'sanpham.ThuongHieuID', '=', 'th.ThuongHieuID')
            ->select('sanpham.*', 'dm.TenDanhMuc', 'th.TenThuongHieu')

            // Tìm kiếm theo tên hoặc mã SKU
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($q) use ($keyword) {
                    $q->where('sanpham.TenSanPham', 'like', "%{$keyword}%")
                        ->orWhere('sanpham.MaSKU', 'like', "%{$keyword}%");
                });
            })

            // Lọc danh mục, nhà cung cấp và trạng thái kinh doanh
            ->when($category !== '', fn ($query) => $query->where('sanpham.DanhMucID', $category))
            ->when($supplier !== '', fn ($query) => $query->where('sanpham.NhaCungCapID', $supplier))
            ->when(
                in_array($status, ['HoatDong', 'ChuaMoBan', 'NgungHoatDong']),
                fn ($query) => $query->where('sanpham.TrangThai', $status)
            )

            ->orderByDesc('sanpham.SanPhamID')
            ->paginate(10)
            ->withQueryString();

        $this->addVariantsAndImages($products);

        // Danh mục, trừ mục khuyến mãi
        $categories = DanhMuc::query()
            ->orderBy('TenDanhMuc')
            ->get()
            ->reject(fn (DanhMuc $item) => mb_strtolower(trim($item->TenDanhMuc), 'UTF-8') === 'khuyến mãi')
            ->values();

        $brands = ThuongHieu::query()->orderBy('TenThuongHieu')->get();
        $suppliers = DB::table('nhacungcap')->orderBy('TenNhaCungCap')->get();

        return compact('products', 'categories', 'brands', 'suppliers', 'statistics');
    }

    // Gắn biến thể, ảnh đại diện và khoảng giá cho các sản phẩm trên trang hiện tại.
    private function addVariantsAndImages($products): void
    {
        $productIds = $products->pluck('SanPhamID');

        $variants = BienThe::query()
            ->whereIn('SanPhamID', $productIds)
            ->orderBy('BienTheID')
            ->get()
            ->groupBy('SanPhamID');

        $images = HinhAnhSanPham::query()
            ->whereIn('SanPhamID', $productIds)
            ->orderByDesc('AnhDaiDien')
            ->orderBy('HinhAnhSanPhamID')
            ->get()
            ->groupBy('SanPhamID');

        foreach ($products as $product) {
            $product->variants = $variants->get($product->SanPhamID, collect());
            $product->HinhAnh = $images->get($product->SanPhamID, collect())->first()?->DuongDanAnh;
            $product->SoBienThe = $product->variants->count();
            $product->GiaThapNhat = $product->variants->min('GiaBienThe') ?? $product->Gia;
            $product->GiaCaoNhat = $product->variants->max('GiaBienThe') ?? $product->Gia;
        }
    }

    // =========================================
    // CHI TIẾT SẢN PHẨM
    // =========================================
    public function details(int $id): array
    {
        return [
            'product' => SanPham::findOrFail($id),

            'variants' => BienThe::query()
                ->where('SanPhamID', $id)
                ->with('lastImportDetail')
                ->orderBy('BienTheID')
                ->get(),

            'images' => HinhAnhSanPham::query()
                ->where('SanPhamID', $id)
                ->orderByDesc('AnhDaiDien')
                ->orderBy('HinhAnhSanPhamID')
                ->get(),
        ];
    }

    // =========================================
    // THÊM SẢN PHẨM
    // =========================================
    public function create(array $data): void
    {
        $uploadedFiles = [];

        try {
            DB::transaction(function () use ($data, &$uploadedFiles) {
                $product = SanPham::create($this->productData($data) + [
                    'MaSKU' => $this->sku->forProduct($data['ThuongHieuID']),
                    'NoiBat' => 0,
                    'DaBan' => 0,
                    'NgayMoBan' => $data['TrangThai'] === 'HoatDong' ? now() : null,
                    'NgayTao' => now(),
                ]);

                foreach ($data['variants'] as $item) {
                    $this->createVariant($product, $item);
                }

                $this->saveImages($data['images'] ?? [], $product->SanPhamID, $uploadedFiles);
                $this->setMainImage($product->SanPhamID);
                $this->checkCanSell($product);
            });
        } catch (\Throwable $e) {
            // Database tự hoàn tác, còn file ảnh phải tự xóa.
            $this->deleteFiles($uploadedFiles);

            throw $e;
        }
    }

    // =========================================
    // CẬP NHẬT SẢN PHẨM
    // =========================================
    public function update(int $id, array $data): void
    {
        $uploadedFiles = [];

        try {
            DB::transaction(function () use ($id, $data, &$uploadedFiles) {
                $product = SanPham::query()->lockForUpdate()->findOrFail($id);

                // Chỉ ghi ngày mở bán ở lần mở bán đầu tiên.
                $openedAt = $product->NgayMoBan;
                if ($openedAt === null && $data['TrangThai'] === 'HoatDong') {
                    $openedAt = now();
                }

                $product->update($this->productData($data) + ['NgayMoBan' => $openedAt]);

                $this->updateVariants($product, $data['variants']);

                // Xóa ảnh được chọn, thêm ảnh mới rồi đặt lại ảnh đại diện
                HinhAnhSanPham::query()
                    ->where('SanPhamID', $id)
                    ->whereIn('HinhAnhSanPhamID', $data['deleted_images'] ?? [])
                    ->get()->each->delete();

                $this->saveImages($data['images'] ?? [], $id, $uploadedFiles);
                $this->setMainImage($id, $data['AnhDaiDienID'] ?? null);
                $this->checkCanSell($product);
            });
        } catch (\Throwable $e) {
            $this->deleteFiles($uploadedFiles);

            throw $e;
        }
    }

    // =========================================
    // XÓA SẢN PHẨM
    // =========================================
    public function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            $product = SanPham::query()->lockForUpdate()->findOrFail($id);

            $variants = BienThe::query()
                ->where('SanPhamID', $id)
                ->lockForUpdate()
                ->get();

            // Kiểm tra tồn kho và giao dịch
            foreach ($variants as $variant) {
                if (!$this->canDeleteVariant($variant)) {
                    $this->fail('product', 'Sản phẩm còn tồn kho hoặc có lịch sử giao dịch. Vui lòng chuyển sang Ngừng bán.');
                }
            }

            // Kiểm tra sản phẩm đã bán hoặc đã có đánh giá
            if (
                $product->DaBan > 0
                || $this->hasReference('chitietdonhang', 'SanPhamID', $id)
                || $this->hasReference('danhgia', 'SanPhamID', $id)
            ) {
                $this->fail('product', 'Sản phẩm đã phát sinh giao dịch hoặc đánh giá, không thể xóa.');
            }

            // Xóa khỏi danh sách yêu thích
            DB::table('danhsachyeuthich')->where('SanPhamID', $id)->delete();

            // Database tự xóa biến thể và bản ghi hình ảnh
            // thông qua ON DELETE CASCADE
            $product->delete();
        });
    }

    // Các cột dùng chung khi thêm và sửa sản phẩm.
    private function productData(array $data): array
    {
        return [
            'TenSanPham' => trim($data['TenSanPham']),
            'MoTa' => $data['MoTa'] ?? null,
            'ChatLieu' => $data['ChatLieu'] ?? null,
            'Gia' => collect($data['variants'])->min('GiaBienThe'),
            'TrangThai' => $data['TrangThai'],
            'DanhMucID' => $data['DanhMucID'],
            'ThuongHieuID' => $data['ThuongHieuID'],
            'NhaCungCapID' => $data['NhaCungCapID'],
            'NgayCapNhat' => now(),
        ];
    }

    // =========================================
    // BIẾN THỂ
    // =========================================

    // Biến thể mới luôn có tồn kho 0, số lượng được cộng khi nhập hàng.
    private function createVariant(SanPham $product, array $item): BienThe
    {
        return BienThe::create([
            'SanPhamID' => $product->SanPhamID,
            'MaSKU' => $this->sku->forVariant($product->MaSKU, $item['MauSac'], $item['KichThuoc']),
            'MauSac' => trim($item['MauSac']),
            'KichThuoc' => trim($item['KichThuoc']),
            'GiaBienThe' => $item['GiaBienThe'],
            'SoLuong' => 0,
            'SoLuongTamGiu' => 0,
            'LuongTonKhoThap' => 5,
        ]);
    }

    // Có ID thì sửa, không có ID thì thêm mới, không còn trong form thì xóa.
    private function updateVariants(SanPham $product, array $items): void
    {
        $oldVariants = BienThe::query()
            ->where('SanPhamID', $product->SanPhamID)
            ->lockForUpdate()
            ->get()
            ->keyBy('BienTheID');

        $keptIds = [];

        foreach ($items as $item) {
            if (empty($item['BienTheID'])) {
                $this->createVariant($product, $item);
                continue;
            }

            $variant = $oldVariants->get($item['BienTheID']);
            if (!$variant) {
                $this->fail('variants', 'Biến thể không thuộc sản phẩm.');
            }

            $this->updateVariant($variant, $item);
            $keptIds[] = $variant->BienTheID;
        }

        foreach ($oldVariants->except($keptIds) as $variant) {
            if (!$this->canDeleteVariant($variant)) {
                $this->fail('variants', "Không thể xóa biến thể {$variant->MaSKU} vì còn tồn kho hoặc có lịch sử giao dịch.");
            }

            $variant->delete();
        }
    }

    // Giá luôn sửa được. Màu và kích thước chỉ sửa được khi biến thể chưa có tồn kho và giao dịch.
    private function updateVariant(BienThe $variant, array $item): void
    {
        $color = trim($item['MauSac']);
        $size = trim($item['KichThuoc']);
        $changed = trim($variant->MauSac) !== $color || trim($variant->KichThuoc) !== $size;

        if ($changed && !$this->canDeleteVariant($variant)) {
            $this->fail('variants', 'Không thể đổi màu hoặc kích thước của biến thể đang có tồn kho hoặc lịch sử giao dịch.');
        }

        $variant->update([
            'MauSac' => $color,
            'KichThuoc' => $size,
            'GiaBienThe' => $item['GiaBienThe'],
        ]);
    }

    // Chỉ xóa được biến thể đã hết tồn kho, chưa từng bán và chưa từng nhập hàng.
    private function canDeleteVariant(BienThe $variant): bool
    {
        return $variant->SoLuong <= 0
            && $variant->SoLuongTamGiu <= 0
            && !$this->hasReference('chitietdonhang', 'BienTheID', $variant->BienTheID)
            && !$this->hasReference('chitietphieunhaphang', 'BienTheID', $variant->BienTheID);
    }

    // Kiểm tra bảng khác có đang dùng dữ liệu này không.
    private function hasReference(string $table, string $column, int $id): bool
    {
        return Schema::hasTable($table)
            && Schema::hasColumn($table, $column)
            && DB::table($table)->where($column, $id)->exists();
    }

    // =========================================
    // HÌNH ẢNH
    // =========================================

    // Lưu file vào public/images và ghi tên file vào database.
    private function saveImages(array $images, int $productId, array &$uploadedFiles): void
    {
        if (!$images) {
            return;
        }

        $directory = public_path('images');
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $hasMainImage = $this->hasMainImage($productId);

        foreach ($images as $image) {
            $fileName = 'product_' . Str::uuid() . '.' . $image->extension();
            $image->move($directory, $fileName);
            $uploadedFiles[] = $directory . DIRECTORY_SEPARATOR . $fileName;

            HinhAnhSanPham::create([
                'SanPhamID' => $productId,
                'DuongDanAnh' => $fileName,
                'AnhDaiDien' => $hasMainImage ? 0 : 1,
                'NgayTao' => now(),
            ]);

            $hasMainImage = true;
        }
    }

    // Mỗi sản phẩm chỉ có một ảnh đại diện. Không chọn thì giữ ảnh đại diện cũ hoặc lấy ảnh đầu tiên.
    private function setMainImage(int $productId, ?int $imageId = null): void
    {
        $images = HinhAnhSanPham::query()
            ->where('SanPhamID', $productId)
            ->orderBy('HinhAnhSanPhamID')
            ->lockForUpdate()
            ->get();

        $selected = $imageId
            ? $images->firstWhere('HinhAnhSanPhamID', $imageId)
            : ($images->firstWhere('AnhDaiDien', 1) ?? $images->first());

        if ($imageId && !$selected) {
            $this->fail('AnhDaiDienID', 'Ảnh đại diện không thuộc sản phẩm.');
        }

        foreach ($images as $image) {
            $image->update(['AnhDaiDien' => (int) $image->is($selected)]);
        }
    }

    private function hasMainImage(int $productId): bool
    {
        return HinhAnhSanPham::query()
            ->where('SanPhamID', $productId)
            ->where('AnhDaiDien', 1)
            ->exists();
    }

    private function deleteFiles(array $files): void
    {
        foreach ($files as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    // =========================================
    // ĐIỀU KIỆN MỞ BÁN
    // =========================================
    private function checkCanSell(SanPham $product): void
    {
        if ($product->TrangThai !== 'HoatDong') {
            return;
        }

        if (!$this->hasMainImage($product->SanPhamID)) {
            $this->fail('images', 'Sản phẩm đang bán phải có ảnh đại diện.');
        }

        $categoryActive = DanhMuc::query()
            ->where('DanhMucID', $product->DanhMucID)
            ->where('TrangThai', 'HoatDong')
            ->exists();

        $brandActive = ThuongHieu::query()
            ->where('ThuongHieuID', $product->ThuongHieuID)
            ->where('TrangThai', 'HoatDong')
            ->exists();

        if (!$categoryActive || !$brandActive) {
            $this->fail('TrangThai', 'Danh mục và thương hiệu phải đang hoạt động.');
        }
    }

    // Báo lỗi nghiệp vụ về đúng ô trên form.
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
