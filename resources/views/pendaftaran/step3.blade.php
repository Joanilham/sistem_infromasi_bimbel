@extends('layouts.pendaftaran')
@section('title', 'Langkah 3 - Pembayaran')
@section('step1_class', 'done')
@section('line1_class', 'done')
@section('step2_class', 'done')
@section('line2_class', 'done')
@section('step3_class', 'active')

@section('content')
<div class="bd-grid">
    @include('pendaftaran.partials.aside', [
        'step' => 3,
        'title' => 'Satu langkah lagi menuju kelas.',
        'lead' => 'Pilih paket bimbingan, metode pembayaran, lalu unggah bukti transfer. Pendaftaran diverifikasi admin setelah bukti diterima.',
        'points' => [
            'Bayar penuh atau DP sesuai ketentuan paket.',
            'Transfer ke rekening resmi lembaga.',
            'Unggah bukti (JPG / PNG / PDF, maks. 5 MB).',
        ],
    ])

    <div class="bd-col">
        <div class="bd-card"
             x-data="{
                selectedPaketId: '{{ $selectedPaketId }}',
                jenisBayar: '{{ old('jenis_bayar', 'full') }}',
                pakets: [
                    @foreach($pakets as $p)
                    { id: '{{ $p->id }}', nama: '{{ addslashes($p->nama_paket) }}', nominal: {{ (int) ($p->nominal ?? 0) }}, dpPersen: {{ (int) ($p->dp_persen_minimal ?? 10) }}, bisaDicicil: {{ $p->bisa_dicicil ? 'true' : 'false' }}, maxCicilan: {{ (int) ($p->max_cicilan ?? 1) }} },
                    @endforeach
                ],
                termsAccepted: false,
                get currentPaket() { return this.pakets.find(p => p.id == this.selectedPaketId); },
                get dpPersenAktif() { return this.currentPaket ? this.currentPaket.dpPersen : 10; },
                get nominalFull() { return this.currentPaket ? this.currentPaket.nominal : 0; },
                get nominalDp() { return this.currentPaket ? Math.ceil(this.currentPaket.nominal * this.dpPersenAktif / 100) : 0; },
                get nominalSisa() { return this.nominalFull - this.nominalDp; },
                get nominalBayar() { return this.jenisBayar === 'dp' ? this.nominalDp : this.nominalFull; },
                formatRp(n) { return 'Rp ' + Number(n || 0).toLocaleString('id-ID'); },
                init() {
                    this.$watch('currentPaket', (val) => {
                        if (val && !val.bisaDicicil && this.jenisBayar === 'dp') this.jenisBayar = 'full';
                    });
                }
             }">
            <div class="bd-card-head">
                <h2>Pembayaran Pendaftaran</h2>
                <p>Pilih metode pembayaran, unggah bukti, dan selesaikan pendaftaran.</p>
            </div>

            @include('pendaftaran.partials.errors')

            <form id="formPendaftaran" method="POST" action="{{ route('daftar.step3.store') }}" enctype="multipart/form-data">
                @csrf

                {{-- Paket --}}
                <p class="bd-section-label">Paket Bimbingan Belajar</p>
                <div class="bd-form-grid">
                    <div class="bd-col-full">
                        <label class="bd-label" for="paket_bimbingan_id">Pilih Paket Bimbingan <span class="bd-req">*</span></label>
                        <select name="paket_bimbingan_id" id="paket_bimbingan_id" class="bd-control @error('paket_bimbingan_id') is-invalid @enderror" x-model="selectedPaketId" required>
                            <option value="">— Pilih Paket Bimbingan —</option>
                            @foreach($pakets as $p)
                            <option value="{{ $p->id }}" {{ old('paket_bimbingan_id', $paket?->id) == $p->id ? 'selected' : '' }}>
                                {{ $p->nama_paket }} (Rp {{ number_format((int) ($p->nominal ?? 0), 0, ',', '.') }})
                            </option>
                            @endforeach
                        </select>
                        @error('paket_bimbingan_id')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>
                </div>

                {{-- Metode bayar --}}
                <div x-show="currentPaket" x-cloak style="margin-top:2rem;">
                    <p class="bd-section-label">Pilih Metode Pembayaran</p>
                    <div class="bd-pay-grid">
                        <label style="cursor:pointer;">
                            <input type="radio" name="jenis_bayar" value="full" class="bd-pay-option" x-model="jenisBayar">
                            <div class="bd-pay-card">
                                <div class="bd-pay-radio"></div>
                                <div>
                                    <div class="bd-pay-title">Bayar Penuh</div>
                                    <div class="bd-pay-desc">Bayar 100% dari total biaya paket sekaligus. Status aktif langsung setelah verifikasi.</div>
                                    <div class="bd-pay-amount" x-text="formatRp(nominalFull)"></div>
                                </div>
                            </div>
                        </label>

                        <label style="cursor:pointer;" x-show="currentPaket && currentPaket.bisaDicicil">
                            <input type="radio" name="jenis_bayar" value="dp" class="bd-pay-option" x-model="jenisBayar">
                            <div class="bd-pay-card is-dp">
                                <div class="bd-pay-radio"></div>
                                <div>
                                    <div class="bd-pay-title">Bayar DP (Bisa Dicicil)</div>
                                    <div class="bd-pay-desc">
                                        Bayar minimal <strong x-text="dpPersenAktif + '%'"></strong> sekarang, sisa dilunasi maksimal <strong x-text="currentPaket ? currentPaket.maxCicilan : 1"></strong> kali cicilan.
                                    </div>
                                    <div class="bd-pay-amount is-dp" x-text="formatRp(nominalDp) + ' (min. ' + dpPersenAktif + '%)'"></div>
                                </div>
                            </div>
                        </label>
                    </div>

                    {{-- Ringkasan --}}
                    <div class="bd-summary" :class="jenisBayar === 'dp' ? 'is-dp' : ''">
                        <div class="bd-summary-row">
                            <span class="bd-summary-label">Biaya Paket</span>
                            <span class="bd-summary-value" x-text="formatRp(nominalFull)"></span>
                        </div>

                        <template x-if="jenisBayar === 'dp'">
                            <div>
                                <hr class="bd-summary-divider">
                                <div class="bd-summary-row">
                                    <span class="bd-summary-label" x-text="'DP dibayar sekarang (' + dpPersenAktif + '%)'"></span>
                                    <span class="bd-summary-total-value" x-text="formatRp(nominalDp)"></span>
                                </div>
                                <div class="bd-sisa">
                                    <span class="bd-sisa-title">Sisa yang harus dilunasi kemudian:</span>
                                    <span class="bd-sisa-amount" x-text="formatRp(nominalSisa)"></span>
                                </div>
                            </div>
                        </template>

                        <template x-if="jenisBayar === 'full'">
                            <div>
                                <hr class="bd-summary-divider">
                                <div class="bd-summary-row">
                                    <span class="bd-summary-total-label">Total Dibayar Sekarang</span>
                                    <span class="bd-summary-total-value" x-text="formatRp(nominalFull)"></span>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <div x-show="!currentPaket" x-cloak class="bd-alert bd-alert-warning" style="margin-top:1.5rem;">
                    Silakan pilih paket bimbingan di atas untuk melihat opsi pembayaran.
                </div>

                {{-- Rekening --}}
                @if($banks->isNotEmpty())
                <p class="bd-section-label" style="margin-top:2rem;">Rekening Tujuan Transfer</p>
                <div class="bd-rek-list">
                    @foreach($banks as $bank)
                    <div class="bd-rek">
                        <div class="bd-rek-icon">
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10l9-6 9 6M5 10v9m4-9v9m4-9v9m4-9v9M3 21h18"/></svg>
                        </div>
                        <div>
                            <div class="bd-rek-bank">{{ $bank->nama_bank }}</div>
                            <div class="bd-rek-no">{{ trim(chunk_split($bank->nomor_rekening, 4, ' ')) }}</div>
                            <div class="bd-rek-name">a.n. {{ $bank->atas_nama }}</div>
                        </div>
                    </div>
                    @endforeach
                </div>
                @endif

                {{-- Upload bukti --}}
                <p class="bd-section-label" style="margin-top:2rem;">Upload Bukti Bayar</p>
                <div class="bd-form-grid">
                    <div class="bd-col-full">
                        <label class="bd-label" for="metode_pembayaran">Metode Pembayaran <span class="bd-req">*</span></label>
                        <select name="metode_pembayaran" id="metode_pembayaran" class="bd-control no-tomselect @error('metode_pembayaran') is-invalid @enderror" required>
                            <option value="">— Pilih —</option>
                            @foreach($banks as $bank)
                            <option value="Transfer {{ $bank->nama_bank }}" {{ old('metode_pembayaran') === 'Transfer '.$bank->nama_bank ? 'selected' : '' }}>Transfer {{ $bank->nama_bank }}</option>
                            @endforeach
                            <option value="Tunai" {{ old('metode_pembayaran') === 'Tunai' ? 'selected' : '' }}>Tunai (Bayar Langsung ke Kantor)</option>
                        </select>
                        @error('metode_pembayaran')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>

                    <div class="bd-col-full">
                        <label class="bd-label" for="bukti_file">Bukti Pembayaran <span class="bd-req">*</span></label>
                        <div class="bd-upload" id="upload-area" onclick="document.getElementById('bukti_file').click()">
                            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                            <p id="upload-text"><strong>Klik untuk upload</strong> atau drag &amp; drop</p>
                            <small>JPG, PNG, atau PDF &middot; Maks. 5 MB</small>
                            <img id="preview-img" src="" alt="Pratinjau bukti bayar">
                        </div>
                        <input type="file" id="bukti_file" name="bukti_pembayaran" accept=".jpg,.jpeg,.png,.pdf" style="display:none" required onchange="previewFile(this)">
                        @error('bukti_pembayaran')<span class="bd-error">{{ $message }}</span>@enderror
                    </div>
                </div>

                {{-- Syarat & ketentuan --}}
                <div class="bd-terms" :class="termsAccepted ? 'is-accepted' : ''" @@click="termsAccepted = !termsAccepted">
                    <input type="checkbox" id="syarat_ketentuan" name="syarat_ketentuan" x-model="termsAccepted" value="1" required style="pointer-events:none;" {{ old('syarat_ketentuan') ? 'checked' : '' }}>
                    <div>
                        <div class="bd-terms-title">Persetujuan Pendaftaran</div>
                        <div class="bd-terms-desc">
                            Saya menyatakan bahwa data yang saya isi adalah benar. Saya memahami dan menyetujui bahwa
                            <strong>segala bentuk kesalahan pengisian data atau transfer pembayaran adalah tanggung jawab saya pribadi.</strong>
                        </div>
                    </div>
                </div>
                @error('syarat_ketentuan')<span class="bd-error">{{ $message }}</span>@enderror

                <div class="bd-actions">
                    <a href="{{ route('daftar.step2') }}" class="bd-btn bd-btn-secondary">Kembali</a>
                    <button type="submit" class="bd-btn bd-btn-primary" @if($pakets->isEmpty()) disabled @endif>Kirim Pendaftaran</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('extra_script')
<script>
function previewFile(input) {
    if (!input.files || !input.files[0]) return;
    var file = input.files[0];
    var img = document.getElementById('preview-img');
    if (file.type.indexOf('image/') === 0) {
        var reader = new FileReader();
        reader.onload = function (e) {
            img.src = e.target.result;
            img.classList.add('is-visible');
        };
        reader.readAsDataURL(file);
    } else {
        img.classList.remove('is-visible');
        document.getElementById('upload-text').innerHTML = 'File PDF terpilih: <strong>' + file.name.replace(/[<>&]/g, '') + '</strong>';
    }
}

document.addEventListener('DOMContentLoaded', function () {
    var area = document.getElementById('upload-area');
    var input = document.getElementById('bukti_file');
    if (!area || !input) return;

    area.addEventListener('dragover', function (e) { e.preventDefault(); area.classList.add('is-dragover'); });
    area.addEventListener('dragleave', function () { area.classList.remove('is-dragover'); });
    area.addEventListener('drop', function (e) {
        e.preventDefault();
        area.classList.remove('is-dragover');
        if (!e.dataTransfer.files.length) return;
        var dt = new DataTransfer();
        dt.items.add(e.dataTransfer.files[0]);
        input.files = dt.files;
        previewFile(input);
    });

    var form = document.getElementById('formPendaftaran');
    form.addEventListener('submit', function (e) {
        if (form.dataset.confirmed === '1') return;
        e.preventDefault();
        if (typeof form.reportValidity === 'function' && !form.reportValidity()) return;
        if (typeof Swal === 'undefined') { form.submit(); return; }

        Swal.fire({
            title: 'Verifikasi Data',
            html: 'Apakah Anda yakin semua data, pilihan paket, dan nominal yang dibayar sudah benar?<br><br><span style="font-size:0.85rem;color:#DC2626;font-weight:bold;">Data tidak dapat diubah setelah konfirmasi.</span>',
            icon: 'question',
            showCancelButton: true,
            confirmButtonColor: '#E14D2A',
            cancelButtonColor: '#78716C',
            confirmButtonText: 'Ya, Kirim Sekarang',
            cancelButtonText: 'Cek Kembali',
            reverseButtons: true
        }).then(function (result) {
            if (!result.isConfirmed) return;
            Swal.fire({
                title: 'Memproses...',
                text: 'Mohon tunggu sebentar',
                allowOutsideClick: false,
                didOpen: function () { Swal.showLoading(); }
            });
            form.dataset.confirmed = '1';
            form.submit();
        });
    });
});
</script>
@endsection
