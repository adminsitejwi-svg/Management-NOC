{{-- Satu modul, dibaca seperti buku: satu halaman untuk pembuka tiap judul, lalu satu halaman per bab. Dibalik oleh js/modul.js. --}}
@extends('insiden.kerangka', ['ikon' => 'buku'])

@php $saya = auth()->user(); $nama = $buku['judul'] ?? __('Modul lainnya'); @endphp

@section('judul', $nama)
@section('keterangan', __(':a judul, :b bab', ['a' => $buku['sop']->count(), 'b' => $buku['sop']->sum(fn ($j) => $j->langkah->count())]))

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/sop.css') }}?v={{ filemtime(public_path('css/sop.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/modul.css') }}?v={{ filemtime(public_path('css/modul.css')) }}">
    <script src="{{ asset('js/sop.js') }}?v={{ filemtime(public_path('js/sop.js')) }}" defer></script>
    <script src="{{ asset('js/modul.js') }}?v={{ filemtime(public_path('js/modul.js')) }}" defer></script>
@endpush

@section('tombol')
    <a class="rak-polos" href="{{ route('modul') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
    <a class="rak-biru" href="{{ route('modul.tambah', ['buku' => $buku['judul']]) }}"><x-ikon nama="tambah" /> {{ __('Tambah judul') }}</a>
@endsection

@section('insiden')
    <div class="modul-baca" id="modul-baca">
        <div class="modul-atas">
            <button type="button" class="rak-polos" id="modul-daftar" aria-controls="modul-isi" aria-expanded="true"><x-ikon nama="daftar" /> {{ __('Daftar isi') }}</button>
            <strong>{{ $nama }}</strong>
            <button type="button" class="rak-polos" id="modul-penuh" aria-pressed="false"><x-ikon nama="layar-penuh" /> <span data-lain="{{ __('Keluar layar penuh') }}">{{ __('Layar penuh') }}</span></button>
        </div>
        <nav class="sop-isi-buku" id="modul-isi" aria-label="{{ __('Daftar isi') }}">
            <ol>
                @foreach ($buku['sop'] as $j)
                    <li>
                        <a class="is-bab" href="#judul-{{ $j->id }}"><b>{{ $loop->iteration }}</b><span>{{ $j->judul }}</span></a>
                        <ol>
                            @foreach ($j->langkah as $b)<li><a href="#bab-{{ $b->id }}"><b>{{ __('Bab :n', ['n' => $loop->iteration]) }}</b><span>{{ $b->judul }}</span></a></li>@endforeach
                        </ol>
                    </li>
                @endforeach
            </ol>
        </nav>
        <div class="modul-kertas">
            <div class="modul-lembar" id="modul-lembar">
                @foreach ($buku['sop'] as $j)
                    <article class="modul-halaman is-pembuka" id="judul-{{ $j->id }}">
                        <h2 tabindex="-1">{{ $j->judul }}</h2>
                        <div class="modul-penulis">
                            <span>{{ $j->pembuat?->name ?? '-' }}, {{ $j->updated_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</span>
                            @unless ($j->selesai_pada)<span class="rak-lencana kuning">{{ __('Draft') }}</span>@endunless
                            @if ($j->bisaDiubah($saya))
                                <span class="rak-aksi">
                                    <a href="{{ route('modul.edit', $j->id) }}" data-aksi="ubah" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}: {{ $j->judul }}"><x-ikon nama="sunting" /></a>
                                    <button type="button" data-aksi="hapus" data-sop-hapus="{{ route('modul.hapus', $j->id) }}" data-nama="{{ $j->judul }}" title="{{ __('Hapus') }}" aria-label="{{ __('Hapus') }}: {{ $j->judul }}"><x-ikon nama="sampah" /></button>
                                </span>
                            @endif
                        </div>
                        @if ($j->keterangan)<p class="sop-isi">{{ $j->keterangan }}</p>@endif
                        @if ($j->langkah->isNotEmpty())
                            <ol class="modul-bab">
                                @foreach ($j->langkah as $b)<li><a href="#bab-{{ $b->id }}"><b>{{ __('Bab :n', ['n' => $loop->iteration]) }}</b><span>{{ $b->judul }}</span></a></li>@endforeach
                            </ol>
                        @endif
                    </article>
                    @foreach ($j->langkah as $b)
                        <article class="modul-halaman" id="bab-{{ $b->id }}">
                            <p class="modul-asal">{{ $j->judul }}</p>
                            <h2 tabindex="-1"><b>{{ __('Bab :n', ['n' => $loop->iteration]) }}</b> {{ $b->judul }}</h2>
                            @if ($b->isi)<p class="sop-isi">{{ $b->isi }}</p>@endif
                            @if ($b->gambar)<a class="sop-gambar" href="{{ $b->alamatGambar() }}" target="_blank" rel="noopener" title="{{ __('Buka gambar') }}"><img src="{{ $b->alamatGambar() }}" alt="{{ __('Gambar bab :n', ['n' => $loop->iteration]) }}" loading="lazy"></a>@endif
                        </article>
                    @endforeach
                @endforeach
            </div>
            <div class="modul-balik" hidden>
                <button type="button" class="rak-polos" data-balik="-1"><x-ikon nama="kiri" /> {{ __('Sebelumnya') }}</button>
                <span id="modul-hitung" aria-live="polite" data-teks="{{ __('Halaman :a dari :b') }}"></span>
                <button type="button" class="rak-polos" data-balik="1">{{ __('Berikutnya') }} <x-ikon nama="kanan" /></button>
            </div>
        </div>
    </div>
@endsection

@section('dialog')
    @include('modul.hapus')
@endsection
