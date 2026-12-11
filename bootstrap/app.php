<?php

use App\Http\Middleware\StudentToken;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php')
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['student.token' => StudentToken::class]);
        $middleware->trimStrings(except: ['rows.*.password']);
    })
    ->withExceptions()
    ->create();
