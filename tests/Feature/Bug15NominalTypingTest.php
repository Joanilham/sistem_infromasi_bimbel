<?php

use App\Models\Keuangan\KategoriPemasukan;
use App\Models\Keuangan\KategoriPengeluaran;
use App\Models\Keuangan\Pemasukan;
use App\Models\Keuangan\Pengeluaran;
use App\Models\MasterData\Kantor;
use App\Models\MasterData\Periode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('BUG-15: formatter JS tunggal tersedia dan dipakai di layout admin tanpa formatter duplikat', function () {
    $jsPath = public_path('js/nominal-formatter.js');
    expect(file_exists($jsPath))->toBeTrue();

    $layout = file_get_contents(resource_path('views/layouts/admin.blade.php'));
    expect($layout)->toContain('js/nominal-formatter.js');

    $show = file_get_contents(resource_path('views/keuangan/pembayaran/show.blade.php'));
    expect($show)->not->toContain(".replace(/\\D/g, '')");
});

test('BUG-15: pemasukan dan pengeluaran menerima format 50.000, Rp 50.000, dan 50000 serta menolak 5.0000', function () {
    $kantor = Kantor::create(['nama_kantor' => 'Kantor QA 15', 'alamat' => 'Jl. QA 15']);
    $periode = Periode::create(['tahun_periode' => '2025/2026', 'is_active' => true]);
    $admin = User::factory()->create(['name' => 'Super Admin', 'level' => 'Super Admin', 'kantor_id' => $kantor->id]);
    $katMasuk = KategoriPemasukan::firstOrCreate(['nama' => 'Kategori Masuk QA15']);
    $katKeluar = KategoriPengeluaran::firstOrCreate(['nama' => 'Kategori Keluar QA15']);
    $session = ['kantor_id' => $kantor->id, 'periode_id' => $periode->id];

    // Format salah akibat bug lama (5.0000) harus ditolak
    $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.pemasukan.store'), [
            'tanggal' => '2026-12-24',
            'kategori_id' => $katMasuk->id,
            'nominal' => '5.0000',
        ])->assertSessionHasErrors('nominal');

    $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.pengeluaran.store'), [
            'tanggal' => '2026-12-24',
            'kategori_id' => $katKeluar->id,
            'nominal' => '5.0000',
        ])->assertSessionHasErrors('nominal');

    // Format valid
    foreach (['50000', '50.000', 'Rp 50.000'] as $val) {
        $this->actingAs($admin)->withSession($session)
            ->post(route('keuangan.pemasukan.store'), [
                'tanggal' => '2026-12-24',
                'kategori_id' => $katMasuk->id,
                'nominal' => $val,
            ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->withSession($session)
            ->post(route('keuangan.pengeluaran.store'), [
                'tanggal' => '2026-12-24',
                'kategori_id' => $katKeluar->id,
                'nominal' => $val,
            ])->assertSessionHasNoErrors();
    }

    expect(Pemasukan::where('nominal', 50000)->count())->toBe(3);
    expect(Pengeluaran::where('nominal', 50000)->count())->toBe(3);
});
