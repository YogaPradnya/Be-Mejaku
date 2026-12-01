<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Batasi route ke role tertentu, mis. ->middleware('role:admin').
 * Dipasang setelah auth:api sehingga user selalu ada.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user('api');

        if (!$user || !in_array($user->role, $roles, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Fitur ini khusus ' . implode('/', $roles) . '.',
            ], 403);
        }

        return $next($request);
    }
}
