<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RestrictApiAccess
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->environment('testing')) {
            return $next($request);
        }

        $configuredKey = (string) config('services.api_client.key', '');
        $incomingKey = (string) $request->header('X-Client-Key', '');
        $hasValidClientKey = $configuredKey !== '' && hash_equals($configuredKey, $incomingKey);

        if ($hasValidClientKey) {
            return $next($request);
        }

        // Jika mode ketat aktif, tolak semua request tanpa X-Client-Key yang valid
        if (config('services.api_client.strict', false)) {
            abort(404);
        }

        // Mode transisi kompatibilitas untuk klien mobile yang belum menyertakan X-Client-Key
        $userAgent = strtolower($request->header('User-Agent', ''));
        $isPostman = ! app()->isProduction() && str_contains($userAgent, 'postman');
        $isDart = str_contains($userAgent, 'dart');
        $isMobileApp = $request->header('X-App-Access') === 'true';

        if (! $isPostman && ! $isDart && ! $isMobileApp) {
            abort(404);
        }

        return $next($request);
    }
}
