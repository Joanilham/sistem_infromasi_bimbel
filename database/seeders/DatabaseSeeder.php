<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            PeriodeSeeder::class,
            GuruSeeder::class,
            SiswaSeeder::class,
        ]);

        $kantor = \App\Models\MasterData\Kantor::firstOrCreate(
            ['nama_kantor' => 'Sistem Akademik Pusat'],
            ['alamat' => 'Cluring, Banyuwangi']
        );
        $periode = \App\Models\MasterData\Periode::first();

        \App\Models\MasterData\Master::firstOrCreate(
            ['id' => 1],
            [
                'nama_lembaga'   => 'SIBIMBEL',
                'alamat_lembaga' => 'Jl. Adi Sucipto No. 88, Sobo, Kec. Banyuwangi, Kabupaten Banyuwangi, Jawa Timur 68418',
                'email_kontak'   => 'sekretariat@sibimbel.id',
                'telepon_kantor' => '(0333) 412345',
                'jam_layanan'    => 'Senin – Sabtu (08.00 – 20.00 WIB)',
                'stats_siswa'    => '1,500+',
                'stats_tutor'    => '98.4%',
                'stats_modul'    => '100+',
                'stats_kepuasan' => '4.9/5',
                'logo'           => null,
            ]
        );

        $admin = User::firstOrCreate(
            ['email' => 'superadmin@admin.com'],
            [
                'name'     => 'Super Admin',
                'level'    => 'Super Admin',
                'password' => bcrypt('password'),
            ]
        );

        // Seed contoh data pembayaran siswa & arus kas agar grafik dashboard terisi
        if (\App\Models\Keuangan\PembayaranSiswa::count() === 0) {
            $siswas = \App\Models\Akademik\PesertaDidik::with('paketBimbingan')->get();
            $sampleMonths = ['2025-07-15', '2025-08-12', '2025-09-10', '2025-10-14', '2025-11-18', '2026-01-12', '2026-02-15', '2026-03-10', '2026-04-14', '2026-05-12'];
            foreach ($siswas as $idx => $s) {
                $hargaPaket = (int) ($s->paketBimbingan->nominal ?? 2500000);
                $biayaPendaftaran = 0;
                $total = \App\Models\Keuangan\PembayaranSiswa::hitungTotalTagihan($hargaPaket, $biayaPendaftaran, 0);
                $ps = \App\Models\Keuangan\PembayaranSiswa::create([
                    'peserta_didik_id'    => $s->id,
                    'biaya_pendaftaran'   => $biayaPendaftaran,
                    'total_harus_dibayar' => $total,
                    'batas_waktu'         => '2026-06-30',
                ]);
                $tgl = $sampleMonths[$idx % count($sampleMonths)];
                \App\Models\Keuangan\TransaksiPembayaran::create([
                    'pembayaran_siswa_id' => $ps->id,
                    'nominal'             => $idx % 3 === 0 ? (int) ($total * 0.5) : $total,
                    'tanggal'             => $tgl,
                    'tipe_pembayaran'     => $idx % 3 === 0 ? 'TRANSFER' : 'TUNAI',
                    'no_kwitansi'         => 'KW-' . str_pad((string) ($idx + 1), 4, '0', STR_PAD_LEFT),
                    'penerima'            => 'Super Admin',
                    'user_id'             => $admin->id,
                    'status'              => \App\Models\Keuangan\TransaksiPembayaran::STATUS_SUKSES,
                ]);
            }
        }

        if (\App\Models\Keuangan\Pengeluaran::count() === 0) {
            $katKeluar = \App\Models\Keuangan\KategoriPengeluaran::firstOrCreate(['nama' => 'Operasional & Honor Tentor']);
            $katMasuk  = \App\Models\Keuangan\KategoriPemasukan::firstOrCreate(['nama' => 'Penjualan Modul & Tryout']);
            foreach ([
                ['2025-08-25', 1800000, 'Honor tentor & cetak modul Agustus'],
                ['2025-10-25', 2100000, 'Listrik, internet & honor tentor Oktober'],
                ['2026-01-25', 2250000, 'Operasional semester genap & ATK'],
                ['2026-03-25', 1950000, 'Pemeliharaan lab komputer & honor'],
            ] as [$tgl, $nom, $ket]) {
                \App\Models\Keuangan\Pengeluaran::create([
                    'kantor_id'   => $kantor->id,
                    'tanggal'     => $tgl,
                    'kategori_id' => $katKeluar->id,
                    'nominal'     => $nom,
                    'keterangan'  => $ket,
                    'user_id'     => $admin->id,
                ]);
            }
            \App\Models\Keuangan\Pemasukan::create([
                'kantor_id'   => $kantor->id,
                'tanggal'     => '2025-11-20',
                'kategori_id' => $katMasuk->id,
                'nominal'     => 1500000,
                'keterangan'  => 'Tryout Akbar UTBK-SNBT',
                'user_id'     => $admin->id,
            ]);
        }

        // Akun Admin dan data dummy dinonaktifkan untuk produksi (cPanel)
        // User::factory()->create([
        //     'name'     => 'Admin',
        //     'email'    => 'admin@admin.com',
        //     ...
        // ]);
        
        // $this->call([
        //     DummyFullSeeder::class,
        // ]);
    }
}

