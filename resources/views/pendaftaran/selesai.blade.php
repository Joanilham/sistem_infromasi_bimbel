@extends('layouts.pendaftaran')
@php $isCek = request()->routeIs('daftar.cek-status'); @endphp
@section('title', $isCek ? 'Cek Status Pendaftaran' : 'Pendaftaran Selesai')
@if($isCek && $pendaftaran)
    @section('step1_class', 'done')
    @section('line1_class', 'done')
    @section('step2_class', 'done')
    @section('line2_class', 'done')
    @section('step3_class', 'done')
    @section('line3_class', 'done')
    @section('step4_class', 'done')
@endif

@section('content')
@php
    $masterWa  = \App\Models\MasterData\Master::first()?->wa_number ?? '6281234567890';
    $waDigits  = preg_replace('/[^0-9]/', '', $masterWa);
    $pembayaran = $pendaftaran?->pembayaran;
@endphp

@if(!$pendaftaran)
<div class="bd-grid">
    @include('pendaftaran.partials.aside', [
        'step'  => 4,
        'title' => 'Cek status pendaftaran Anda.',
        'lead'  => 'Masukkan email dan kode pendaftaran untuk melihat status verifikasi serta nota pembayaran.',
        'points' => [
            'Kode pendaftaran ditampilkan setelah pendaftaran dikirim.',
            'Status diperbarui setelah admin memverifikasi data.',
            'Butuh bantuan? Hubungi admin lewat WhatsApp.',
        ],
    ])

    <div class="bd-col">
        <div class="bd-card">
            <div class="bd-card-head">
                <h2>Cek Status Pendaftaran</h2>
                <p>Gunakan email yang didaftarkan beserta kode pendaftaran Anda.</p>
            </div>

            @include('pendaftaran.partials.errors')

            <form method="POST" action="{{ route('daftar.cek-status') }}">
                @csrf
                <div class="bd-form-grid">
                    <div class="bd-col-full">
                        <label class="bd-label" for="email">Email Pendaftar <span class="bd-req">*</span></label>
                        <input type="email" name="email" id="email" class="bd-control @error('email') is-invalid @enderror"
                               value="{{ old('email') }}" autocomplete="email" required>
                        @error('email')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="bd-col-full">
                        <label class="bd-label" for="kode">Kode Pendaftaran <span class="bd-req">*</span></label>
                        <input type="number" name="kode" id="kode" inputmode="numeric" class="bd-control @error('kode') is-invalid @enderror"
                               value="{{ old('kode') }}" placeholder="cth. 1234" required>
                        @error('kode')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>
                </div>

                <div class="bd-actions">
                    <a href="{{ route('welcome') }}" class="bd-btn bd-btn-secondary">Kembali</a>
                    <button type="submit" class="bd-btn bd-btn-primary">Lihat Status</button>
                </div>
            </form>
        </div>
    </div>
</div>
@else
<div class="bd-success">
    <div class="bd-success-icon">
        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
    </div>
    <h1>{{ $isCek ? 'Status Pendaftaran' : 'Pendaftaran Berhasil Dikirim' }}</h1>
    <p class="bd-success-lead">
        Terima kasih! Pendaftaran Anda telah kami terima. Akun Anda saat ini belum diverifikasi oleh Admin.
        Mohon tunggu proses verifikasi data dan bukti pembayaran. Jika tak kunjung diverifikasi, hubungi Admin Pusat melalui WhatsApp.
    </p>

    <div class="bd-nota">
        <div class="bd-nota-head">
            <h3>Nota Pendaftaran</h3>
            <span class="bd-badge">#{{ $pendaftaran->id }}</span>
        </div>
        <div class="bd-nota-body">
            <div>
                <span>Nama Pendaftar</span>
                <span>{{ $pendaftaran->nama_lengkap }}</span>
            </div>
            <div>
                <span>Paket Bimbingan</span>
                <span>{{ $pendaftaran->paketBimbingan?->nama_paket ?? '-' }}</span>
            </div>
            <div>
                <span>Status Pendaftaran</span>
                <span>{{ ucfirst($pendaftaran->status) }}</span>
            </div>
            @if($pembayaran)
            <div>
                <span>Metode Pembayaran</span>
                <span>{{ $pembayaran->metode_pembayaran }}</span>
            </div>
            <div>
                <span>Status Pembayaran</span>
                <span>{{ ucfirst($pembayaran->status) }}</span>
            </div>
            <div class="bd-nota-total">
                <span>Total Dibayar</span>
                <span>Rp {{ number_format($pembayaran->jumlah, 0, ',', '.') }}</span>
            </div>
            @endif
        </div>
    </div>

    <a href="https://wa.me/{{ $waDigits }}?text={{ urlencode('Halo Admin, saya ingin menanyakan status pendaftaran dengan kode #'.$pendaftaran->id.' atas nama '.$pendaftaran->nama_lengkap.'.') }}"
       target="_blank" rel="noopener" class="bd-wa" style="margin-top:1.5rem;">
        <svg fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
        Hubungi Admin
    </a>

    <ul class="bd-next">
        <li>
            <span class="bd-next-dot">1</span>
            <span class="bd-next-text"><strong>Verifikasi Data</strong>Admin akan memeriksa data dan bukti pembayaran Anda.</span>
        </li>
        <li>
            <span class="bd-next-dot">2</span>
            <span class="bd-next-text"><strong>Konfirmasi via WhatsApp</strong>Kami akan menghubungi Anda jika ada informasi tambahan.</span>
        </li>
        <li>
            <span class="bd-next-dot">3</span>
            <span class="bd-next-text"><strong>Aktivasi Akun</strong>Setelah terverifikasi, akun Anda diaktifkan dan bisa digunakan.</span>
        </li>
    </ul>

    <div class="bd-end-actions">
        <a href="{{ route('welcome') }}" class="bd-btn bd-btn-secondary">Kembali ke Beranda</a>
        <a href="{{ route('login') }}" class="bd-btn bd-btn-primary">Login ke Akun</a>
    </div>
</div>
@endif
@endsection
