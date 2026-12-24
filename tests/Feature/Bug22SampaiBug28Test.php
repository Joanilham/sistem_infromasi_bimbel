<?php

use App\Models\Akademik\PaketBimbingan;
use App\Models\Akademik\PesertaDidik;
use App\Models\CBT\CbtBankSoal;
use App\Models\CBT\CbtOpsiJawaban;
use App\Models\CBT\CbtPeserta;
use App\Models\CBT\CbtUjian;
use App\Models\CBT\CbtUjianAssign;
use App\Models\CBT\CbtUjianSoal;
use App\Models\Keuangan\PembayaranSiswa;
use App\Models\Keuangan\TransaksiPembayaran;
use App\Models\MasterData\Bank;
use App\Models\MasterData\Kantor;
use App\Models\MasterData\Periode;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    $this->kantor = Kantor::create(['nama_kantor' => 'Kantor', 'alamat' => 'A']);
    $this->periode = Periode::create(['tahun_periode' => '2026/2027', 'is_active' => true]);
    $paket = PaketBimbingan::create(['nama_paket' => 'Paket', 'nominal' => 2500000]);
    $this->peserta = PesertaDidik::create([
        'nama_lengkap' => 'Siswa', 'jenis_kelamin' => 'L', 'asal_sekolah' => 'SMA',
        'kantor_id' => $this->kantor->id, 'periode_id' => $this->periode->id,
        'paket_bimbingan_id' => $paket->id, 'status' => 'Aktif',
    ]);
    $this->siswa = User::factory()->create(['level' => 'Siswa', 'is_active' => true, 'status' => 'aktif', 'peserta_didik_id' => $this->peserta->id]);
    $this->admin = User::factory()->create(['level' => 'Super Admin', 'kantor_id' => $this->kantor->id]);
    $this->konteks = ['kantor_id' => $this->kantor->id, 'periode_id' => $this->periode->id];
    $this->bank = Bank::create(['nama_bank' => 'B', 'nomor_rekening' => '1', 'atas_nama' => 'A', 'is_active' => true]);
    // Tagihan bisa sudah dibuat otomatis saat siswa dibuat, jadi jangan buat ganda
    $this->tagihan = PembayaranSiswa::updateOrCreate(['peserta_didik_id' => $this->peserta->id], [
        'biaya_pendaftaran' => 0, 'diskon_nominal' => 0, 'total_harus_dibayar' => 2500000,
    ]);
});

function trx($ctx, string $status, int $nominal): TransaksiPembayaran
{
    return TransaksiPembayaran::create([
        'pembayaran_siswa_id' => $ctx->tagihan->id, 'nominal' => $nominal, 'tanggal' => now()->toDateString(),
        'tipe_pembayaran' => 'TRANSFER', 'status' => $status, 'no_kwitansi' => 'K/' . uniqid(),
        'penerima' => '-', 'bank_tujuan_id' => $ctx->bank->id, 'user_id' => $ctx->admin->id,
    ]);
}

function lunasMasuk($ctx): int
{
    return (int) TransaksiPembayaran::where('pembayaran_siswa_id', $ctx->tagihan->id)->where('status', 'SUKSES')->sum('nominal');
}

function ujianSiswa($ctx, array $attr = []): CbtUjian
{
    $ujian = CbtUjian::create(array_merge([
        'judul' => 'Ujian', 'durasi' => 60, 'mode' => 'latihan',
        'waktu_mulai' => now()->subMinutes(5), 'waktu_selesai' => now()->addHour(),
    ], $attr));
    $soal = CbtBankSoal::create(['pertanyaan' => '1+1?', 'tipe_soal' => 'pg', 'tingkat_kesulitan' => 'easy', 'created_by' => $ctx->admin->id]);
    CbtOpsiJawaban::create(['cbt_bank_soal_id' => $soal->id, 'teks_opsi' => 'DUA', 'is_benar' => true]);
    CbtOpsiJawaban::create(['cbt_bank_soal_id' => $soal->id, 'teks_opsi' => 'TIGA', 'is_benar' => false]);
    CbtUjianSoal::create(['cbt_ujian_id' => $ujian->id, 'cbt_bank_soal_id' => $soal->id, 'bobot' => 1, 'urutan' => 1]);
    CbtUjianAssign::create(['cbt_ujian_id' => $ujian->id, 'tipe_assign' => 'user', 'assign_id' => $ctx->siswa->id]);

    return $ujian;
}

test('BUG-22: cicilan admin tidak boleh melebihi sisa tagihan', function () {
    $url = route('keuangan.pembayaran.transaksi.store', $this->tagihan->id);
    $this->actingAs($this->admin)->withSession($this->konteks)
        ->post($url, ['nominal' => '3000000', 'tipe_pembayaran' => 'TUNAI', 'tanggal' => now()->toDateString()])
        ->assertSessionHas('error');
    expect(lunasMasuk($this))->toBe(0);

    $this->post($url, ['nominal' => '2500000', 'tipe_pembayaran' => 'TUNAI', 'tanggal' => now()->toDateString()]);
    expect(lunasMasuk($this))->toBe(2500000);
});

test('BUG-23: verifikasi transfer tidak boleh melebihi sisa tagihan', function () {
    trx($this, 'SUKSES', 2000000);
    $pending = trx($this, 'PENDING', 1000000);
    $this->actingAs($this->admin)->withSession($this->konteks)
        ->post(route('keuangan.transaksi.verifikasi', $pending->id), ['nominal' => '1000000', 'tipe_pembayaran' => 'TRANSFER'])
        ->assertSessionHas('error');
    expect($pending->fresh()->status)->toBe('PENDING');
});

test('BUG-24: edit transaksi tidak boleh membuat total melebihi tagihan', function () {
    $t = trx($this, 'SUKSES', 1000000);
    trx($this, 'SUKSES', 1000000);
    $data = ['tipe_pembayaran' => 'TUNAI', 'tanggal' => now()->toDateString()];
    $this->actingAs($this->admin)->withSession($this->konteks)
        ->put(route('keuangan.transaksi.update', $t->id), $data + ['nominal' => '2000000'])
        ->assertSessionHas('error');
    expect($t->fresh()->nominal)->toEqual(1000000);
    $this->put(route('keuangan.transaksi.update', $t->id), $data + ['nominal' => '1500000']);
    expect($t->fresh()->nominal)->toEqual(1500000);
});

test('BUG-25: siswa web tidak bisa mengajukan melebihi sisa setelah dikurangi pending', function () {
    trx($this, 'PENDING', 2500000);
    $this->actingAs($this->siswa)->post(route('siswa.pembayaran.konfirmasi'), [
        'nominal' => '2500000', 'tanggal' => now()->toDateString(), 'bank_tujuan_id' => $this->bank->id,
        'bukti_pembayaran' => UploadedFile::fake()->image('b.jpg'),
    ])->assertSessionHasErrors('nominal');
    expect($this->tagihan->transaksi()->count())->toBe(1);
});

test('BUG-26: API bayar menolak rekening nonaktif dan nominal desimal', function () {
    $mati = Bank::create(['nama_bank' => 'M', 'nomor_rekening' => '2', 'atas_nama' => 'A', 'is_active' => false]);
    $kirim = fn ($bank, $nominal) => $this->actingAs($this->siswa)->postJson('/api/keuangan/bayar', [
        'nominal' => $nominal, 'bank_id' => $bank, 'bukti_pembayaran' => UploadedFile::fake()->image('b.jpg'),
    ]);
    $kirim($mati->id, 50000)->assertStatus(422);
    $kirim($this->bank->id, '50000.5')->assertStatus(422);
    expect($this->tagihan->transaksi()->count())->toBe(0);
    $kirim($this->bank->id, 50000)->assertOk();
});

test('BUG-27: API soal ujian tidak membocorkan kunci jawaban', function () {
    $ujian = ujianSiswa($this);
    $res = $this->actingAs($this->siswa)->getJson("/api/cbt/ujian/{$ujian->id}/soal")->assertOk();
    expect($res->getContent())->toContain('DUA')->not->toContain('is_benar');
});

test('BUG-28: API ujian bertoken menolak tanpa token yang benar', function () {
    $ujian = ujianSiswa($this, ['token' => 'RAHASIA']);
    $url = "/api/cbt/ujian/{$ujian->id}/soal";
    $this->actingAs($this->siswa)->getJson($url)->assertStatus(403);
    $this->getJson($url . '?token=salah')->assertStatus(403);
    expect(CbtPeserta::count())->toBe(0);
    expect($this->getJson('/api/cbt/ujian')->assertOk()->getContent())->not->toContain('RAHASIA');
    $this->getJson($url . '?token=RAHASIA')->assertOk();
    $this->getJson($url)->assertOk(); // melanjutkan sesi berjalan
});
