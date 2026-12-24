<?php

use App\Models\Keuangan\KategoriPemasukan;
use App\Models\Keuangan\KategoriPengeluaran;
use App\Models\Keuangan\Pemasukan;
use App\Models\Keuangan\Pengeluaran;
use App\Models\MasterData\Kantor;
use App\Models\MasterData\Periode;
use App\Models\User;
use App\Support\NominalParser;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function setupBug21Context(): array
{
    $kantor = Kantor::create(['nama_kantor' => 'Kantor QA 21', 'alamat' => 'Jl. QA 21']);
    $periode = Periode::create(['tahun_periode' => '2025/2026', 'is_active' => true]);
    $admin = User::factory()->create(['name' => 'Super Admin', 'level' => 'Super Admin', 'kantor_id' => $kantor->id]);
    $katMasuk = KategoriPemasukan::firstOrCreate(['nama' => 'Kategori Masuk QA']);
    $katKeluar = KategoriPengeluaran::firstOrCreate(['nama' => 'Kategori Keluar QA']);

    return [$admin, ['kantor_id' => $kantor->id, 'periode_id' => $periode->id], $katMasuk, $katKeluar];
}

test('BUG-21: pemasukan menolak nominal 13 dan 20 digit tanpa menambah baris', function (string $invalid) {
    [$admin, $session, $katMasuk] = setupBug21Context();
    $before = Pemasukan::count();

    $res = $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.pemasukan.store'), [
            'tanggal' => '2026-12-24',
            'kategori_id' => $katMasuk->id,
            'nominal' => $invalid,
            'keterangan' => 'QA BUG-21',
        ]);

    $res->assertSessionHasErrors('nominal');
    expect(Pemasukan::count())->toBe($before);
})->with(['1000000000000', '99999999999999999999', '-50000', '12.50', '12,50', '0']);

test('BUG-21: pengeluaran menolak nominal 13 dan 20 digit tanpa menambah baris', function (string $invalid) {
    [$admin, $session, , $katKeluar] = setupBug21Context();
    $before = Pengeluaran::count();

    $res = $this->actingAs($admin)->withSession($session)
        ->post(route('keuangan.pengeluaran.store'), [
            'tanggal' => '2026-12-24',
            'kategori_id' => $katKeluar->id,
            'nominal' => $invalid,
            'keterangan' => 'QA BUG-21',
        ]);

    $res->assertSessionHasErrors('nominal');
    expect(Pengeluaran::count())->toBe($before);
})->with(['1000000000000', '99999999999999999999', '-50000', '12.50', '12,50', '0']);

test('BUG-21: batas bawah 1 dan batas atas 12 digit diterima di kedua endpoint kas', function () {
    [$admin, $session, $katMasuk, $katKeluar] = setupBug21Context();

    foreach (['1', '999999999999', '999.999.999.999', 'Rp 50.000'] as $valid) {
        $this->actingAs($admin)->withSession($session)
            ->post(route('keuangan.pemasukan.store'), [
                'tanggal' => '2026-12-24',
                'kategori_id' => $katMasuk->id,
                'nominal' => $valid,
                'keterangan' => "QA Masuk {$valid}",
            ])->assertSessionHasNoErrors();

        $this->actingAs($admin)->withSession($session)
            ->post(route('keuangan.pengeluaran.store'), [
                'tanggal' => '2026-12-24',
                'kategori_id' => $katKeluar->id,
                'nominal' => $valid,
                'keterangan' => "QA Keluar {$valid}",
            ])->assertSessionHasNoErrors();
    }

    expect(Pemasukan::where('nominal', 999999999999)->count())->toBe(2);
    expect(Pengeluaran::where('nominal', 999999999999)->count())->toBe(2);
    expect(NominalParser::parse('99999999999999999999'))->toBe('99999999999999999999');
});
