<?php

use App\Models\Akademik\PaketBimbingan;
use App\Models\Akademik\PesertaDidik;
use App\Models\Keuangan\PembayaranSiswa;
use App\Models\MasterData\Kantor;
use App\Models\MasterData\Periode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function setupBug18Context(): array
{
    $kantor = Kantor::create(['nama_kantor' => 'Kantor QA 18', 'alamat' => 'Jl. QA 18']);
    $periode = Periode::create(['tahun_periode' => '2025/2026', 'is_active' => true]);
    $paket = PaketBimbingan::create(['nama_paket' => 'Paket QA 18', 'nominal' => 2500000]);
    $admin = User::factory()->create(['name' => 'Super Admin', 'level' => 'Super Admin', 'kantor_id' => $kantor->id]);
    $siswa = PesertaDidik::create([
        'nama_lengkap' => 'Siswa QA 18',
        'jenis_kelamin' => 'L',
        'asal_sekolah' => 'SMA QA',
        'kantor_id' => $kantor->id,
        'periode_id' => $periode->id,
        'paket_bimbingan_id' => $paket->id,
        'status' => 'Aktif',
    ]);
    $pembayaran = PembayaranSiswa::create([
        'peserta_didik_id' => $siswa->id,
        'biaya_pendaftaran' => 150000,
        'diskon_nominal' => 0,
        'total_harus_dibayar' => 2650000,
    ]);

    return [$admin, ['kantor_id' => $kantor->id, 'periode_id' => $periode->id], $pembayaran];
}

test('BUG-18: update tagihan menolak diskon negatif, desimal, huruf, dan lebih dari 12 digit', function (string $invalid) {
    [$admin, $session, $pembayaran] = setupBug18Context();

    $res = $this->actingAs($admin)->withSession($session)
        ->put(route('keuangan.pembayaran.update', $pembayaran->id), [
            'diskon_nominal' => $invalid,
            'biaya_pendaftaran' => '150000',
        ]);

    $res->assertSessionHasErrors('diskon_nominal');
    $pembayaran->refresh();
    expect($pembayaran->diskon_nominal)->toBe(0);
    expect($pembayaran->total_harus_dibayar)->toBe(2650000);
})->with(['-50000', '12.50', '12,50', 'abc', '1000000000000']);

test('BUG-18: update tagihan menolak biaya pendaftaran negatif dan desimal', function (string $invalid) {
    [$admin, $session, $pembayaran] = setupBug18Context();

    $res = $this->actingAs($admin)->withSession($session)
        ->put(route('keuangan.pembayaran.update', $pembayaran->id), [
            'diskon_nominal' => '0',
            'biaya_pendaftaran' => $invalid,
        ]);

    $res->assertSessionHasErrors('biaya_pendaftaran');
    $pembayaran->refresh();
    expect($pembayaran->biaya_pendaftaran)->toBe(150000);
})->with(['-10000', '12.50', '12,50']);

test('BUG-18: diskon nol dan Rp 50.000 diterima, diskon melebihi paket+biaya ditolak', function () {
    [$admin, $session, $pembayaran] = setupBug18Context();

    // Diskon 0 valid
    $r0 = $this->actingAs($admin)->withSession($session)
        ->put(route('keuangan.pembayaran.update', $pembayaran->id), [
            'diskon_nominal' => '0',
            'biaya_pendaftaran' => '150000',
        ]);
    $r0->assertSessionHasNoErrors();
    expect($pembayaran->fresh()->diskon_nominal)->toBe(0);
    expect($pembayaran->fresh()->total_harus_dibayar)->toBe(2650000);

    // Diskon Rp 50.000 valid
    $r50 = $this->actingAs($admin)->withSession($session)
        ->put(route('keuangan.pembayaran.update', $pembayaran->id), [
            'diskon_nominal' => 'Rp 50.000',
            'biaya_pendaftaran' => '150000',
        ]);
    $r50->assertSessionHasNoErrors();
    expect($pembayaran->fresh()->diskon_nominal)->toBe(50000);
    expect($pembayaran->fresh()->total_harus_dibayar)->toBe(2600000);

    // Diskon melebihi paket (2.500.000) + biaya pendaftaran (150.000) = 2.650.000
    $rOver = $this->actingAs($admin)->withSession($session)
        ->put(route('keuangan.pembayaran.update', $pembayaran->id), [
            'diskon_nominal' => '3000000',
            'biaya_pendaftaran' => '150000',
        ]);
    $rOver->assertSessionHas('error');
    expect($pembayaran->fresh()->diskon_nominal)->toBe(50000);
});
