<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Session\TokenMismatchException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        channels: __DIR__.'/../routes/channels.php',
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Percayai proxy dari konfigurasi TRUSTED_PROXIES (default '*' untuk dev/Docker internal; batasi ke IP reverse proxy di production)
        $trustedProxies = env('TRUSTED_PROXIES', '*');
        $middleware->trustProxies(at: $trustedProxies === '*' ? '*' : array_map('trim', explode(',', $trustedProxies)));

        // Global middleware — berjalan di SEMUA request
        $middleware->prepend(\App\Http\Middleware\ForceHttps::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        $middleware->append(\App\Http\Middleware\CameraPermissionHeaders::class);
        $middleware->append(\App\Http\Middleware\EnsurePlatformIntegrity::class);

        // Alias middleware
        $middleware->alias([
            'role'        => \App\Http\Middleware\RoleMiddleware::class,
            'ensure_role' => \App\Http\Middleware\EnsureCorrectRole::class,
            'konteks'     => \App\Http\Middleware\CekKonteks::class,
            'check_payment'=> \App\Http\Middleware\CheckPaymentStatus::class,
            'check_permission' => \App\Http\Middleware\CheckPermission::class,
            'check_installment_status' => \App\Http\Middleware\CheckInstallmentStatus::class,
            'rate.limit' => \App\Http\Middleware\RateLimiter::class,
        ]);

        // Pengecualian CSRF dibatasi seminimal mungkin (scanner QR & logout sudah menggunakan CSRF token)
        $middleware->validateCsrfTokens(except: [
            'system/platform-verify',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {

        // ── Laporkan Unhandled Exception ke Telegram Bot ────────
        $exceptions->report(function (\Throwable $e) {
            try {
                if (config('services.telegram.error_reporting', true)) {
                    app(\App\Services\TelegramService::class)->sendExceptionNotification(
                        $e,
                        app()->bound('request') ? request() : null
                    );
                }
            } catch (\Throwable $reportEx) {
                // Diamkan jika reporting gagal agar tidak menyebabkan recursive error
            }
        });

        // ── 404 Not Found ──────────────────────────────────────
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if (!$request->expectsJson()) {
                return response()->view('errors.404', [], 404);
            }
        });

        // ── 405 Method Not Allowed pada browser GET/HEAD → 404 ─
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if (!$request->expectsJson() && $request->isMethodSafe()) {
                return response()->view('errors.404', [], 404);
            }
        });

        // ── CSRF Token Mismatch (419) ──────────────────────────
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if (!$request->expectsJson()) {
                return response()->view('errors.419', [], 419);
            }
        });

        // ── Unauthenticated (401) → redirect ke login ──────────
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if (!$request->expectsJson()) {
                return redirect()->route('login');
            }
        });

        // ── HTTP Exceptions (403, 429, 500, 503, dll) ──────────
        $exceptions->render(function (HttpException $e, Request $request) {
            if (!$request->expectsJson()) {
                $code = $e->getStatusCode();
                $viewPath = "errors.{$code}";

                // Fallback view tanpa mengubah status 4xx menjadi 500
                if (!view()->exists($viewPath)) {
                    $viewPath = $code >= 500 ? 'errors.500' : 'errors.404';
                }

                return response()->view($viewPath, [], $code);
            }
        });

    })->create();
