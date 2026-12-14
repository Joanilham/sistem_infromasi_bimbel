<?php

namespace App\Http\Controllers\Notifikasi;

use App\Http\Controllers\Controller;
use App\Services\RealtimeNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class NotifikasiLmsController extends Controller
{
    public function __construct(
        protected RealtimeNotificationService $realtimeService
    ) {}

    /**
     * Endpoint Realtime Pulse — O(1) Redis check (~1-2ms, nol query DB jika tidak ada perubahan).
     * Mengembalikan daftar notifikasi terbaru & unread_count hanya saat versi berubah.
     */
    public function pulse(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user || !Schema::hasTable('notifications')) {
            return response()->json([
                'changed'      => false,
                'ver'          => 0,
                'unread_count' => 0,
            ]);
        }

        $clientVer  = $request->query('ver');
        $currentVer = $this->realtimeService->getVersion((int) $user->id);

        if ($clientVer !== null && is_numeric($clientVer) && $currentVer > 0 && (int) $clientVer >= $currentVer) {
            return response()->json([
                'changed' => false,
                'ver'     => $currentVer,
            ]);
        }

        $ver = $this->realtimeService->ensureVersionInitialized((int) $user->id);

        $notifications = $user->notifications()
            ->latest()
            ->take(10)
            ->get()
            ->map(fn ($notif) => RealtimeNotificationService::formatDatabaseNotification($notif))
            ->values();

        return response()->json([
            'changed'       => true,
            'ver'           => $ver,
            'unread_count'  => $user->unreadNotifications()->count(),
            'notifications' => $notifications,
            'latest_id'     => $notifications->first()['id'] ?? null,
        ]);
    }

    /**
     * Hitung notifikasi belum dibaca untuk user yang sedang login.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user || !Schema::hasTable('notifications')) {
            return response()->json(['unread_count' => 0]);
        }

        $count = $user->unreadNotifications()->count();

        return response()->json([
            'unread_count' => $count,
            'ver'          => $this->realtimeService->ensureVersionInitialized((int) $user->id),
        ]);
    }

    /**
     * Ambil daftar notifikasi terbaru (untuk dropdown notifikasi).
     */
    public function recent(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user || !Schema::hasTable('notifications')) {
            return response()->json([
                'unread_count'  => 0,
                'ver'           => 0,
                'notifications' => [],
            ]);
        }

        $notifications = $user->notifications()
            ->latest()
            ->take(10)
            ->get()
            ->map(fn ($notif) => RealtimeNotificationService::formatDatabaseNotification($notif))
            ->values();

        return response()->json([
            'unread_count'  => $user->unreadNotifications()->count(),
            'ver'           => $this->realtimeService->ensureVersionInitialized((int) $user->id),
            'notifications' => $notifications,
        ]);
    }

    /**
     * Tandai notifikasi sebagai dibaca dan arahkan ke target URL.
     */
    public function baca(Request $request, string $id): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        if (!$user || !Schema::hasTable('notifications')) {
            return redirect()->back();
        }

        $notification = $user->notifications()->where('id', $id)->first();
        if ($notification) {
            if ($notification->read_at === null) {
                $notification->markAsRead();
                $this->realtimeService->touchUser((int) $user->id);
            }
            $targetUrl = $notification->data['url'] ?? null;

            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => true, 'target_url' => $targetUrl]);
            }

            if (!empty($targetUrl)) {
                return redirect()->to($targetUrl);
            }
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['success' => true]);
        }

        return redirect()->back();
    }

    /**
     * Tandai semua notifikasi user sebagai telah dibaca.
     */
    public function tandaiSemua(Request $request): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        if ($user && Schema::hasTable('notifications')) {
            $user->unreadNotifications->markAsRead();
            $this->realtimeService->touchUser((int) $user->id);
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Semua notifikasi telah ditandai sebagai dibaca.',
            ]);
        }

        return redirect()->back()->with('success', 'Semua notifikasi telah ditandai sebagai dibaca.');
    }

    /**
     * Halaman pusat arsip seluruh notifikasi dengan filter kategori lengkap dan pencarian.
     */
    public function index(Request $request): View
    {
        $user = Auth::user();
        $notifications = collect();
        $filter = $request->input('filter', 'all');
        $search = trim((string) $request->input('search', ''));

        $categoryTypes = [
            'akademik'    => ['materi_baru', 'tugas_baru', 'tugas_dikumpulkan', 'tugas_dinilai'],
            'pembayaran'  => ['pembayaran_baru', 'pembayaran_dicatat', 'pembayaran_diverifikasi', 'pembayaran_ditolak', 'tagihan_jatuh_tempo'],
            'absensi'     => ['absensi_masuk', 'absensi_pulang', 'absensi_manual', 'absensi_alpha'],
            'ujian'       => ['ujian_baru', 'ujian_selesai', 'ujian_dinilai'],
            'pengumuman'  => ['pengumuman_baru'],
            'jadwal'      => ['jadwal_baru'],
            'pendaftaran' => ['pendaftaran_baru', 'pendaftaran_diverifikasi'],
        ];

        $counts = [
            'all'         => 0,
            'unread'      => 0,
            'akademik'    => 0,
            'pembayaran'  => 0,
            'absensi'     => 0,
            'ujian'       => 0,
            'pengumuman'  => 0,
            'jadwal'      => 0,
            'pendaftaran' => 0,
        ];

        if ($user && Schema::hasTable('notifications')) {
            $baseQuery = $user->notifications();

            $counts['all'] = (clone $baseQuery)->count();
            $counts['unread'] = (clone $baseQuery)->whereNull('read_at')->count();

            foreach ($categoryTypes as $cat => $types) {
                $counts[$cat] = (clone $baseQuery)
                    ->where(function ($q) use ($cat, $types) {
                        $q->where('data->category', $cat)
                          ->orWhereIn('data->type', $types);
                    })
                    ->count();
            }

            $query = (clone $baseQuery)->latest();

            if ($filter === 'unread') {
                $query->whereNull('read_at');
            } elseif (isset($categoryTypes[$filter])) {
                $types = $categoryTypes[$filter];
                $query->where(function ($q) use ($filter, $types) {
                    $q->where('data->category', $filter)
                      ->orWhereIn('data->type', $types);
                });
            } elseif ($filter !== 'all') {
                // Backward-compatible untuk filter spesifik tipe lama (tugas_baru, tugas_dikumpulkan, tugas_dinilai)
                $query->where('data->type', $filter);
            }

            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('data->title', 'like', "%{$search}%")
                      ->orWhere('data->message', 'like', "%{$search}%")
                      ->orWhere('data->subject', 'like', "%{$search}%");
                });
            }

            $notifications = $query->paginate(15)->withQueryString();
        }

        $level = strtolower($user->level ?? '');
        $layout = match ($level) {
            'guru' => 'layouts.guru',
            'siswa' => 'layouts.siswa',
            default => 'layouts.admin',
        };

        return view('notifikasi.index', compact('notifications', 'layout', 'filter', 'search', 'counts'));
    }
}
