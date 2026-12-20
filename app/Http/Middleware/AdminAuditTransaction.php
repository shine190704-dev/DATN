<?php

namespace App\Http\Middleware;

use App\Observers\AdminAuditObserver;
use App\Services\SystemLogService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AdminAuditTransaction
{
    public function handle(Request $request, Closure $next): Response
    {
        // Chỉ áp dụng cho request ghi dữ liệu thuộc các phân hệ quản trị có đăng ký nhật ký.
        if (!AdminAuditObserver::section($request)) {
            return $next($request);
        }

        // Kiểm tra người thao tác là Admin hoặc Nhân viên đang hoạt động và khớp với session.
        // Quyền riêng như chỉ Admin được xóa vẫn do middleware của route hoặc Controller kiểm tra.
        $actor = SystemLogService::activeActor((int) $request->session()->get('AdminNguoiDungID'));
        abort_unless($actor && $actor->VaiTro === $request->session()->get('AdminVaiTro'), 403);

        if (!SystemLogService::supportsDetails()) {
            return $next($request);
        }

        // Ghi thay đổi và nhật ký trong cùng giao dịch để cả hai cùng được lưu hoặc hoàn tác.
        DB::beginTransaction();
        try {
            $response = $next($request);
            if ($response->getStatusCode() >= 400) {
                DB::rollBack();
            } else {
                DB::commit();
            }

            return $response;
        } catch (Throwable $exception) {
            DB::rollBack();
            throw $exception;
        }
    }
}
