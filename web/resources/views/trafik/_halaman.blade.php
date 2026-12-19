{{-- Nomor halaman: Prev, dua halaman di kiri-kanan yang sedang dibuka, Next. $hal = paginator, $nama = sebutan barisnya. --}}
@php
    [$kini, $maks] = [$hal->currentPage(), $hal->lastPage()];
@endphp
<div class="rak-kaki">
    <span>{{ __('Menampilkan :a - :b dari :n', ['a' => $hal->firstItem() ?? 0, 'b' => $hal->lastItem() ?? 0, 'n' => number_format($hal->total(), 0, ',', '.')]) }} {{ $nama }} · {{ __('Halaman :a / :b', ['a' => $kini, 'b' => $maks]) }}</span>
    <nav class="al-hal" aria-label="{{ __('Halaman') }}: {{ $nama }}">
        @if ($kini > 1)<a href="{{ $hal->url($kini - 1) }}">‹ Prev</a>@else<span>‹ Prev</span>@endif
        @foreach (range(max(1, $kini - 2), min($maks, $kini + 2)) as $n)<a href="{{ $hal->url($n) }}" @if ($n === $kini) aria-current="page" @endif>{{ $n }}</a>@endforeach
        @if ($kini < $maks)<a href="{{ $hal->url($kini + 1) }}">Next ›</a>@else<span>Next ›</span>@endif
    </nav>
</div>
