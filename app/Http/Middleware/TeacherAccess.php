<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class TeacherAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (!$user) {
            Log::warning('teacher.access.unauthenticated', [
                'user_id' => null,
                'role' => null,
                'endpoint' => $request->path(),
                'status_code' => 401,
                'timestamp' => now()->toIso8601String(),
                'ip' => $request->ip(),
            ]);

            abort(401, 'Sesi login berakhir. Silakan masuk kembali.');
        }

        if (!$user->active || !in_array($user->role, ['admin', 'teacher'], true)) {
            Log::warning('teacher.access.forbidden', [
                'user_id' => $user->id,
                'role' => $user->role,
                'endpoint' => $request->path(),
                'status_code' => 403,
                'timestamp' => now()->toIso8601String(),
                'ip' => $request->ip(),
            ]);

            abort(403, 'Akun ini tidak memiliki akses ke ruang guru.');
        }

        return $next($request);
    }
}
