{{-- Keterangan sinkron dari dev.jwi.id di atas halaman yang datanya ikut disinkron. --}}
@php
    use App\Services\Pemantauan\Waktu;
    use App\Services\Sinkron;
    $berhasil = Sinkron::diatur() ? Sinkron::catatan('berhasil') : null;
    $admin = auth()->user()->isAdmin();
    $galat = Sinkron::diatur() && $admin ? Sinkron::catatan('galat') : null;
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
            <form method="post" action="{{ route('sinkron') }}">@csrf<button>{{ __('Sinkronkan sekarang') }}</button></form>
        @endif
    </div>
@endif
