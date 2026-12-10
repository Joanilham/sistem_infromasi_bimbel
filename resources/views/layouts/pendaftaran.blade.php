<!DOCTYPE html>
<html lang="id" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Pendaftaran Siswa') - {{ $masterData->nama_lembaga ?? config('app.name') }}</title>

    <!-- Favicon -->
    @if(isset($masterData) && $masterData->hasCustomLogo())
        <link rel="icon" type="image/png" href="{{ $masterData->logo_url }}">
        <link rel="apple-touch-icon" href="{{ $masterData->logo_url }}">
    @else
        <link rel="icon" type="image/png" href="{{ asset('images/sibimbel-icon.png') }}">
        <link rel="apple-touch-icon" href="{{ asset('images/sibimbel-icon.png') }}">
    @endif

    <script defer src="{{ asset('vendor/alpinejs/alpine.min.js') }}"></script>
    <script defer src="{{ asset('js/instant-nav.js') }}"></script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Newsreader:ital,opsz,wght@1,6..72,400;1,6..72,500&family=Plus+Jakarta+Sans:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <link href="{{ asset('vendor/tom-select/tom-select.css') }}" rel="stylesheet">
    @include('pendaftaran.partials.styles')
    @yield('extra_style')
    <link rel="stylesheet" href="{{ asset('css/loading.css') }}">
</head>
<body>

    @php $lembaga = $masterData->nama_lembaga ?? config('app.name'); @endphp

    {{-- ── Navbar ──────────────────────────────────────────────────── --}}
    <nav class="bd-nav">
        <div class="bd-container">
            <div class="bd-nav-inner">
                <a href="{{ route('welcome') }}" class="bd-brand">
                    @if(isset($masterData) && $masterData->hasCustomLogo())
                        <span class="bd-brand-logo bd-brand-logo--framed">
                            <img src="{{ $masterData->logo_url }}" onerror="this.onerror=null; this.src='{{ asset('images/sibimbel-logo.png') }}?v=2';" alt="{{ $lembaga }}">
                        </span>
                    @else
                        <span class="bd-brand-logo">
                            <img src="{{ $masterData ? $masterData->logo_url : asset('images/sibimbel-logo.png') . '?v=2' }}" alt="{{ $lembaga }}">
                        </span>
                    @endif
                    <span class="bd-brand-text">
                        <span class="bd-brand-name">{{ $lembaga }}</span>
                        <span class="bd-brand-sub">Pendaftaran Siswa Baru</span>
                    </span>
                </a>

                <div class="bd-nav-actions">
                    <a href="{{ route('welcome') }}" class="bd-nav-link bd-nav-link--desktop">Beranda</a>
                    <a href="{{ route('login') }}" class="bd-btn bd-btn-secondary bd-btn-sm">Sudah punya akun? Masuk</a>
                </div>
            </div>
        </div>
    </nav>

    {{-- ── Stepper ─────────────────────────────────────────────────── --}}
    @php
        $steps = [
            ['n' => 1, 'label' => 'Buat Akun'],
            ['n' => 2, 'label' => 'Data Diri'],
            ['n' => 3, 'label' => 'Pembayaran'],
            ['n' => 4, 'label' => 'Selesai'],
        ];
    @endphp
    <div class="bd-stepper-wrap">
        <div class="bd-container">
            <ol class="bd-stepper">
                @foreach($steps as $i => $s)
                    @php
                        $state = (string) $__env->yieldContent('step'.$s['n'].'_class');
                        $isDone = str_contains($state, 'done');
                        $isActive = str_contains($state, 'active');
                        $stepState = $isDone ? 'is-done' : ($isActive ? 'is-active' : '');
                    @endphp
                    <li class="bd-step {{ $stepState }}">
                        <span class="bd-step-dot">
                            @if($isDone)
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                            @else
                                {{ $s['n'] }}
                            @endif
                        </span>
                        <span class="bd-step-label">{{ $s['label'] }}</span>
                    </li>
                    @if($i < count($steps) - 1)
                        @php $lineDone = str_contains((string) $__env->yieldContent('line'.$s['n'].'_class'), 'done'); @endphp
                        <li class="bd-step-line {{ $lineDone ? 'is-done' : '' }}" aria-hidden="true"></li>
                    @endif
                @endforeach
            </ol>
        </div>
    </div>

    <main class="bd-container bd-main">
        @yield('content')
    </main>

    <footer class="bd-footer">
        <div class="bd-container">
            <div class="bd-footer-inner">
                <div>&copy; {{ date('Y') }} {{ $lembaga }}. Seluruh hak cipta dilindungi.</div>
                <div class="bd-footer-links">
                    <a href="{{ route('welcome') }}">Beranda</a>
                    <a href="{{ route('login') }}">Masuk</a>
                </div>
            </div>
        </div>
    </footer>

    <script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js" defer></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof TomSelect === 'undefined') return;
            document.querySelectorAll('select:not(.no-tomselect)').forEach(function (el) {
                new TomSelect(el, { create: false, sortField: null });
            });
        });
    </script>
    <script src="{{ asset('vendor/sweetalert2/sweetalert2.min.js') }}"></script>
    @yield('extra_script')

    @include('components.autosave-script')
    @include('components.loading-overlay')
</body>
</html>
