<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class RequireAdmin
{
    public function handle(Request $request, Closure $next)
    {
        if (! $request->user()) return response()->json(['message' => 'Vui lòng đăng nhập.'], 401);
        if (! $request->user()->isAdmin()) return response()->json(['message' => 'Bạn không có quyền truy cập.'], 403);
        return $next($request);
    }
}
