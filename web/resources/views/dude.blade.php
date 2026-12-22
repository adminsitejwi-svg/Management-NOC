{{-- The Dude per map: jumlah yang down dan lama downtime-nya. Isinya disusun js/dude-map.js, gambar petanya js/dude-peta.js. Hanya melihat. --}}
@extends('layout')

@section('judul', 'The Dude Senior')

@php
    $berkas = fn (string $f) => asset($f).'?v='.filemtime(public_path($f));
@endphp

@push('kepala')
    <link rel="stylesheet" href="{{ $berkas('css/dude-map.css') }}">
    @if ($diatur)
        @foreach (['js/dude-peta.js', 'js/dude-map.js'] as $f)<script src="{{ $berkas($f) }}" defer></script>@endforeach
    @endif
@endpush

@section('isi')
    <div class="dm">
        @if (! $diatur)
            <h1>The Dude Senior</h1>
            <p>{{ __('Server The Dude belum diatur. Isi DUDE_HOST, DUDE_USER, DUDE_PASSWORD, dan DUDE_SIDIK di web/.env.') }}</p>
        @else
            <p id="dm-tunggu" role="status">{{ __('Memuat data dari server The Dude...') }}</p>

            <section id="dm-semua" hidden>
                <header class="dm-kepala">
                    <div>
                        <h1>The Dude Senior</h1>
                        <p class="redup">{{ __('Jumlah device yang down dan lama downtime di setiap map') }}</p>
                    </div>
                    <input type="search" id="dm-cari" placeholder="{{ __('Cari map...') }}" aria-label="{{ __('Cari map...') }}">
                </header>
                <dl class="dm-total">
                    <div class="is-down"><dt>Down</dt><dd id="dm-total-down"></dd></div>
                    <div class="is-sebagian"><dt>{{ __('Down sebagian') }}</dt><dd id="dm-total-sebagian"></dd></div>
                    <div class="is-up"><dt>Up</dt><dd id="dm-total-up"></dd></div>
                    <div><dt>Unknown</dt><dd id="dm-total-tak"></dd></div>
                </dl>
                <div id="dm-bagian-down">
                    <h2>{{ __('Map dengan device down') }} <span id="dm-jumlah-down"></span></h2>
                    <div class="dm-grid" id="dm-kartu"></div>
                </div>
                <div id="dm-bagian-normal">
                    <h2>{{ __('Map tanpa device down') }} <span id="dm-jumlah-normal"></span></h2>
                    <div class="dm-normal" id="dm-normal"></div>
                </div>
                <p class="redup" id="dm-nihil" hidden>{{ __('Map tidak ditemukan.') }}</p>
            </section>

            <section id="dm-satu" hidden>
                <header class="dm-kepala">
                    <div>
                        <a href="#" class="tombol dm-kembali">← {{ __('Semua map') }}</a>
                        <h1 id="dm-nama" tabindex="-1"></h1>
                    </div>
                </header>
                <div class="dm-isi">
                    <div class="dm-bingkai">
                        <div class="dm-gambar" id="dm-gambar"></div>
                        <div class="dm-ket" id="dm-ket"></div>
                        <div class="dm-zoom">
                            <button type="button" id="dm-besar" title="{{ __('Perbesar') }}" aria-label="{{ __('Perbesar') }}">+</button>
                            <button type="button" id="dm-kecil" title="{{ __('Perkecil') }}" aria-label="{{ __('Perkecil') }}">−</button>
                            <button type="button" id="dm-pas" title="{{ __('Tampilkan seluruh map') }}" aria-label="{{ __('Tampilkan seluruh map') }}">⛶</button>
                        </div>
                    </div>
                    <aside>
                        <h2>{{ __('Yang down') }} <span id="dm-banyak"></span></h2>
                        <ul id="dm-daftar"></ul>
                    </aside>
                </div>
            </section>

            <p class="dm-kabar" id="dm-kabar"></p>

            <script type="application/json" id="data-dude">{!! json_encode([
                'alamat' => ['data' => route('dude.data'), 'ikon' => route('dude.ikon', ['nama' => 'IKON'])],
                'bahasa' => app()->getLocale() === 'en' ? 'en-GB' : 'id-ID',
                'satuan' => app()->getLocale() === 'en' ? ['d', 'h', 'min', 's'] : ['hari', 'jam', 'menit', 'detik'],
                'kata' => collect(['Data belum bisa diperbarui:', 'Sesi berakhir. Muat ulang halaman ini.', 'Data server: :t (:n detik lalu)', 'Tidak ada yang down', 'Tidak ada device', 'down sebagian',
                    'terlama :a · terbaru :b', 'Sejak :t', 'Downtime terlama', 'Downtime terbaru', ':a dari :b device up'])->mapWithKeys(fn ($k) => [$k => __($k)]),
            ], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
        @endif
    </div>
@endsection
