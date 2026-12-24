<?php

namespace App\Http\Controllers\Keuangan;
use App\Models\Akademik\PaketBimbingan;
use App\Models\Akademik\KelompokBelajar;

use App\Http\Controllers\Controller;
use App\Models\Keuangan\PembayaranSiswa;
use App\Models\Akademik\PesertaDidik;
use App\Models\Keuangan\TransaksiPembayaran;
use App\Rules\NominalRupiah;
use App\Support\NominalParser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Http\Requests\Keuangan\PembayaranRequest;
use App\Http\Requests\Keuangan\VerifikasiPembayaranRequest;
use Illuminate\Support\Facades\DB;

class PembayaranController extends Controller
{
    public function __construct()
    {
        $this->middleware('ensure_role:super admin')->only([
            'destroyTransaksi',
            'editTransaksi',
            'updateTransaksi'
        ]);
    }

    // ── Daftar Siswa ────────────────────────────────────────────
    public function index(Request $request)
    {
        $search  = $request->input('search', '');
        $perPage = in_array($request->input('per_page'), [10, 25, 50, 100]) ? (int) $request->input('per_page') : 10;
        $sort    = in_array($request->input('sort'), ['id', 'nama_lengkap', 'batas_waktu']) ? $request->input('sort') : 'id';
        $order   = in_array($request->input('order'), ['asc', 'desc']) ? $request->input('order') : 'desc';

        // Siswa dibiarkan tetap dalam cabang (inContext) karena siswa memang terikat pada cabang tertentu
        $siswaQuery = PesertaDidik::with(['paketBimbingan', 'pembayaran.transaksi'])
            ->inContext() 
            ->aktif()
            ->when($search, function ($q) use ($search) {
                $q->where(function ($q2) use ($search) {
                    $q2->where('nama_lengkap', 'like', "%{$search}%")
                       ->orWhere('nomor_induk', 'like', "%{$search}%");
                });
            })
            ->when($request->paket_id, fn($q) => $q->where('paket_bimbingan_id', $request->paket_id))
            ->when($request->kelompok_id, fn($q) => $q->where('kelompok_belajar_id', $request->kelompok_id));

        if ($sort === 'batas_waktu') {
            $siswaQuery->leftJoin('pembayaran_siswa', 'peserta_didiks.id', '=', 'pembayaran_siswa.peserta_didik_id')
                ->select('peserta_didiks.*')
                ->orderByRaw('pembayaran_siswa.batas_waktu IS NULL, pembayaran_siswa.batas_waktu ' . $order);
        } else {
            $siswaQuery->orderBy('peserta_didiks.' . $sort, $order);
        }

        $siswa = $siswaQuery->paginate($perPage)->withQueryString();

        // [PERBAIKAN] inContext() pada PaketBimbingan dan KelompokBelajar dihapus karena sudah menjadi global
        $pakets = \App\Models\Akademik\PaketBimbingan::all();
        $kelompoks = \App\Models\Akademik\KelompokBelajar::all();
        
        return view('keuangan.pembayaran.index', compact('siswa', 'search', 'perPage', 'pakets', 'kelompoks'));
    }

    // ── Detail Pembayaran Siswa ──────────────────────────────────
    public function show(PesertaDidik $pesertaDidik)
    {
        $pesertaDidik->load(['paketBimbingan']);

        $pembayaran = PembayaranSiswa::with(['transaksi.user'])
            ->firstOrCreate(
                ['peserta_didik_id' => $pesertaDidik->id],
                [
                    'total_harus_dibayar' => $pesertaDidik->paketBimbingan?->nominal ?? 0,
                    'biaya_pendaftaran'   => 0,
                    'diskon_persen'       => 0,
                    'diskon_nominal'      => 0,
                ]
            );

        return view('keuangan.pembayaran.show', compact('pesertaDidik', 'pembayaran'));
    }

    // ── Update Diskon & Biaya Pendaftaran ────────────────────────
    public function update(Request $request, PembayaranSiswa $pembayaranSiswa)
    {
        $validated = $request->validate([
            'diskon_nominal'    => ['nullable', new NominalRupiah(min: 0)],
            'keterangan_diskon' => 'nullable|string|max:255',
            'biaya_pendaftaran' => ['nullable', new NominalRupiah(min: 0)],
            'batas_waktu'       => 'nullable|date',
            'dispensasi'        => 'nullable|boolean',
        ]);

        $biaya = (int) ($pembayaranSiswa->pesertaDidik->paketBimbingan?->nominal ?? 0);

        // Preserve existing values if not provided in the request
        $diskon = array_key_exists('diskon_nominal', $validated) && $validated['diskon_nominal'] !== null
            ? (int) NominalParser::parse($validated['diskon_nominal'])
            : (int) $pembayaranSiswa->diskon_nominal;
        $biayaDaftar = array_key_exists('biaya_pendaftaran', $validated) && $validated['biaya_pendaftaran'] !== null
            ? (int) NominalParser::parse($validated['biaya_pendaftaran'])
            : (int) $pembayaranSiswa->biaya_pendaftaran;

        if ($diskon > ($biaya + $biayaDaftar)) {
            return back()->with('error', 'Nominal diskon tidak boleh melebihi total tagihan (' . number_format($biaya + $biayaDaftar, 0, ',', '.') . ').');
        }

        $total = PembayaranSiswa::hitungTotalTagihan($biaya, $biayaDaftar, $diskon);

        $updateData = $validated;
        $updateData['diskon_nominal'] = $diskon;
        $updateData['biaya_pendaftaran'] = $biayaDaftar;
        $updateData['dispensasi'] = $request->has('dispensasi') ? (bool) $request->dispensasi : false;
        $updateData['diskon_persen'] = 0; // force default if db requires it or clear it

        $pembayaranSiswa->update(array_merge($updateData, ['total_harus_dibayar' => $total]));

        return back()->with('success', 'Data pembayaran berhasil diperbarui.');
    }

    // ── Tambah Transaksi ─────────────────────────────────────────
    public function storeTransaksi(PembayaranRequest $request, PembayaranSiswa $pembayaranSiswa)
    {
        $validated = $request->validated();
        
        if ($pembayaranSiswa->lunas) {
            return back()->with('error', 'Tagihan sudah lunas, tidak dapat menambahkan pembayaran baru.');
        }

        $user = Auth::user();
        $noKwitansi = TransaksiPembayaran::generateNoKwitansi($user->username ?? substr($user->name, 0, 3));

        // Kunci baris tagihan agar dua input bersamaan tidak sama-sama lolos cek sisa
        $transaksi = DB::transaction(function () use ($pembayaranSiswa, $validated, $noKwitansi, $user) {
            $sisa = $this->sisaDapatDibayar($pembayaranSiswa->id);
            if ($validated['nominal'] > $sisa) {
                return $sisa;
            }

            return $pembayaranSiswa->transaksi()->create(array_merge($validated, [
                'no_kwitansi' => $noKwitansi,
                'penerima'    => $user->name,
                'user_id'     => $user->id,
                'status'      => 'SUKSES', // Transaksi yang diinput admin langsung dianggap sukses
            ]));
        });

        if (is_int($transaksi)) {
            return back()->withInput()->with('error', $this->pesanMelebihiSisa($transaksi));
        }

        // Kirim Notifikasi WA
        $this->kirimBuktiWa($pembayaranSiswa->pesertaDidik, $validated['nominal'], $validated['tanggal'], $noKwitansi, false);

        // Kirim notifikasi realtime ke akun siswa
        $studentUser = $pembayaranSiswa->pesertaDidik?->user;
        if ($studentUser) {
            $nominalRp = number_format((float) $validated['nominal'], 0, ',', '.');
            app(\App\Services\RealtimeNotificationService::class)->send(
                $studentUser,
                new \App\Notifications\SistemNotification(
                    type: 'pembayaran_dicatat',
                    title: 'Pembayaran Berhasil Dicatat',
                    message: "Pembayaran sebesar Rp {$nominalRp} telah dicatat oleh {$user->name} (No. Kwitansi: {$noKwitansi}).",
                    url: route('siswa.pembayaran.index', [], false),
                    category: 'pembayaran',
                    icon: 'badge-check',
                    accent: 'emerald',
                    extra: ['transaksi_id' => $transaksi->id, 'no_kwitansi' => $noKwitansi],
                )
            );
        }

        // Update batas_waktu otomatis jika masih ada kekurangan (cicilan)
        if ($pembayaranSiswa->kekurangan > 0 && $pembayaranSiswa->batas_waktu) {
            $newBatasWaktu = $pembayaranSiswa->batas_waktu->isPast() 
                ? now()->addMonth() 
                : $pembayaranSiswa->batas_waktu->copy()->addMonth();
            $pembayaranSiswa->update(['batas_waktu' => $newBatasWaktu]);
        }

        return redirect()->route('keuangan.transaksi.struk', $transaksi->id)->with('success', "Pembayaran dicatat. No. Kwitansi: {$noKwitansi}");
    }

    // ── Halaman Struk ────────────────────────────────────────────
    public function cetakRekap(\App\Models\Keuangan\PembayaranSiswa $pembayaranSiswa)
    {
        $pembayaranSiswa->load([
            'pesertaDidik.paketBimbingan',
            'transaksi' => function($q) {
                $q->orderBy('tanggal', 'asc');
            }
        ]);
        
        $master = \App\Models\MasterData\Master::first();
        $logoUrl = $master && $master->logo ? asset('storage/' . $master->logo) : null;
        $namaLembaga = $master->nama_lembaga ?? 'Nama Lembaga (Bimbel)';
        $alamatLembaga = $master->alamat_lembaga ?? '';
        $waNumber = $master->wa_number ?? null;

        return view('keuangan.pembayaran.rekap', compact('pembayaranSiswa', 'logoUrl', 'namaLembaga', 'alamatLembaga', 'waNumber'));
    }

    public function strukTransaksi(TransaksiPembayaran $transaksiPembayaran)
    {
        $transaksiPembayaran->load('pembayaranSiswa.pesertaDidik');
        return view('keuangan.pembayaran.struk', compact('transaksiPembayaran'));
    }

    // ── Hapus Transaksi ──────────────────────────────────────────
    public function destroyTransaksi(TransaksiPembayaran $transaksiPembayaran)
    {
        $transaksiPembayaran->delete();
        return back()->with('success', 'Transaksi berhasil dihapus.');
    }

    // ── Edit Transaksi ───────────────────────────────────────────
    public function editTransaksi(TransaksiPembayaran $transaksiPembayaran)
    {
        $pesertaDidik = $transaksiPembayaran->pembayaranSiswa->pesertaDidik;
        return view('keuangan.pembayaran.edit_transaksi', compact('transaksiPembayaran', 'pesertaDidik'));
    }

    // ── Update Transaksi ─────────────────────────────────────────
    public function updateTransaksi(PembayaranRequest $request, TransaksiPembayaran $transaksiPembayaran)
    {
        $validated = $request->validated();

        $sisa = DB::transaction(function () use ($transaksiPembayaran, $validated) {
            if ($transaksiPembayaran->status === TransaksiPembayaran::STATUS_SUKSES) {
                $sisa = $this->sisaDapatDibayar($transaksiPembayaran->pembayaran_siswa_id, $transaksiPembayaran->id);
                if ($validated['nominal'] > $sisa) {
                    return $sisa;
                }
            }
            $transaksiPembayaran->update($validated);

            return null;
        });

        if ($sisa !== null) {
            return back()->withInput()->with('error', $this->pesanMelebihiSisa($sisa));
        }

        return redirect()->route('keuangan.pembayaran.show', $transaksiPembayaran->pembayaranSiswa->peserta_didik_id)
            ->with('success', 'Transaksi pembayaran berhasil diperbarui.');
    }

    // ── Verifikasi Transaksi ─────────────────────────────────────
    public function verifikasiTransaksi(VerifikasiPembayaranRequest $request, TransaksiPembayaran $transaksiPembayaran)
    {
        $validated = $request->validated();
        $user = Auth::user();

        $noKwitansi = null;
        $melebihiSisa = null;
        $updated = DB::transaction(function () use ($transaksiPembayaran, $validated, $user, &$noKwitansi, &$melebihiSisa) {
            $locked = TransaksiPembayaran::where('id', $transaksiPembayaran->id)
                ->lockForUpdate()
                ->first();

            if (!$locked || $locked->status !== TransaksiPembayaran::STATUS_PENDING) {
                return 0;
            }

            $sisa = $this->sisaDapatDibayar($locked->pembayaran_siswa_id);
            if ($validated['nominal'] > $sisa) {
                $melebihiSisa = $sisa;
                return 0;
            }

            $noKwitansi = TransaksiPembayaran::generateNoKwitansi($user->username ?? substr($user->name, 0, 3));

            return TransaksiPembayaran::where('id', $transaksiPembayaran->id)
                ->where('status', TransaksiPembayaran::STATUS_PENDING)
                ->update([
                    'nominal'         => $validated['nominal'],
                    'tipe_pembayaran' => $validated['tipe_pembayaran'],
                    'status'          => TransaksiPembayaran::STATUS_SUKSES,
                    'no_kwitansi'     => $noKwitansi,
                    'penerima'        => $user->name,
                    'user_id'         => $user->id,
                ]);
        });

        if ($melebihiSisa !== null) {
            return back()->with('error', $this->pesanMelebihiSisa($melebihiSisa));
        }

        if ($updated === 0) {
            return redirect()
                ->route('keuangan.pembayaran.show', $transaksiPembayaran->pembayaranSiswa->peserta_didik_id)
                ->with('error', 'Transaksi ini sudah diproses sebelumnya. Silakan muat ulang halaman untuk melihat data terbaru.');
        }

        $transaksiPembayaran->refresh();

        // Kirim Notifikasi WA ke Orang Tua / Siswa
        $this->kirimBuktiWa(
            $transaksiPembayaran->pembayaranSiswa->pesertaDidik,
            $validated['nominal'],
            $transaksiPembayaran->tanggal,
            $noKwitansi,
            true
        );

        // Kirim notifikasi realtime ke akun siswa
        $studentUser = $transaksiPembayaran->pembayaranSiswa?->pesertaDidik?->user;
        if ($studentUser) {
            $nominalRp = number_format((float) $validated['nominal'], 0, ',', '.');
            app(\App\Services\RealtimeNotificationService::class)->send(
                $studentUser,
                new \App\Notifications\SistemNotification(
                    type: 'pembayaran_diverifikasi',
                    title: 'Pembayaran Transfer Diverifikasi',
                    message: "Pembayaran transfer sebesar Rp {$nominalRp} telah diverifikasi oleh {$user->name} (No. Kwitansi: {$noKwitansi}).",
                    url: route('siswa.pembayaran.index', [], false),
                    category: 'pembayaran',
                    icon: 'badge-check',
                    accent: 'emerald',
                    extra: ['transaksi_id' => $transaksiPembayaran->id, 'no_kwitansi' => $noKwitansi],
                )
            );
        }

        $pembayaranSiswa = $transaksiPembayaran->pembayaranSiswa;
        // Update batas_waktu otomatis jika masih ada kekurangan (cicilan)
        if ($pembayaranSiswa->kekurangan > 0 && $pembayaranSiswa->batas_waktu) {
            $newBatasWaktu = $pembayaranSiswa->batas_waktu->isPast()
                ? now()->addMonth()
                : $pembayaranSiswa->batas_waktu->copy()->addMonth();
            $pembayaranSiswa->update(['batas_waktu' => $newBatasWaktu]);
        }

        return redirect()->route('keuangan.transaksi.struk', $transaksiPembayaran->id)->with('success', "Pembayaran transfer berhasil diverifikasi. No. Kwitansi: {$noKwitansi}");
    }

    // ── Tolak Transaksi ──────────────────────────────────────────
    public function tolakTransaksi(Request $request, TransaksiPembayaran $transaksiPembayaran)
    {
        $updated = DB::transaction(function () use ($transaksiPembayaran, $request) {
            return TransaksiPembayaran::where('id', $transaksiPembayaran->id)
                ->where('status', TransaksiPembayaran::STATUS_PENDING)
                ->update([
                    'status'           => TransaksiPembayaran::STATUS_DITOLAK,
                    'alasan_penolakan' => $request->catatan_penolakan,
                ]);
        });

        if ($updated === 0) {
            return redirect()
                ->route('keuangan.pembayaran.show', $transaksiPembayaran->pembayaranSiswa->peserta_didik_id)
                ->with('error', 'Transaksi ini sudah diproses sebelumnya. Silakan muat ulang halaman untuk melihat data terbaru.');
        }

        $transaksiPembayaran->refresh();

        // Kirim notifikasi realtime ke akun siswa
        $studentUser = $transaksiPembayaran->pembayaranSiswa?->pesertaDidik?->user;
        if ($studentUser) {
            $alasan = trim((string) ($request->catatan_penolakan ?? ''));
            $nominalRp = number_format((float) $transaksiPembayaran->nominal, 0, ',', '.');
            $pesan = "Pengajuan pembayaran transfer Rp {$nominalRp} ditolak oleh admin." . ($alasan !== '' ? " Alasan: {$alasan}" : ' Silakan unggah ulang bukti transfer yang valid.');
            app(\App\Services\RealtimeNotificationService::class)->send(
                $studentUser,
                new \App\Notifications\SistemNotification(
                    type: 'pembayaran_ditolak',
                    title: 'Pembayaran Transfer Ditolak',
                    message: $pesan,
                    url: route('siswa.pembayaran.index', [], false),
                    category: 'pembayaran',
                    icon: 'x-circle',
                    accent: 'rose',
                    extra: ['transaksi_id' => $transaksiPembayaran->id],
                )
            );
        }

        return back()->with('success', 'Pengajuan pembayaran berhasil ditolak.');
    }

    // ═══════════════════════════════════════════════════════
    // PRIVATE HELPERS
    // ═══════════════════════════════════════════════════════

    /**
     * Sisa tagihan yang masih boleh dibayar. Harus dipanggil di dalam DB::transaction.
     */
    private function sisaDapatDibayar(int $pembayaranId, ?int $kecualiTransaksiId = null): int
    {
        $tagihan = PembayaranSiswa::whereKey($pembayaranId)->lockForUpdate()->firstOrFail();

        $terbayar = $tagihan->transaksi()
            ->where('status', TransaksiPembayaran::STATUS_SUKSES)
            ->when($kecualiTransaksiId, fn ($q) => $q->whereKeyNot($kecualiTransaksiId))
            ->sum('nominal');

        return max(0, $tagihan->total_harus_dibayar - (int) $terbayar);
    }

    private function pesanMelebihiSisa(int $sisa): string
    {
        return 'Nominal tidak boleh melebihi sisa tagihan (Rp ' . number_format($sisa, 0, ',', '.') . ').';
    }

    /**
     * Kirim notifikasi WA bukti pembayaran.
     */
    private function kirimBuktiWa(PesertaDidik $peserta, int $nominalDb, string $tanggal, string $noKwitansi, bool $isVerifikasi = false): void
    {
        $nomor = $peserta->no_telepon_ayah ?? $peserta->no_telepon_ibu ?? $peserta->no_telepon;
        if (!$nomor) return;

        $nominalRp = number_format($nominalDb, 0, ',', '.');
        $tglStr    = date('d/m/Y', strtotime($tanggal));

        if ($isVerifikasi) {
            $judul = "💸 *Verifikasi Pembayaran Berhasil*";
            $barisTengah = "Pembayaran transfer untuk siswa:\n*{$peserta->nama_lengkap}*\n\n✅ Telah diverifikasi & diterima sebesar:";
        } else {
            $judul = "💸 *Bukti Pembayaran*";
            $barisTengah = "Pembayaran untuk siswa:\n*{$peserta->nama_lengkap}*\n\n✅ Telah diterima sebesar:";
        }

        $pesan = "{$judul}\n\nTerima kasih Bapak/Ibu,\n\n{$barisTengah}\n*Rp {$nominalRp}*\n📅 Tanggal: {$tglStr}\n🧾 No. Kwitansi: *{$noKwitansi}*\n\nSimpan pesan ini sebagai bukti pembayaran sah. 🙏";
        
        \App\Services\WhatsAppService::sendAsync($nomor, $pesan);
    }
}

