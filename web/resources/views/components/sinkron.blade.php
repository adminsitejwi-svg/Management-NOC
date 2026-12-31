{{-- Keterangan sinkron dari dev.jwi.id di atas halaman yang datanya ikut disinkron. --}}
@props(['bagian' => ''])
@php
    use App\Services\Pemantauan\Waktu;
    use App\Services\Sinkron;
    $diatur = $bagian === 'gdoc' ? Sinkron::gdocDiatur() : Sinkron::diatur();
    $awalan = $bagian === 'gdoc' ? 'gdoc_' : '';
    $berhasil = $diatur ? Sinkron::catatan($awalan.'berhasil') : null;
    $admin = auth()->user()->isAdmin();
    $galat = $diatur && $admin ? Sinkron::catatan($awalan.'galat') : null;
@endphp
@if ($berhasil || $galat)
    <div class="info-sinkron @if ($galat) is-galat @endif">
        <x-ikon nama="segar" />
        <span>
            @if ($berhasil)
                {{ __('Data dari :portal, sinkron terakhir :waktu WIB.', ['portal' => Sinkron::portal(), 'waktu' => Waktu::format('d-m-Y H:i', (int) $berhasil)]) }}
            @else
                {{ __('Belum tersambung ke :portal.', ['portal' => Sinkron::portal()]) }}
            @endif
            @if ($galat) <b>{{ __('Gagal: :pesan', ['pesan' => $galat]) }}</b> @endif
        </span>
        @if ($admin)
            <form method="post" action="{{ route($bagian === 'gdoc' ? 'link-gdoc.sinkron' : 'sinkron') }}">@csrf<button class="tombol tombol-utama"><x-ikon nama="segar" />{{ __('Sinkronkan sekarang') }}</button></form>
        @endif
    </div>
@endif
