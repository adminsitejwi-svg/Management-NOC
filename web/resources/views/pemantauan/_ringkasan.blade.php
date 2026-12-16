{{-- Kartu angka di atas daftar; sekaligus penyaring status. Angkanya diisi js/pemantauan.js. --}}
<div class="pantau-angka" role="group" aria-label="{{ __('Saring menurut status') }}">
    @foreach ([
        '' => ['server', '', 'Total Device', 'Perangkat terdaftar'],
        'Up' => ['centang', 'baik', 'Up', 'SNMP membalas'],
        'Down' => ['silang', 'bahaya', 'Down', 'Tidak membalas SNMP'],
        'lain' => ['jam', 'waspada', 'Belum Termonitor', 'Unknown / nonaktif / v3 pending'],
    ] as $saring => [$ikon, $warna, $judul, $ket])
        <button type="button" data-saring="{{ $saring }}" aria-pressed="{{ $saring === '' ? 'true' : 'false' }}" @if ($warna) style="--warna: var(--{{ $warna }})" @endif>
            <span class="ikon-bulat"><x-ikon :nama="$ikon" /></span>
            <span><small>{{ __($judul) }}</small><strong data-angka>-</strong><small>{{ __($ket) }}</small></span>
        </button>
    @endforeach
</div>
