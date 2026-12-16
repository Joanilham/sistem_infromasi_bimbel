<?php

use App\Models\MasterData\Bank;
use App\Models\MasterData\Kantor;
use App\Models\MasterData\Periode;
use App\Models\Keuangan\KategoriPemasukan;
use App\Models\Keuangan\KategoriPengeluaran;
use App\Models\Keuangan\Pemasukan;
use App\Models\Keuangan\Pengeluaran;
use App\Models\Keuangan\PembayaranSiswa;
use App\Models\Keuangan\TransaksiPembayaran;
use App\Models\System\Pengumuman;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\Notification;

function actingAsSuperAdminWithContext(): array
{
    $kantor = Kantor::create([
        'nama_kantor' => 'Kantor Uji QA',
        'alamat'      => 'Jl. Uji No. 1',
    ]);
    $periode = Periode::create([
        'tahun_periode' => '2025/2026',
        'is_active'    => true,
    ]);
    $admin = User::factory()->create([
        'level'     => 'Super Admin',
        'kantor_id' => $kantor->id,
    ]);

    return [$admin, $kantor, $periode];
}

// BUG-01: Deactivating and reactivating bank account
test('BUG-01: admin can deactivate and reactivate bank account and student only sees active banks', function () {
    [$admin, $kantor, $periode] = actingAsSuperAdminWithContext();

    $bank = Bank::create([
        'nama_bank'      => 'BANK UJI',
        'nomor_rekening' => '123456789012',
        'atas_nama'      => 'UJI ADM',
        'is_active'      => true,
    ]);

    // Unchecked checkbox omits is_active -> must become false
    $response = $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->put(route('bank.update', $bank->id), [
            'nama_bank'      => 'BANK UJI',
            'nomor_rekening' => '123456789012',
            'atas_nama'      => 'UJI ADM',
        ]);

    $response->assertRedirect(route('bank.index'));
    expect($bank->fresh()->is_active)->toBeFalse();
    expect(Bank::where('is_active', true)->pluck('id')->all())->not->toContain($bank->id);

    // Checked checkbox sends is_active=1 -> must become true again
    $response2 = $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->put(route('bank.update', $bank->id), [
            'nama_bank'      => 'BANK UJI',
            'nomor_rekening' => '123456789012',
            'atas_nama'      => 'UJI ADM',
            'is_active'      => '1',
        ]);

    $response2->assertRedirect(route('bank.index'));
    expect($bank->fresh()->is_active)->toBeTrue();
    expect(Bank::where('is_active', true)->pluck('id')->all())->toContain($bank->id);
});

// BUG-02: Creating and updating pengumuman without active checkbox keeps it inactive
test('BUG-02: creating and updating pengumuman without is_active saves as inactive without notifications', function () {
    Notification::fake();
    [$admin, $kantor, $periode] = actingAsSuperAdminWithContext();

    // Create without is_active checkbox
    $createResp = $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->post(route('admin.pengumuman.store'), [
            'judul' => 'Uji draf berita kelas',
            'isi'   => 'Konten draf berita',
        ]);

    $createResp->assertRedirect(route('admin.pengumuman.index'));
    $pengumuman = Pengumuman::where('judul', 'Uji draf berita kelas')->firstOrFail();
    expect((bool) $pengumuman->is_active)->toBeFalse();
    Notification::assertNothingSent();

    // Activate via update
    $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->put(route('admin.pengumuman.update', $pengumuman->id), [
            'judul'     => 'Uji draf berita kelas',
            'isi'       => 'Konten berita aktif',
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.pengumuman.index'));

    expect((bool) $pengumuman->fresh()->is_active)->toBeTrue();

    // Deactivate via update (unchecked checkbox omits is_active)
    $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->put(route('admin.pengumuman.update', $pengumuman->id), [
            'judul' => 'Uji draf berita kelas',
            'isi'   => 'Konten berita nonaktif lagi',
        ])
        ->assertRedirect(route('admin.pengumuman.index'));

    expect((bool) $pengumuman->fresh()->is_active)->toBeFalse();
});

// BUG-03: Negative and decimal nominal values rejected on pemasukan and pengeluaran
test('BUG-03: pemasukan and pengeluaran reject negative, decimal, and zero nominals while accepting valid Rp format', function () {
    [$admin, $kantor, $periode] = actingAsSuperAdminWithContext();

    $katMasuk = KategoriPemasukan::create([
        'nama' => 'SPP Uji',
    ]);
    $katKeluar = KategoriPengeluaran::create([
        'nama' => 'Operasional Uji',
    ]);

    $invalidInputs = ['-50000', '12,50', '12.50', '0'];

    foreach ($invalidInputs as $badNominal) {
        $this->actingAs($admin)
            ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
            ->post('/keuangan/pemasukan', [
                'tanggal'     => '2026-06-01',
                'kategori_id' => $katMasuk->id,
                'nominal'     => $badNominal,
                'keterangan'  => 'Uji invalid',
            ])
            ->assertSessionHasErrors('nominal');

        $this->actingAs($admin)
            ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
            ->post('/keuangan/pengeluaran', [
                'tanggal'     => '2026-06-01',
                'kategori_id' => $katKeluar->id,
                'nominal'     => $badNominal,
                'keterangan'  => 'Uji invalid',
            ])
            ->assertSessionHasErrors('nominal');
    }

    expect(Pemasukan::count())->toBe(0);
    expect(Pengeluaran::count())->toBe(0);

    // Valid Rp 50.000 and 100 must succeed with exact values
    $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->post('/keuangan/pemasukan', [
            'tanggal'     => '2026-06-01',
            'kategori_id' => $katMasuk->id,
            'nominal'     => 'Rp 50.000',
            'keterangan'  => 'Uji valid',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
        ->post('/keuangan/pengeluaran', [
            'tanggal'     => '2026-06-01',
            'kategori_id' => $katKeluar->id,
            'nominal'     => 'Rp 50.000',
            'keterangan'  => 'Uji valid',
        ])
        ->assertSessionHasNoErrors();

    expect(Pemasukan::count())->toBe(1);
    expect((int) Pemasukan::first()->nominal)->toBe(50000);
    expect(Pengeluaran::count())->toBe(1);
    expect((int) Pengeluaran::first()->nominal)->toBe(50000);
});

// BUG-04: Seeded payments use SUKSES status and match totals
test('BUG-04: DatabaseSeeder creates SUKSES transactions matching total paid and remaining balance', function () {
    $this->seed(DatabaseSeeder::class);

    expect(TransaksiPembayaran::where('status', 'sukses')->count())->toBe(0);
    expect(TransaksiPembayaran::where('status', TransaksiPembayaran::STATUS_SUKSES)->count())->toBe(10);

    $pembayaranList = PembayaranSiswa::with('transaksi')->get();
    $totalTerbayar = $pembayaranList->sum(fn ($p) => $p->total_terbayar);
    $totalSisa = $pembayaranList->sum(fn ($p) => max(0, $p->kekurangan));

    expect($totalTerbayar)->toBe(21150000);
    expect($totalSisa)->toBe(5150000);
});

// BUG-05: Non-existent resource routes return 404 instead of 500
test('BUG-05: unsupported admin resource URLs return 404 instead of 500', function () {
    [$admin, $kantor, $periode] = actingAsSuperAdminWithContext();

    $bank = Bank::create([
        'nama_bank'      => 'BANK ROUTE',
        'nomor_rekening' => '123456789012',
        'atas_nama'      => 'ROUTE ADM',
        'is_active'      => true,
    ]);
    $pengumuman = Pengumuman::create([
        'judul'     => 'Berita Uji Route',
        'isi'       => 'Isi berita',
        'is_active' => true,
    ]);

    $removedUrls = [
        '/kantor/create',
        "/kantor/{$kantor->id}",
        "/kantor/{$kantor->id}/edit",
        '/bank/create',
        "/bank/{$bank->id}",
        "/bank/{$bank->id}/edit",
        "/periode/{$periode->id}",
        "/periode/{$periode->id}/edit",
        "/pengguna/{$admin->id}",
        "/admin/pengumuman/{$pengumuman->id}",
    ];

    foreach ($removedUrls as $url) {
        $this->actingAs($admin)
            ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
            ->get($url)
            ->assertStatus(404);
    }

    // Active index routes still work
    foreach (['/kantor', '/bank', '/periode', '/pengguna', '/admin/pengumuman'] as $activeUrl) {
        $this->actingAs($admin)
            ->withSession(['kantor_id' => $kantor->id, 'periode_id' => $periode->id])
            ->get($activeUrl)
            ->assertStatus(200);
    }
});

// BUG-06, BUG-07, BUG-08: Blade view hardening checks
test('BUG-06, BUG-07, BUG-08: frontend fallback and login submit handler checks', function () {
    // BUG-06: soal-editor textarea is not hidden by default and checks tinymce availability
    $soalEditor = file_get_contents(resource_path('views/components/soal-editor.blade.php'));
    expect($soalEditor)->not->toContain('class="hidden"');
    expect($soalEditor)->toContain("typeof window.tinymce === 'undefined'");

    // BUG-07: dashboard scripts use local apexcharts fallback and renderChartFallback
    $dashScripts = file_get_contents(resource_path('views/admin/dashboard-components/scripts.blade.php'));
    expect($dashScripts)->toContain("vendor/apexcharts/apexcharts.min.js");
    expect($dashScripts)->toContain("typeof window.ApexCharts === 'undefined'");
    expect($dashScripts)->toContain('renderChartFallback');

    // BUG-08: login page does not call undefined window.showLoading()
    $loginResponse = $this->get('/login');
    $loginResponse->assertStatus(200);
    $loginResponse->assertDontSee('window.showLoading()', false);
});