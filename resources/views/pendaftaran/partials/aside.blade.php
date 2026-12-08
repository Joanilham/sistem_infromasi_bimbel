{{-- Aside editorial shared by all registration steps --}}
<aside class="bd-aside">
    <span class="bd-eyebrow">[ Langkah {{ str_pad($step, 2, '0', STR_PAD_LEFT) }} / 04 ]</span>
    <h1 class="bd-title">{{ $title }}</h1>
    <p class="bd-lead">{{ $lead }}</p>
    @if(count($points))
    <ul class="bd-aside-list">
        @foreach($points as $i => $point)
        <li>
            <span class="bd-num">{{ str_pad($i + 1, 2, '0', STR_PAD_LEFT) }}</span>
            <span>{{ $point }}</span>
        </li>
        @endforeach
    </ul>
    @endif
</aside>
