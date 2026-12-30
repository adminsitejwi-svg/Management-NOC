{{-- Satu buku SOP: daftar isi di kiri, isinya di kanan. Judul buku > sub judul > judul SOP > rangkaian langkah. --}}
@extends('insiden.kerangka', ['ikon' => 'buku'])

@php $saya = auth()->user(); @endphp

@section('judul', $buku['judul'] ?? __('SOP lainnya'))
@section('keterangan', __(':a sub judul, :b SOP', ['a' => $buku['bab']->count(), 'b' => $buku['sop']->count()]))

@push('kepala')
    <link rel="stylesheet" href="{{ asset('css/sop.css') }}?v={{ filemtime(public_path('css/sop.css')) }}">
    <script src="{{ asset('js/sop.js') }}?v={{ filemtime(public_path('js/sop.js')) }}" defer></script>
@endpush

@section('tombol')
    <a class="rak-polos" href="{{ route('sop') }}"><x-ikon nama="panah-kiri" /> {{ __('Kembali') }}</a>
    <a class="rak-biru" href="{{ route('sop.tambah', ['buku' => $buku['judul']]) }}"><x-ikon nama="tambah" /> {{ __('Buat SOP') }}</a>
@endsection

@section('insiden')
    <div class="sop-baca" id="sop-baca">
        <nav class="sop-isi-buku" aria-labelledby="sop-isi-judul">
            <h2 id="sop-isi-judul">{{ __('Daftar isi') }}</h2>
            <ol>
                @foreach ($buku['bab'] as $bab)
                    <li>
                        <a class="is-bab" href="#bab-{{ $loop->iteration }}"><b>{{ $loop->iteration }}</b><span>{{ $bab['judul'] ?? __('Umum') }}</span></a>
                        <ol>
                            @foreach ($bab['sop'] as $s)<li><a href="#sop-{{ $s->id }}"><b>{{ $loop->parent->iteration }}.{{ $loop->iteration }}</b><span>{{ $s->judul }}</span></a></li>@endforeach
                        </ol>
                    </li>
                @endforeach
            </ol>
        </nav>
        <div class="sop-lembar">
            @foreach ($buku['bab'] as $bab)
                <section class="sop-bab" id="bab-{{ $loop->iteration }}">
                    <header>
                        <h2><b>{{ $loop->iteration }}</b>{{ $bab['judul'] ?? __('Umum') }}</h2>
                        <a class="rak-polos" href="{{ route('sop.tambah', ['buku' => $buku['judul'], 'bab' => $bab['judul']]) }}"><x-ikon nama="tambah" /> {{ __('Tambah SOP di sini') }}</a>
                    </header>
                    @foreach ($bab['sop'] as $s)
                        <article class="sop-pasal" id="sop-{{ $s->id }}">
                            <header>
                                <h3><b>{{ $loop->parent->iteration }}.{{ $loop->iteration }}</b><span>{{ $s->judul }}</span></h3>
                                @unless ($s->selesai_pada)<span class="rak-lencana kuning">{{ __('Draft') }}</span>@endunless
                                @if ($s->bisaDiubah($saya))
                                    <span class="rak-aksi">
                                        <a href="{{ route('sop.edit', $s->id) }}" data-aksi="ubah" title="{{ __('Edit') }}" aria-label="{{ __('Edit') }}: {{ $s->judul }}"><x-ikon nama="sunting" /></a>
                                        <button type="button" data-aksi="hapus" data-sop-hapus="{{ route('sop.hapus', $s->id) }}" data-nama="{{ $s->judul }}" title="{{ __('Hapus') }}" aria-label="{{ __('Hapus') }}: {{ $s->judul }}"><x-ikon nama="sampah" /></button>
                                    </span>
                                @endif
                            </header>
                            <p class="sop-penulis">{{ $s->pembuat?->name ?? '-' }}, {{ $s->updated_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }}</p>
                            @if ($s->keterangan)<h4>{{ __('Tujuan SOP') }}</h4><p class="sop-isi">{{ $s->keterangan }}</p>@endif
                            @if ($s->langkah->isNotEmpty())
                                <h4>{{ __('Rangkaian SOP') }}</h4>
                                <ol class="sop-rangkaian">
                                    @foreach ($s->langkah as $l)
                                        <li>
                                            @if ($l->judul)<strong>{{ $l->judul }}</strong>@endif
                                            @if ($l->isi)<p class="sop-isi">{{ $l->isi }}</p>@endif
                                            @if ($l->gambar)<a class="sop-gambar" href="{{ $l->alamatGambar() }}" target="_blank" rel="noopener" title="{{ __('Buka gambar') }}"><img src="{{ $l->alamatGambar() }}" alt="{{ __('Gambar langkah :n', ['n' => $loop->iteration]) }}" loading="lazy"></a>@endif
                                        </li>
                                    @endforeach
                                </ol>
                            @endif
                        </article>
                    @endforeach
                </section>
            @endforeach
        </div>
    </div>
@endsection

@section('dialog')
    @include('sop.hapus')
@endsection
