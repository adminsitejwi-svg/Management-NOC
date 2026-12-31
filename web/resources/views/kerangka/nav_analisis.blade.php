{{-- Navbar menu Traffic Analytics, dipakai halaman Device Monitoring (pemantauan/*) dan Traffic Analytics (trafik/*):
     ketiga PT, lalu dropdown Network Monitoring tepat sesudahnya (permintaan user). Yang tidak dicentang di Hak Akses tidak ditampilkan.
     $pt (boleh tidak ada) = slug PT yang sedang dibuka. --}}
@php
    $akun = auth()->user();
    $halamanTrafik = ['trafik' => 'Traffic Monitoring', 'trafik.nms' => 'NMS Management', 'trafik.layar' => 'Screen', 'trafik.alert' => 'Alert'];
    $bolehTrafik = $akun->bisaMembuka(['slug' => 'analisis-trafik']);
@endphp
<div class="nav-analisis">
    @if ($akun->bisaMembuka(['slug' => 'pemantauan-jaringan']))
        <nav class="nav-halaman" aria-label="Device Monitoring">
            @foreach (App\Services\Pemantauan\Judul::PT as $slug => $nama)
                <a href="{{ route('pemantauan.pt', $slug) }}" @if (($pt ?? null) === $slug) aria-current="page" @endif>{{ $nama }}</a>
            @endforeach
        </nav>
    @endif
    @if ($bolehTrafik)
        <details class="nav-pilih" id="nav-trafik">
            <summary @class(['aktif' => request()->routeIs('trafik', 'trafik.*')])>{{ __('Network Monitoring') }} <x-ikon nama="bawah" /></summary>
            <nav aria-label="{{ __('Network Monitoring') }}">
                @foreach ($halamanTrafik as $rute => $nama)
                    <a href="{{ route($rute) }}" @if (request()->routeIs($rute)) aria-current="page" @endif>{{ $nama }}</a>
                @endforeach
            </nav>
        </details>
    @endif
</div>
