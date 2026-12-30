{{-- Rak buku: satu sampul per judul buku. Warnanya tetap untuk judul yang sama. --}}
<ul class="sop-rak" data-tata="buku">
    @foreach ($rak as $b)
        <li class="sop-buku" data-sop="{{ implode(' ', $b['sop']->modelKeys()) }}" data-warna="{{ $b['judul'] === null ? 3 : crc32(mb_strtolower($b['judul'])) % 5 }}">
            <h2><a href="{{ route('sop.buku', ['judul' => $b['judul']]) }}">{{ $b['judul'] ?? __('SOP lainnya') }}</a></h2>
            <ul>
                @foreach ($b['bab']->take(4) as $bab)<li>{{ $bab['judul'] ?? __('Umum') }}</li>@endforeach
                @if ($b['bab']->count() > 4)<li>{{ __('+ :n sub judul lagi', ['n' => $b['bab']->count() - 4]) }}</li>@endif
            </ul>
            <p>{{ __(':n SOP', ['n' => $b['sop']->count()]) }}</p>
        </li>
    @endforeach
</ul>
