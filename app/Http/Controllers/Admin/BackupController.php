<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;

class BackupController extends Controller
{
    /**
     * Proteksi akses: hanya Super Admin yang diizinkan.
     * Middleware ini berlaku untuk SEMUA method di controller ini.
     */
    public function __construct()
    {
        $this->middleware('ensure_role:Super Admin');
    }

    /**
     * Direktori penyimpanan backup di storage/app/backups
     * (Direktori ini berada di LUAR folder publik, tidak bisa diakses langsung via browser)
     */
    protected string $backupDir = 'backups';

    /**
     * Berkas pengaturan konfigurasi backup otomatis
     */
    protected string $settingsFile = 'backup_settings.json';


    /**
     * Mengambil daftar frekuensi backup otomatis saat ini
     */
    protected function getBackupFrequencies(): array
    {
        if (Storage::exists($this->settingsFile)) {
            $settings = json_decode(Storage::get($this->settingsFile), true);
            return $settings['backup_frequencies'] ?? ['daily'];
        }
        return ['daily']; // Default harian saja yang aktif
    }

    /**
     * Mengambil jam pencadangan otomatis kustom
     */
    protected function getBackupTime(): string
    {
        if (Storage::exists($this->settingsFile)) {
            $settings = json_decode(Storage::get($this->settingsFile), true);
            return $settings['backup_time'] ?? '01:00';
        }
        return '01:00'; // Default pukul 01:00 dini hari
    }

    /**
     * Menyimpan preferensi backup otomatis (mendukung multiple choices & jam kustom)
     */
    public function toggle(Request $request)
    {

        $request->validate([
            'backup_frequencies' => 'nullable|array',
            'backup_frequencies.*' => 'in:daily,weekly,monthly',
            'backup_time' => 'required|date_format:H:i',
        ]);

        $frequencies = $request->input('backup_frequencies', []);
        $backupTime = $request->input('backup_time', '01:00');

        Storage::put($this->settingsFile, json_encode([
            'backup_frequencies' => $frequencies,
            'backup_time' => $backupTime,
            'updated_at' => now()->format('Y-m-d H:i:s')
        ]));

        $freqString = count($frequencies) > 0 ? implode(', ', array_map('strtoupper', $frequencies)) : 'NONAKTIF';
        $logMsg = "Pengaturan frekuensi backup otomatis diubah menjadi: {$freqString} (Waktu: {$backupTime})";
        Log::info($logMsg . " oleh Super Admin ID " . auth()->id());
        \App\Models\System\AuditLog::logSystemEvent('Ubah Pengaturan Backup', 'SystemSettings', null, ['frekuensi' => $freqString, 'waktu' => $backupTime]);

        return back()->with('success', 'Pengaturan frekuensi backup otomatis berhasil diperbarui!');
    }

    /**
     * Halaman utama backup
     */
    public function index()
    {

        $allBackups = $this->getBackupList();
        
        // Batasi render data menjadi 10 (Pagination)
        $perPage = 10;
        $currentPage = \Illuminate\Pagination\Paginator::resolveCurrentPage() ?: 1;
        $currentItems = array_slice($allBackups, ($currentPage - 1) * $perPage, $perPage);
        $backups = new \Illuminate\Pagination\LengthAwarePaginator($currentItems, count($allBackups), $perPage, $currentPage, [
            'path' => \Illuminate\Pagination\Paginator::resolveCurrentPath(),
        ]);
        
        $backupFrequencies = $this->getBackupFrequencies();
        $backupTime = $this->getBackupTime();
        
        return view('admin.backup.index', compact('backups', 'backupFrequencies', 'backupTime', 'allBackups'));
    }

    /**
     * Jalankan backup database (Pure PHP - Bebas Dependensi Server)
     */
    public function create(Request $request)
    {

        try {
            // Jalankan command Artisan secara langsung dengan paksa (force) dan tipe manual
            $exitCode = \Illuminate\Support\Facades\Artisan::call('db:auto-backup', [
                '--force' => true,
                '--type'  => 'manual'
            ]);

            if ($exitCode !== 0) {
                $output = trim(\Illuminate\Support\Facades\Artisan::output());
                return back()->with('error', 'Gagal mem-backup database: ' . ($output ?: 'Periksa log sistem.'));
            }

            // Ambil berkas terbaru untuk pesan sukses
            $backups = $this->getBackupList();
            $latestFile = count($backups) > 0 ? $backups[0]->filename : 'baru';

            \App\Models\System\AuditLog::logSystemEvent('Buat Backup Database', 'SystemBackup', null, ['filename' => $latestFile]);
            return back()->with('success', "Backup berhasil dibuat: {$latestFile}");

        } catch (\Exception $e) {
            Log::error('Manual Backup Exception: ' . $e->getMessage());
            return back()->with('error', 'Gagal mem-backup database: ' . $e->getMessage());
        }
    }

    /**
     * Upload file backup
     */
    public function upload(Request $request)
    {

        $request->validate([
            'backup_file' => 'required|file|max:102400', // max 100MB
        ]);

        try {
            $file = $request->file('backup_file');
            $ext = strtolower($file->getClientOriginalExtension());

            if ($ext !== 'sql') {
                return back()->with('error', 'Hanya berkas berformat .sql yang diperbolehkan.');
            }

            Storage::makeDirectory($this->backupDir);
            
            // Sanitasi Nama File secara ketat untuk mencegah Directory Traversal & Injeksi Karakter
            $filename = basename($file->getClientOriginalName());
            $filename = preg_replace('/[^a-zA-Z0-9_\.-]/', '', $filename);

            // Garansi paksa ekstensi adalah .sql
            if (!str_ends_with(strtolower($filename), '.sql')) {
                $filename .= '.sql';
            }
            
            // Simpan file ke direktori backup privat
            $file->storeAs($this->backupDir, $filename);

            Log::info("File backup di-upload secara sah oleh Super Admin ID " . auth()->id() . ": {$filename}");
            \App\Models\System\AuditLog::logSystemEvent('Upload Backup Database', 'SystemBackup', null, ['filename' => $filename]);

            if ($request->boolean('restore_immediately')) {
                return $this->restore($filename);
            }

            return back()->with('success', "File backup '{$filename}' berhasil di-upload! Klik tombol 'Restore' pada daftar di bawah untuk memulihkan datanya.");

        } catch (\Exception $e) {
            Log::error('Upload Backup Exception: ' . $e->getMessage());
            return back()->with('error', 'Terjadi kesalahan saat meng-upload file: ' . $e->getMessage());
        }
    }

    /**
     * Jalankan restore database dari file sql (Pure PHP - Bebas Dependensi Server)
     */
    public function restore(string $filename)
    {
        // Bypass WAF: Tambahkan .sql jika tidak ada di URL
        if (!str_ends_with(strtolower($filename), '.sql')) {
            $filename .= '.sql';
        }

        // Proteksi Directory Traversal & Batasan Ekstensi
        if (str_contains($filename, '/') || str_contains($filename, '\\') || !str_ends_with(strtolower($filename), '.sql')) {
            Log::warning("Percobaan serangan Directory Traversal pada Restore DB: {$filename} oleh User ID " . auth()->id());
            abort(403, 'Akses tidak sah.');
        }

        try {
            $path = "{$this->backupDir}/{$filename}";

            if (!Storage::exists($path)) {
                return back()->with('error', 'File backup tidak ditemukan.');
            }

            $sqlContent = Storage::get($path);

            if (empty($sqlContent)) {
                return back()->with('error', 'File backup kosong.');
            }

            // Validasi SQL injection / perintah berbahaya
            $dangerousCommands = ['DROP DATABASE', 'GRANT ', 'CREATE USER', 'ALTER USER', 'FLUSH PRIVILEGES'];
            $upperSql = strtoupper($sqlContent);
            foreach ($dangerousCommands as $cmd) {
                if (str_contains($upperSql, $cmd)) {
                    Log::warning("Restore DB Ditolak: Ditemukan perintah berbahaya ({$cmd}) oleh User ID " . auth()->id());
                    return back()->with('error', "Gagal memulihkan database: File backup mengandung perintah SQL yang tidak diizinkan ({$cmd}).");
                }
            }

            $previousEmail = auth()->user()?->email;

            // 1. Bersihkan seluruh tabel aktif & jalankan impor SQL sesuai driver database
            $driver = \Illuminate\Support\Facades\DB::connection()->getDriverName();
            if ($driver === 'sqlite') {
                $this->restoreToSqlite($sqlContent);
            } else {
                \Illuminate\Support\Facades\DB::statement("SET FOREIGN_KEY_CHECKS=0;");
                $existingTables = \Illuminate\Support\Facades\DB::select("SHOW TABLES");
                foreach ($existingTables as $tblObj) {
                    $tblName = array_values((array)$tblObj)[0];
                    \Illuminate\Support\Facades\DB::statement("DROP TABLE IF EXISTS `{$tblName}`;");
                }

                // 2. Jalankan impor SQL dari berkas backup
                \Illuminate\Support\Facades\DB::unprepared($sqlContent);
                \Illuminate\Support\Facades\DB::statement("SET FOREIGN_KEY_CHECKS=1;");
            }

            // 3. Reset koneksi PDO untuk membersihkan status multi-query buffer
            \Illuminate\Support\Facades\DB::purge();
            \Illuminate\Support\Facades\DB::reconnect();

            // 4. Jalankan migrasi tertunda jika backup berasal dari skema versi sebelumnya
            try {
                \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
            } catch (\Throwable $migEx) {
                Log::warning('Migrate warning post-restore: ' . $migEx->getMessage());
            }

            // 5. Bersihkan cache data aplikasi (jangan hapus route/view cache agar performa tetap cepat)
            try {
                \Illuminate\Support\Facades\Cache::flush();
            } catch (\Throwable $cEx) {
                Log::warning('Cache flush warning post-restore: ' . $cEx->getMessage());
            }

            // 6. Reload worker Octane jika berjalan di lingkungan Octane RoadRunner
            try {
                \Illuminate\Support\Facades\Artisan::call('octane:reload');
            } catch (\Throwable $octEx) {
                // Abaikan jika bukan lingkungan Octane
            }

            // 7. Sinkronkan ulang sesi user terhadap database yang baru dipulihkan (ID user bisa berbeda antar backup)
            $restoredUser = null;
            if ($previousEmail) {
                $restoredUser = \App\Models\User::where('email', $previousEmail)->first();
            }
            if (!$restoredUser) {
                $restoredUser = \App\Models\User::whereRaw('LOWER(level) = ?', ['super admin'])->first()
                             ?? \App\Models\User::whereRaw('LOWER(level) = ?', ['admin'])->first();
            }
            if ($restoredUser) {
                auth()->login($restoredUser);
            }
            $activeUser = $restoredUser ?? auth()->user();

            // 8. Selaraskan Konteks Sesi User ke Periode Aktif dan Kantor dari Data yang Baru Dipulihkan
            $activePeriode = \App\Models\MasterData\Periode::where('is_active', true)->first()
                          ?? \App\Models\MasterData\Periode::latest('id')->first();
            $defaultKantor = \App\Models\MasterData\Kantor::first();

            if ($activePeriode) {
                session(['periode_id' => $activePeriode->id]);
            }
            $isSuperAdmin = strtolower($activeUser?->level ?? '') === 'super admin';
            if ($isSuperAdmin) {
                session(['kantor_id' => 'all']);
            } elseif ($defaultKantor) {
                session(['kantor_id' => $activeUser?->kantor_id ?: $defaultKantor->id]);
            }

            // Hitung data siswa dan periode aktif untuk konfirmasi informatif
            $studentCount = \App\Models\Akademik\PesertaDidik::count();
            $periodeLabel = $activePeriode ? $activePeriode->tahun_periode : '-';

            Log::info("Restore DB sukses dilaksanakan oleh Super Admin ID " . auth()->id() . ": {$filename}");
            \App\Models\System\AuditLog::logSystemEvent('Restore Database', 'SystemBackup', ['status' => 'sebelum_restore'], ['filename' => $filename, 'status' => 'sukses_restore', 'periode' => $periodeLabel, 'siswa_count' => $studentCount]);

            return back()->with('success', "Database berhasil di-restore dari file: {$filename}. Konteks otomatis diselaraskan ke Periode '{$periodeLabel}' ({$studentCount} data siswa siap diakses).");

        } catch (\Exception $e) {
            Log::error('Restore Exception (Pure PHP): ' . $e->getMessage());
            return back()->with('error', 'Gagal memulihkan database: ' . $e->getMessage());
        }
    }

    /**
     * Download file backup
     */
    public function download(string $filename)
    {
        // Bypass WAF: Tambahkan .sql jika tidak ada di URL
        if (!str_ends_with(strtolower($filename), '.sql')) {
            $filename .= '.sql';
        }

        // Proteksi Directory Traversal & Batasan Ekstensi
        if (str_contains($filename, '/') || str_contains($filename, '\\') || !str_ends_with(strtolower($filename), '.sql')) {
            Log::warning("Percobaan serangan Directory Traversal pada Download DB: {$filename} oleh User ID " . auth()->id());
            abort(403, 'Akses tidak sah.');
        }

        $relativePath = "{$this->backupDir}/{$filename}";

        if (!\Illuminate\Support\Facades\Storage::exists($relativePath)) {
            return back()->with('error', 'File backup tidak ditemukan.');
        }

        Log::info("File backup diunduh oleh Super Admin ID " . auth()->id() . ": {$filename}");
        
        // Simpan log aktivitas langsung ke database tanpa menunggu app()->terminating
        // agar terhindar dari isu koneksi terputus saat streaming file besar.
        try {
            \App\Models\System\AuditLog::create([
                'user_id'        => auth()->id(),
                'event'          => 'Download Backup Database',
                'auditable_type' => 'SystemBackup',
                'auditable_id'   => 0,
                'url'            => request()->fullUrl(),
                'ip_address'     => request()->ip(),
                'user_agent'     => request()->userAgent(),
                'new_values'     => ['filename' => $filename]
            ]);
        } catch (\Throwable $e) {
            Log::error('Audit log write failed: ' . $e->getMessage());
        }

        return \Illuminate\Support\Facades\Storage::download($relativePath);
    }

    /**
     * Hapus file backup
     */
    public function destroy(string $filename)
    {
        Log::info("DEBUG: Entering destroy with filename: {$filename}");
        // Bypass WAF: Tambahkan .sql jika tidak ada di URL
        if (!str_ends_with(strtolower($filename), '.sql')) {
            $filename .= '.sql';
        }
        Log::info("DEBUG: After adding .sql: {$filename}");

        // Proteksi Directory Traversal & Batasan Ekstensi
        if (str_contains($filename, '/') || str_contains($filename, '\\') || !str_ends_with(strtolower($filename), '.sql')) {
            Log::warning("Percobaan serangan Directory Traversal pada Hapus DB: {$filename} oleh User ID " . auth()->id());
            if (request()->wantsJson() || request()->ajax()) return response()->json(['success' => false, 'message' => 'Akses tidak sah.'], 403);
            abort(403, 'Akses tidak sah.');
        }

        $path = "{$this->backupDir}/{$filename}";
        Log::info("DEBUG: Path to check: {$path}");

        if (!Storage::exists($path)) {
            Log::error("DEBUG: Storage::exists returned false for {$path}");
            if (request()->wantsJson() || request()->ajax()) return response()->json(['success' => false, 'message' => 'File backup tidak ditemukan.'], 404);
            return back()->with('error', 'File backup tidak ditemukan.');
        }

        Log::info("DEBUG: Storage::exists returned true. Deleting {$path}");
        Storage::delete($path);
        Log::info("Backup dihapus secara sah oleh Super Admin ID " . auth()->id() . ": {$filename}");
        \App\Models\System\AuditLog::logSystemEvent('Hapus Backup Database', 'SystemBackup', ['filename' => $filename], null);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['success' => true, 'message' => "Backup {$filename} berhasil dihapus."]);
        }
        return back()->with('success', "Backup {$filename} berhasil dihapus.");
    }

    /**
     * Hapus banyak file backup sekaligus
     */
    public function bulkDestroy(Request $request)
    {
        $filenames = $request->input('filenames', []);
        Log::info("DEBUG: Entering bulkDestroy with filenames:", $filenames);
        
        if (empty($filenames) || !is_array($filenames)) {
            Log::warning("DEBUG: bulkDestroy received empty or invalid filenames");
            if (request()->wantsJson() || request()->ajax()) {
                return response()->json(['success' => false, 'message' => 'Tidak ada file yang dipilih.']);
            }
            return back()->with('error', 'Tidak ada file yang dipilih.');
        }

        $deletedCount = 0;
        foreach ($filenames as $filename) {
            Log::info("DEBUG: bulkDestroy checking filename: {$filename}");
            
            // Bypass WAF: Tambahkan .sql jika tidak ada
            if (!str_ends_with(strtolower($filename), '.sql')) {
                $filename .= '.sql';
            }

            if (str_contains($filename, '/') || str_contains($filename, '\\') || !str_ends_with(strtolower($filename), '.sql')) {
                Log::warning("DEBUG: bulkDestroy skipped {$filename} due to validation");
                continue;
            }

            $path = "{$this->backupDir}/{$filename}";
            Log::info("DEBUG: bulkDestroy Path to check: {$path}");
            if (Storage::exists($path)) {
                Log::info("DEBUG: bulkDestroy Storage::exists true, deleting {$path}");
                Storage::delete($path);
                $deletedCount++;
                Log::info("Backup dihapus secara sah (Bulk) oleh Super Admin ID " . auth()->id() . ": {$filename}");
            }
        }
        
        if ($deletedCount > 0) {
            \App\Models\System\AuditLog::logSystemEvent('Hapus Massal Backup Database', 'SystemBackup', ['count' => $deletedCount], null);
        }

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true, 
                'message' => "Berhasil menghapus {$deletedCount} file backup."
            ]);
        }
        
        return back()->with('success', "Berhasil menghapus {$deletedCount} file backup.");
    }

    /**
     * Ambil daftar file backup dengan klasifikasi tipe
     */
    protected function getBackupList(): array
    {
        if (!Storage::exists($this->backupDir)) {
            return [];
        }

        $files = Storage::files($this->backupDir);
        $backups = [];

        foreach ($files as $file) {
            if (pathinfo($file, PATHINFO_EXTENSION) === 'sql' && Storage::exists($file)) {
                $filename = basename($file);
                
                $backups[] = (object) [
                    'filename'   => $filename,
                    'type'       => $this->classifyBackupType($filename),
                    'size'       => $this->formatFileSize(Storage::size($file)),
                    'size_bytes' => Storage::size($file),
                    'created_at' => date('Y-m-d H:i:s', Storage::lastModified($file)),
                ];
            }
        }

        // Urutkan: terbaru di atas
        usort($backups, fn($a, $b) => strcmp($b->created_at, $a->created_at));

        return $backups;
    }

    /**
     * Format ukuran file ke human readable
     */
    protected function formatFileSize(int $bytes): string
    {
        if ($bytes >= 1073741824) return number_format($bytes / 1073741824, 2) . ' GB';
        if ($bytes >= 1048576) return number_format($bytes / 1048576, 2) . ' MB';
        if ($bytes >= 1024) return number_format($bytes / 1024, 2) . ' KB';
        return $bytes . ' B';
    }

    /**
     * Determine the type of backup based on the filename prefix.
     */
    private function classifyBackupType(string $filename): string
    {
        if (str_starts_with($filename, 'backup_daily_')) return 'daily';
        if (str_starts_with($filename, 'backup_weekly_')) return 'weekly';
        if (str_starts_with($filename, 'backup_monthly_')) return 'monthly';
        return 'manual';
    }

    /**
     * Memulihkan dump SQL (format MySQL/SQLite) ke database SQLite aktif.
     */
    private function restoreToSqlite(string $sqlContent): void
    {
        \Illuminate\Support\Facades\DB::statement('PRAGMA foreign_keys = OFF;');

        $existingTables = \Illuminate\Support\Facades\DB::select(
            "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'"
        );
        foreach ($existingTables as $tblObj) {
            \Illuminate\Support\Facades\DB::statement('DROP TABLE IF EXISTS "' . $tblObj->name . '";');
        }

        $statements = $this->splitSqlStatements($sqlContent);
        foreach ($statements as $stmt) {
            $trimmed = ltrim($stmt);
            // Buang baris komentar di awal statement
            $trimmed = preg_replace('/^(--[^\r\n]*[\r\n]+)+/', '', $trimmed);
            $trimmed = trim($trimmed);
            if ($trimmed === '') {
                continue;
            }

            $upper = strtoupper($trimmed);
            if (
                str_starts_with($upper, 'SET ') ||
                str_starts_with($upper, 'LOCK TABLES') ||
                str_starts_with($upper, 'UNLOCK TABLES') ||
                str_starts_with($upper, 'START TRANSACTION') ||
                $upper === 'COMMIT' ||
                str_starts_with($upper, '/*!')
            ) {
                continue;
            }

            if (str_starts_with($upper, 'CREATE TABLE')) {
                $trimmed = $this->convertCreateTableMysqlToSqlite($trimmed);
            } elseif (str_starts_with($upper, 'INSERT INTO')) {
                $trimmed = $this->convertMysqlInsertsToSqlite($trimmed);
            }

            \Illuminate\Support\Facades\DB::unprepared($trimmed . ';');
        }

        \Illuminate\Support\Facades\DB::statement('PRAGMA foreign_keys = ON;');
    }

    /**
     * Memecah isi SQL menjadi daftar statement berdasarkan ';' di luar string literal.
     */
    private function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $inString = false;
        $len = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            if ($inString) {
                $current .= $ch;
                if ($ch === '\\' && $i + 1 < $len) {
                    $current .= $sql[++$i];
                } elseif ($ch === "'") {
                    if ($i + 1 < $len && $sql[$i + 1] === "'") {
                        $current .= $sql[++$i];
                    } else {
                        $inString = false;
                    }
                }
            } else {
                if ($ch === '-' && $i + 1 < $len && $sql[$i + 1] === '-') {
                    $nl = strpos($sql, "\n", $i);
                    $i = ($nl === false) ? $len - 1 : $nl;
                    continue;
                }
                if ($ch === "'") {
                    $inString = true;
                    $current .= $ch;
                } elseif ($ch === ';') {
                    if (trim($current) !== '') {
                        $statements[] = $current;
                    }
                    $current = '';
                } else {
                    $current .= $ch;
                }
            }
        }
        if (trim($current) !== '') {
            $statements[] = $current;
        }
        return $statements;
    }

    /**
     * Mengubah sintaks CREATE TABLE MySQL ke format yang valid di SQLite.
     */
    private function convertCreateTableMysqlToSqlite(string $stmt): string
    {
        // Hapus opsi tabel di akhir: ) ENGINE=InnoDB ...
        $stmt = preg_replace('/\)\s*ENGINE=.*$/is', ')', $stmt);

        $hasAutoInc = (bool) preg_match('/\bAUTO_INCREMENT\b/i', $stmt);

        // Bersihkan atribut khusus MySQL
        $stmt = preg_replace('/\bCHARACTER\s+SET\s+[a-zA-Z0-9_]+/i', '', $stmt);
        $stmt = preg_replace('/\bCOLLATE\s+[a-zA-Z0-9_]+/i', '', $stmt);
        $stmt = preg_replace('/\bON\s+UPDATE\s+CURRENT_TIMESTAMP(\(\))?/i', '', $stmt);
        $stmt = preg_replace('/\bCOMMENT\s+\'(?:\\\\\'|\'\'|[^\'])*\'/i', '', $stmt);
        $stmt = preg_replace('/\bunsigned\b/i', '', $stmt);
        $stmt = preg_replace('/\bUSING\s+(BTREE|HASH)\b/i', '', $stmt);

        // Konversi tipe data MySQL -> SQLite
        $stmt = preg_replace('/\benum\s*\([^)]+\)/i', 'TEXT', $stmt);
        $stmt = preg_replace('/\b(tinyint|smallint|mediumint|int|bigint)(\(\d+\))?/i', 'INTEGER', $stmt);
        $stmt = preg_replace('/\b(longtext|mediumtext|tinytext|text)\b/i', 'TEXT', $stmt);
        $stmt = preg_replace('/\b(varchar|char)\(\d+\)/i', 'TEXT', $stmt);
        $stmt = preg_replace('/\b(decimal|numeric)\([^)]+\)/i', 'NUMERIC', $stmt);
        $stmt = preg_replace('/\b(double|float)\b/i', 'REAL', $stmt);
        $stmt = preg_replace('/\b(datetime|timestamp|date|time)\b/i', 'TEXT', $stmt);
        $stmt = preg_replace('/\b(longblob|mediumblob|tinyblob|blob)\b/i', 'BLOB', $stmt);

        if ($hasAutoInc) {
            $stmt = preg_replace('/\bNOT\s+NULL\s+AUTO_INCREMENT\b/i', 'PRIMARY KEY AUTOINCREMENT', $stmt);
            $stmt = preg_replace('/\bAUTO_INCREMENT\b/i', 'PRIMARY KEY AUTOINCREMENT', $stmt);
        }

        // Proses baris demi baris untuk menghapus KEY/INDEX MySQL dan PRIMARY KEY ganda
        $lines = preg_split('/\r?\n/', $stmt);
        $outLines = [];
        foreach ($lines as $line) {
            $t = trim($line);
            if ($hasAutoInc && preg_match('/^PRIMARY\s+KEY\s*\(/i', $t)) {
                continue;
            }
            if (preg_match('/^(KEY|FULLTEXT\s+KEY|SPATIAL\s+KEY|INDEX)\s+`[^`]+`\s*\(/i', $t)) {
                continue;
            }
            if (preg_match('/^UNIQUE\s+KEY\s+`[^`]+`\s*(\([^)]+\))/i', $t, $m)) {
                $comma = str_ends_with($t, ',') ? ',' : '';
                $outLines[] = '  UNIQUE ' . $m[1] . $comma;
                continue;
            }
            $outLines[] = $line;
        }
        $result = implode("\n", $outLines);
        // Bersihkan koma menggantung sebelum ')'
        $result = preg_replace('/,(\s*\))/', '$1', $result);
        return $result;
    }

    /**
     * Mengubah escape backslash MySQL (\', \", \\, \n, \r, \t) di INSERT INTO menjadi standar SQLite.
     */
    private function convertMysqlInsertsToSqlite(string $stmt): string
    {
        $out = '';
        $inString = false;
        $len = strlen($stmt);

        for ($i = 0; $i < $len; $i++) {
            $ch = $stmt[$i];
            if (!$inString) {
                $out .= $ch;
                if ($ch === "'") {
                    $inString = true;
                }
            } else {
                if ($ch === '\\' && $i + 1 < $len) {
                    $next = $stmt[++$i];
                    $out .= match ($next) {
                        "'"     => "''",
                        '"'     => '"',
                        '\\'    => '\\',
                        'n'     => "\n",
                        'r'     => "\r",
                        't'     => "\t",
                        '0'     => '',
                        default => $next,
                    };
                } elseif ($ch === "'") {
                    $out .= "'";
                    if ($i + 1 < $len && $stmt[$i + 1] === "'") {
                        $out .= $stmt[++$i];
                    } else {
                        $inString = false;
                    }
                } else {
                    $out .= $ch;
                }
            }
        }

        return $out;
    }
}

