{{-- Dialog Export PDF tab History: pilih perusahaan / logo. --}}
<dialog class="dialog" id="dialog-ekspor" aria-labelledby="judul-ekspor">
    <form>
        <h2 id="judul-ekspor">Export PDF</h2>
        <div class="hs-perusahaan">
            <label for="pilih-perusahaan">{{ __('Perusahaan / Logo') }}</label>
            <select id="pilih-perusahaan" required>
                <option value="">{{ __('Pilih perusahaan') }}</option>
                @foreach (App\Services\Pemantauan\LaporanSensor::PERUSAHAAN as $slug => [$label])
                    <option value="{{ $slug }}" data-logo="{{ asset("logo/perusahaan/{$slug}.png") }}">{{ $label }}</option>
                @endforeach
            </select>
            <div class="hs-logo" hidden><img alt=""></div>
        </div>
        <div class="dialog-aksi"><button type="button" class="tombol" data-tutup>{{ __('Batal') }}</button><button class="tombol tombol-utama">Export</button></div>
    </form>
</dialog>
