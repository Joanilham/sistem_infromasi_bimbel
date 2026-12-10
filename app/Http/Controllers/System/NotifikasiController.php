<?php

namespace App\Http\Controllers\System;
use App\Models\Akademik\PesertaDidik;
use App\Models\Akademik\PaketBimbingan;
use App\Models\MasterData\Kantor;

use App\Http\Controllers\Controller;

use Illuminate\Http\Request;
use App\Models\Pendaftaran\PendaftaranSiswa;
use App\Models\Keuangan\PembayaranPendaftaran;
use App\Models\Keuangan\TransaksiPembayaran;
use App\Models\Keuangan\PembayaranSiswa;
use Carbon\Carbon;

class NotifikasiController extends Controller
{
    /**
     * Hitung ringkasan notifikasi secara global untuk header, sidebar, dan pesan-panel
     */
    public static function getNotificationCounts($kantorId = null, $periodeId = null): array
    {
        $kantorId = $kantorId ?? session('kantor_id');
        $periodeId = $periodeId ?? session('periode_id');
        $isSuperAdmin = auth()->check() && strtolower(auth()->user()->level) === 'super admin';
        $filterKantorId = $isSuperAdmin ? null : $kantorId;

        // Memoize per HTTP request
        $req = request();
        $cacheKey = 'notif_counts_' . ($filterKantorId ?? 'all') . '_' . ($periodeId ?? 'all');
        if ($req && $req->attributes->has('__memo_' . $cacheKey)) {
            return $req->attributes->get('__memo_' . $cacheKey);
        }

        // Cache 20 detik di Redis/Cache store untuk memangkas 3 heavy queries saat klik antar page
        $counts = \Illuminate\Support\Facades\Cache::remember($cacheKey, 20, function () use ($filterKantorId, $kantorId, $periodeId) {
            $pendaftaranMenunggu = PendaftaranSiswa::where('status', 'menunggu')
                ->when($filterKantorId, fn($q) => $q->where('kantor_id', $filterKantorId))
                ->count();

            $transferSppCount = ($kantorId && $periodeId) ? TransaksiPembayaran::where('tipe_pembayaran', 'TRANSFER')
                ->where('status', 'PENDING')
                ->whereHas('pembayaranSiswa.pesertaDidik', fn($q) => $q->inContext())
                ->where('created_at', '>=', Carbon::now()->subDays(30))
                ->count() : 0;

            $tagihanJatuhTempoCount = 0;
            if ($kantorId && $periodeId) {
                $tagihanJatuhTempoCount = PembayaranSiswa::withSum(['transaksi' => fn($q) => $q->whereRaw('LOWER(status) = ?', ['sukses'])], 'nominal')
                    ->whereHas('pesertaDidik', fn($q) => $q->inContext()->aktif())
                    ->where(function($q) {
                        $q->where('batas_waktu', '<=', Carbon::now()->addDays(31))
                          ->orWhere('batas_waktu', '<', Carbon::today())
                          ->orWhereNull('batas_waktu');
                    })
                    ->get()
                    ->filter(fn($p) => $p->total_harus_dibayar > ($p->transaksi_sum_nominal ?? 0))
                    ->count();
            }

            $totalBadge = $pendaftaranMenunggu + $transferSppCount + $tagihanJatuhTempoCount;

            return [
                'pendaftaranMenunggu'   => $pendaftaranMenunggu,
                'transferSppCount'       => $transferSppCount,
                'tagihanJatuhTempoCount' => $tagihanJatuhTempoCount,
                'totalBadge'             => $totalBadge,
            ];
        });

        if ($req) {
            $req->attributes->set('__memo_' . $cacheKey, $counts);
        }

        return $counts;
    }

    public function index(Request $request)
    {
        $kantorId  = session('kantor_id');
        $periodeId = session('periode_id');
        $isSuperAdmin = auth()->check() && strtolower(auth()->user()->level) === 'super admin';
        $filterKantorId = $isSuperAdmin ? null : $kantorId;
        $search = $request->input('search', '');

        // Auto-create missing PembayaranSiswa records for active students in context
        if ($kantorId && $periodeId) {
            $studentsWithoutBilling = \App\Models\Akademik\PesertaDidik::aktif()
                ->inContext()
                ->whereDoesntHave('pembayaran')
                ->get();

            foreach ($studentsWithoutBilling as $student) {
                $student->pembayaran()->create([
                    'total_harus_dibayar' => $student->paketBimbingan?->nominal ?? 0,
                    'biaya_pendaftaran'   => 0,
                    'diskon_persen'       => 0,
                    'diskon_nominal'      => 0,
                ]);
            }
        }

        // ── 1. Pendaftaran Menunggu Verifikasi ─────────────────────
        $pendaftaranMenunggu = PendaftaranSiswa::with(['kantor', 'paketBimbingan'])
            ->where('status', 'menunggu')
            ->when($filterKantorId, fn($q) => $q->where('kantor_id', $filterKantorId))
            ->when($search, function ($q) use ($search) {
                $q->where(function ($q2) use ($search) {
                    $q2->where('nama_lengkap', 'like', "%{$search}%")
                       ->orWhere('email', 'like', "%{$search}%")
                       ->orWhere('no_telepon', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->get();



        // ── 3. Transfer SPP (Transaksi TRANSFER 30 hari terakhir) ───
        $transferSpp = TransaksiPembayaran::with([
                'pembayaranSiswa.pesertaDidik.paketBimbingan',
                'user',
            ])
            ->where('tipe_pembayaran', 'TRANSFER')
            ->where('status', 'PENDING')
            ->whereHas('pembayaranSiswa.pesertaDidik', function ($q) {
                $q->inContext();
            })
            ->when($search, function ($q) use ($search) {
                $q->where(function ($q2) use ($search) {
                    $q2->where('no_kwitansi', 'like', "%{$search}%")
                       ->orWhere('penerima', 'like', "%{$search}%")
                       ->orWhereHas('pembayaranSiswa.pesertaDidik', function ($q3) use ($search) {
                           $q3->where('nama_lengkap', 'like', "%{$search}%");
                       });
                });
            })
            ->where('created_at', '>=', Carbon::now()->subDays(30))
            ->latest()
            ->get();

        // ── 4. Tagihan Jatuh Tempo / Overdue ──────────────────────
        // Siswa belum lunas, deadline <= 31 hari ke depan atau sudah lewat, atau belum diatur
        $tagihanJatuhTempo = PembayaranSiswa::with(['pesertaDidik.paketBimbingan'])
            ->withSum(['transaksi' => fn($q) => $q->whereRaw('LOWER(status) = ?', ['sukses'])], 'nominal')
            ->whereHas('pesertaDidik', function ($q) use ($search) {
                $q->inContext()->aktif();
                if ($search) {
                    $q->where(function ($q2) use ($search) {
                        $q2->where('nama_lengkap', 'like', "%{$search}%")
                           ->orWhere('nomor_induk', 'like', "%{$search}%");
                    });
                }
            })
            ->where(function ($q) {
                $q->where('batas_waktu', '<=', Carbon::now()->addDays(31))
                  ->orWhere('batas_waktu', '<', Carbon::today())
                  ->orWhereNull('batas_waktu');
            })
            ->orderBy('batas_waktu', 'asc')
            ->get()
            ->filter(fn($p) => $p->total_harus_dibayar - ($p->transaksi_sum_nominal ?? 0) > 0);

        return view('admin.notifikasi.index', compact(
            'pendaftaranMenunggu',
            'transferSpp',
            'tagihanJatuhTempo',
            'search',
        ));
    }
}




