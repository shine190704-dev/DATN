<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NguoiDung;
use App\Services\SystemLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class EmployeeController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | KIỂM TRA QUYỀN ADMIN
    |--------------------------------------------------------------------------
    */

    // Các thao tác quản lý tài khoản Nhân viên yêu cầu Admin đang hoạt động, khớp với phiên đăng nhập.
    private function checkAdmin()
    {
        $adminID = session('AdminNguoiDungID');

        if (!$adminID) {
            abort(403, 'Bạn chưa đăng nhập.');
        }

        $admin = NguoiDung::where('NguoiDungID', $adminID)
            ->where('VaiTro', 'Admin')
            ->where('TrangThai', 'HoatDong')
            ->first();

        if (!$admin || session('AdminVaiTro') !== 'Admin') {
            abort(403, 'Bạn không có quyền quản lý nhân viên.');
        }

        return $admin;
    }

    /*
    |--------------------------------------------------------------------------
    | DANH SÁCH NHÂN VIÊN
    |--------------------------------------------------------------------------
    */

    public function index(Request $request)
    {
        $this->checkAdmin();

        $keyword = trim((string) $request->input('keyword', ''));

        $query = NguoiDung::where('VaiTro', 'NhanVien');

        // Tìm kiếm nhân viên
        if ($keyword !== '') {
            $sqlite = $query->getConnection()->getDriverName() === 'sqlite';
            $fullName = $sqlite
                ? "Ho || ' ' || Ten"
                : "CONCAT(Ho, ' ', Ten)";
            $employeeCode = $sqlite
                ? "'NV' || printf('%03d', NguoiDungID)"
                : "CONCAT('NV', LPAD(NguoiDungID, 3, '0'))";

            $query->where(function ($q) use ($keyword, $fullName, $employeeCode) {
                $q->where('Ho', 'like', "%{$keyword}%")
                    ->orWhere('Ten', 'like', "%{$keyword}%")
                    ->orWhere('Email', 'like', "%{$keyword}%")
                    ->orWhere('SoDienThoai', 'like', "%{$keyword}%")
                    ->orWhereRaw("$fullName LIKE ?", ["%{$keyword}%"])
                    ->orWhereRaw(
                        "$employeeCode LIKE ?",
                        ["%" . strtoupper($keyword) . "%"]
                    );
            });
        }

        $employees = $query
            ->orderByDesc('NguoiDungID')
            ->paginate(10)
            ->withQueryString();

        return view('admin.employee', compact(
            'employees',
            'keyword'
        ));
    }

    /*
    |--------------------------------------------------------------------------
    | THÊM NHÂN VIÊN
    |--------------------------------------------------------------------------
    */
public function store(Request $request)
{
    $this->checkAdmin();

    $validated = $request->validate(
        array_merge($this->employeeRules(), [
            'MatKhau' => [
                'required',
                'string',
                'min:8',
                'max:72',
                'confirmed',
            ],
        ]),
        $this->validationMessages()
    );

    // Kiểm tra độ dài mật khẩu theo byte
    if (strlen($validated['MatKhau']) > 72) {
        return response()->json([
            'message' => 'Mật khẩu không được vượt quá 72 byte.',
            'errors' => [
                'MatKhau' => [
                    'Mật khẩu không được vượt quá 72 byte.',
                ],
            ],
        ], 422);
    }

    // Tạo tài khoản nhân viên
    $employee = NguoiDung::create([
        'Ho' => $validated['Ho'],
        'Ten' => $validated['Ten'],
        'Email' => $validated['Email'],
        'SoDienThoai' => $validated['SoDienThoai'],
        'NgaySinh' => $validated['NgaySinh'] ?? null,

        'MatKhau' => Hash::make($validated['MatKhau']),

        'VaiTro' => 'NhanVien',
        'TrangThai' => 'HoatDong',
        'NgayTao' => now(),
        'NgayCapNhat' => now(),
    ]);
    SystemLogService::ghiNhatKy(
        'NhanVien', 'Them', "NhanVien #{$employee->getKey()}",
        "Tạo tài khoản nhân viên #{$employee->getKey()}.", null,
        (int) $employee->getKey(), 'nguoidung', null, $employee->getAttributes()
    );

    return response()->json([
        'success' => true,
        'message' => 'Thêm nhân viên thành công.',
        'NguoiDungID' => $employee->NguoiDungID,
    ], 201);
}

    /*
    |--------------------------------------------------------------------------
    | XEM CHI TIẾT NHÂN VIÊN
    |--------------------------------------------------------------------------
    */

    public function show($id)
    {
        $this->checkAdmin();

        // Chỉ lấy bản ghi Nhân viên để ID trên URL không trỏ sang tài khoản Admin hoặc Khách hàng.
        $employee = NguoiDung::where('NguoiDungID', $id)
            ->where('VaiTro', 'NhanVien')
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'data' => [
                'NguoiDungID' => $employee->NguoiDungID,

                'MaNhanVien' => 'NV' . str_pad(
                    $employee->NguoiDungID,
                    3,
                    '0',
                    STR_PAD_LEFT
                ),

                'Ho' => $employee->Ho,
                'Ten' => $employee->Ten,
                'HoTen' => $employee->Ho . ' ' . $employee->Ten,
                'Email' => $employee->Email,
                'SoDienThoai' => $employee->SoDienThoai,
                'NgaySinh' => $employee->NgaySinh,
                'VaiTro' => $employee->VaiTro,
                'TrangThai' => $employee->TrangThai,
                'NgayTao' => $employee->NgayTao,
                'NgayCapNhat' => $employee->NgayCapNhat,
            ],
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | CẬP NHẬT THÔNG TIN NHÂN VIÊN
    |--------------------------------------------------------------------------
    */

    public function update(Request $request, $id)
    {
        $this->checkAdmin();

        $employee = NguoiDung::where('NguoiDungID', $id)
            ->where('VaiTro', 'NhanVien')
            ->firstOrFail();

        $validated = $request->validate(
            $this->employeeRules($id),
            $this->validationMessages()
        );

        $before = $employee->getAttributes();
        $employee->fill([
            'Ho' => $validated['Ho'],
            'Ten' => $validated['Ten'],
            'Email' => $validated['Email'],
            'SoDienThoai' => $validated['SoDienThoai'],
            'NgaySinh' => $validated['NgaySinh'] ?? null,
        ]);

        // Không cập nhật nếu dữ liệu không thay đổi
        if (!$employee->isDirty()) {
            return response()->json([
                'success' => true,
                'message' => 'Thông tin nhân viên không thay đổi.',
            ]);
        }

        $employee->NgayCapNhat = now();
        $employee->save();
        SystemLogService::ghiNhatKy(
            'NhanVien', 'CapNhat', "NhanVien #{$employee->getKey()}",
            "Cập nhật thông tin nhân viên #{$employee->getKey()}.", null,
            (int) $employee->getKey(), 'nguoidung', $before, $employee->getAttributes()
        );

        return response()->json([
            'success' => true,
            'message' => 'Cập nhật thông tin nhân viên thành công.',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | KHÓA / MỞ KHÓA TÀI KHOẢN NHÂN VIÊN
    |--------------------------------------------------------------------------
    */

    public function updateStatus(Request $request, $id)
    {
        $this->checkAdmin();

        $validated = $request->validate([
            'TrangThai' => [
                'required',
                Rule::in(['HoatDong', 'DaKhoa']),
            ],
        ], [
            'TrangThai.required' => 'Vui lòng chọn trạng thái.',
            'TrangThai.in' => 'Trạng thái không hợp lệ.',
        ]);

        return DB::transaction(function () use ($id, $validated) {

            $employee = NguoiDung::where('NguoiDungID', $id)
                ->where('VaiTro', 'NhanVien')
                ->lockForUpdate()
                ->firstOrFail();

            if ($employee->TrangThai === $validated['TrangThai']) {
                return response()->json([
                    'success' => true,
                    'message' => 'Trạng thái tài khoản không thay đổi.',
                ]);
            }

            $before = $employee->getAttributes();
            $employee->TrangThai = $validated['TrangThai'];
            $employee->NgayCapNhat = now();
            $employee->save();
            $action = $employee->TrangThai === 'DaKhoa' ? 'Khoa' : 'MoKhoa';
            SystemLogService::ghiNhatKy(
                'NhanVien', $action, "NhanVien #{$employee->getKey()}",
                ($action === 'Khoa' ? 'Khóa' : 'Mở khóa')
                    . " tài khoản nhân viên #{$employee->getKey()}.",
                null, (int) $employee->getKey(), 'nguoidung', $before, $employee->getAttributes()
            );

            return response()->json([
                'success' => true,
                'message' => $employee->TrangThai === 'DaKhoa'
                    ? 'Khóa tài khoản nhân viên thành công.'
                    : 'Mở khóa tài khoản nhân viên thành công.',
            ]);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | ADMIN ĐẶT LẠI MẬT KHẨU NHÂN VIÊN
    |--------------------------------------------------------------------------
    */

    public function resetPassword(Request $request, $id)
    {
        $this->checkAdmin();

        $validated = $request->validate([
            'MatKhau' => [
                'required',
                'string',
                'min:8',
                'max:72',
                'confirmed',
            ],
        ], $this->validationMessages());

        // Giới hạn theo byte để tương thích bcrypt
        if (strlen($validated['MatKhau']) > 72) {
            return response()->json([
                'message' => 'Mật khẩu không được vượt quá 72 byte.',
                'errors' => [
                    'MatKhau' => [
                        'Mật khẩu không được vượt quá 72 byte.',
                    ],
                ],
            ], 422);
        }

        return DB::transaction(function () use ($id, $validated) {

            $employee = NguoiDung::where('NguoiDungID', $id)
                ->where('VaiTro', 'NhanVien')
                ->lockForUpdate()
                ->firstOrFail();

            $employee->MatKhau = Hash::make(
                $validated['MatKhau']
            );

            // Vô hiệu hóa token đặt lại mật khẩu nếu có
            $employee->MaDatLaiMatKhau = null;
            $employee->ThoiGianHetHanMaDatLaiMatKhau = null;

            $employee->NgayCapNhat = now();
            $employee->save();
            SystemLogService::ghiNhatKy(
                'NhanVien', 'DoiMatKhau', "NhanVien #{$employee->getKey()}",
                "Đặt lại mật khẩu nhân viên #{$employee->getKey()}.", null,
                (int) $employee->getKey(), 'nguoidung'
            );

            return response()->json([
                'success' => true,
                'message' => 'Đặt lại mật khẩu nhân viên thành công.',
            ]);
        });
    }

    /*
    |--------------------------------------------------------------------------
    | QUY TẮC KIỂM TRA THÔNG TIN
    |--------------------------------------------------------------------------
    */

    private function employeeRules($id = null)
    {
        $emailUnique = Rule::unique('nguoidung', 'Email');

        $phoneUnique = Rule::unique(
            'nguoidung',
            'SoDienThoai'
        );

        // Khi chỉnh sửa, bỏ qua chính nhân viên hiện tại
        if ($id !== null) {
            $emailUnique->ignore($id, 'NguoiDungID');
            $phoneUnique->ignore($id, 'NguoiDungID');
        }

        return [
            'Ho' => [
                'required',
                'string',
                'max:100',
            ],

            'Ten' => [
                'required',
                'string',
                'max:50',
            ],

            'Email' => [
                'required',
                'email',
                'max:100',
                $emailUnique,
            ],

            'SoDienThoai' => [
                'required',
                'regex:/^0[0-9]{9}$/',
                $phoneUnique,
            ],

            'NgaySinh' => [
                'nullable',
                'date_format:Y-m-d',
                'before:today',
            ],
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | THÔNG BÁO LỖI TIẾNG VIỆT
    |--------------------------------------------------------------------------
    */

    private function validationMessages()
    {
        return [
            'Ho.required' => 'Vui lòng nhập họ.',
            'Ho.max' => 'Họ không được vượt quá 100 ký tự.',

            'Ten.required' => 'Vui lòng nhập tên.',
            'Ten.max' => 'Tên không được vượt quá 50 ký tự.',

            'Email.required' => 'Vui lòng nhập Email.',
            'Email.email' => 'Email không đúng định dạng.',
            'Email.max' => 'Email không được vượt quá 100 ký tự.',
            'Email.unique' => 'Email này đã được sử dụng.',

            'SoDienThoai.required' => 'Vui lòng nhập số điện thoại.',
            'SoDienThoai.regex' => 'Số điện thoại phải gồm 10 chữ số và bắt đầu bằng số 0.',
            'SoDienThoai.unique' => 'Số điện thoại này đã được sử dụng.',

            'NgaySinh.date_format' => 'Ngày sinh không hợp lệ.',
            'NgaySinh.before' => 'Ngày sinh phải nhỏ hơn ngày hiện tại.',

            'MatKhau.required' => 'Vui lòng nhập mật khẩu.',
            'MatKhau.min' => 'Mật khẩu phải có ít nhất 8 ký tự.',
            'MatKhau.max' => 'Mật khẩu không được vượt quá 72 ký tự.',
            'MatKhau.confirmed' => 'Mật khẩu xác nhận không khớp.',
        ];
    }
}
