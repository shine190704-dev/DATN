<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NhaCungCap;
use App\Models\NguoiDung;
use App\Services\SystemLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SupplierController extends Controller
{
    /* =========================================
       1. KIỂM TRA QUYỀN TRUY CẬP
    ========================================= */

    // Danh sách và chi tiết dùng adminOnly: false để Nhân viên được xem.
    // Mặc định yêu cầu Admin cho các thao tác thêm, sửa và xóa nhà cung cấp.
    private function authorizeSupplierAccess(bool $adminOnly = true): NguoiDung
    {
        $actor = SystemLogService::activeActor((int) session('AdminNguoiDungID'));
        abort_unless($actor && $actor->VaiTro === session('AdminVaiTro'), 403, 'Bạn không có quyền xem nhà cung cấp.');
        abort_if($adminOnly && $actor->VaiTro !== 'Admin', 403, 'Chỉ Admin mới có quyền thay đổi nhà cung cấp.');

        return $actor;
    }


    /* =========================================
       2. HIỂN THỊ DANH SÁCH VÀ TÌM KIẾM
    ========================================= */

    public function index(Request $request)
    {
        $actor = $this->authorizeSupplierAccess(adminOnly: false);
        // Blade dùng vai trò đã xác minh để quyết định có hiển thị các nút quản lý hay không.
        $canManageSuppliers = $actor->VaiTro === 'Admin';

        $search = trim($request->input('search', ''));

        $query = NhaCungCap::query();

        // Tìm kiếm nhà cung cấp
        if ($search !== '') {

            $query->where(function ($q) use ($search) {

                $q->where('TenNhaCungCap', 'like', "%{$search}%")
                    ->orWhere('NhaCungCapID', 'like', "%{$search}%")
                    ->orWhere('SoDienThoai', 'like', "%{$search}%")
                    ->orWhere('Email', 'like', "%{$search}%");

            });
        }

        // Sắp xếp và phân trang
        $nhaCungCaps = $query
            ->orderBy('NhaCungCapID', 'asc')
            ->paginate(10)
            ->withQueryString();

        return view('admin.supplier', compact(
            'nhaCungCaps',
            'search',
            'canManageSuppliers'
        ));
    }


    /* =========================================
       3. THÊM NHÀ CUNG CẤP
    ========================================= */

    public function store(Request $request)
    {
        $this->authorizeSupplierAccess();

        $data = $this->validateSupplier($request);

        $data['TrangThai'] = 'HoatDong';
        $data['NgayCapNhat'] = now();

        $nhaCungCap = NhaCungCap::create($data);
        SystemLogService::ghiNhatKy(
            'NhaCungCap', 'Them', "NhaCungCap #{$nhaCungCap->getKey()}",
            "Thêm nhà cung cấp #{$nhaCungCap->getKey()}.", null,
            (int) $nhaCungCap->getKey(), 'nhacungcap', null, $nhaCungCap->getAttributes()
        );

        return response()->json([
            'success' => true,
            'message' => 'Thêm nhà cung cấp thành công.',
            'data' => $nhaCungCap
        ], 201);
    }


    /* =========================================
       4. LẤY THÔNG TIN NHÀ CUNG CẤP
    ========================================= */

    public function show($id)
    {
        $this->authorizeSupplierAccess(adminOnly: false);

        $nhaCungCap = NhaCungCap::findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $nhaCungCap
        ]);
    }


    /* =========================================
       5. CẬP NHẬT NHÀ CUNG CẤP
    ========================================= */

    public function update(Request $request, $id)
    {
        $this->authorizeSupplierAccess();

        $nhaCungCap = NhaCungCap::findOrFail($id);

        $data = $this->validateSupplier($request, $id);

        $data['NgayCapNhat'] = now();

        $before = $nhaCungCap->getAttributes();
        $nhaCungCap->update($data);
        $changedFields = array_keys(array_diff_key($data, ['NgayCapNhat' => true]));
        if ($nhaCungCap->wasChanged($changedFields)) {
            SystemLogService::ghiNhatKy(
                'NhaCungCap', 'CapNhat', "NhaCungCap #{$nhaCungCap->getKey()}",
                "Cập nhật nhà cung cấp #{$nhaCungCap->getKey()}.", null,
                (int) $nhaCungCap->getKey(), 'nhacungcap', $before, $nhaCungCap->getAttributes()
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Cập nhật nhà cung cấp thành công.',
            'data' => $nhaCungCap
        ]);
    }


    /* =========================================
   6. XÓA NHÀ CUNG CẤP
========================================= */

public function destroy($id)
{
    $this->authorizeSupplierAccess();

    try {

        return DB::transaction(function () use ($id) {

            $nhaCungCap = NhaCungCap::where(
                'NhaCungCapID', $id
            )->lockForUpdate()->firstOrFail();

            // Kiểm tra sản phẩm liên quan
            $hasProducts = $nhaCungCap->sanPhams()->exists();

            if ($hasProducts) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không thể xóa vì nhà cung cấp đã có sản phẩm liên quan.'
                ], 422);
            }

            // Kiểm tra lịch sử nhập hàng
            $hasReceipts = $nhaCungCap->phieuNhapHangs()->exists();

            if ($hasReceipts) {
                return response()->json([
                    'success' => false,
                    'message' => 'Không thể xóa vì nhà cung cấp đã có lịch sử nhập hàng.'
                ], 422);
            }

            // Xóa nếu không có dữ liệu liên quan
            $before = $nhaCungCap->getAttributes();
            $nhaCungCap->delete();
            SystemLogService::ghiNhatKy(
                'NhaCungCap', 'Xoa', "NhaCungCap #{$id}", "Xóa nhà cung cấp #{$id}.",
                null, (int) $id, 'nhacungcap', $before, null
            );

            return response()->json([
                'success' => true,
                'message' => 'Xóa nhà cung cấp thành công.'
            ]);

        });

    } catch (\Illuminate\Database\QueryException $e) {

        report($e);

        return response()->json([
            'success' => false,
            'message' => 'Không thể xóa nhà cung cấp. Vui lòng kiểm tra dữ liệu liên quan.'
        ], 422);
    }
}


    /* =========================================
       7. KIỂM TRA DỮ LIỆU
    ========================================= */

    private function validateSupplier(Request $request, $id = null)
    {
        return $request->validate([

            'TenNhaCungCap' => [
                'required',
                'string',
                'max:200',

                Rule::unique('nhacungcap', 'TenNhaCungCap')
                    ->ignore($id, 'NhaCungCapID')
            ],

            'SoDienThoai' => [
                'required',
                'string',
                'regex:/^[0-9]{7,15}$/',

                Rule::unique('nhacungcap', 'SoDienThoai')
                    ->ignore($id, 'NhaCungCapID')
            ],

            'Email' => [
                'required',
                'email:rfc,dns',
                'max:150',

                Rule::unique('nhacungcap', 'Email')
                    ->ignore($id, 'NhaCungCapID')
            ],

            'DiaChi' => [
                'required',
                'string',
                'max:225'
            ],

        ], [

            'TenNhaCungCap.required' =>
                'Vui lòng nhập tên nhà cung cấp.',

            'TenNhaCungCap.max' =>
                'Tên nhà cung cấp không được vượt quá 200 ký tự.',

            'TenNhaCungCap.unique' =>
                'Tên nhà cung cấp đã tồn tại.',

            'SoDienThoai.required' =>
                'Vui lòng nhập số điện thoại.',

            'SoDienThoai.regex' =>
                'Số điện thoại phải gồm từ 7 đến 15 chữ số.',

            'SoDienThoai.unique' =>
                'Số điện thoại đã được sử dụng.',

            'Email.required' =>
                'Vui lòng nhập email.',

            'Email.email' =>
                'Email không đúng định dạng.',

            'Email.max' =>
                'Email không được vượt quá 150 ký tự.',

            'Email.unique' =>
                'Email đã được sử dụng.',

            'DiaChi.required' =>
                'Vui lòng nhập địa chỉ.',

            'DiaChi.max' =>
                'Địa chỉ không được vượt quá 225 ký tự.',

        ]);
    }
}
