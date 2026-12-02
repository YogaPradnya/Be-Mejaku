<?php

namespace App\Http\Middleware;

use App\Models\Shift;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Karyawan wajib memegang shift aktif sebelum memakai fitur dashboard.
 * Admin dikecualikan (memantau tanpa harus membuka shift).
 */
class EnsureActiveShift
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('api');

        if (!$user || $user->isAdmin()) {
            return $next($request);
        }

        $shift = Shift::current();

        if ($shift && $shift->user_id === $user->id) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'code' => 'SHIFT_REQUIRED',
            'message' => $shift
                ? "Shift masih dipegang {$shift->user_name}. Minta shift tersebut ditutup dulu sebelum Anda mulai."
                : 'Buka shift terlebih dahulu untuk mulai bekerja.',
        ], 403);
    }
}
