<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        if (!auth()->check()) {
            return redirect()->route('login');
        }

        $user = auth()->user();

        // Super Admin memiliki akses penuh ke semua fitur
        if (strtolower($user->level) === 'super admin') {
            return $next($request);
        }

        // Admin tanpa pembatasan permissions (null) memiliki akses penuh ke modul operasional,
        // namun modul sistem inti tetap eksklusif Super Admin kecuali diizinkan spesifik.
        $superAdminOnlyModules = [
            'manage_kantor',
            'manage_periode',
            'manage_pengguna',
            'manage_master',
            'manage_backup',
        ];
        if (strtolower($user->level) === 'admin' && $user->permissions === null && !in_array($permission, $superAdminOnlyModules, true)) {
            return $next($request);
        }

        // Otomatis menentukan izin granular (create, update, delete) berdasarkan HTTP Method & Route Name
        $baseModule = str_replace('manage_', '', $permission);
        $requiredPermission = $permission; // Default: manage_xxx (Lihat)

        $method = $request->method();
        $routeName = $request->route() ? $request->route()->getName() : '';

        // Deteksi Create (Tambah)
        if (($method === 'POST' && is_string($routeName) && (str_ends_with($routeName, '.store') || str_ends_with($routeName, '.upload'))) || (is_string($routeName) && str_ends_with($routeName, '.create'))) {
            $requiredPermission = 'create_' . $baseModule;
        }
        // Deteksi Update (Edit & Aksi Mutasi POST Non-.store)
        elseif (
            in_array($method, ['PUT', 'PATCH'])
            || (is_string($routeName) && str_ends_with($routeName, '.edit'))
            || ($method === 'POST' && is_string($routeName) && (
                str_ends_with($routeName, '.verifikasi')
                || str_ends_with($routeName, '.tolak')
                || str_ends_with($routeName, '.restore')
                || str_ends_with($routeName, '.toggle')
                || str_ends_with($routeName, '.settings')
                || str_ends_with($routeName, '.run')
                || str_ends_with($routeName, '.duplikasi')
            ))
        ) {
            $requiredPermission = 'update_' . $baseModule;
        }
        // Deteksi Delete (Hapus)
        elseif ($method === 'DELETE' || (is_string($routeName) && (str_ends_with($routeName, '.destroy') || str_ends_with($routeName, '.bulk_destroy')))) {
            $requiredPermission = 'delete_' . $baseModule;
        }

        if (!$user->hasPermission($requiredPermission)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Akses ditolak. Anda tidak memiliki hak akses untuk aksi ini.'], 403);
            }
            return redirect()->route('dashboard')->withErrors(['error' => 'Akses ditolak. Anda tidak memiliki hak akses untuk aksi ini.']);
        }

        return $next($request);
    }
}
