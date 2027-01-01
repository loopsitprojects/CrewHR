<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // CSRF protection enabled for all routes including logout
        $middleware->web(append: [\App\Http\Middleware\EnsureEmployeeActive::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Throwable $e, Request $request) {
            if ($e instanceof \Illuminate\Database\QueryException || $e instanceof \PDOException) {
                $msg = $e->getMessage();
                if (str_contains($msg, '[2002]') || str_contains($msg, '[2003]') || str_contains($msg, '[2006]') || str_contains($msg, '[1040]') || str_contains($msg, 'Connection refused') || str_contains($msg, 'Operation not permitted')) {
                    if ($request->is('api/*') || $request->expectsJson()) {
                        return response()->json(['message' => 'System is temporarily busy. Please try again in a moment.'], 503);
                    }
                    return response(
                        '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>LoopsHR - Temporary Connection Issue</title></head><body style="margin:0;font-family:system-ui,-apple-system,sans-serif;background:#0b1120;color:#e2e8f0;display:flex;align-items:center;justify-content:center;min-height:100vh;padding:16px;"><div style="max-width:440px;width:100%;background:#111927;border:1px solid #1e293b;border-radius:16px;padding:28px;text-align:center;"><h2 style="margin:0 0 8px;font-size:18px;color:#fff;">Temporary System Connection Issue</h2><p style="margin:0 0 20px;font-size:13px;color:#94a3b8;line-height:1.5;">The database server is temporarily busy or unreachable. Please wait a few seconds and try again.</p><button onclick="window.location.reload()" style="background:#2563eb;color:#fff;border:none;border-radius:10px;padding:10px 18px;font-size:13px;font-weight:600;cursor:pointer;">Retry Now</button></div></body></html>',
                        503,
                        ['Content-Type' => 'text/html']
                    );
                }
            }
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() === 419) {
                return redirect()->route('login')->with('info', 'Your session has expired. Please log in again.');
            }
        });
    })->create();
