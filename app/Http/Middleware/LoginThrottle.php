<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Batas percobaan login dihitung per akun (NIS/username) + IP, ditambah batas longgar per IP.
 * Sebelumnya batasnya per IP saja (5 kali/5 menit): satu kelas di jaringan sekolah memakai IP publik
 * yang sama, sehingga siswa lain ikut terkena "429 Too Many Requests".
 */
final class LoginThrottle
{
    private const PER_ACCOUNT = 10;   // per menit, untuk satu akun dari satu IP
    private const PER_IP = 300;       // per menit, seluruh pengguna di satu jaringan

    public function handle(Request $request, Closure $next)
    {
        $account = mb_strtolower(trim((string) ($request->input('nis') ?? $request->input('username') ?? '')));
        $keys = [
            'login-akun:'.sha1($account.'|'.$request->ip()) => self::PER_ACCOUNT,
            'login-ip:'.sha1((string) $request->ip()) => self::PER_IP,
        ];
        foreach ($keys as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) return $this->tooMany($request, RateLimiter::availableIn($key));
        }
        foreach (array_keys($keys) as $key) RateLimiter::hit($key, 60);
        return $next($request);
    }

    private function tooMany(Request $request, int $seconds)
    {
        $message = 'Terlalu banyak percobaan masuk. Tunggu '.max(1, $seconds).' detik, lalu coba lagi.';
        if ($request->expectsJson() || $request->is('api/*'))
            return response()->json(['message' => $message], 429, ['Retry-After' => $seconds]);
        return back()->withInput($request->except('password'))->withErrors(['nis' => $message]);
    }
}
