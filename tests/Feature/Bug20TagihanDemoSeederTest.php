<?php

use App\Models\Keuangan\PembayaranSiswa;
use App\Models\MasterData\Kantor;
use App\Models\MasterData\Periode;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('BUG-20: tagihan siswa demo lunas tetap lunas setelah disimpan tanpa edit dan disimpan dua kali', function () {
    $this->seed(DatabaseSeeder::class);

    $kantor = Kantor::firstOrFail();
    $periode = Periode::firstOrFail();
    $admin = User::where('email', 'superadmin@admin.com')->firstOrFail();
    $session = ['kantor_id' => $kantor->id, 'periode_id' => $periode->id];

    // Siswa kedua dari seeder (idx = 1 -> lunas)
    $ps = PembayaranSiswa::where('id', 2)->firstOrFail();
    $totalAwal = $ps->total_harus_dibayar;
    $terbayarAwal = $ps->total_terbayar;

    expect($ps->kekurangan)->toBe(0);
    expect($ps->lunas)->toBeTrue();

    // Simpan pertama tanpa perubahan
    $this->actingAs($admin)->withSession($session)
        ->put(route('keuangan.pembayaran.update', $ps->id), [
            'diskon_nominal' => (string) $ps->diskon_nominal,
            'biaya_pendaftaran' => (string) $ps->biaya_pendaftaran,
        ])->assertSessionHasNoErrors();

    $ps->refresh();
    expect($ps->total_harus_dibayar)->toBe($totalAwal);
    expect($ps->total_terbayar)->toBe($terbayarAwal);
    expect($ps->kekurangan)->toBe(0);
    expect($ps->lunas)->toBeTrue();

    // Simpan kedua kali tanpa perubahan
    $this->actingAs($admin)->withSession($session)
        ->put(route('keuangan.pembayaran.update', $ps->id), [
            'diskon_nominal' => (string) $ps->diskon_nominal,
            'biaya_pendaftaran' => (string) $ps->biaya_pendaftaran,
        ])->assertSessionHasNoErrors();

    $ps->refresh();
    expect($ps->total_harus_dibayar)->toBe($totalAwal);
    expect($ps->kekurangan)->toBe(0);
    expect($ps->lunas)->toBeTrue();
});

test('BUG-20: ubah biaya pendaftaran sekali lalu simpan ulang hanya menghitung selisih sekali', function () {
    $this->seed(DatabaseSeeder::class);

    $kantor = Kantor::firstOrFail();
    $periode = Periode::firstOrFail();
    $admin = User::where('email', 'superadmin@admin.com')->firstOrFail();
    $session = ['kantor_id' => $kantor->id, 'periode_id' => $periode->id];

    $ps = PembayaranSiswa::where('id', 2)->firstOrFail();
    $hargaPaket = (int) ($ps->pesertaDidik->paketBimbingan?->nominal ?? 0);
    $biayaBaru = 200000;

    $this->actingAs($admin)->withSession($session)
        ->put(route('keuangan.pembayaran.update', $ps->id), [
            'diskon_nominal' => '0',
            'biaya_pendaftaran' => (string) $biayaBaru,
        ])->assertSessionHasNoErrors();

    $expected = PembayaranSiswa::hitungTotalTagihan($hargaPaket, $biayaBaru, 0);
    expect($ps->fresh()->total_harus_dibayar)->toBe($expected);

    // Simpan ulang tanpa perubahan
    $this->actingAs($admin)->withSession($session)
        ->put(route('keuangan.pembayaran.update', $ps->id), [
            'diskon_nominal' => '0',
            'biaya_pendaftaran' => (string) $biayaBaru,
        ])->assertSessionHasNoErrors();

    expect($ps->fresh()->total_harus_dibayar)->toBe($expected);
});
