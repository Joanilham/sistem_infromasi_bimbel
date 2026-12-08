<?php

namespace App\Observers;

use App\Models\Keuangan\TransaksiPembayaran;
use Illuminate\Support\Facades\Log;

/**
 * Observer: TransaksiPembayaranObserver
 *
 * Audit log untuk semua operasi transaksi pembayaran.
 * Log disimpan ke storage/logs/audit.log dalam format JSON terstruktur.
 */
class TransaksiPembayaranObserver
{
    /**
     * Handle the TransaksiPembayaran "created" event.
     */
    public function created(TransaksiPembayaran $transaksi): void
    {
        $this->logAudit('created', $transaksi, [
            'pembayaran_siswa_id' => $transaksi->pembayaran_siswa_id,
            'nominal' => $transaksi->nominal,
            'tipe_pembayaran' => $transaksi->tipe_pembayaran,
            'no_kwitansi' => $transaksi->no_kwitansi,
            'status' => $transaksi->status,
            'user_id' => $transaksi->user_id,
            'bank_tujuan_id' => $transaksi->bank_tujuan_id,
        ]);
    }

    /**
     * Handle the TransaksiPembayaran "updated" event.
     */
    public function updated(TransaksiPembayaran $transaksi): void
    {
        // Ambil perubahan atribut
        $changes = $transaksi->getChanges();
        $original = $transaksi->getOriginal();

        // Filter hanya atribut penting
        $importantAttributes = [
            'nominal',
            'status',
            'tipe_pembayaran',
            'no_kwitansi',
            'alasan_penolakan',
            'bukti_pembayaran',
        ];

        $changedImportant = array_intersect_key($changes, array_flip($importantAttributes));

        if (!empty($changedImportant)) {
            $this->logAudit('updated', $transaksi, [
                'changes' => $changedImportant,
                'original' => array_intersect_key($original, array_flip($importantAttributes)),
            ]);
        }
    }

    /**
     * Handle the TransaksiPembayaran "deleted" event.
     */
    public function deleted(TransaksiPembayaran $transaksi): void
    {
        $this->logAudit('deleted', $transaksi, [
            'nominal' => $transaksi->nominal,
            'no_kwitansi' => $transaksi->no_kwitansi,
            'status' => $transaksi->status,
        ]);
    }

    /**
     * Handle the TransaksiPembayaran "restored" event.
     */
    public function restored(TransaksiPembayaran $transaksi): void
    {
        $this->logAudit('restored', $transaksi, [
            'nominal' => $transaksi->nominal,
            'no_kwitansi' => $transaksi->no_kwitansi,
            'status' => $transaksi->status,
        ]);
    }

    /**
     * Handle the TransaksiPembayaran "force deleted" event.
     */
    public function forceDeleted(TransaksiPembayaran $transaksi): void
    {
        $this->logAudit('force_deleted', $transaksi, [
            'nominal' => $transaksi->nominal,
            'no_kwitansi' => $transaksi->no_kwitansi,
            'status' => $transaksi->status,
        ]);
    }

    /**
     * Log audit trail ke file JSON terstruktur.
     */
    protected function logAudit(string $action, TransaksiPembayaran $transaksi, array $data): void
    {
        $auditData = [
            'timestamp' => now()->toIso8601String(),
            'action' => $action,
            'model' => 'TransaksiPembayaran',
            'model_id' => $transaksi->id,
            'user_id' => auth()->id(),
            'user_name' => auth()->user()?->name ?? 'System',
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'installation_id' => \App\Support\Security\PlatformIntegrity::getInstallationId(),
            'data' => $data,
        ];

        // Log ke channel audit (storage/logs/audit.log)
        Log::channel('audit')->info('Payment Transaction Audit', $auditData);
    }
}
