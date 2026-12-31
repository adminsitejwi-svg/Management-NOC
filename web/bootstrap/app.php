<?php

use App\Http\Middleware\HeaderKeamanan;
use App\Http\Middleware\PilihBahasa;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Lewat ngrok: alamat https dan IP pengguna diambil dari X-Forwarded-*, hanya bila dikirim agen ngrok di komputer ini.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->append(HeaderKeamanan::class);
        $middleware->web(append: [PilihBahasa::class]);
        // Isian Wiki disimpan apa adanya (indentasi Markdown, isian yang sengaja dikosongkan).
        $wiki = fn (Request $request) => $request->is('wiki/*');
        $middleware->trimStrings(except: [$wiki]);
        $middleware->convertEmptyStringsToNull(except: [$wiki]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
