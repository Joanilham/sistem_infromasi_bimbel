@extends('layouts.pendaftaran')
@section('title', 'Langkah 2 - Data Diri')
@section('step1_class', 'done')
@section('line1_class', 'done')
@section('step2_class', 'active')

@section('extra_style')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/intl-tel-input@23.0.4/build/css/intlTelInput.css">
<style>
    .iti { width: 100%; }
    .iti .iti__tel-input { width: 100%; }
</style>
@endsection

@section('content')
@php
    $sessData = Session::get('daftar_data', []);
    $val = fn ($key, $default = '') => old($key, $sessData[$key] ?? $default);

    $sumberList = ['Brosur', 'Instagram', 'Facebook', 'Tiktok', 'Teman/Keluarga', 'Guru/Sekolah', 'Website/Internet', 'Spanduk/Banner'];
    $currentSumber = $val('informasi_dari');
    $isLainnya = $currentSumber !== '' && $currentSumber !== null && !in_array($currentSumber, $sumberList);
    $selectValue = $isLainnya ? 'Lainnya' : $currentSumber;
@endphp

<div class="bd-grid">
    @include('pendaftaran.partials.aside', [
        'step' => 2,
        'title' => 'Kenali dirimu, kenali potensimu.',
        'lead' => 'Data ini dipakai untuk administrasi akademik, penempatan kelas, dan komunikasi wali murid.',
        'points' => [
            'Isi sesuai dokumen resmi (KK / akta / NISN).',
            'NISN wajib 10 digit angka.',
            'Wajib mengisi minimal salah satu orang tua/wali.',
        ],
    ])

    <div class="bd-col">
        <div class="bd-card">
            <div class="bd-card-head">
                <h2>Data Diri Siswa</h2>
                <p>Lengkapi data diri dengan benar sesuai dokumen resmi.</p>
            </div>

            @include('pendaftaran.partials.errors')

            <form method="POST" action="{{ route('daftar.step2.store') }}">
                @csrf

                {{-- DATA PRIBADI --}}
                <p class="bd-section-label">Data Pribadi</p>
                <div class="bd-form-grid">
                    <div class="bd-col-full">
                        <label class="bd-label" for="nama_lengkap">Nama Lengkap <span class="bd-req">*</span></label>
                        <input type="text" name="nama_lengkap" id="nama_lengkap" class="bd-control @error('nama_lengkap') is-invalid @enderror" value="{{ $val('nama_lengkap') }}" placeholder="Nama lengkap siswa" required>
                        @error('nama_lengkap')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="bd-col-full">
                        <label class="bd-label" for="nisn">No. Induk Siswa Nasional (NISN) <span class="bd-req">*</span></label>
                        <input type="text" name="nisn" id="nisn" class="bd-control @error('nisn') is-invalid @enderror" value="{{ $val('nisn') }}" placeholder="10 digit NISN resmi siswa"
                            inputmode="numeric" maxlength="10" pattern="[0-9]{10}" title="NISN wajib 10 digit angka" required>
                        @error('nisn')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>

                    <div>
                        <label class="bd-label" for="jenis_kelamin">Jenis Kelamin <span class="bd-req">*</span></label>
                        <select name="jenis_kelamin" id="jenis_kelamin" class="bd-control @error('jenis_kelamin') is-invalid @enderror" required>
                            <option value="">— Pilih —</option>
                            <option value="L" {{ $val('jenis_kelamin') == 'L' ? 'selected' : '' }}>Laki-laki</option>
                            <option value="P" {{ $val('jenis_kelamin') == 'P' ? 'selected' : '' }}>Perempuan</option>
                        </select>
                        @error('jenis_kelamin')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>

                    <div>
                        <label class="bd-label" for="agama">Agama</label>
                        <select name="agama" id="agama" class="bd-control">
                            <option value="">— Pilih Agama —</option>
                            @foreach(['Islam','Kristen','Katolik','Hindu','Buddha','Konghucu'] as $ag)
                            <option value="{{ $ag }}" {{ $val('agama') == $ag ? 'selected' : '' }}>{{ $ag }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="bd-label" for="tempat_lahir">Tempat Lahir</label>
                        <input type="text" name="tempat_lahir" id="tempat_lahir" class="bd-control" value="{{ $val('tempat_lahir') }}" placeholder="Kota tempat lahir">
                    </div>

                    <div>
                        <label class="bd-label" for="tanggal_lahir">Tanggal Lahir</label>
                        <input type="date" name="tanggal_lahir" id="tanggal_lahir" class="bd-control" value="{{ $val('tanggal_lahir') }}">
                    </div>

                    <div class="bd-col-full">
                        <label class="bd-label" for="no_telepon">No. Telepon / WhatsApp <span class="bd-req">*</span></label>
                        <input type="tel" name="no_telepon" id="no_telepon" class="bd-control @error('no_telepon') is-invalid @enderror" value="{{ $val('no_telepon') }}" maxlength="15" autocomplete="tel" required>
                        @error('no_telepon')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="bd-col-full">
                        <label class="bd-label" for="alamat_lengkap">Alamat Lengkap <span class="bd-req">*</span></label>
                        <textarea name="alamat_lengkap" id="alamat_lengkap" class="bd-control @error('alamat_lengkap') is-invalid @enderror" placeholder="Alamat rumah lengkap" required>{{ $val('alamat_lengkap') }}</textarea>
                        @error('alamat_lengkap')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>
                </div>

                {{-- DATA AKADEMIK --}}
                <p class="bd-section-label" style="margin-top:2rem;">Data Akademik</p>
                <div class="bd-form-grid">
                    <div class="bd-col-full">
                        <label class="bd-label" for="asal_sekolah">Asal Sekolah <span class="bd-req">*</span></label>
                        <input type="text" name="asal_sekolah" id="asal_sekolah" class="bd-control @error('asal_sekolah') is-invalid @enderror" value="{{ $val('asal_sekolah') }}" placeholder="Nama sekolah asal" required>
                        @error('asal_sekolah')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="bd-col-full">
                        <label class="bd-label" for="informasi_dari_select">Memperoleh Informasi Dari</label>
                        <select id="informasi_dari_select" name="{{ $isLainnya ? '' : 'informasi_dari' }}" class="bd-control no-tomselect" onchange="toggleInformasiLainnya(this)">
                            <option value="">— Pilih Sumber Informasi —</option>
                            @foreach($sumberList as $sumber)
                                <option value="{{ $sumber }}" {{ $selectValue == $sumber ? 'selected' : '' }}>{{ $sumber }}</option>
                            @endforeach
                            <option value="Lainnya" {{ $selectValue == 'Lainnya' ? 'selected' : '' }}>Lainnya</option>
                        </select>
                        <div id="informasi_dari_lainnya_container" style="display: {{ $isLainnya ? 'block' : 'none' }}; margin-top: 0.625rem;">
                            <input type="text" id="informasi_dari_input" name="{{ $isLainnya ? 'informasi_dari' : '' }}" class="bd-control" value="{{ $isLainnya ? $currentSumber : '' }}" placeholder="Tuliskan sumber informasi...">
                        </div>
                    </div>
                </div>

                {{-- DATA ORANG TUA --}}
                <p class="bd-section-label" style="margin-top:2rem;">Data Orang Tua / Wali</p>
                <div class="bd-note bd-alert-info" style="border-radius: var(--bd-radius); border: 1px solid #F5C6B8;">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>
                    <div>Wajib mengisi minimal data <strong>salah satu</strong> orang tua/wali (Nama + No. Telepon).</div>
                </div>

                <div class="bd-form-grid">
                    <div>
                        <label class="bd-label" for="nama_ayah">Nama Ayah <span class="bd-req">*</span></label>
                        <input type="text" name="nama_ayah" id="nama_ayah" class="bd-control @error('nama_ayah') is-invalid @enderror" value="{{ $val('nama_ayah') }}" placeholder="Nama lengkap ayah">
                        @error('nama_ayah')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label class="bd-label" for="pekerjaan_ayah">Pekerjaan Ayah</label>
                        <input type="text" name="pekerjaan_ayah" id="pekerjaan_ayah" class="bd-control" value="{{ $val('pekerjaan_ayah') }}">
                    </div>
                    <div>
                        <label class="bd-label" for="no_telepon_ayah">No. Telepon Ayah <span class="bd-req">*</span></label>
                        <input type="tel" name="no_telepon_ayah" id="no_telepon_ayah" class="bd-control @error('no_telepon_ayah') is-invalid @enderror" value="{{ $val('no_telepon_ayah') }}" maxlength="15">
                        @error('no_telepon_ayah')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label class="bd-label" for="nama_ibu">Nama Ibu <span class="bd-req">*</span></label>
                        <input type="text" name="nama_ibu" id="nama_ibu" class="bd-control @error('nama_ibu') is-invalid @enderror" value="{{ $val('nama_ibu') }}" placeholder="Nama lengkap ibu">
                        @error('nama_ibu')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label class="bd-label" for="pekerjaan_ibu">Pekerjaan Ibu</label>
                        <input type="text" name="pekerjaan_ibu" id="pekerjaan_ibu" class="bd-control" value="{{ $val('pekerjaan_ibu') }}">
                    </div>
                    <div>
                        <label class="bd-label" for="no_telepon_ibu">No. Telepon Ibu <span class="bd-req">*</span></label>
                        <input type="tel" name="no_telepon_ibu" id="no_telepon_ibu" class="bd-control @error('no_telepon_ibu') is-invalid @enderror" value="{{ $val('no_telepon_ibu') }}" maxlength="15">
                        @error('no_telepon_ibu')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>
                </div>

                <div class="bd-actions">
                    <a href="{{ route('daftar.step1') }}" class="bd-btn bd-btn-secondary">Kembali</a>
                    <button type="submit" class="bd-btn bd-btn-primary">Lanjut ke Pembayaran</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

<script src="https://cdn.jsdelivr.net/npm/intl-tel-input@23.0.4/build/js/intlTelInput.min.js"></script>
<script>
window.toggleInformasiLainnya = function (selectEl) {
    var container = document.getElementById('informasi_dari_lainnya_container');
    var input = document.getElementById('informasi_dari_input');
    if (selectEl.value === 'Lainnya') {
        container.style.display = 'block';
        input.setAttribute('name', 'informasi_dari');
        selectEl.removeAttribute('name');
        input.focus();
    } else {
        container.style.display = 'none';
        input.removeAttribute('name');
        selectEl.setAttribute('name', 'informasi_dari');
    }
};

document.addEventListener('DOMContentLoaded', function () {
    var nisn = document.getElementById('nisn');
    if (nisn) nisn.addEventListener('input', function () { this.value = this.value.replace(/[^0-9]/g, ''); });

    if (typeof window.intlTelInput !== 'function') return;

    var itiInstances = [];
    ['no_telepon', 'no_telepon_ayah', 'no_telepon_ibu'].forEach(function (id) {
        var input = document.getElementById(id);
        if (!input) return;

        var iti = window.intlTelInput(input, {
            initialCountry: 'id',
            preferredCountries: ['id', 'my', 'sg', 'au'],
            utilsScript: 'https://cdn.jsdelivr.net/npm/intl-tel-input@23.0.4/build/js/utils.js',
            showSelectedDialCode: true,
            countrySearch: true,
            strictMode: false
        });
        itiInstances.push({ input: input, iti: iti });

        input.addEventListener('input', function () {
            this.value = this.value.replace(/[^0-9\-\s+]/g, '');
        });

        if (input.value) setTimeout(function () { iti.setNumber(input.value); }, 500);
    });

    var form = document.querySelector('form[action="{{ route('daftar.step2.store') }}"]');
    if (!form) return;
    form.addEventListener('submit', function () {
        itiInstances.forEach(function (item) {
            if (item.input.value.trim() !== '') item.input.value = item.iti.getNumber();
        });
    });
});
</script>
