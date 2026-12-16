{{-- Tab History tiap sensor: pilihan rentang + laporan sensor itu sendiri, susunannya mengikuti History Monitoring di NMS dev.jwi.id. --}}
<div id="sdHistory" role="tabpanel" @if ($aktif !== 'history') hidden @endif>
    <div class="hs-saring">
        <div>
            <span class="hs-label" id="label-rentang">{{ __('Rentang') }}</span>
            <div class="hs-seg" role="group" aria-labelledby="label-rentang">
                <button type="button" data-mode="periode" aria-pressed="{{ $history['custom'] ? 'false' : 'true' }}">{{ __('Periode') }}</button>
                <button type="button" data-mode="custom" aria-pressed="{{ $history['custom'] ? 'true' : 'false' }}">{{ __('Tanggal Custom') }}</button>
            </div>
        </div>
        <div data-untuk="periode" @if ($history['custom']) hidden @endif>
            <span class="hs-label" id="label-periode">{{ __('Periode') }}</span>
            <div class="hs-seg" role="group" aria-labelledby="label-periode">
                @foreach (App\Services\Pemantauan\LaporanSensor::PERIODE as $kode => [$label])
                    <button type="button" data-periode="{{ $kode }}" aria-pressed="{{ $kode === $history['periode'] ? 'true' : 'false' }}">{{ __($label) }}</button>
                @endforeach
            </div>
        </div>
        @foreach (['mulai' => 'Tanggal mulai', 'akhir' => 'Tanggal akhir'] as $nama => $label)
            <label data-untuk="custom" @if (! $history['custom']) hidden @endif>
                <span class="hs-label">{{ __($label) }}</span>
                <input type="date" id="hs-{{ $nama }}" value="{{ $history[$nama] }}" min="{{ $history['batas'][0] }}" max="{{ $history['batas'][1] }}">
            </label>
        @endforeach
        <button type="button" class="tombol" id="hs-ekspor"><x-ikon nama="unduh" /> Export PDF</button>
    </div>
    <p class="hs-ket"><x-ikon nama="kalender" /> <span><span id="hs-rentang"></span>{{ __('Riwayat disimpan :lama hari. Data yang lebih lama dari :rinci hari tersimpan per jam atau per hari.', ['lama' => App\Services\Pemantauan\LaporanSensor::PALING_LAMA, 'rinci' => $history['rinci']]) }}</span></p>
    <p class="hs-ket" id="hs-detik" hidden><x-ikon nama="denyut" /> <span></span></p>

    <div id="hs-laporan">@include('pemantauan._laporan_sensor')</div>
</div>
