<?php

use App\Models\Akademik\PaketBimbingan;
use App\Models\Akademik\PesertaDidik;
use App\Models\Keuangan\PembayaranSiswa;
use App\Models\MasterData\Kantor;
use App\Models\MasterData\Periode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function setupBug30(int $pending): array
{
    $kantor = Kantor::create(['nama_kantor' => 'Kantor QA 30', 'alamat' => 'Jl. QA']);
    $periode = Periode::create(['tahun_periode' => '2025/2026', 'is_active' => true]);
    $paket = PaketBimbingan::create(['nama_paket' => 'Paket QA 30', 'nominal' => 2500000]);
    $siswa = PesertaDidik::create([
        'nama_lengkap' => 'Siswa QA 30', 'jenis_kelamin' => 'L', 'asal_sekolah' => 'SMA QA',
        'kantor_id' => $kantor->id, 'periode_id' => $periode->id, 'paket_bimbingan_id' => $paket->id, 'status' => 'aktif',
    ]);
    $user = User::factory()->create(['level' => 'Siswa', 'kantor_id' => $kantor->id, 'peserta_didik_id' => $siswa->id]);
    $bayar = PembayaranSiswa::updateOrCreate(['peserta_didik_id' => $siswa->id], ['total_harus_dibayar' => 2500000]);
    foreach ([[1250000, 'SUKSES'], [$pending, 'PENDING']] as $i => [$nominal, $status]) {
        if ($nominal > 0) {
            $bayar->transaksi()->create([
                'nominal' => $nominal, 'status' => $status, 'tanggal' => now(), 'tipe_pembayaran' => 'TRANSFER',
                'no_kwitansi' => "QA30/{$i}", 'penerima' => '-', 'user_id' => $user->id,
            ]);
        }
    }

    return [$user, ['kantor_id' => $kantor->id, 'periode_id' => $periode->id]];
}

test('BUG-30: form memakai batas pengajuan setelah dikurangi transfer PENDING', function () {
    [$user, $session] = setupBug30(50000);

    $this->actingAs($user)->withSession($session)->get(route('siswa.pembayaran.index'))
        ->assertOk()
        ->assertViewHas('kekurangan', 1250000)
        ->assertViewHas('batasPengajuan', 1200000)
        ->assertSee('value="1200000"', false);
});

test('BUG-30: seluruh sisa sudah PENDING menonaktifkan pengajuan baru', function () {
    [$user, $session] = setupBug30(1250000);

    $this->actingAs($user)->withSession($session)->get(route('siswa.pembayaran.index'))
        ->assertOk()
        ->assertViewHas('batasPengajuan', 0)
        ->assertSee('Menunggu Verifikasi')
        ->assertDontSee("classList.add('aktif')", false);
});

test('BUG-31: diskon yang dikosongkan menjadi 0, field yang tidak dikirim tetap', function () {
    $kantor = Kantor::create(['nama_kantor' => 'Kantor QA 31', 'alamat' => 'Jl. QA']);
    $periode = Periode::create(['tahun_periode' => '2025/2026', 'is_active' => true]);
    $paket = PaketBimbingan::create(['nama_paket' => 'Paket QA 31', 'nominal' => 2500000]);
    $admin = User::factory()->create(['level' => 'Super Admin', 'kantor_id' => $kantor->id]);
    $siswa = PesertaDidik::create([
        'nama_lengkap' => 'Siswa QA 31', 'jenis_kelamin' => 'L', 'asal_sekolah' => 'SMA QA',
        'kantor_id' => $kantor->id, 'periode_id' => $periode->id, 'paket_bimbingan_id' => $paket->id, 'status' => 'aktif',
    ]);
    $bayar = PembayaranSiswa::updateOrCreate(
        ['peserta_didik_id' => $siswa->id],
        ['diskon_nominal' => 50000, 'biaya_pendaftaran' => 0, 'total_harus_dibayar' => 2450000]
    );
    $kirim = fn (array $data) => $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->put(route('keuangan.pembayaran.update', $bayar->id), $data)
        ->assertSessionHasNoErrors();

    $kirim(['keterangan_diskon' => 'tanpa field diskon']);
    expect($bayar->fresh()->diskon_nominal)->toBe(50000);

    $kirim(['diskon_nominal' => '', 'biaya_pendaftaran' => '0']);
    expect($bayar->fresh()->diskon_nominal)->toBe(0);
    expect($bayar->fresh()->total_harus_dibayar)->toBe(2500000);
});
