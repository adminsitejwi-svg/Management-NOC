{{-- Kartu menu di atas latar bintang, mengikuti public/halaman/halamann data teknis.jpg. Warnanya mengikuti tema.
     $judul, $kartu = [{nama, ikon atau logo, warna, url}]; tanpa url: kartunya "Coming soon" dan tidak bisa ditekan. --}}
@extends('layout')

@section('judul', $judul)

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/data-teknis.css') }}?v={{ filemtime(public_path('css/data-teknis.css')) }}">
    <script src="{{ asset('js/data-teknis.js') }}?v={{ filemtime(public_path('js/data-teknis.js')) }}" defer></script>
@endpush

@section('isi')
    <div class="dt">
        <canvas id="dt-bintang" aria-hidden="true"></canvas>
        <h1 class="tersembunyi">{{ $judul }}</h1>
        <ul class="dt-kartu">
            @foreach ($kartu as $k)
                @php $url = $k['url'] ?? null; @endphp
                <li>
                    <{{ $url ? 'a' : 'div' }} class="dt-satu dt-{{ $k['warna'] }}" @if ($url) href="{{ $url }}" @endif>
                        @isset($k['logo'])<img class="dt-logo" src="{{ asset($k['logo']) }}" alt="">@else<span class="dt-ikon"><x-ikon :nama="$k['ikon']" /></span>@endisset
                        <strong>{{ __($k['nama']) }}</strong>
                        <span class="dt-status{{ $url ? ' is-aktif' : '' }}">{{ $url ? __('Aktif') : __('Coming soon') }}</span>
                    </{{ $url ? 'a' : 'div' }}>
                </li>
            @endforeach
        </ul>
    </div>
@endsection
