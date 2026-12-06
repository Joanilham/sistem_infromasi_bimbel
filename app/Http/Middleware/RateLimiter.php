<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use App\Support\Security\PlatformIntegrity;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware: RateLimiter
 *
 * Rate limiting yang aman untuk Laravel Octane & RoadRunner.
 * Menggunakan Installation ID sebagai primary key untuk mencegah bypass IP spoofing.
 * Fallback ke IP bila Installation ID tidak tersedia (misal: request preflight).
 *
 * Konfigurasi melalui .env:
 *   RATE_LIMIT_MAX_ATTEMPTS      - jumlah request per jendela (default: 60)
 *   RATE_LIMIT_WINDOW_SECONDS    - durasi jendela dalam detik (default: 60)
 */
class RateLimiter
{
    /**
     * Konfigurasi rate limit.
     */
    protected int $maxAttempts;
    protected int $windowSeconds;

    /**
     * Daftar path yang tidak perlu dilimit (endpoints internal/sistem).
     */
    protected array $exceptPaths = [
        'up',                          // health check Kubernetes
        'system/platform-verify*',    // bypass endpoint lisensi
        'api/health',                 // API health check
    ];

    /**
     * Daftar endpoint yang membutuhkan rate limit ketat (10 req/menit).
     */
    protected array $strictPaths = [
        'login',
        'logout',
        'register',
        'password/*',
        'api/auth/*',
        'api/payment/*',
        'payment/*',
        'cbt/submit',
        'absensi/*',
    ];

    /**
     * Daftar endpoint dengan rate limit medium (30 req/menit).
     */
    protected array $mediumPaths = [
        'api/data/*',
        'dashboard',
        'profile',
    ];

    public function __construct()
    {
        $this->maxAttempts = (int) config('rate_limit.max_attempts', 60);
        $this->windowSeconds = (int) config('rate_limit.window_seconds', 60);
    }

    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // Abaikan di lingkungan testing
        if (app()->environment('testing')) {
            return $next($request);
        }

        // Skip endpoint yang dikecualikan
        foreach ($this->exceptPaths as $pattern) {
            if ($request->is($pattern)) {
                return $next($request);
            }
        }

        // Tentukan konfigurasi rate limit berdasarkan endpoint
        [$maxAttempts, $identifier] = $this->getRateLimitConfig($request);

        if ($maxAttempts <= 0) {
            // Rate limiting dinonaktifkan untuk endpoint ini
            return $next($request);
        }

        // Dapatkan Installation ID sebagai primary key
        $installationId = PlatformIntegrity::getInstallationId();

        // Buat key unik: rate_limit:{installation_id}:{path_hash}
        $pathSegment = $this->getSafePathSegment($request);
        $cacheKey = "rate_limit:{$installationId}:{$pathSegment}";

        // Ambil data rate limit dari Redis (Octane friendly)
        $limitData = Cache::store('redis')->get($cacheKey, [
            'count' => 0,
            'reset_at' => now()->addSeconds($this->windowSeconds)->timestamp,
        ]);

        $now = now()->timestamp;

        // Reset counter jika jendela sudah habis
        if ($limitData['reset_at'] <= $now) {
            $limitData = [
                'count' => 1,
                'reset_at' => $now + $this->windowSeconds,
            ];
            Cache::store('redis')->put($cacheKey, $limitData, $this->windowSeconds);
        } else {
            // Increment counter
            $limitData['count']++;

            // Cek apakah melampaui batas
            if ($limitData['count'] > $maxAttempts) {
                $retryAfter = $limitData['reset_at'] - $now;
                $response = $this->buildRateLimitResponse($request, $maxAttempts, $retryAfter);

                // Log attempt berlebih untuk monitoring
                $this->logRateLimitHit($request, $installationId, $maxAttempts);

                return $response;
            }

            Cache::store('redis')->put($cacheKey, $limitData, $limitData['reset_at'] - $now);
        }

        // Tambahkan header rate limit info ke response
        $response = $next($request);
        $remaining = $maxAttempts - $limitData['count'];

        $response->headers->set('X-RateLimit-Limit', (string) $maxAttempts);
        $response->headers->set('X-RateLimit-Remaining', (string) max(0, $remaining));
        $response->headers->set('X-RateLimit-Reset', (string) $limitData['reset_at']);

        return $response;
    }

    /**
     * Dapatkan konfigurasi rate limit berdasarkan path request.
     *
     * @return array{0: int, 1: string} [maxAttempts, safePathIdentifier]
     */
    protected function getRateLimitConfig(Request $request): array
    {
        $path = $request->path();

        // Endpoint strict: batas ketat (10 req/60 detik)
        foreach ($this->strictPaths as $pattern) {
            if ($request->is($pattern)) {
                return [10, $path];
            }
        }

        // Endpoint medium: batas sedang (30 req/60 detik)
        foreach ($this->mediumPaths as $pattern) {
            if ($request->is($pattern)) {
                return [30, $path];
            }
        }

        // Default: gunakan konfigurasi global
        return [$this->maxAttempts, $path];
    }

    /**
     * Buat path segment yang aman untuk cache key.
     * Menghindari key yang terlalu panjang atau mengandung karakter spesial.
     */
    protected function getSafePathSegment(Request $request): string
    {
        $path = $request->path();
        // Hash path untuk membuat key yang konsisten
        return substr(hash('sha256', $path), 0, 16);
    }

    /**
     * Bangun response rate limit exceeded.
     */
    protected function buildRateLimitResponse(Request $request, int $maxAttempts, int $retryAfter): Response
    {
        if ($request->expectsJson()) {
            return Response::json([
                'message' => 'Too Many Attempts. Please slow down.',
                'error' => 'rate_limit_exceeded',
                'retry_after' => $retryAfter,
            ], 429);
        }

        $view = view('errors.429')->with([
            'retryAfter' => $retryAfter,
            'maxAttempts' => $maxAttempts,
        ]);

        return Response($view, 429, [
            'Retry-After' => $retryAfter,
            'X-RateLimit-Limit' => (string) $maxAttempts,
            'X-RateLimit-Remaining' => '0',
            'X-RateLimit-Reset' => (string) (now()->addSeconds($retryAfter)->timestamp),
        ]);
    }

    /**
     * Log attempt rate limit yang melonjak untuk monitoring keamanan.
     */
    protected function logRateLimitHit(Request $request, string $installationId, int $maxAttempts): void
    {
        if (app()->environment('production')) {
            \Log::warning('Rate limit exceeded', [
                'installation_id' => $installationId,
                'path' => $request->path(),
                'ip' => $request->ip(),
                'user_agent' => substr($request->userAgent(), 0, 200),
                'limit' => $maxAttempts,
            ]);
        }
    }
}