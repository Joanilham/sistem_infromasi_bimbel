<?php

use App\Models\Akademik\PaketBimbingan;
use App\Models\Akademik\PesertaDidik;
use App\Models\Keuangan\PembayaranSiswa;
use App\Models\Keuangan\TransaksiPembayaran;
use App\Models\MasterData\Bank;
use App\Models\MasterData\Kantor;
use App\Models\MasterData\Periode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

function setupBug16Context(): array
{
    Storage::fake('public');
    $kantor = Kantor::create(['nama_kantor' => 'Kantor QA 16', 'alamat' => 'Jl. QA 16']);
    $periode = Periode::create(['tahun_periode' => '2025/2026', 'is_active' => true]);
    $paket = PaketBimbingan::create(['nama_paket' => 'Paket QA 16', 'nominal' => 2500000]);
    $siswa = PesertaDidik::create([
        'nama_lengkap' => 'Siswa QA 16',
        'jenis_kelamin' => 'L',
        'asal_sekolah' => 'SMA QA',
        'kantor_id' => $kantor->id,
        'periode_id' => $periode->id,
        'paket_bimbingan_id' => $paket->id,
        'status' => 'Aktif',
    ]);
    $studentUser = User::factory()->create([
        'name' => $siswa->nama_lengkap,
        'level' => 'Siswa',
        'peserta_didik_id' => $siswa->id,
        'kantor_id' => $kantor->id,
    ]);
    $bank = Bank::create([
        'nama_bank' => 'BANK QA',
        'nomor_rekening' => '1234567890',
        'atas_nama' => 'SIBIMBEL QA',
        'is_active' => true,
    ]);
    $pembayaran = PembayaranSiswa::create([
        'peserta_didik_id' => $siswa->id,
        'biaya_pendaftaran' => 0,
        'diskon_nominal' => 0,
        'total_harus_dibayar' => 2500000,
    ]);

    return [$studentUser, ['kantor_id' => $kantor->id, 'periode_id' => $periode->id], $bank, $pembayaran];
}

test('BUG-16: konfirmasi pembayaran siswa menolak nominal negatif, desimal, huruf, 0, kurang dari 10000, dan >12 digit', function (string $invalid) {
    [$studentUser, $session, $bank] = setupBug16Context();
    $before = TransaksiPembayaran::count();

    $res = $this->actingAs($studentUser)->withSession($session)
        ->post(route('siswa.pembayaran.konfirmasi'), [
            'nominal' => $invalid,
            'tanggal' => '2026-12-24',
            'bank_tujuan_id' => $bank->id,
            'bukti_pembayaran' => UploadedFile::fake()->image('bukti.jpg', 300, 300),
        ]);

    $res->assertSessionHasErrors('nominal');
    expect(TransaksiPembayaran::count())->toBe($before);
})->with(['-50000', '12.50', '12,50', 'abc', '0', '9999', '1000000000000']);

test('BUG-16: konfirmasi pembayaran siswa menerima Rp 50.000 sebagai PENDING tanpa mengubah saldo', function () {
    [$studentUser, $session, $bank, $pembayaran] = setupBug16Context();
    $beforeSaldo = $pembayaran->kekurangan;

    $res = $this->actingAs($studentUser)->withSession($session)
        ->post(route('siswa.pembayaran.konfirmasi'), [
            'nominal' => 'Rp 50.000',
            'tanggal' => '2026-12-24',
            'bank_tujuan_id' => $bank->id,
            'bukti_pembayaran' => UploadedFile::fake()->image('bukti.jpg', 300, 300),
        ]);

    $res->assertSessionHasNoErrors();
    $tx = TransaksiPembayaran::latest('id')->first();
    expect($tx->status)->toBe('PENDING');
    expect($tx->nominal)->toBe(50000);
    expect($pembayaran->fresh()->kekurangan)->toBe($beforeSaldo);
});
