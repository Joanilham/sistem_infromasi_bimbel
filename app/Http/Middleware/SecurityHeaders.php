<?php

namespace App\Http\Middleware;
use App\Models\Akademik\Absensi;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware: SecurityHeaders
 *
 * Menghapus semua HTTP header yang mengungkap teknologi/framework
 * yang digunakan, dan menambahkan header keamanan standar industri.
 */
class SecurityHeaders
{
    /**
     * Header yang harus DIHAPUS agar tidak mengungkap teknologi.
     */
    protected array $removeHeaders = [
        'X-Powered-By',
        'Server',
        'X-Generator',
        'X-Framework',
        'X-Runtime',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $start = defined('LARAVEL_START') ? LARAVEL_START : microtime(true);
        $response = $next($request);
        $duration = (microtime(true) - $start) * 1000;

        // Hapus header yang mengungkap teknologi (gunakan method header bag jika memungkinkan)
        $headersToRemove = $this->removeHeaders;
        if (property_exists($response, 'headers') && is_object($response->headers)) {
            foreach ($headersToRemove as $header) {
                $response->headers->remove($header);
            }
        }

        // Tambahkan security headers standar yang kompatibel dengan semua tipe response (termasuk StreamedResponse)
        if (property_exists($response, 'headers') && is_object($response->headers)) {
            if (!app()->isProduction()) {
                $response->headers->set('X-Execution-Time-Ms', sprintf('%.2f', $duration));
            }
            $response->headers->set('X-Content-Type-Options', 'nosniff');
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
            $response->headers->set('X-XSS-Protection', '1; mode=block');
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
            $response->headers->set('Permissions-Policy', 'camera=(self), microphone=(self), geolocation=()');

            if ($request->isSecure()) {
                $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
            }

            // CSP Enforced Mode (aktif memblokir resource tidak sah)
            // Kombinasi yang aman: gunakan nonce untuk inline script (production) atau unsafe-inline (development)
            // Dalam development, unsafe-inline dibutuhkan untuk Alpine.js x-on directive dan inline scripts
            $cspList = [
                "default-src 'self'",
                // Script source: 'self' + Google Analytics + unsafe-inline + unsafe-eval untuk Alpine.js
                // Di production: ganti dengan nonce-based (script-src 'self' 'nonce-{random}')
                "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://www.google.com https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
                // Style source: unsafe-inline dibutuhkan untuk Alpine.js x-bind dan inline styles
                "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdn.jsdelivr.net",
                // Font: Google Fonts, MathJax webfonts dari jsDelivr, dan data URI
                "font-src 'self' data: https://fonts.gstatic.com https://cdn.jsdelivr.net",
                // Image: self, data URI, blob, dan external domains
                "img-src 'self' data: blob: https:",
                // Frame: YouTube dan blob
                "frame-src 'self' blob: https://www.youtube.com https://youtu.be",
                // Connect: same origin + intl-tel-input utilsScript (jsDelivr)
                "connect-src 'self' https://cdn.jsdelivr.net",
                // Object: none (mencegah flash plugins)
                "object-src 'none'",
                // Base: same origin
                "base-uri 'self'",
                // Form action: same origin
                "form-action 'self'",
            ];

            // Upgrade insecure requests (HTTP -> HTTPS) hanya saat request sudah via HTTPS
            if ($request->isSecure()) {
                $cspList[] = "upgrade-insecure-requests";
            }

            $cspDirectives = implode('; ', $cspList);
            $response->headers->set('Content-Security-Policy', $cspDirectives);

            // Header laporan CSP violation (untuk debugging di development)
            if (!app()->environment('production')) {
                $response->headers->set('Content-Security-Policy-Report-Only', $cspDirectives);
            }

            // Anti-cache header untuk semua halaman berautentikasi / internal / sensitif (mencegah Back-Forward Cache / bfcache)
            // Catatan penting: File response (PDF, audio, gambar) TIDAK BOLEH diberi no-store / pragma no-cache,
            // karena Chromium/Edge PDF viewer akan menolak streaming inline dan memaksa download atau blank frame!
            $isPublicPage = $request->is('/', 'program-bimbingan*', 'paket/*', 'login', 'forgot-password*', 'daftar/*', 'selesai', 'verifikasi-email*');
            $isFileResponse = ($response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse)
                || ($response instanceof \Symfony\Component\HttpFoundation\StreamedResponse)
                || $request->is('*/open', '*/download*', '*download*');

            if ($isFileResponse) {
                $response->headers->set('Cache-Control', 'private, max-age=86400, must-revalidate');
                $response->headers->remove('Pragma');
                $response->headers->remove('Expires');
            } elseif ($request->user() || !$isPublicPage) {
                $response->headers->set('Cache-Control', 'no-cache, no-store, max-age=0, must-revalidate');
                $response->headers->set('Pragma', 'no-cache');
                $response->headers->set('Expires', 'Sun, 02 Jan 1990 00:00:00 GMT');
            }
        }

        return $response;
    }
}

