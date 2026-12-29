<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DanhMuc;
use App\Models\SanPham;
use App\Services\SystemLogService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        // Chưa đăng nhập thì về trang đăng nhập. Admin và Nhân viên đang hoạt động đều được xem.
        if (!session('AdminNguoiDungID')) {
            return redirect()->route('admin.login');
        }
        abort_unless(SystemLogService::activeActor((int) session('AdminNguoiDungID')), 403, 'Bạn không có quyền truy cập.');

        $keyword = trim($request->input('search', ''));

        $categories = DanhMuc::query()
            ->when($keyword !== '', function ($query) use ($keyword) {
                $query->where(function ($q) use ($keyword) {
                    $q->where('TenDanhMuc', 'like', "%{$keyword}%");
                    // Nếu từ khóa là số, tìm theo ID danh mục.
                    if (ctype_digit($keyword)) {
                        $q->orWhere('DanhMucID', (int) $keyword);
                    }
                });
            })
            ->orderBy('DanhMucID', 'asc')
            ->get();

        return view('admin.category', compact('categories', 'keyword'));
    }
    //them danh mục mới
    public function store(Request $request)
    {
        $validated = $request->validate([
            'TenDanhMuc' => [
                'required',
                'string',
                'max:100',
                'unique:danhmuc,TenDanhMuc',
            ],
        ], [
            'TenDanhMuc.required' => 'Vui lòng nhập tên danh mục.',
            'TenDanhMuc.max' => 'Tên danh mục không được vượt quá 100 ký tự.',
            'TenDanhMuc.unique' => 'Tên danh mục đã tồn tại.',
        ]);

        $category = DanhMuc::create([
            'TenDanhMuc' => trim($validated['TenDanhMuc']),
            'TrangThai' => 'HoatDong',
            'NgayTao' => now(),
            'NgayCapNhat' => now(),
        ]);
        SystemLogService::ghiNhatKy(
            'DanhMuc', 'Them', "DanhMuc #{$category->getKey()}",
            "Thêm danh mục #{$category->getKey()}.", null, (int) $category->getKey(),
            'danhmuc', null, $category->getAttributes()
        );

        return redirect()
            ->route('admin.category.index')
            ->with('success', 'Thêm danh mục thành công.');
    }
    //Sua danh mục
    public function update(Request $request, int $id)
    {
        $category = DanhMuc::findOrFail($id);

        $validated = $request->validate([
            'TenDanhMuc' => [
                'required',
                'string',
                'max:100',
                Rule::unique('danhmuc', 'TenDanhMuc')
                    ->ignore($category->DanhMucID, 'DanhMucID'),
            ],
        ], [
            'TenDanhMuc.required' => 'Vui lòng nhập tên danh mục.',
            'TenDanhMuc.max' => 'Tên danh mục không được vượt quá 100 ký tự.',
            'TenDanhMuc.unique' => 'Tên danh mục đã tồn tại.',
        ]);

        $before = $category->getAttributes();
        $category->update([
            'TenDanhMuc' => trim($validated['TenDanhMuc']),
            'NgayCapNhat' => now(),
        ]);
        $after = $category->getAttributes();
        if (SystemLogService::snapshot('danhmuc', $before) !== SystemLogService::snapshot('danhmuc', $after)) {
            SystemLogService::ghiNhatKy(
                'DanhMuc', 'CapNhat', "DanhMuc #{$category->getKey()}",
                "Cập nhật danh mục #{$category->getKey()}.", null, (int) $category->getKey(),
                'danhmuc', $before, $after
            );
        }

        return redirect()
            ->route('admin.category.index')
            ->with('success', 'Cập nhật danh mục thành công.');
    }
        //Xóa danh mục
    public function destroy(int $id)
    {
        $category = DanhMuc::findOrFail($id);

        $hasProducts = SanPham::query()
            ->where('DanhMucID', $id)
            ->exists();

        if ($hasProducts) {
            return redirect()
                ->route('admin.category.index')
                ->with(
                    'error',
                    'Danh mục đang có sản phẩm, không thể xóa.'
                );
        }

        $before = $category->getAttributes();
        $category->delete();
        SystemLogService::ghiNhatKy(
            'DanhMuc', 'Xoa', "DanhMuc #{$id}", "Xóa danh mục #{$id}.",
            null, $id, 'danhmuc', $before, null
        );

        return redirect()
            ->route('admin.category.index')
            ->with('success', 'Xóa danh mục thành công.');
    }
}
