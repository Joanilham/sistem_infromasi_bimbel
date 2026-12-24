<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CbtPesertaJawabanResource;
use App\Http\Resources\CbtPesertaResource;
use App\Http\Resources\CbtUjianResource;
use App\Models\CBT\CbtPeserta;
use App\Models\CBT\CbtPesertaJawaban;
use App\Models\CBT\CbtUjian;
use App\Models\CBT\CbtUjianAssign;
use App\Services\CbtService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CbtApiController extends Controller
{
    use ApiResponse;

    public function __construct(protected CbtService $cbtService) {}

    private function getAssignedUjianIds($userId, $kelompokId): array
    {
        return CbtUjianAssign::where(function ($q) use ($userId, $kelompokId) {
            $q->where('tipe_assign', 'user')->where('assign_id', $userId);
            if ($kelompokId) {
                $q->orWhere(function ($q2) use ($kelompokId) {
                    $q2->where('tipe_assign', 'kelas')->where('assign_id', $kelompokId);
                });
            }
        })->pluck('cbt_ujian_id')->toArray();
    }

    public function daftarUjian(Request $request)
    {
        $user = $request->user();
        $userId = $user->id;
        $pesertaDidik = $user->pesertaDidik;
        $kelompokId = $pesertaDidik ? $pesertaDidik->kelompok_belajar_id : null;

        if (strtolower($user->level) !== 'siswa' && ! in_array($user->level, ['Super Admin', 'Admin'])) {
            return $this->errorResponse('Fitur CBT hanya tersedia untuk siswa.', 403);
        }

        $assignedUjianIds = $this->getAssignedUjianIds($userId, $kelompokId);

        $ujianAktif = CbtUjian::whereIn('id', $assignedUjianIds)
            ->where(function ($q) {
                $q->whereNull('waktu_selesai')
                    ->orWhere('waktu_selesai', '>=', now());
            })->orderBy('waktu_mulai', 'asc')->get();

        // Ambil SEMUA peserta user sekaligus — satu query, bukan N query per ujian
        $ujianIds = $ujianAktif->pluck('id');
        $pesertas = CbtPeserta::whereIn('cbt_ujian_id', $ujianIds)
            ->where('user_id', $userId)
            ->latest('created_at')
            ->get()
            ->keyBy('cbt_ujian_id'); // map by ujian_id agar O(1) lookup

        $ujianAktif->each(function ($ujian) use ($pesertas) {
            $peserta = $pesertas->get($ujian->id);
            // null = belum pernah, 'mengerjakan', 'selesai', 'timeout'
            $ujian->status_peserta = $peserta?->status;
            $ujian->skor_peserta = $peserta?->skor;
            $ujian->attempt_ke = $peserta?->attempt_ke ?? 0;
        });

        return $this->successResponse(CbtUjianResource::collection($ujianAktif), 'Daftar ujian berhasil dimuat');
    }

    public function ambilSoal(Request $request, $id)
    {
        $user = $request->user();
        $pesertaDidik = $user->pesertaDidik;
        $kelompokId = $pesertaDidik ? $pesertaDidik->kelompok_belajar_id : null;

        $assignedUjianIds = $this->getAssignedUjianIds($user->id, $kelompokId);

        if (! in_array($id, $assignedUjianIds)) {
            return $this->errorResponse('Anda tidak terdaftar untuk mengikuti ujian ini.', 403);
        }

        $ujian = CbtUjian::with(['ujianSoals.bankSoal.opsiJawabans'])->findOrFail($id);

        if ($ujian->ujianSoals()->count() === 0) {
            return $this->errorResponse('Ujian belum memiliki soal.', 400);
        }

        if ($ujian->waktu_mulai && $ujian->waktu_mulai > now()) {
            return $this->errorResponse('Ujian belum dimulai. Silakan tunggu hingga waktu yang ditentukan.', 403);
        }
        if ($ujian->waktu_selesai && $ujian->waktu_selesai < now()) {
            return $this->errorResponse('Waktu ujian telah berakhir.', 403);
        }

        // Cek limit attempt (canAttempt ignores 'mengerjakan' sessions if they exist)
        if (! $ujian->canAttempt($user->id)) {
            return $this->errorResponse('Anda telah mencapai batas maksimal percobaan.', 403);
        }

        $peserta = CbtPeserta::where('cbt_ujian_id', $ujian->id)
            ->where('user_id', $user->id)
            ->where('status', 'mengerjakan')
            ->first();

        if (! $peserta) {
            if ($ujian->token && $request->input('token') !== $ujian->token) {
                return $this->errorResponse('Token ujian tidak valid.', 403);
            }

            try {
                $peserta = $this->cbtService->initiateSesi($ujian, $user->id, [
                    'session_token' => Str::random(40),
                    'ip_address' => $request->ip(),
                ]);
            } catch (\Exception $e) {
                return $this->errorResponse('Gagal memulai ujian: '.$e->getMessage(), 500);
            }
        }

        $soal = CbtPesertaJawaban::with(['bankSoal' => function ($q) {
            // Tidak include pembahasan di sini — hanya saat mengerjakan
            $q->select('id', 'pertanyaan', 'tipe_soal');
        }, 'bankSoal.opsiJawabans' => function ($q) {
            $q->select('id', 'cbt_bank_soal_id', 'teks_opsi');
        }])->where('cbt_peserta_id', $peserta->id)->orderBy('urutan')->get();

        return $this->successResponse([
            'ujian' => new CbtUjianResource($ujian),
            'peserta' => new CbtPesertaResource($peserta),
            'soal' => CbtPesertaJawabanResource::collection($soal),
        ], 'Soal berhasil dimuat');
    }

    public function simpanJawaban(Request $request, $id)
    {
        $request->validate([
            'cbt_bank_soal_id' => 'required|exists:cbt_bank_soals,id',
            'cbt_opsi_jawaban_id' => 'nullable|exists:cbt_opsi_jawabans,id',
            'jawaban_essay' => 'nullable|string',
            'ragu_ragu' => 'boolean',
        ]);

        $user = $request->user();
        $peserta = CbtPeserta::where('cbt_ujian_id', $id)
            ->where('user_id', $user->id)
            ->where('status', 'mengerjakan')
            ->first();

        if (! $peserta) {
            return $this->errorResponse('Ujian sudah selesai atau sesi tidak ditemukan.', 400);
        }

        // Validasi waktu server-side (Grace period 15 detik)
        $peserta->loadMissing('ujian');
        $durasiDetik = $peserta->ujian->durasi * 60;
        $detikBerlalu = $peserta->waktu_mulai->diffInSeconds(now());
        if ($detikBerlalu > ($durasiDetik + 15)) {
            // Auto submit jika kedaluwarsa
            $this->cbtService->gradeAndSubmit($peserta, 'timeout');

            return $this->errorResponse('Waktu ujian telah habis.', 403);
        }

        $jawaban = CbtPesertaJawaban::where('cbt_peserta_id', $peserta->id)
            ->where('cbt_bank_soal_id', $request->cbt_bank_soal_id)
            ->first();

        if (! $jawaban) {
            return $this->errorResponse('Soal tidak ditemukan dalam sesi ini.', 404);
        }

        if ($request->has('cbt_opsi_jawaban_id')) {
            $jawaban->cbt_opsi_jawaban_id = $request->cbt_opsi_jawaban_id;
        } elseif ($request->has('jawaban_essay')) {
            $jawaban->jawaban_essay = $request->jawaban_essay;
        }

        if ($request->has('ragu_ragu')) {
            $jawaban->ragu_ragu = $request->boolean('ragu_ragu');
        }

        $jawaban->save();

        return $this->successResponse(new CbtPesertaJawabanResource($jawaban), 'Jawaban berhasil disimpan');
    }

    public function selesaiUjian(Request $request, $id)
    {
        $user = $request->user();
        $peserta = CbtPeserta::where('cbt_ujian_id', $id)->where('user_id', $user->id)->where('status', 'mengerjakan')->first();

        if (! $peserta) {
            return $this->errorResponse('Sesi ujian tidak ditemukan atau sudah selesai.', 400);
        }

        // Langsung panggil gradeAndSubmit — fungsi ini yang akan set status, waktu_selesai, dan skor
        $sesi = $this->cbtService->gradeAndSubmit($peserta, 'selesai');

        return $this->successResponse([
            'skor' => (float) $sesi->skor,
            'status' => $sesi->status,
        ], 'Ujian berhasil diselesaikan');
    }

    /**
     * Ambil hasil ujian yang sudah selesai beserta pembahasan.
     * Digunakan agar siswa bisa melihat kembali hasil ujian kapan saja.
     */
    public function hasilUjian(Request $request, $id)
    {
        $user = $request->user();

        // Ambil sesi terakhir yang sudah selesai
        $peserta = CbtPeserta::where('cbt_ujian_id', $id)
            ->where('user_id', $user->id)
            ->whereIn('status', ['selesai', 'timeout'])
            ->latest('created_at')
            ->first();

        if (! $peserta) {
            return $this->errorResponse('Hasil ujian tidak ditemukan.', 404);
        }

        $peserta->loadMissing('ujian');

        if (! $peserta->ujian->tampilkan_hasil) {
            return $this->successResponse([
                'skor' => $peserta->skor,
                'status' => $peserta->status,
                'peserta' => new CbtPesertaResource($peserta),
                'soal' => [],
                'tampilkan_hasil' => false,
                'message' => 'Detail disembunyikan oleh guru untuk menjaga kerahasiaan ujian.',
            ], 'Hasil ujian berhasil dimuat');
        }

        $soal = CbtPesertaJawaban::with(['bankSoal' => function ($q) {
            $q->select('id', 'pertanyaan', 'tipe_soal');
        }, 'bankSoal.opsiJawabans' => function ($q) {
            $q->select('id', 'cbt_bank_soal_id', 'teks_opsi', 'is_benar');
        }, 'bankSoal.pembahasan' => function ($q) {
            // Ambil pembahasan dari tabel cbt_pembahasans
            $q->select('cbt_bank_soal_id', 'teks_pembahasan', 'referensi');
        }])->where('cbt_peserta_id', $peserta->id)->orderBy('urutan')->get();

        return $this->successResponse([
            'skor' => $peserta->skor,
            'status' => $peserta->status,
            'soal' => CbtPesertaJawabanResource::collection($soal),
            'peserta' => new CbtPesertaResource($peserta),
            'tampilkan_hasil' => true,
        ], 'Hasil ujian berhasil dimuat');
    }
}
