@extends('layouts.pendaftaran')
@section('title', 'Langkah 1 - Buat Akun')
@section('step1_class', 'active')

@section('content')
<div class="bd-grid">
    @include('pendaftaran.partials.aside', [
        'step' => 1,
        'title' => 'Mulai perjalanan belajarmu.',
        'lead' => 'Buat akun siswa dengan memilih kantor cabang tujuan, lalu lengkapi data diri dan pembayaran pada langkah berikutnya.',
        'points' => [
            'Akun diverifikasi admin setelah pembayaran.',
            'Data yang salah isi menjadi tanggung jawab pendaftar.',
            'Butuh bantuan? Hubungi sekretariat pada jam layanan.',
        ],
    ])

    <div class="bd-col">
        <div class="bd-card">
            <div class="bd-card-head">
                <h2>Buat Akun Siswa</h2>
                <p>Masukkan email, kata sandi, dan pilih kantor/cabang tujuan pendaftaran.</p>
            </div>

            @include('pendaftaran.partials.errors')

            <form method="POST" action="{{ route('daftar.step1.store') }}">
                @csrf

                <p class="bd-section-label">Kantor / Cabang Tujuan</p>
                <div class="bd-form-grid">
                    <div class="bd-col-full">
                        <label class="bd-label" for="kantor_id">Kantor / Cabang <span class="bd-req">*</span></label>
                        <select name="kantor_id" id="kantor_id" class="bd-control @error('kantor_id') is-invalid @enderror" required>
                            <option value="">— Pilih Kantor / Cabang —</option>
                            @foreach($kantors as $kantor)
                            <option value="{{ $kantor->id }}" {{ old('kantor_id', Session::get('daftar_kantor_id')) == $kantor->id ? 'selected' : '' }}>
                                {{ $kantor->nama_kantor }}@if($kantor->alamat) – {{ Str::limit($kantor->alamat, 40) }}@endif
                            </option>
                            @endforeach
                        </select>
                        @error('kantor_id')<span class="bd-error">{{ $message }}</span>@enderror
                        @if($kantors->isEmpty())
                        <span class="bd-error">Belum ada kantor tersedia. Hubungi administrator.</span>
                        @endif
                    </div>
                </div>

                <p class="bd-section-label" style="margin-top:2rem;">Data Akun</p>
                <div class="bd-form-grid">
                    <div class="bd-col-full">
                        <label class="bd-label" for="email">Email <span class="bd-req">*</span></label>
                        <input type="email" name="email" id="email" class="bd-control @error('email') is-invalid @enderror" value="{{ old('email', Session::get('daftar_email')) }}" placeholder="contoh: siswa@gmail.com" autocomplete="email" required>
                        <div class="bd-hint">
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            Pastikan email aktif untuk verifikasi dan reset password.
                        </div>
                        @error('email')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="bd-col-full">
                        <label class="bd-label" for="reg-password">Password <span class="bd-req">*</span></label>
                        <input type="password" name="password" id="reg-password" class="bd-control @error('password') is-invalid @enderror" placeholder="Minimal 8 karakter (Huruf besar, kecil, angka, simbol)" autocomplete="new-password" required>
                        <div class="bd-strength"><div id="pw-fill" class="bd-strength-fill"></div></div>
                        <div id="pw-text" class="bd-strength-label">Kekuatan Sandi</div>
                        @error('password')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="bd-col-full">
                        <label class="bd-label" for="reg-password-confirm">Konfirmasi Password <span class="bd-req">*</span></label>
                        <input type="password" name="password_confirmation" id="reg-password-confirm" class="bd-control" placeholder="Ulangi password" autocomplete="new-password" required>
                    </div>

                    <div class="bd-col-full">
                        <label class="bd-check" for="show-passwords">
                            <input type="checkbox" id="show-passwords" data-no-autosave>
                            Tampilkan kata sandi
                        </label>
                    </div>
                </div>

                <div class="bd-actions">
                    <a href="{{ route('welcome') }}" class="bd-btn bd-btn-secondary">Kembali</a>
                    <button type="submit" class="bd-btn bd-btn-primary" @if($kantors->isEmpty()) disabled @endif>Lanjut ke Data Diri</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var pwInput = document.getElementById('reg-password');
        var pwFill = document.getElementById('pw-fill');
        var pwText = document.getElementById('pw-text');
        var toggle = document.getElementById('show-passwords');
        var confirm = document.getElementById('reg-password-confirm');
        if (!pwInput) return;

        pwInput.addEventListener('input', function () {
            var val = this.value, score = 0;
            if (val.length >= 8) score++;
            if (/[A-Z]/.test(val)) score++;
            if (/[a-z]/.test(val)) score++;
            if (/[0-9]/.test(val)) score++;
            if (/[^A-Za-z0-9]/.test(val)) score++;

            pwFill.style.width = (score / 5) * 100 + '%';

            if (val.length === 0) {
                pwFill.style.background = 'transparent';
                pwText.textContent = 'Kekuatan Sandi';
                pwText.style.color = 'var(--bd-muted-2)';
            } else if (score <= 2) {
                pwFill.style.background = 'var(--bd-danger)';
                pwText.textContent = 'Lemah (Gunakan huruf, angka & simbol)';
                pwText.style.color = 'var(--bd-danger)';
            } else if (score <= 4) {
                pwFill.style.background = 'var(--bd-warning)';
                pwText.textContent = 'Sedang (Tambahkan simbol/angka)';
                pwText.style.color = 'var(--bd-warning)';
            } else {
                pwFill.style.background = 'var(--bd-success)';
                pwText.textContent = 'Sangat Kuat';
                pwText.style.color = 'var(--bd-success)';
            }
        });

        toggle.addEventListener('change', function () {
            var type = this.checked ? 'text' : 'password';
            pwInput.type = type;
            confirm.type = type;
        });
    });
</script>
