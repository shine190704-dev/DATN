<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SanPham;
use App\Models\BienThe;
use App\Models\HinhAnhSanPham;
use App\Models\DanhMuc;
use App\Models\ThuongHieu;
use App\Models\NguoiDung;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    // =========================================
    // KIỂM TRA QUYỀN QUẢN LÝ SẢN PHẨM
    // =========================================
    private function authorizeProductManager()
    {
        $id = session('AdminNguoiDungID');
        $role = session('AdminVaiTro');

        abort_unless(
            $id && in_array($role, ['Admin', 'NhanVien']),
            403
        );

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

        $products = SanPham::query()
            ->leftJoin(
                'danhmuc as dm',
                'sanpham.DanhMucID',
                '=',
                'dm.DanhMucID'
            )
            ->leftJoin(
                'thuonghieu as th',
                'sanpham.ThuongHieuID',
                '=',
                'th.ThuongHieuID'
            )
            ->select(
                'sanpham.*',
                'dm.TenDanhMuc',
                'th.TenThuongHieu'
            )

            // Tìm kiếm theo tên hoặc mã SKU
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($q) use ($keyword) {
                    $q->where(
                        'sanpham.TenSanPham',
                        'like',
                        "%{$keyword}%"
                    )
                    ->orWhere(
                        'sanpham.MaSKU',
                        'like',
                        "%{$keyword}%"
                    );
                });
            })

            // Lọc danh mục
            ->when($category !== '', function ($query) use ($category) {
                $query->where('sanpham.DanhMucID', $category);
            })

            // Lọc trạng thái kinh doanh
            ->when(
                in_array($status, [
                    'HoatDong',
                    'ChuaMoBan',
                    'NgungHoatDong'
                ]),
                function ($query) use ($status) {
                    $query->where('sanpham.TrangThai', $status);
                }
            )

            ->orderByDesc('sanpham.SanPhamID')
            ->paginate(10)
            ->withQueryString();

        // Lấy biến thể của các sản phẩm trên trang hiện tại
        $productIds = $products->pluck('SanPhamID');

        $variants = BienThe::query()
            ->whereIn('SanPhamID', $productIds)
            ->orderBy('BienTheID')
            ->get()
            ->groupBy('SanPhamID');

        // Lấy ảnh đại diện
        $images = HinhAnhSanPham::query()
            ->whereIn('SanPhamID', $productIds)
            ->orderByDesc('AnhDaiDien')
            ->orderBy('HinhAnhSanPhamID')
            ->get()
            ->groupBy('SanPhamID');

        foreach ($products as $product) {

            $product->variants = $variants->get(
                $product->SanPhamID,
                collect()
            );

            $product->HinhAnh = $images
                ->get($product->SanPhamID, collect())
                ->first()?->DuongDanAnh;

            $product->SoBienThe = $product->variants->count();

            $product->GiaThapNhat =
                $product->variants->min('GiaBienThe')
                ?? $product->Gia;

            $product->GiaCaoNhat =
                $product->variants->max('GiaBienThe')
                ?? $product->Gia;
        }

        // Danh mục
        $categories = DanhMuc::query()
            ->orderBy('TenDanhMuc')
            ->get()
            ->reject(function (DanhMuc $category): bool {
                return mb_strtolower(
                    trim($category->TenDanhMuc),
                    'UTF-8'
                ) === 'khuyến mãi';
            })
            ->values();

        // Thương hiệu
        $brands = ThuongHieu::query()
            ->orderBy('TenThuongHieu')
            ->get();

        // Nhà cung cấp
        $suppliers = DB::table('nhacungcap')
            ->orderBy('TenNhaCungCap')
            ->get();

        return view('admin.product', compact(
            'products',
            'categories',
            'brands',
            'suppliers',
            'keyword',
            'category',
            'status'
        ));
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

            'variants.*.GiaBienThe' =>
                'required|integer|min:0|max:999999999999',

            'images' => 'nullable|array|max:10',

            'images.*' =>
                'required|image|mimes:jpg,jpeg,png,webp|max:5120',

            'deleted_images' => 'nullable|array',

            'deleted_images.*' => 'integer|distinct',

            'AnhDaiDienID' => 'nullable|integer',

        ], [

            'TenSanPham.required' =>
                'Vui lòng nhập tên sản phẩm.',

            'DanhMucID.required' =>
                'Vui lòng chọn danh mục.',

            'ThuongHieuID.required' =>
                'Vui lòng chọn thương hiệu.',

            'NhaCungCapID.required' =>
                'Vui lòng chọn nhà cung cấp.',

            'variants.required' =>
                'Sản phẩm phải có ít nhất một biến thể.',

            'variants.*.KichThuoc.required' =>
                'Vui lòng nhập kích thước.',

            'variants.*.MauSac.required' =>
                'Vui lòng nhập màu sắc.',

            'variants.*.GiaBienThe.required' =>
                'Vui lòng nhập giá bán biến thể.',

            'images.*.image' =>
                'File tải lên phải là hình ảnh.',

            'images.*.max' =>
                'Mỗi hình ảnh không được vượt quá 5MB.'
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
    // TỰ ĐỘNG SINH SKU SẢN PHẨM
    // =========================================
    private function generateProductSKU($brandId)
    {
        $brand = ThuongHieu::findOrFail($brandId);

        $brandCode = strtoupper(
            preg_replace(
                '/[^a-zA-Z0-9]/',
                '',
                Str::ascii($brand->MaThuongHieu ?? '')
            )
        );

        $prefix = substr($brandCode, 0, 3);

        if ($prefix === '') {
            $prefix = 'SP';
        }

        // Giữ định dạng SKU hiện tại
        $maxNumber = 0;

        $existingCodes = SanPham::query()
            ->pluck('MaSKU');

        foreach ($existingCodes as $code) {
            if (preg_match('/-SP(\d+)$/', $code, $matches)) {
                $maxNumber = max(
                    $maxNumber,
                    (int) $matches[1]
                );
            }
        }

        $number = $maxNumber + 1;

        do {
            $sku = $prefix . '-SP' .
                str_pad($number, 3, '0', STR_PAD_LEFT);

            $number++;

        } while (
            SanPham::query()
                ->where('MaSKU', $sku)
                ->exists()
        );

        return $sku;
    }

    // =========================================
    // TỰ ĐỘNG SINH SKU BIẾN THỂ
    // =========================================
    private function generateVariantSKU(
        $productSKU,
        $color,
        $size
    ) {
        $colorMap = [
            'trắng' => 'T',
            'đen' => 'D',
            'hồng' => 'H',
            'vàng' => 'V',
            'nâu' => 'NA',
            'xanh lá' => 'XL',
            'xanh dương' => 'XD',
            'xám' => 'X',
            'đỏ' => 'DO',
            'tím' => 'TI',
            'cam' => 'C',
            'kem' => 'K',
            'be' => 'BE',
        ];

        $colorKey = mb_strtolower(trim($color));

        $colorCode = $colorMap[$colorKey]
            ?? strtoupper(
                substr(
                    preg_replace(
                        '/[^a-zA-Z0-9]/',
                        '',
                        Str::ascii($color)
                    ),
                    0,
                    3
                )
            );

        $sizeCode = strtoupper(
            preg_replace(
                '/[^a-zA-Z0-9]/',
                '',
                Str::ascii(
                    preg_replace('/\s*cm$/i', '', trim($size))
                )
            )
        );

        $base = substr(
            $productSKU . '-' .
            ($colorCode ?: 'M') .
            ($sizeCode ?: 'S'),
            0,
            45
        );

        $sku = $base;
        $suffix = 2;

        while (
            BienThe::query()
                ->where('MaSKU', $sku)
                ->exists()
        ) {
            $sku = substr(
                $base,
                0,
                50 - strlen('-' . $suffix)
            ) . '-' . $suffix;

            $suffix++;
        }

        return $sku;
    }

    // =========================================
    // LƯU HÌNH ẢNH
    // =========================================
    private function saveImages(
        Request $request,
        $productId,
        array &$uploadedFiles
    ) {
        if (!$request->hasFile('images')) {
            return;
        }

        $directory = public_path('images');

        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        $hasRepresentative = HinhAnhSanPham::query()
            ->where('SanPhamID', $productId)
            ->where('AnhDaiDien', 1)
            ->exists();

        foreach ($request->file('images') as $image) {

            $fileName = 'product_' .
                Str::uuid() . '.' .
                $image->extension();

            $image->move($directory, $fileName);

            $uploadedFiles[] = $directory .
                DIRECTORY_SEPARATOR . $fileName;

            HinhAnhSanPham::create([
                'SanPhamID' => $productId,
                'DuongDanAnh' => $fileName,
                'AnhDaiDien' => $hasRepresentative ? 0 : 1,
                'NgayTao' => now(),
            ]);

            $hasRepresentative = true;
        }
    }

    // =========================================
    // ĐẢM BẢO CHỈ CÓ MỘT ẢNH ĐẠI DIỆN
    // =========================================
    private function normalizeRepresentative(
        $productId,
        $imageId = null
    ) {
        $query = HinhAnhSanPham::query()
            ->where('SanPhamID', $productId);

        if ($imageId) {

            $selectedImage = (clone $query)
                ->where('HinhAnhSanPhamID', $imageId)
                ->first();

            if (!$selectedImage) {
                throw ValidationException::withMessages([
                    'AnhDaiDienID' =>
                        'Ảnh đại diện không thuộc sản phẩm.'
                ]);
            }

        } else {

            $selectedImage = (clone $query)
                ->orderByDesc('AnhDaiDien')
                ->orderBy('HinhAnhSanPhamID')
                ->first();
        }

        if (!$selectedImage) {
            return;
        }

        (clone $query)->update([
            'AnhDaiDien' => 0
        ]);

        HinhAnhSanPham::query()
            ->where('SanPhamID', $productId)
            ->where('HinhAnhSanPhamID', $selectedImage->HinhAnhSanPhamID)
            ->update([
                'AnhDaiDien' => 1,
            ]);
    }

    // =========================================
    // KIỂM TRA ĐIỀU KIỆN MỞ BÁN
    // =========================================
    private function validatePublishing(SanPham $product)
    {
        if ($product->TrangThai !== 'HoatDong') {
            return;
        }

        $hasImage = HinhAnhSanPham::query()
            ->where('SanPhamID', $product->SanPhamID)
            ->where('AnhDaiDien', 1)
            ->exists();

        if (!$hasImage) {
            throw ValidationException::withMessages([
                'images' =>
                    'Sản phẩm đang bán phải có ảnh đại diện.'
            ]);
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
            throw ValidationException::withMessages([
                'TrangThai' =>
                    'Danh mục và thương hiệu phải đang hoạt động.'
            ]);
        }
    }

    // =========================================
    // THÊM SẢN PHẨM
    // =========================================
    public function store(Request $request)
    {
        $this->authorizeProductManager();

        // Mặc định sản phẩm mới chưa mở bán
        $request->merge([
            'TrangThai' => $request->input(
                'TrangThai',
                'ChuaMoBan'
            )
        ]);

        $validated = $this->validateProduct($request);

        $uploadedFiles = [];

        try {

            DB::transaction(function () use (
                $request,
                $validated,
                &$uploadedFiles
            ) {
                $product = SanPham::create([

                    'TenSanPham' => trim($validated['TenSanPham']),

                    'MoTa' => $validated['MoTa'] ?? null,

                    'ChatLieu' => $validated['ChatLieu'] ?? null,

                    'BoLoc' => null,

                    'Gia' => collect($validated['variants'])
                        ->min('GiaBienThe'),

                    'MaSKU' => $this->generateProductSKU(
                        $validated['ThuongHieuID']
                    ),

                    'NoiBat' => 0,

                    'DaBan' => 0,

                    'TrangThai' => $validated['TrangThai'],

                    'NgayMoBan' => $validated['TrangThai'] === 'HoatDong'
                        ? now()
                        : null,

                    'DanhMucID' => $validated['DanhMucID'],

                    'ThuongHieuID' => $validated['ThuongHieuID'],

                    'NhaCungCapID' => $validated['NhaCungCapID'],

                    'NgayTao' => now(),

                    'NgayCapNhat' => now(),
                ]);

                // Tạo các biến thể
                foreach ($validated['variants'] as $variant) {

                    BienThe::create([

                        'SanPhamID' => $product->SanPhamID,

                        'MaSKU' => $this->generateVariantSKU(
                            $product->MaSKU,
                            $variant['MauSac'],
                            $variant['KichThuoc']
                        ),

                        'MauSac' => trim($variant['MauSac']),

                        'KichThuoc' => trim($variant['KichThuoc']),

                        'GiaBienThe' => $variant['GiaBienThe'],

                        'SoLuong' => 0,

                        'SoLuongTamGiu' => 0,

                        'LuongTonKhoThap' => 5,
                    ]);
                }

                $this->saveImages(
                    $request,
                    $product->SanPhamID,
                    $uploadedFiles
                );

                $this->normalizeRepresentative(
                    $product->SanPhamID
                );

                $this->validatePublishing($product);
            });

        } catch (\Throwable $e) {

            $this->cleanupUploadedFiles($uploadedFiles);

            if ($e instanceof ValidationException) {
                throw $e;
            }

            report($e);

            return response()->json([
                'success' => false,
                'message' =>
                    'Không thể thêm sản phẩm. Vui lòng thử lại.'
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Thêm sản phẩm thành công.'
        ]);
    }

    // =========================================
    // LẤY CHI TIẾT SẢN PHẨM
    // =========================================
    public function show(int $id)
    {
        $this->authorizeProductManager();

        $product = SanPham::findOrFail($id);

        $variants = BienThe::query()
            ->where('SanPhamID', $id)
            ->orderBy('BienTheID')
            ->get();

        $images = HinhAnhSanPham::query()
            ->where('SanPhamID', $id)
            ->orderByDesc('AnhDaiDien')
            ->orderBy('HinhAnhSanPhamID')
            ->get();

        return response()->json([
            'success' => true,
            'data' => [
                'product' => $product,
                'variants' => $variants,
                'images' => $images,
            ]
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

        $uploadedFiles = [];

        try {

            DB::transaction(function () use (
                $request,
                $validated,
                $id,
                &$uploadedFiles
            ) {

                $product = SanPham::query()
                    ->lockForUpdate()
                    ->findOrFail($id);

                $ngayMoBan = $product->NgayMoBan;

                if ($ngayMoBan === null && $validated['TrangThai'] === 'HoatDong') {
                    $ngayMoBan = now();
                }

                // Cập nhật thông tin chung
                $product->update([

                    'TenSanPham' => trim($validated['TenSanPham']),

                    'MoTa' => $validated['MoTa'] ?? null,

                    'ChatLieu' => $validated['ChatLieu'] ?? null,

                    'Gia' => collect($validated['variants'])
                        ->min('GiaBienThe'),

                    'TrangThai' => $validated['TrangThai'],

                    'NgayMoBan' => $ngayMoBan,

                    'DanhMucID' => $validated['DanhMucID'],

                    'ThuongHieuID' => $validated['ThuongHieuID'],

                    'NhaCungCapID' => $validated['NhaCungCapID'],

                    'NgayCapNhat' => now(),
                ]);

                // Lấy biến thể hiện tại
                $oldVariants = BienThe::query()
                    ->where('SanPhamID', $id)
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('BienTheID');

                $retainedIds = [];

                foreach ($validated['variants'] as $item) {

                    $variantId = $item['BienTheID'] ?? null;

                    // Cập nhật biến thể cũ
                    if ($variantId) {

                        $variant = $oldVariants->get($variantId);

                        if (!$variant) {
                            throw ValidationException::withMessages([
                                'variants' =>
                                    'Biến thể không thuộc sản phẩm.'
                            ]);
                        }

                        $identityChanged =
                            trim($variant->MauSac) !==
                                trim($item['MauSac'])
                            ||
                            trim($variant->KichThuoc) !==
                                trim($item['KichThuoc']);

                        if (
                            $identityChanged
                            && !$this->canDeleteVariant($variant)
                        ) {
                            throw ValidationException::withMessages([
                                'variants' =>
                                    'Không thể đổi màu hoặc kích thước '
                                    . 'của biến thể đang có tồn kho '
                                    . 'hoặc lịch sử giao dịch.'
                            ]);
                        }

                        $variant->update([

                            'MauSac' => trim($item['MauSac']),

                            'KichThuoc' => trim($item['KichThuoc']),

                            'GiaBienThe' => $item['GiaBienThe'],

                        ]);

                        $retainedIds[] = $variant->BienTheID;

                    } else {

                        // Thêm biến thể mới
                        $variant = BienThe::create([

                            'SanPhamID' => $id,

                            'MaSKU' => $this->generateVariantSKU(
                                $product->MaSKU,
                                $item['MauSac'],
                                $item['KichThuoc']
                            ),

                            'MauSac' => trim($item['MauSac']),

                            'KichThuoc' => trim($item['KichThuoc']),

                            'GiaBienThe' => $item['GiaBienThe'],

                            'SoLuong' => 0,

                            'SoLuongTamGiu' => 0,

                            'LuongTonKhoThap' => 5,
                        ]);

                        $retainedIds[] = $variant->BienTheID;
                    }
                }

                // Xóa những biến thể đã bỏ khỏi form
                foreach ($oldVariants as $oldVariant) {

                    if (
                        !in_array(
                            $oldVariant->BienTheID,
                            $retainedIds
                        )
                    ) {

                        if (!$this->canDeleteVariant($oldVariant)) {

                            throw ValidationException::withMessages([
                                'variants' =>
                                    'Không thể xóa biến thể '
                                    . $oldVariant->MaSKU
                                    . ' vì còn tồn kho hoặc '
                                    . 'có lịch sử giao dịch.'
                            ]);
                        }

                        $oldVariant->delete();
                    }
                }

                // Xóa bản ghi ảnh được chọn
                $deletedImages =
                    $validated['deleted_images'] ?? [];

                if (!empty($deletedImages)) {

                    HinhAnhSanPham::query()
                        ->where('SanPhamID', $id)
                        ->whereIn(
                            'HinhAnhSanPhamID',
                            $deletedImages
                        )
                        ->delete();
                }

                // Thêm hình ảnh mới
                $this->saveImages(
                    $request,
                    $id,
                    $uploadedFiles
                );

                // Cập nhật ảnh đại diện
                $this->normalizeRepresentative(
                    $id,
                    $validated['AnhDaiDienID'] ?? null
                );

                $this->validatePublishing($product);
            });

        } catch (\Throwable $e) {

            $this->cleanupUploadedFiles($uploadedFiles);

            if ($e instanceof ValidationException) {
                throw $e;
            }

            report($e);

            return response()->json([
                'success' => false,
                'message' =>
                    'Không thể cập nhật sản phẩm. Vui lòng thử lại.'
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Cập nhật sản phẩm thành công.'
        ]);
    }

    // =========================================
    // KIỂM TRA DỮ LIỆU LIÊN QUAN
    // =========================================
    private function hasReference(
        string $table,
        string $column,
        $id
    ) {
        if (
            !Schema::hasTable($table)
            || !Schema::hasColumn($table, $column)
        ) {
            return false;
        }

        return DB::table($table)
            ->where($column, $id)
            ->exists();
    }

    // =========================================
    // KIỂM TRA CÓ THỂ XÓA BIẾN THỂ KHÔNG
    // =========================================
    private function canDeleteVariant(BienThe $variant)
    {
        if (
            $variant->SoLuong > 0
            || $variant->SoLuongTamGiu > 0
        ) {
            return false;
        }

        if ($this->hasReference(
            'chitietdonhang',
            'BienTheID',
            $variant->BienTheID
        )) {
            return false;
        }

        if ($this->hasReference(
            'chitietdondathang',
            'BienTheID',
            $variant->BienTheID
        )) {
            return false;
        }

        return true;
    }

    // =========================================
    // XÓA SẢN PHẨM
    // =========================================
    public function destroy(int $id)
    {
        $this->authorizeProductManager();

        SanPham::findOrFail($id);

        try {

            DB::transaction(function () use ($id) {

                $product = SanPham::query()
                    ->lockForUpdate()
                    ->findOrFail($id);

                $variants = BienThe::query()
                    ->where('SanPhamID', $id)
                    ->lockForUpdate()
                    ->get();

                // Kiểm tra tồn kho và giao dịch
                foreach ($variants as $variant) {

                    if (!$this->canDeleteVariant($variant)) {

                        throw ValidationException::withMessages([
                            'product' =>
                                'Sản phẩm còn tồn kho hoặc có '
                                . 'lịch sử giao dịch. '
                                . 'Vui lòng chuyển sang Ngừng bán.'
                        ]);
                    }
                }

                // Kiểm tra sản phẩm đã bán
                if (
                    $product->DaBan > 0
                    || $this->hasReference(
                        'chitietdonhang',
                        'SanPhamID',
                        $id
                    )
                    || $this->hasReference(
                        'chitietdondathang',
                        'SanPhamID',
                        $id
                    )
                    || $this->hasReference(
                        'danhgia',
                        'SanPhamID',
                        $id
                    )
                ) {

                    throw ValidationException::withMessages([
                        'product' =>
                            'Sản phẩm đã phát sinh giao dịch '
                            . 'hoặc đánh giá, không thể xóa.'
                    ]);
                }

                // Xóa khỏi danh sách yêu thích
                DB::table('danhsachyeuthich')
                    ->where('SanPhamID', $id)
                    ->delete();

                // Database tự xóa biến thể và bản ghi hình ảnh
                // thông qua ON DELETE CASCADE
                $product->delete();
            });

        } catch (\Throwable $e) {

            if ($e instanceof ValidationException) {
                throw $e;
            }

            report($e);

            return response()->json([
                'success' => false,
                'message' =>
                    'Không thể xóa sản phẩm do lỗi hoặc ràng buộc dữ liệu.'
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Xóa sản phẩm thành công.'
        ]);
    }

    // =========================================
    // DỌN FILE ẢNH KHI LƯU THẤT BẠI
    // =========================================
    private function cleanupUploadedFiles(array $files)
    {
        foreach ($files as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }
}
