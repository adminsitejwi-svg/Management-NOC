@php
    $saya = auth()->user();
    $bahasa = ['id' => 'Indonesia', 'en' => 'English'];
    $tema = ['luxury' => ['Luxury', '#a13a3a', '#fff'], 'retro' => ['Retro', '#4d6d92', '#efe6ca'], 'arctic' => ['Arctic', '#05808c', '#effafa'], 'nature' => ['Nature', '#2c8033', '#fbf7e8'],
        'ember' => ['Ember', '#eeaa7c', '#2a2833'], 'dracula' => ['Dracula', '#b07cf2', '#21222c'], 'midnight' => ['Midnight', '#86a3f2', '#20263a']];
    $warna = ['biru' => '#3385f0', 'langit' => '#589bf3', 'batu' => '#4d6d92', 'merah' => '#a13a3a', 'toska' => '#05808c', 'hijau' => '#2c8033', 'persik' => '#eeaa7c', 'ungu' => '#b07cf2', 'senja' => '#86a3f2'];
@endphp
<header class="atas">
    <button type="button" class="garis-tiga" id="buka-menu" aria-label="{{ __('Menu utama') }}" aria-controls="sidebar" aria-expanded="true"><x-ikon nama="menu" /></button>
    <a class="merek hanya-hp" href="{{ route('dashboard') }}" aria-label="Speednet NOC, Dashboard"><img src="{{ asset('img/speednet.png') }}" width="720" height="138" alt=""></a>

    <div class="atas-kanan">
        <button type="button" class="bulat bulat-polos" popovertarget="panel-bahasa" aria-label="{{ __('Pilih bahasa') }}">@include('kerangka.bendera', ['kode' => app()->getLocale()])</button>
        <button type="button" class="bulat bulat-tema" popovertarget="panel-tema" aria-label="{{ __('Pilih tema') }}"><x-ikon nama="palet" /></button>
        <button type="button" class="bulat" popovertarget="panel-lonceng" aria-label="{{ __('Pemberitahuan') }}"><x-ikon nama="lonceng" /><b class="jumlah-kabar" id="jumlah-lonceng" hidden></b></button>
        <button type="button" class="tombol-akun" popovertarget="panel-akun" aria-label="{{ __('Akun') }} {{ $saya->name }}">@include('kerangka.avatar')</button>
    </div>
</header>

<div popover id="panel-bahasa" class="panel" aria-label="{{ __('Pilih bahasa') }}">
    <form method="post" action="{{ route('bahasa') }}">
        @csrf
        @foreach ($bahasa as $kode => $nama)
            <button class="baris-menu" name="bahasa" value="{{ $kode }}" @if (app()->isLocale($kode)) aria-current="true" @endif>@include('kerangka.bendera')<span>{{ $nama }}</span><small>{{ Str::upper($kode) }}</small></button>
        @endforeach
    </form>
</div>

<div popover id="panel-tema" class="panel" aria-label="{{ __('Pilih tema') }}">
    <details class="tema-bawaan" open>
        <summary class="baris-tema"><i class="bulatan"><x-ikon nama="centang" /></i><span>{{ __('Default') }}</span><x-ikon nama="bawah" class="menu-panah" /></summary>
        @foreach (['terang' => ['Light', '#3385f0', '#fff'], 'gelap' => ['Dark', '#589bf3', '#06080a'], 'sistem' => ['System', null, null]] as $nilai => [$nama, $a, $b])
            <label class="baris-tema baris-tema-anak"><input type="radio" name="tema" value="{{ $nilai }}"><i class="bulatan"><x-ikon nama="centang" /></i><span>{{ __($nama) }}</span>
                @if ($a)<b style="background: {{ $a }}"></b><b style="background: {{ $b }}"></b>@else<x-ikon nama="layar" />@endif
            </label>
        @endforeach
    </details>
    @foreach ($tema as $nilai => [$nama, $a, $b])
        <label class="baris-tema"><input type="radio" name="tema" value="{{ $nilai }}"><i class="bulatan"><x-ikon nama="centang" /></i><span>{{ $nama }}</span><b style="background: {{ $a }}"></b><b style="background: {{ $b }}"></b></label>
    @endforeach
    <label class="baris-tema" id="baris-kustom" hidden><input type="radio" name="tema" value="kustom"><i class="bulatan"><x-ikon nama="centang" /></i><span>{{ __('Kustom') }}</span><b style="background: var(--k-utama)"></b><b style="background: var(--k-latar)"></b></label>
    <fieldset class="warna">
        <legend>{{ __('Primary Color') }}</legend>
        @foreach ($warna as $nilai => $hex)
            <label style="background: {{ $hex }}" title="{{ __(Str::ucfirst($nilai)) }}"><input type="radio" name="warna" value="{{ $nilai }}" data-hex="{{ $hex }}" aria-label="{{ __(Str::ucfirst($nilai)) }}"><x-ikon nama="centang" /></label>
        @endforeach
    </fieldset>
    <button type="button" class="tema-buat" id="buka-pembuat"><x-ikon nama="palet" /><span data-baru="{{ __('Buat tema sendiri') }}" data-ubah="{{ __('Ubah tema kustom') }}">{{ __('Buat tema sendiri') }}</span></button>
</div>

@include('kerangka.pembuat-tema')

{{-- Notifikasi alert; isinya digambar js/lonceng.js --}}
@if ($lonceng)
    <div popover id="panel-lonceng" class="panel" aria-label="{{ __('Pemberitahuan') }}" data-data="{{ route('trafik.alert.lonceng') }}" data-baca="{{ route('trafik.alert.dibaca') }}"
        data-alert="{{ route('trafik.alert', ['status' => 'all']) }}" data-token="{{ csrf_token() }}"
        data-kata="{{ json_encode(['belum' => __(':n belum dibaca'), 'kosong' => __('Belum ada pemberitahuan.'), 'gagal' => __('Gagal memuat notifikasi.'), 'gagalBaca' => __('Gagal menandai, coba lagi.')]) }}">
        <div class="kabar-kepala">
            <div><strong>{{ __('Pemberitahuan') }}</strong><small id="info-lonceng" role="status">{{ __('Memuat data...') }}</small></div>
            <button type="button" id="baca-lonceng" disabled>{{ __('Tandai semua dibaca') }}</button>
        </div>
        <div class="kabar-gulir" id="isi-lonceng"></div>
        <a class="kabar-kaki" href="{{ route('trafik.alert') }}">{{ __('Lihat Alert Center') }}</a>
    </div>
    <template id="ikon-kabar-alert"><x-ikon nama="seru" /></template>
    <template id="ikon-kabar-pulih"><x-ikon nama="centang-bulat" /></template>
@else
    <div popover id="panel-lonceng" class="panel" aria-label="{{ __('Pemberitahuan') }}"><div class="kabar-gulir"><p class="kosong">{{ __('Belum ada pemberitahuan.') }}</p></div></div>
@endif

<div popover id="panel-akun" class="panel" aria-label="{{ __('Akun') }}">
    <div class="akun">@include('kerangka.avatar')<span><strong>{{ $saya->name }}</strong><small>{{ $saya->role->label() }} <x-ikon nama="permata" /></small></span></div>
    <div class="akun-grup">
        @if ($saya->bisaMembuka(['slug' => 'account-settings']))
            <a class="baris-menu menu-polos" href="{{ route('profil') }}" @if (request()->routeIs('profil')) aria-current="page" @endif><x-ikon nama="orang-atur" /><span>{{ __('Account Settings') }}</span></a>
        @endif
        <label class="baris-menu"><x-ikon nama="bulan" /><span>{{ __('Dark mode') }}</span><input type="checkbox" role="switch" class="saklar" id="saklar-gelap"></label>
    </div>
    <form class="akun-grup" method="post" action="{{ route('logout') }}">
        @csrf
        <button class="baris-menu"><x-ikon nama="keluar" /><span>{{ __('Keluar') }}</span></button>
    </form>
</div>
