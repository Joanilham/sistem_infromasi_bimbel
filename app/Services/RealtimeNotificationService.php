<?php

namespace App\Services;

use App\Models\Akademik\KelompokBelajar;
use App\Models\Akademik\PesertaDidik;
use App\Models\User;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Schema;

class RealtimeNotificationService
{
    private const VERSION_PREFIX = 'rt_notif:ver:';
    private const LATEST_PREFIX  = 'rt_notif:latest:';
    private const TTL_SECONDS    = 86400; // 24 jam

    /**
     * Increment versi notifikasi user di Redis dan simpan payload terbaru untuk pengiriman instan.
     */
    public function pushForUser(int $userId, array $payload): int
    {
        try {
            $verKey    = self::VERSION_PREFIX . $userId;
            $latestKey = self::LATEST_PREFIX . $userId;

            if ($this->useRedisDirectly()) {
                $redis = Redis::connection();
                $newVer = (int) $redis->incr($verKey);
                $redis->expire($verKey, self::TTL_SECONDS);

                $existing = $redis->get($latestKey);
                $items = is_string($existing) ? (json_decode($existing, true) ?: []) : [];
                array_unshift($items, $payload);
                $items = array_slice($items, 0, 10);

                $redis->setex($latestKey, 3600, json_encode($items, JSON_UNESCAPED_UNICODE));

                return $newVer;
            }

            // Fallback ke Cache store standar (array/file/database saat testing)
            $newVer = (int) Cache::get($verKey, 0) + 1;
            Cache::put($verKey, $newVer, self::TTL_SECONDS);

            $items = Cache::get($latestKey, []);
            if (!is_array($items)) {
                $items = [];
            }
            array_unshift($items, $payload);
            $items = array_slice($items, 0, 10);
            Cache::put($latestKey, $items, 3600);

            return $newVer;
        } catch (\Throwable $e) {
            Log::debug('RealtimeNotificationService::pushForUser fallback: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Ambil versi notifikasi user saat ini (O(1) Redis GET tanpa query DB).
     */
    public function getVersion(int $userId): int
    {
        try {
            $verKey = self::VERSION_PREFIX . $userId;

            if ($this->useRedisDirectly()) {
                $val = Redis::connection()->get($verKey);
                return $val !== null && $val !== false ? (int) $val : 0;
            }

            return (int) Cache::get($verKey, 0);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Inisialisasi versi Redis menjadi minimal 1 agar polling berikutnya cukup cek Redis.
     */
    public function ensureVersionInitialized(int $userId): int
    {
        $ver = $this->getVersion($userId);
        if ($ver > 0) {
            return $ver;
        }

        try {
            $verKey = self::VERSION_PREFIX . $userId;
            if ($this->useRedisDirectly()) {
                Redis::connection()->setex($verKey, self::TTL_SECONDS, 1);
            } else {
                Cache::put($verKey, 1, self::TTL_SECONDS);
            }
            return 1;
        } catch (\Throwable $e) {
            return 1;
        }
    }

    /**
     * Tandai bahwa status baca user berubah (sinkronisasi multi-tab realtime).
     */
    public function touchUser(int $userId): int
    {
        try {
            $verKey = self::VERSION_PREFIX . $userId;

            if ($this->useRedisDirectly()) {
                $redis = Redis::connection();
                $newVer = (int) $redis->incr($verKey);
                $redis->expire($verKey, self::TTL_SECONDS);
                return $newVer;
            }

            $newVer = (int) Cache::get($verKey, 0) + 1;
            Cache::put($verKey, $newVer, self::TTL_SECONDS);
            return $newVer;
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Kirim notifikasi dengan aman (tidak akan mematahkan alur bisnis jika terjadi error).
     */
    public function send(User|iterable|null $recipients, BaseNotification $notification): void
    {
        try {
            if ($recipients === null || !Schema::hasTable('notifications')) {
                return;
            }

            if ($recipients instanceof User) {
                $recipients->notify($notification);
                return;
            }

            $users = collect($recipients)
                ->filter(fn ($u) => $u instanceof User)
                ->unique('id')
                ->values();

            if ($users->isNotEmpty()) {
                Notification::send($users, $notification);
            }
        } catch (\Throwable $e) {
            Log::warning('Gagal mengirim notifikasi realtime: ' . $e->getMessage());
        }
    }

    /**
     * Ambil semua akun Admin / Super Admin / Staff aktif (opsional difilter per kantor).
     */
    public function adminUsers(?int $kantorId = null): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereIn('level', ['Super Admin', 'super admin', 'Admin', 'admin', 'Administrator', 'administrator', 'Staff', 'staff'])
            ->when($kantorId, function ($q) use ($kantorId) {
                $q->where(function ($sub) use ($kantorId) {
                    $sub->whereRaw('LOWER(level) = ?', ['super admin'])
                        ->orWhereNull('kantor_id')
                        ->orWhere('kantor_id', $kantorId);
                });
            })
            ->get();
    }

    /**
     * Ambil semua akun User siswa aktif pada sebuah Kelompok Belajar.
     */
    public function studentsInKelompok(int $kelompokBelajarId): Collection
    {
        $group = KelompokBelajar::find($kelompokBelajarId);
        if (!$group) {
            return collect();
        }

        return $group->pesertaDidiks()
            ->whereIn('status', ['Aktif', 'aktif'])
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter(fn ($u) => $u instanceof User && $u->is_active)
            ->unique('id')
            ->values();
    }

    /**
     * Ambil semua akun User siswa aktif (opsional berdasarkan kantor & periode).
     */
    public function allActiveStudents(?int $kantorId = null, ?int $periodeId = null): Collection
    {
        return PesertaDidik::query()
            ->whereIn('status', ['Aktif', 'aktif'])
            ->when($kantorId, fn ($q) => $q->where('kantor_id', $kantorId))
            ->when($periodeId, fn ($q) => $q->where('periode_id', $periodeId))
            ->with('user')
            ->get()
            ->pluck('user')
            ->filter(fn ($u) => $u instanceof User && $u->is_active)
            ->unique('id')
            ->values();
    }

    /**
     * Ambil semua akun User guru aktif (opsional berdasarkan kantor).
     */
    public function allActiveTeachers(?int $kantorId = null): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereRaw('LOWER(level) = ?', ['guru'])
            ->when($kantorId, function ($q) use ($kantorId) {
                $q->where(function ($sub) use ($kantorId) {
                    $sub->whereNull('kantor_id')->orWhere('kantor_id', $kantorId);
                });
            })
            ->get();
    }

    /**
     * Format satu objek DatabaseNotification menjadi array JSON siap tampil di UI.
     */
    public static function formatDatabaseNotification($notif): array
    {
        $data = is_array($notif->data) ? $notif->data : [];
        $type = $data['type'] ?? 'info';

        return [
            'id'         => (string) $notif->id,
            'is_read'    => $notif->read_at !== null,
            'type'       => $type,
            'category'   => $data['category'] ?? self::inferCategory($type),
            'title'      => $data['title'] ?? 'Pemberitahuan Baru',
            'message'    => $data['message'] ?? '',
            'url'        => route('notifikasi.lms.baca', $notif->id, false),
            'target_url' => $data['url'] ?? null,
            'icon'       => $data['icon'] ?? self::inferIcon($type),
            'accent'     => $data['accent'] ?? self::inferAccent($type),
            'due_at'     => $data['due_at'] ?? null,
            'badge'      => $data['badge'] ?? null,
            'created_ts' => $notif->created_at?->timestamp ?? time(),
            'time_ago'   => $notif->created_at?->diffForHumans() ?? 'Baru saja',
        ];
    }

    public static function inferCategory(string $type): string
    {
        return match (true) {
            str_starts_with($type, 'materi_'),
            str_starts_with($type, 'tugas_')       => 'akademik',
            str_starts_with($type, 'pembayaran_'),
            str_starts_with($type, 'tagihan_')     => 'pembayaran',
            str_starts_with($type, 'absensi_')     => 'absensi',
            str_starts_with($type, 'ujian_')       => 'ujian',
            str_starts_with($type, 'pengumuman_')  => 'pengumuman',
            str_starts_with($type, 'jadwal_')      => 'jadwal',
            str_starts_with($type, 'pendaftaran_') => 'pendaftaran',
            default                                => 'umum',
        };
    }

    public static function inferIcon(string $type): string
    {
        return match ($type) {
            'materi_baru'             => 'book',
            'tugas_baru'              => 'clipboard',
            'tugas_dikumpulkan'       => 'upload',
            'tugas_dinilai'           => 'check-circle',
            'pembayaran_baru',
            'pembayaran_dicatat'      => 'wallet',
            'pembayaran_diverifikasi' => 'badge-check',
            'pembayaran_ditolak'      => 'x-circle',
            'tagihan_jatuh_tempo'     => 'clock',
            'absensi_masuk',
            'absensi_pulang',
            'absensi_manual',
            'absensi_alpha'           => 'qr-code',
            'ujian_baru',
            'ujian_selesai',
            'ujian_dinilai'           => 'academic-cap',
            'pengumuman_baru'         => 'megaphone',
            'jadwal_baru'             => 'calendar',
            'pendaftaran_baru',
            'pendaftaran_diverifikasi'=> 'user-plus',
            default                   => 'bell',
        };
    }

    public static function inferAccent(string $type): string
    {
        return match ($type) {
            'materi_baru'             => 'sky',
            'tugas_baru'              => 'indigo',
            'tugas_dikumpulkan',
            'tugas_dinilai',
            'pembayaran_diverifikasi',
            'pembayaran_dicatat',
            'absensi_masuk',
            'pendaftaran_diverifikasi'=> 'emerald',
            'pembayaran_baru',
            'tagihan_jatuh_tempo',
            'absensi_pulang'          => 'amber',
            'pembayaran_ditolak',
            'absensi_alpha'           => 'rose',
            'ujian_baru',
            'ujian_selesai',
            'ujian_dinilai'           => 'violet',
            'pengumuman_baru'         => 'teal',
            'jadwal_baru'             => 'indigo',
            'pendaftaran_baru'        => 'sky',
            default                   => 'indigo',
        };
    }

    private function useRedisDirectly(): bool
    {
        return config('cache.default') === 'redis' && extension_loaded('redis');
    }
}
