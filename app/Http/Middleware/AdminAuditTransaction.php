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
        if (!AdminAuditObserver::section($request)) {
            return $next($request);
        }

        $actor = SystemLogService::activeActor((int) $request->session()->get('AdminNguoiDungID'));
        abort_unless($actor && $actor->VaiTro === $request->session()->get('AdminVaiTro'), 403);

        if (!SystemLogService::supportsDetails()) {
            return $next($request);
        }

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
