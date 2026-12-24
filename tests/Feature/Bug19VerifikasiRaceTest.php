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
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

function setupBug19Context(): array
{
    $kantor = Kantor::create([
        'nama_kantor' => 'Kantor Uji BUG19',
        'alamat'      => 'Jl. Uji No. 19',
    ]);
    $periode = Periode::create([
        'tahun_periode' => '2025/2026',
        'is_active'     => true,
    ]);
    $paket = PaketBimbingan::create([
        'nama_paket' => 'Paket QA 19',
        'nominal'    => 2500000,
    ]);

    $admin = User::factory()->create([
        'name'      => 'Super Admin',
        'level'     => 'Super Admin',
        'kantor_id' => $kantor->id,
    ]);

    $siswa = PesertaDidik::create([
        'nama_lengkap'       => 'Siswa QA 19',
        'jenis_kelamin'      => 'L',
        'asal_sekolah'       => 'SMA QA',
        'kantor_id'          => $kantor->id,
        'periode_id'         => $periode->id,
        'paket_bimbingan_id' => $paket->id,
        'status'             => 'Aktif',
    ]);

    $studentUser = User::factory()->create([
        'name'             => $siswa->nama_lengkap,
        'level'            => 'Siswa',
        'peserta_didik_id' => $siswa->id,
        'kantor_id'        => $kantor->id,
    ]);

    $bank = Bank::create([
        'nama_bank'      => 'BANK QA',
        'nomor_rekening' => '1234567890',
        'atas_nama'      => 'SIBIMBEL QA',
        'is_active'      => true,
    ]);

    $pembayaran = PembayaranSiswa::create([
        'peserta_didik_id'    => $siswa->id,
        'biaya_pendaftaran'   => 0,
        'diskon_nominal'      => 0,
        'total_harus_dibayar' => 2500000,
    ]);

    $transaksi = TransaksiPembayaran::create([
        'pembayaran_siswa_id' => $pembayaran->id,
        'nominal'             => 50000,
        'tanggal'             => now()->format('Y-m-d'),
        'tipe_pembayaran'     => 'TRANSFER',
        'status'              => 'PENDING',
        'no_kwitansi'         => 'PENDING/QA19',
        'penerima'            => '-',
        'bank_tujuan_id'      => $bank->id,
        'user_id'             => $studentUser->id,
    ]);

    return [$admin, $kantor, $periode, $siswa, $studentUser, $pembayaran, $transaksi];
}

test('BUG-19: tolak setelah verifikasi tidak boleh menimpa status SUKSES atau membuat notifikasi kedua', function () {
    Notification::fake();
    [$admin, $kantor, $periode, $siswa, $studentUser, $pembayaran, $transaksi] = setupBug19Context();

    $session = [
        'kantor_id'  => $kantor->id,
        'periode_id' => $periode->id,
    ];

    $resA = $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.transaksi.verifikasi', $transaksi->id), [
            'nominal'         => '50000',
            'tipe_pembayaran' => 'TRANSFER',
        ]);
    $resA->assertRedirect(route('keuangan.transaksi.struk', $transaksi->id));

    $transaksi->refresh();
    expect($transaksi->status)->toBe('SUKSES');
    $kwitansiA = $transaksi->no_kwitansi;
    expect($kwitansiA)->not->toStartWith('PENDING/');
    $notifCountAfterA = $studentUser->notifications()->count();

    $resB = $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.transaksi.tolak', $transaksi->id), [
            'catatan_penolakan' => 'Bukti buram dari tab lama',
        ]);
    $resB->assertSessionHas('error');

    $transaksi->refresh();
    expect($transaksi->status)->toBe('SUKSES');
    expect($transaksi->no_kwitansi)->toBe($kwitansiA);
    expect($studentUser->notifications()->count())->toBe($notifCountAfterA);
});

test('BUG-19: verifikasi setelah tolak tidak boleh menimpa status DITOLAK atau menerbitkan kuitansi', function () {
    Notification::fake();
    [$admin, $kantor, $periode, $siswa, $studentUser, $pembayaran, $transaksi] = setupBug19Context();

    $session = [
        'kantor_id'  => $kantor->id,
        'periode_id' => $periode->id,
    ];

    $resA = $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.transaksi.tolak', $transaksi->id), [
            'catatan_penolakan' => 'Nominal tidak sesuai',
        ]);
    $resA->assertSessionHas('success');

    $transaksi->refresh();
    expect($transaksi->status)->toBe('DITOLAK');
    $notifCountAfterA = $studentUser->notifications()->count();

    $resB = $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.transaksi.verifikasi', $transaksi->id), [
            'nominal'         => '50000',
            'tipe_pembayaran' => 'TRANSFER',
        ]);
    $resB->assertSessionHas('error');

    $transaksi->refresh();
    expect($transaksi->status)->toBe('DITOLAK');
    expect($transaksi->no_kwitansi)->toStartWith('PENDING/');
    expect($studentUser->notifications()->count())->toBe($notifCountAfterA);
});

test('BUG-19: submit ganda verifikasi hanya menghasilkan satu kuitansi dan satu notifikasi', function () {
    Notification::fake();
    [$admin, $kantor, $periode, $siswa, $studentUser, $pembayaran, $transaksi] = setupBug19Context();

    $session = [
        'kantor_id'  => $kantor->id,
        'periode_id' => $periode->id,
    ];

    $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.transaksi.verifikasi', $transaksi->id), [
            'nominal'         => '50000',
            'tipe_pembayaran' => 'TRANSFER',
        ]);

    $transaksi->refresh();
    $firstKwitansi = $transaksi->no_kwitansi;
    $notifCountAfterFirst = $studentUser->notifications()->count();

    $resSecond = $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.transaksi.verifikasi', $transaksi->id), [
            'nominal'         => '50000',
            'tipe_pembayaran' => 'TRANSFER',
        ]);
    $resSecond->assertSessionHas('error');

    $transaksi->refresh();
    expect($transaksi->no_kwitansi)->toBe($firstKwitansi);
    expect($studentUser->notifications()->count())->toBe($notifCountAfterFirst);
});
