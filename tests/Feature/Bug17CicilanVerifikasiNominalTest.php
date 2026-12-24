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

uses(RefreshDatabase::class);

function setupBug17Context(): array
{
    $kantor = Kantor::create(['nama_kantor' => 'Kantor QA 17', 'alamat' => 'Jl. QA 17']);
    $periode = Periode::create(['tahun_periode' => '2025/2026', 'is_active' => true]);
    $paket = PaketBimbingan::create(['nama_paket' => 'Paket QA 17', 'nominal' => 2500000]);
    $admin = User::factory()->create(['name' => 'Super Admin', 'level' => 'Super Admin', 'kantor_id' => $kantor->id]);
    $siswa = PesertaDidik::create([
        'nama_lengkap' => 'Siswa QA 17',
        'jenis_kelamin' => 'L',
        'asal_sekolah' => 'SMA QA',
        'kantor_id' => $kantor->id,
        'periode_id' => $periode->id,
        'paket_bimbingan_id' => $paket->id,
        'status' => 'Aktif',
    ]);
    $bank = Bank::create(['nama_bank' => 'BANK QA', 'nomor_rekening' => '1234567890', 'atas_nama' => 'QA', 'is_active' => true]);
    $pembayaran = PembayaranSiswa::create([
        'peserta_didik_id' => $siswa->id,
        'biaya_pendaftaran' => 0,
        'diskon_nominal' => 0,
        'total_harus_dibayar' => 2500000,
    ]);
    $pending = TransaksiPembayaran::create([
        'pembayaran_siswa_id' => $pembayaran->id,
        'nominal' => 50000,
        'tanggal' => now()->format('Y-m-d'),
        'tipe_pembayaran' => 'TRANSFER',
        'status' => 'PENDING',
        'no_kwitansi' => 'PENDING/QA17',
        'penerima' => '-',
        'bank_tujuan_id' => $bank->id,
        'user_id' => $admin->id,
    ]);

    return [$admin, ['kantor_id' => $kantor->id, 'periode_id' => $periode->id], $pembayaran, $pending];
}

test('BUG-17: cicilan menolak nominal negatif, desimal, huruf, dan lebih dari 12 digit', function (string $invalid) {
    [$admin, $session, $pembayaran] = setupBug17Context();

    $countBefore = TransaksiPembayaran::count();
    $res = $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.pembayaran.transaksi.store', $pembayaran->id), [
            'nominal' => $invalid,
            'tanggal' => now()->format('Y-m-d'),
            'tipe_pembayaran' => 'TUNAI',
        ]);

    $res->assertSessionHasErrors('nominal');
    expect(TransaksiPembayaran::count())->toBe($countBefore);
})->with(['-50000', '12.50', '12,50', 'abc', '0', '1000000000000', '99999999999999999999']);

test('BUG-17: verifikasi menolak nominal negatif dan desimal tanpa mengubah status PENDING', function (string $invalid) {
    [$admin, $session, $pembayaran, $pending] = setupBug17Context();

    $res = $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.transaksi.verifikasi', $pending->id), [
            'nominal' => $invalid,
            'tipe_pembayaran' => 'TRANSFER',
        ]);

    $res->assertSessionHasErrors('nominal');
    expect($pending->fresh()->status)->toBe('PENDING');
})->with(['-50000', '12.50', '12,50', 'abc', '0', '1000000000000']);

test('BUG-17: cicilan dan verifikasi menerima format valid Rp 50.000 dan 50000', function () {
    [$admin, $session, $pembayaran, $pending] = setupBug17Context();

    $res1 = $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.pembayaran.transaksi.store', $pembayaran->id), [
            'nominal' => 'Rp 50.000',
            'tanggal' => now()->format('Y-m-d'),
            'tipe_pembayaran' => 'TUNAI',
        ]);
    $res1->assertSessionHasNoErrors();
    $cicilan = TransaksiPembayaran::where('id', '!=', $pending->id)->latest('id')->first();
    expect($cicilan->nominal)->toBe(50000);
    expect($cicilan->status)->toBe('SUKSES');

    $res2 = $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.transaksi.verifikasi', $pending->id), [
            'nominal' => '50.000',
            'tipe_pembayaran' => 'TRANSFER',
        ]);
    $res2->assertSessionHasNoErrors();
    expect($pending->fresh()->status)->toBe('SUKSES');
    expect($pending->fresh()->nominal)->toBe(50000);
});
