{{-- Rak: satu sampul per modul. Warnanya tetap untuk nama yang sama. --}}
<ul class="sop-rak" data-tata="buku">
    @foreach ($rak as $b)
        <li class="sop-buku" data-sop="{{ implode(' ', $b['sop']->modelKeys()) }}" data-warna="{{ $b['judul'] === null ? 3 : crc32(mb_strtolower($b['judul'])) % 5 }}">
            <h2><a href="{{ route('modul.buku', ['judul' => $b['judul']]) }}">{{ $b['judul'] ?? __('Modul lainnya') }}</a></h2>
            <ul>
                @foreach ($b['sop']->take(4) as $j)<li>{{ $j->judul }}</li>@endforeach
                @if ($b['sop']->count() > 4)<li>{{ __('+ :n judul lagi', ['n' => $b['sop']->count() - 4]) }}</li>@endif
            </ul>
            <p>{{ __(':a judul, :b bab', ['a' => $b['sop']->count(), 'b' => $b['sop']->sum(fn ($j) => $j->langkah->count())]) }}</p>
        </li>
    @endforeach
</ul>
