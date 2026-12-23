<?php

use App\Models\Keuangan\KategoriPemasukan;
use App\Models\Keuangan\KategoriPengeluaran;
use App\Models\Keuangan\Pemasukan;
use App\Models\Keuangan\PembayaranSiswa;
use App\Models\Keuangan\Pengeluaran;
use App\Models\Keuangan\TransaksiPembayaran;
use App\Models\MasterData\Bank;
use App\Models\MasterData\Kantor;
use App\Models\MasterData\Periode;
use App\Models\System\Pengumuman;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

function createSuperAdminWithContext(): array
{
    $kantor = Kantor::firstOrCreate(
        ['nama_kantor' => 'Sistem Akademik Pusat'],
        ['alamat' => 'Cluring, Banyuwangi']
    );
    $periode = Periode::firstOrCreate(
        ['tahun_periode' => '2025/2026'],
        ['is_active' => true]
    );
    $admin = User::factory()->create(['level' => 'Super Admin']);

    return [$admin, $kantor, $periode];
}

// ── BUG-01: BankController update() is_active boolean default false ──

test('BUG-01: deactivating and reactivating bank updates is_active properly', function () {
    [$admin, $kantor, $periode] = createSuperAdminWithContext();

    $bank = Bank::create([
        'nama_bank' => 'BANK UJI',
        'nomor_rekening' => '123456789012',
        'atas_nama' => 'UJI ADM',
        'is_active' => true,
    ]);

    // Unchecked checkbox omits is_active field
    $resOff = $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->put(route('bank.update', $bank->id), [
            'nama_bank' => 'BANK UJI',
            'nomor_rekening' => '123456789012',
            'atas_nama' => 'UJI ADM',
        ]);

    $resOff->assertRedirect(route('bank.index'));
    expect($bank->fresh()->is_active)->toBeFalse();

    // Checked checkbox sends is_active = 1
    $resOn = $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->put(route('bank.update', $bank->id), [
            'nama_bank' => 'BANK UJI',
            'nomor_rekening' => '123456789012',
            'atas_nama' => 'UJI ADM',
            'is_active' => '1',
        ]);

    $resOn->assertRedirect(route('bank.index'));
    expect($bank->fresh()->is_active)->toBeTrue();
});

// ── BUG-02: PengumumanController store() & update() is_active default false ──

test('BUG-02: creating and updating pengumuman without is_active keeps it inactive', function () {
    [$admin, $kantor, $periode] = createSuperAdminWithContext();

    $resCreate = $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->post(route('admin.pengumuman.store'), [
            'judul' => 'Uji draf berita kelas',
            'isi' => 'Pengumuman uji. Simpan sebagai draf sampai jadwal disetujui.',
        ]);

    $resCreate->assertRedirect(route('admin.pengumuman.index'));
    $pengumuman = Pengumuman::where('judul', 'Uji draf berita kelas')->firstOrFail();
    expect($pengumuman->is_active)->toBeFalse();

    // Activate then deactivate on update
    $pengumuman->update(['is_active' => true]);
    expect($pengumuman->fresh()->is_active)->toBeTrue();

    $resUpdate = $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->put(route('admin.pengumuman.update', $pengumuman->id), [
            'judul' => 'Uji draf berita kelas',
            'isi' => 'Pengumuman uji. Simpan sebagai draf sampai jadwal disetujui.',
        ]);

    $resUpdate->assertRedirect(route('admin.pengumuman.index'));
    expect($pengumuman->fresh()->is_active)->toBeFalse();
});

// ── BUG-03: PemasukanRequest & PengeluaranRequest nominal validation ──

test('BUG-03: pemasukan rejects negative, decimal, and zero nominals and accepts valid rupiah', function () {
    [$admin, $kantor, $periode] = createSuperAdminWithContext();
    $kategori = KategoriPemasukan::create(['nama' => 'Kategori Uji Masuk']);

    foreach (['-50000', '12,50', '12.50', '0'] as $invalidNominal) {
        $res = $this->actingAs($admin)
            ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
            ->post('/keuangan/pemasukan', [
                'tanggal' => '2026-06-01',
                'kategori_id' => $kategori->id,
                'nominal' => $invalidNominal,
                'keterangan' => 'Uji invalid ' . $invalidNominal,
            ]);

        $res->assertSessionHasErrors('nominal');
    }

    expect(Pemasukan::count())->toBe(0);

    foreach (['100' => 100, 'Rp 50.000' => 50000] as $input => $expected) {
        $res = $this->actingAs($admin)
            ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
            ->post('/keuangan/pemasukan', [
                'tanggal' => '2026-06-01',
                'kategori_id' => $kategori->id,
                'nominal' => $input,
                'keterangan' => 'Uji valid ' . $input,
            ]);

        $res->assertSessionDoesntHaveErrors();
        expect(Pemasukan::where('nominal', $expected)->exists())->toBeTrue();
    }

    expect(Pemasukan::count())->toBe(2);
});

test('BUG-03: pengeluaran rejects negative, decimal, and zero nominals and accepts valid rupiah', function () {
    [$admin, $kantor, $periode] = createSuperAdminWithContext();
    $kategori = KategoriPengeluaran::create(['nama' => 'Kategori Uji Keluar']);

    foreach (['-50000', '12,50', '12.50', '0'] as $invalidNominal) {
        $res = $this->actingAs($admin)
            ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
            ->post('/keuangan/pengeluaran', [
                'tanggal' => '2026-06-01',
                'kategori_id' => $kategori->id,
                'nominal' => $invalidNominal,
                'keterangan' => 'Uji invalid ' . $invalidNominal,
            ]);

        $res->assertSessionHasErrors('nominal');
    }

    expect(Pengeluaran::count())->toBe(0);

    foreach (['100' => 100, 'Rp 50.000' => 50000] as $input => $expected) {
        $res = $this->actingAs($admin)
            ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
            ->post('/keuangan/pengeluaran', [
                'tanggal' => '2026-06-01',
                'kategori_id' => $kategori->id,
                'nominal' => $input,
                'keterangan' => 'Uji valid ' . $input,
            ]);

        $res->assertSessionDoesntHaveErrors();
        expect(Pengeluaran::where('nominal', $expected)->exists())->toBeTrue();
    }

    expect(Pengeluaran::count())->toBe(2);
});

// ── BUG-04: DatabaseSeeder payment status SUKSES consistency ──

test('BUG-04: database seeder creates SUKSES transactions matching total terbayar and sisa tagihan', function () {
    $this->seed(DatabaseSeeder::class);

    $transaksi = TransaksiPembayaran::all();
    expect($transaksi)->toHaveCount(10);
    expect($transaksi->every(fn ($t) => $t->status === TransaksiPembayaran::STATUS_SUKSES))->toBeTrue();

    $tagihan = PembayaranSiswa::with('transaksi')->get();
    $totalTerbayar = $tagihan->sum(fn ($p) => $p->total_terbayar);
    $totalSisa = $tagihan->sum(fn ($p) => $p->kekurangan);

    expect($totalTerbayar)->toBe(21150000);
    expect($totalSisa)->toBe(5150000);
});

// ── BUG-05: 10 unsupported admin resource routes return 404 instead of 500 ──

test('BUG-05: ten unsupported admin resource routes return 404 instead of 500', function () {
    [$admin, $kantor, $periode] = createSuperAdminWithContext();

    $bank = Bank::create([
        'nama_bank' => 'BANK TEST',
        'nomor_rekening' => '123456789012',
        'atas_nama' => 'ADMIN',
        'is_active' => true,
    ]);

    $pengumuman = Pengumuman::create([
        'judul' => 'Berita Uji',
        'isi' => 'Isi berita uji',
        'is_active' => true,
    ]);

    $urls = [
        '/kantor/create',
        '/kantor/' . $kantor->id,
        '/kantor/' . $kantor->id . '/edit',
        '/bank/create',
        '/bank/' . $bank->id,
        '/bank/' . $bank->id . '/edit',
        '/periode/' . $periode->id,
        '/periode/' . $periode->id . '/edit',
        '/pengguna/' . $admin->id,
        '/admin/pengumuman/' . $pengumuman->id,
    ];

    foreach ($urls as $url) {
        $response = $this->actingAs($admin)
            ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
            ->get($url);

        expect($response->getStatusCode())->toBe(404, "Expected 404 for {$url}");
    }
});

// ── BUG-09: Fresh install artifacts exist ──

test('BUG-09: runtime cache placeholder and env example template exist', function () {
    expect(file_exists(base_path('bootstrap/cache/.gitignore')))->toBeTrue();
    expect(file_exists(base_path('.env.example')))->toBeTrue();
});
