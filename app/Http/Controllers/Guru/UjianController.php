<?php

namespace App\Http\Controllers\Guru;
use App\Models\MasterData\Bank;

use App\Http\Controllers\Controller;
use App\Models\CBT\CbtUjian;
use App\Models\CBT\CbtUjianSoal;
use App\Models\CBT\CbtUjianAssign;
use App\Models\CBT\CbtBankSoal;
use App\Models\CBT\CbtMapel;
use App\Models\CBT\CbtPeserta;
use App\Models\CBT\CbtPesertaJawaban;
use App\Models\Akademik\KelompokBelajar;
use App\Models\User;
use App\Services\CbtService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UjianController extends Controller
{
    public function __construct(protected CbtService $cbtService)
    {}
    /**
     * Daftar ujian milik guru.
     */
    public function index(Request $request)
    {
        $query = CbtUjian::where('created_by', Auth::id())
            ->withCount(['ujianSoals', 'pesertas']);

        // Filter status
        if ($request->filled('status')) {
            // Mapping status visual ke logika query
            match ($request->status) {
                'aktif' => $query->aktif(),
                'mendatang' => $query->mendatang(),
                'selesai' => $query->where('waktu_selesai', '<', now()),
                default => null,
            };
        }

        $ujians = $query->orderBy('created_at', 'desc')->paginate(15)->withQueryString();

        return view('guru.ujian.index', compact('ujians'));
    }

    /**
     * Form buat ujian baru (Wizard Step 1: Info Dasar).
     */
    public function create()
    {
        $mapels = CbtMapel::orderBy('nama')->get();

        return view('guru.ujian.create', compact('mapels'));
    }

    /**
     * Simpan ujian baru (draft).
     */
    public function store(Request $request)
    {
        $request->validate([
            'judul'          => 'required|string|max:255',
            'deskripsi'      => 'nullable|string',
            'durasi'         => 'required|integer|min:5|max:300',
            'waktu_mulai'    => 'nullable|date',
            'waktu_selesai'  => 'nullable|date|after:waktu_mulai',
            'mode'           => 'required|in:latihan,resmi',
            'acak_soal'      => 'boolean',
            'acak_opsi'      => 'boolean',
            'tampilkan_hasil' => 'boolean',
            'limit_attempt'  => 'required|integer|min:0',
            'token'          => 'nullable|string|max:20',
        ]);

        $ujian = CbtUjian::create([
            'judul'           => $request->judul,
            'deskripsi'       => $request->deskripsi,
            'durasi'          => $request->durasi,
            'waktu_mulai'     => $request->waktu_mulai,
            'waktu_selesai'   => $request->waktu_selesai,
            'mode'            => $request->mode,
            'acak_soal'       => $request->boolean('acak_soal'),
            'acak_opsi'       => $request->boolean('acak_opsi'),
            'tampilkan_hasil' => $request->boolean('tampilkan_hasil', true),
            'limit_attempt'   => $request->limit_attempt,
            'token'           => $request->token,
            'created_by'      => Auth::id(),
        ]);

        return redirect()->route('guru.ujian.soal', $ujian->id)
            ->with('success', 'Ujian berhasil dibuat. Sekarang pilih soal.');
    }

    /**
     * Detail ujian.
     */
    public function show(string $id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())
            ->withCount(['ujianSoals', 'pesertas'])
            ->with(['ujianSoals.bankSoal.opsiJawabans'])
            ->findOrFail($id);

        return view('guru.ujian.show', compact('ujian'));
    }

    /**
     * Form edit ujian.
     */
    public function edit(string $id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())->findOrFail($id);
        $mapels = CbtMapel::orderBy('nama')->get();

        return view('guru.ujian.edit', compact('ujian', 'mapels'));
    }

    /**
     * Update ujian.
     */
    public function update(Request $request, string $id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())->findOrFail($id);

        $request->validate([
            'judul'          => 'required|string|max:255',
            'deskripsi'      => 'nullable|string',
            'durasi'         => 'required|integer|min:5|max:300',
            'waktu_mulai'    => 'nullable|date',
            'waktu_selesai'  => 'nullable|date|after:waktu_mulai',
            'mode'           => 'required|in:latihan,resmi',
            'acak_soal'      => 'boolean',
            'acak_opsi'      => 'boolean',
            'tampilkan_hasil' => 'boolean',
            'limit_attempt'  => 'required|integer|min:0',
            'token'          => 'nullable|string|max:20',
        ]);

        $ujian->update([
            'judul'           => $request->judul,
            'deskripsi'       => $request->deskripsi,
            'durasi'          => $request->durasi,
            'waktu_mulai'     => $request->waktu_mulai,
            'waktu_selesai'   => $request->waktu_selesai,
            'mode'            => $request->mode,
            'acak_soal'       => $request->boolean('acak_soal'),
            'acak_opsi'       => $request->boolean('acak_opsi'),
            'tampilkan_hasil' => $request->boolean('tampilkan_hasil', true),
            'limit_attempt'   => $request->limit_attempt,
            'token'           => $request->token,
        ]);

        return redirect()->route('guru.ujian.show', $ujian->id)
            ->with('success', 'Ujian berhasil diperbarui.');
    }

    /**
     * Hapus ujian.
     */
    public function destroy(string $id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())->findOrFail($id);

        if ($ujian->pesertas()->exists()) {
            return back()->with('error', 'Ujian tidak bisa dihapus karena sudah ada peserta yang mengerjakan.');
        }

        $ujian->delete();
        return redirect()->route('guru.ujian.index')->with('success', 'Ujian berhasil dihapus.');
    }

    // ═══════════════════════════════════════════════════════
    // STEP 2: Kelola Soal di Ujian
    // ═══════════════════════════════════════════════════════

    /**
     * Halaman dual-panel: Bank Soal (kiri) ↔ Soal Ujian (kanan).
     */
    public function kelolaSoal(string $id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())
            ->with(['ujianSoals.bankSoal.opsiJawabans', 'ujianSoals.bankSoal.mapel'])
            ->findOrFail($id);

        // Soal yang sudah dipilih
        $soalTerpilihIds = $ujian->ujianSoals->pluck('cbt_bank_soal_id')->toArray();

        // Bank soal milik guru (yang belum dipilih)
        $bankSoals = CbtBankSoal::where('created_by', Auth::id())
            ->whereNotIn('id', $soalTerpilihIds)
            ->with(['mapel', 'opsiJawabans'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        $mapels = CbtMapel::orderBy('nama')->get();

        return view('guru.ujian.pilih-soal', compact('ujian', 'bankSoals', 'mapels'));
    }

    /**
     * Tambah soal ke ujian.
     */
    public function tambahSoal(Request $request, string $id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())->findOrFail($id);

        $request->validate([
            'soal_ids'   => 'required|array',
            'soal_ids.*' => 'exists:cbt_bank_soals,id',
        ]);

        $added = $this->cbtService->addSoals($ujian, $request->soal_ids);

        return back()->with('success', $added . ' soal ditambahkan ke ujian.');
    }

    /**
     * Hapus soal dari ujian.
     */
    public function hapusSoal(string $id, string $soalId)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())->findOrFail($id);
        $ujian->ujianSoals()->where('cbt_bank_soal_id', $soalId)->delete();

        return back()->with('success', 'Soal dihapus dari ujian.');
    }

    /**
     * Reorder soal (AJAX).
     */
    public function reorderSoal(Request $request, string $id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())->findOrFail($id);

        $request->validate([
            'order'   => 'required|array',
            'order.*' => 'integer',
        ]);

        $this->cbtService->reorderSoals($ujian, $request->order);

        return response()->json(['status' => 'ok']);
    }

    // ═══════════════════════════════════════════════════════
    // STEP 3: Kelola Peserta
    // ═══════════════════════════════════════════════════════

    /**
     * Halaman kelola peserta ujian.
     */
    public function kelolaPeserta(string $id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())
            ->with('assigns')
            ->findOrFail($id);

        $kelompoks = KelompokBelajar::orderBy('nama_kelompok')->get();
        $siswaList = User::where('level', 'siswa')->where('is_active', true)->orderBy('name')->get();

        // Peserta yang sudah di-assign
        $assignedKelompokIds = $ujian->assigns()->where('tipe_assign', 'kelas')->pluck('assign_id')->toArray();
        $assignedUserIds = $ujian->assigns()->where('tipe_assign', 'user')->pluck('assign_id')->toArray();

        return view('guru.ujian.peserta', compact('ujian', 'kelompoks', 'siswaList', 'assignedKelompokIds', 'assignedUserIds'));
    }

    /**
     * Set peserta ujian.
     */
    public function setPeserta(Request $request, string $id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())->findOrFail($id);

        // Hapus assign lama
        $ujian->assigns()->delete();

        $this->cbtService->setAssignees(
            $ujian,
            $request->input('kelompok_ids', []),
            $request->input('siswa_ids', [])
        );

        return redirect()->route('guru.ujian.show', $ujian->id)
            ->with('success', 'Peserta ujian berhasil diatur.');
    }

    // ═══════════════════════════════════════════════════════
    // PUBLISH & MONITORING
    // ═══════════════════════════════════════════════════════

    /**
     * Publish ujian (ubah dari draft → available).
     */
    public function publish(string $id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())->findOrFail($id);

        // Validasi sebelum publish
        if ($ujian->ujianSoals()->count() === 0) {
            return back()->with('error', 'Ujian harus memiliki minimal 1 soal sebelum di-publish.');
        }

        if (!$ujian->waktu_mulai || !$ujian->waktu_selesai) {
            return back()->with('error', 'Waktu mulai dan selesai harus diisi sebelum publish.');
        }

        // Kirim notifikasi realtime ke seluruh siswa yang di-assign ke ujian ini
        $rtNotif = app(\App\Services\RealtimeNotificationService::class);
        $targetUsers = collect();
        foreach ($ujian->assigns()->get() as $assign) {
            if ($assign->tipe_assign === 'kelas' && $assign->assign_id) {
                $targetUsers = $targetUsers->merge($rtNotif->studentsInKelompok((int) $assign->assign_id));
            } elseif ($assign->tipe_assign === 'user' && $assign->assign_id) {
                $u = \App\Models\User::find($assign->assign_id);
                if ($u) {
                    $targetUsers->push($u);
                }
            }
        }
        $waktuMulaiFmt = $ujian->waktu_mulai?->translatedFormat('d M Y, H:i') . ' WIB';
        $guruName = Auth::user()?->name ?? 'Guru';
        $rtNotif->send(
            $targetUsers,
            new \App\Notifications\SistemNotification(
                type: 'ujian_baru',
                title: 'Ujian Baru: ' . $ujian->judul,
                message: "Guru {$guruName} telah mempublikasikan ujian \"{$ujian->judul}\" (Mulai: {$waktuMulaiFmt}).",
                url: route('siswa.ujian.index', [], false),
                category: 'ujian',
                icon: 'academic-cap',
                accent: 'violet',
                extra: ['ujian_id' => $ujian->id],
            )
        );

        // Cukup set waktu saja, logika aktif ditentukan dari waktu_mulai <= NOW <= waktu_selesai
        return redirect()->route('guru.ujian.show', $ujian->id)
            ->with('success', 'Ujian berhasil di-publish dan siap diakses siswa.');
    }

    /**
     * Arsipkan ujian.
     */
    public function arsipkan(string $id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())->findOrFail($id);
        $ujian->delete(); // soft delete = arsip

        return redirect()->route('guru.ujian.index')
            ->with('success', 'Ujian berhasil diarsipkan.');
    }

    /**
     * Monitoring live ujian.
     */
    public function monitoring(string $id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())
            ->withCount('ujianSoals')
            ->findOrFail($id);

        $assigns = $ujian->assigns;
        
        $userIds = [];
        $kelompokIds = [];
        foreach ($assigns as $assign) {
            if ($assign->tipe_assign === 'user') {
                $userIds[] = $assign->assign_id;
            } elseif ($assign->tipe_assign === 'kelas') {
                $kelompokIds[] = $assign->assign_id;
            }
        }

        $query = User::where('level', 'siswa')->where('is_active', true);
        if (count($userIds) > 0 || count($kelompokIds) > 0) {
            $query->where(function($q) use ($userIds, $kelompokIds) {
                if (count($userIds) > 0) {
                    $q->whereIn('id', $userIds);
                }
                if (count($kelompokIds) > 0) {
                    $q->orWhereHas('pesertaDidik', function($sq) use ($kelompokIds) {
                        $sq->whereIn('kelompok_belajar_id', $kelompokIds);
                    });
                }
            });
        } else {
            $query->whereRaw('1 = 0');
        }
        
        $assignedUsers = $query->orderBy('name')->get();

        $sesis = $ujian->pesertas()
            ->withCount(['jawabans as jawabans_count' => function($q) {
                // Hanya hitung soal yang sudah dijawab (opsi dipilih atau essay diisi)
                $q->where(function($sub) {
                    $sub->whereNotNull('cbt_opsi_jawaban_id')
                        ->orWhereNotNull('jawaban_essay');
                });
            }])
            ->withCount(['jawabans as belum_dikoreksi_count' => function($q) {
                $q->whereNull('is_benar');
            }])
            ->get()
            ->keyBy('user_id');

        return view('guru.ujian.monitoring', compact('ujian', 'assignedUsers', 'sesis'));
    }

    /**
     * Halaman Koreksi Jawaban Essay
     */
    public function koreksi(string $id, string $peserta_id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())->findOrFail($id);
        $sesi = CbtPeserta::with(['user', 'jawabans.bankSoal.opsiJawabans', 'jawabans.opsiJawaban'])
            ->where('cbt_ujian_id', $ujian->id)
            ->findOrFail($peserta_id);

        $ujianSoalsMap = \App\Models\CBT\CbtUjianSoal::where('cbt_ujian_id', $ujian->id)
            ->get()
            ->keyBy('cbt_bank_soal_id');

        return view('guru.ujian.koreksi', compact('ujian', 'sesi', 'ujianSoalsMap'));
    }

    /**
     * Simpan Nilai Koreksi
     */
    public function simpanKoreksi(Request $request, string $id, string $peserta_id)
    {
        $ujian = CbtUjian::where('created_by', Auth::id())->findOrFail($id);
        $sesi = CbtPeserta::where('cbt_ujian_id', $ujian->id)->findOrFail($peserta_id);

        $skorData = $request->input('skor', []);
        
        $ujianSoalsMap = \App\Models\CBT\CbtUjianSoal::where('cbt_ujian_id', $ujian->id)
            ->get()
            ->keyBy('cbt_bank_soal_id');

        foreach ($skorData as $jawaban_id => $inputSkor) {
            $jawaban = \App\Models\CBT\CbtPesertaJawaban::where('cbt_peserta_id', $sesi->id)->find($jawaban_id);
            if ($jawaban && $jawaban->bankSoal->tipe_soal === 'essay') {
                $bobotMaksimal = $ujianSoalsMap->get($jawaban->cbt_bank_soal_id)?->bobot ?? 1;
                
                // Validasi skor tidak melebihi bobot
                $skorDiinput = min(max(0, (float) $inputSkor), $bobotMaksimal);
                
                $jawaban->skor = $skorDiinput;
                $jawaban->is_benar = ($skorDiinput > 0);
                $jawaban->save();
            }
        }

        // Kalkulasi Ulang Skor Akhir
        app(\App\Services\CbtService::class)->recalculateSkor($sesi);

        // Kirim notifikasi realtime hasil koreksi esai ke siswa
        $sesi->refresh();
        if ($sesi->user) {
            app(\App\Services\RealtimeNotificationService::class)->send(
                $sesi->user,
                new \App\Notifications\SistemNotification(
                    type: 'ujian_dinilai',
                    title: 'Nilai Ujian Diperbarui: ' . $ujian->judul,
                    message: "Guru telah mengoreksi jawaban esai ujian \"{$ujian->judul}\". Nilai akhir Anda: " . number_format((float) ($sesi->skor_akhir ?? 0), 1) . ".",
                    url: route('siswa.ujian.hasil', $sesi->id, false),
                    category: 'ujian',
                    icon: 'academic-cap',
                    accent: 'emerald',
                    extra: ['ujian_id' => $ujian->id, 'sesi_id' => $sesi->id],
                )
            );
        }

        return redirect()->route('guru.ujian.monitoring', $ujian->id)
            ->with('success', 'Nilai essay berhasil disimpan dan skor akhir telah diperbarui.');
    }
}


