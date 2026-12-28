{{-- Nomor dan perusahaan, sama di semua Technical Support Report. --}}
<section class="rak-panel rak-isian">
    <div>
        <label for="nomor">{{ $labelNomor }}</label>
        <input id="nomor" value="{{ $nomor }}" readonly>
        @unless ($s)<small>{{ __('Dibuat otomatis saat disimpan.') }}</small>@endunless
    </div>
    <div>
        <label for="perusahaan">{{ __('Perusahaan / Logo') }} <b>*</b></label>
        <select required {{ $isian('perusahaan') }}>
            <option value="">{{ __('-- Pilih :x --', ['x' => __('Perusahaan')]) }}</option>
            @foreach (array_keys(App\Services\Survei\Dokumen::PERUSAHAAN) as $p)
                <option value="{{ $p }}" data-logo="{{ asset(App\Services\Survei\Dokumen::logo($p)) }}" @selected($teks('perusahaan') === $p)>{{ $p }}</option>
            @endforeach
        </select>
        @include('survei.galat', ['k' => 'perusahaan'])
        <img class="insiden-logo" id="logo" alt="" hidden>
    </div>
</section>
