<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

final class LocalTeacherPanel
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(config('school.hosted_web') || in_array($request->server('REMOTE_ADDR'),['127.0.0.1','::1','::ffff:127.0.0.1'],true),403);
        return $next($request);
    }
}
