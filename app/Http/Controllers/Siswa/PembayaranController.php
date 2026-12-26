<?php

namespace App\Http\Controllers\Siswa;
use App\Models\Akademik\PesertaDidik;
use App\Models\Keuangan\PembayaranSiswa;
use App\Models\MasterData\Bank;
use App\Rules\NominalRupiah;
use App\Support\NominalParser;
use App\Models\Akademik\PaketBimbingan;
use App\Models\MasterData\Master;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PembayaranController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $pesertaDidik = $user->pesertaDidik;

        if (!$pesertaDidik) {
            return redirect()->route('siswa.dashboard')->with('error', 'Data siswa tidak ditemukan.');
        }

        // Ambil data pembayaran beserta transaksinya
        $pembayaran = $pesertaDidik->pembayaran()->with(['transaksi' => function($q) {
            $q->orderBy('tanggal', 'desc');
        }])->first();

        $kekurangan = $pembayaran ? $pembayaran->kekurangan : ($pesertaDidik->paketBimbingan?->nominal ?? 0);

        // Batas pengajuan baru = sisa tagihan dikurangi transfer yang masih menunggu verifikasi
        $menunggu = $this->totalMenunggu($pembayaran);
        $batasPengajuan = max(0, $kekurangan - $menunggu);

        // Ambil data master untuk nomor WA
        $master = \App\Models\MasterData\Master::first();

        // Ambil rekening bank aktif
        $banks = \App\Models\MasterData\Bank::where('is_active', true)->get();

        return view('siswa.pembayaran.index', compact('pesertaDidik', 'pembayaran', 'master', 'banks', 'kekurangan', 'menunggu', 'batasPengajuan'));
    }

    public function confirmPayment(Request $request)
    {
        $user = Auth::user();
        $pesertaDidik = $user->pesertaDidik;

        if (!$pesertaDidik) {
            return redirect()->route('siswa.dashboard')->with('error', 'Data siswa tidak ditemukan.');
        }

        $pembayaran = $pesertaDidik->pembayaran()->firstOrCreate(
            ['peserta_didik_id' => $pesertaDidik->id],
            [
                'total_harus_dibayar' => $pesertaDidik->paketBimbingan?->nominal ?? 0,
                'biaya_pendaftaran'   => 0,
                'diskon_persen'       => 0,
                'diskon_nominal'      => 0,
            ]
        );

        $validated = $request->validate([
            'nominal' => ['required', new NominalRupiah(min: 10000)],
            'tanggal' => 'required|date',
            'bank_tujuan_id' => [
                'required',
                \Illuminate\Validation\Rule::exists('banks', 'id')->where(fn ($q) => $q->where('is_active', true)),
            ],
            'bukti_pembayaran' => 'required|image|mimes:jpeg,png,jpg|dimensions:min_width=1,min_height=1|max:5120',
            'catatan_siswa' => 'nullable|string|max:500',
        ], [
            'nominal.required' => 'Jumlah nominal pembayaran harus diisi.',
            'tanggal.required' => 'Tanggal pembayaran harus diisi.',
            'bank_tujuan_id.required' => 'Bank tujuan harus dipilih.',
            'bank_tujuan_id.exists' => 'Rekening tujuan tidak aktif atau tidak tersedia. Silakan pilih rekening lain lalu kirim ulang.',
            'bukti_pembayaran.required' => 'Bukti pembayaran harus diunggah.',
            'bukti_pembayaran.image' => 'Bukti pembayaran harus berupa gambar.',
            'bukti_pembayaran.mimes' => 'Bukti pembayaran harus berformat JPEG, PNG, atau JPG.',
            'bukti_pembayaran.max' => 'Ukuran bukti pembayaran maksimal 5 MB.',
            'bukti_pembayaran.dimensions' => 'Bukti pembayaran harus berupa gambar yang valid.',
        ]);

        $validated['nominal'] = (int) NominalParser::parse($validated['nominal']);

        // Batasi nominal pembayaran agar tidak melebihi sisa tagihan
        $menunggu = $this->totalMenunggu($pembayaran);
        $sisa = max(0, $pembayaran->kekurangan - $menunggu);
        if ($validated['nominal'] > $sisa) {
            return back()->withInput()->withErrors([
                'nominal' => 'Nominal pembayaran tidak boleh melebihi sisa tagihan dikurangi pembayaran yang menunggu verifikasi (Rp ' . number_format($sisa, 0, ',', '.') . ').'
            ]);
        }

        if ($request->hasFile('bukti_pembayaran')) {
            $file = $request->file('bukti_pembayaran');
            $filename = $file->hashName();
            $path = $file->storeAs('bukti_pembayaran', $filename, 'public');
            $validated['bukti_pembayaran'] = $path;
        }

        // Generate temporary receipt number
        $noKwitansi = 'PENDING/' . strtoupper(uniqid());

        $transaksi = $pembayaran->transaksi()->create([
            'nominal' => $validated['nominal'],
            'tanggal' => $validated['tanggal'],
            'bank_tujuan_id' => $validated['bank_tujuan_id'],
            'bukti_pembayaran' => $validated['bukti_pembayaran'],
            'catatan_siswa' => $validated['catatan_siswa'] ?? null,
            'status' => 'PENDING',
            'tipe_pembayaran' => 'TRANSFER',
            'no_kwitansi' => $noKwitansi,
            'penerima' => '-',
            'user_id' => $user->id,
        ]);

        // Kirim notifikasi realtime ke Admin / Staff untuk verifikasi transfer
        $rtNotif = app(\App\Services\RealtimeNotificationService::class);
        $nominalRp = number_format((float) $validated['nominal'], 0, ',', '.');
        $rtNotif->send(
            $rtNotif->adminUsers($pesertaDidik->kantor_id),
            new \App\Notifications\SistemNotification(
                type: 'pembayaran_baru',
                title: 'Bukti Transfer Baru: ' . $pesertaDidik->nama_lengkap,
                message: "Siswa {$pesertaDidik->nama_lengkap} mengirimkan konfirmasi transfer sebesar Rp {$nominalRp} yang menunggu verifikasi.",
                url: route('keuangan.pembayaran.show', $pesertaDidik->id, false),
                category: 'pembayaran',
                icon: 'wallet',
                accent: 'amber',
                extra: ['transaksi_id' => $transaksi->id, 'nominal' => $validated['nominal']],
            )
        );

        return redirect()->route('siswa.pembayaran.index')->with('success', 'Konfirmasi pembayaran berhasil dikirim. Menunggu verifikasi dari admin.');
    }

    private function totalMenunggu(?PembayaranSiswa $pembayaran): int
    {
        return (int) ($pembayaran?->transaksi()->where('status', 'PENDING')->sum('nominal') ?? 0);
    }

    public function downloadNota(\App\Models\Keuangan\TransaksiPembayaran $transaksi)
    {
        // Pastikan transaksi milik siswa yang sedang login
        $user = Auth::user();
        if ($transaksi->pembayaranSiswa?->pesertaDidik?->user?->id !== $user->id) {
            abort(403, 'Anda tidak berhak mengunduh nota ini.');
        }

        // Tampilkan view nota (bisa menggunakan window.print() di view)
        return view('siswa.pembayaran.nota', compact('transaksi'));
    }
}


