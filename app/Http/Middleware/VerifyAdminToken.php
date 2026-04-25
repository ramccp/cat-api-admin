<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class VerifyAdminToken
{
    public function handle(Request $request, Closure $next)
    {
        $expected = config('services.api_admin_token') ?: env('API_ADMIN_TOKEN');
        if (!$expected) {
            return response()->json([
                'success' => false,
                'message' => 'Admin token is not configured on the server.',
            ], 503);
        }

        $header = $request->header('X-Admin-Token')
            ?: ($request->bearerToken() ?: $request->query('admin_token'));

        if (!is_string($header) || !hash_equals($expected, $header)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid or missing admin token.',
            ], 401);
        }

        return $next($request);
    }
}
