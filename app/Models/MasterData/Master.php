<?php

namespace App\Models\MasterData;
use App\Models\MasterData\Master;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $nama_lembaga
 * @property string|null $alamat_lembaga
 * @property string|null $wa_url
 * @property string|null $instance_id
 * @property string|null $wa_token
 * @property string|null $api_key
 * @property string|null $_api_key
 * @property string|null $logo
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
use App\Traits\Auditable;

class Master extends Model
{
    use Auditable;

    protected $fillable = [
        'nama_lembaga',
        'alamat_lembaga',
        'email_kontak',
        'telepon_kantor',
        'jam_layanan',
        'wa_url',
        'instance_id',
        'wa_token',
        'api_key',
        'logo',
        'hero_title',
        'hero_subtitle',
        'hero_image',
        'hero_image_2',
        'hero_image_3',
        'hero_images',
        'hero_overlay_opacity',
        'tentang_kami',
        'wa_number',
        'wa_widget_status',
        'wa_widget_message',
        'instagram_url',
        'landing_sections_visibility',
        'stats_siswa',
        'stats_tutor',
        'stats_modul',
        'stats_kepuasan',
        'dp_persen_minimal', 
        'hero_cta_text',
        'hero_cta_link',
        'about_us',
        'facebook_url',
        'youtube_url',
        'tiktok_url',
        'whatsapp_number',
        'mail_host',
        'mail_port',
        'mail_username',
        'mail_password',
        'mail_encryption',
        'mail_from_address',
        'mail_from_name',
        'cloud_backup_provider',
        'gdrive_client_id',
        'gdrive_client_secret',
        'gdrive_refresh_token',
        'gdrive_folder_id',
    ];

    protected $casts = [
        'landing_sections_visibility' => 'array',
        'hero_images'                 => 'array',
        'wa_token'                    => 'encrypted',
        'api_key'                     => 'encrypted',
        'mail_password'               => 'encrypted',
        'gdrive_client_secret'        => 'encrypted',
        'gdrive_refresh_token'        => 'encrypted',
    ];

    /**
     * Dekripsi aman untuk kolom terenkripsi agar /master tidak crash jika APP_KEY berbeda (misal pasca-restore).
     */
    public function fromEncryptedString($value)
    {
        try {
            return parent::fromEncryptedString($value);
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            return null;
        }
    }

    /**
     * Dapatkan URL logo instansi (mitra).
     * Jika mitra telah mengunggah logo ke storage dan filenya ada, tampilkan logo mitra.
     * Jika tidak ada, otomatis fallback ke logo bawaan aplikasi (SIBIMBEL).
     */
    public function getLogoUrlAttribute(): string
    {
        if (!empty($this->logo) && \Illuminate\Support\Facades\Storage::disk('public')->exists($this->logo)) {
            $v = $this->updated_at ? $this->updated_at->timestamp : '1';
            return \Illuminate\Support\Facades\Storage::url($this->logo) . '?v=' . $v;
        }

        $path = public_path('images/sibimbel-logo.png');
        $v = file_exists($path) ? filemtime($path) : '2';
        return asset('images/sibimbel-logo.png') . '?v=' . $v;
    }

    /**
     * Dapatkan URL foto slide hero 1 (dengan verifikasi fisik & fallback aman).
     */
    public function getHeroImageUrlAttribute(): string
    {
        if (!empty($this->hero_image) && \Illuminate\Support\Facades\Storage::disk('public')->exists($this->hero_image)) {
            return \Illuminate\Support\Facades\Storage::url($this->hero_image);
        }
        return asset('images/hero-slide-1.png');
    }

    /**
     * Dapatkan URL foto slide hero 2 (dengan verifikasi fisik & fallback aman).
     */
    public function getHeroImage2UrlAttribute(): string
    {
        if (!empty($this->hero_image_2) && \Illuminate\Support\Facades\Storage::disk('public')->exists($this->hero_image_2)) {
            return \Illuminate\Support\Facades\Storage::url($this->hero_image_2);
        }
        return asset('images/hero-slide-2.png');
    }

    /**
     * Dapatkan URL foto slide hero 3 (dengan verifikasi fisik & fallback aman).
     */
    public function getHeroImage3UrlAttribute(): string
    {
        if (!empty($this->hero_image_3) && \Illuminate\Support\Facades\Storage::disk('public')->exists($this->hero_image_3)) {
            return \Illuminate\Support\Facades\Storage::url($this->hero_image_3);
        }
        return asset('images/hero-slide-3.png');
    }

    /**
     * Cek apakah instansi/mitra telah mengunggah logo kustom.
     */
    public function hasCustomLogo(): bool
    {
        return !empty($this->logo) && \Illuminate\Support\Facades\Storage::disk('public')->exists($this->logo);
    }
}


