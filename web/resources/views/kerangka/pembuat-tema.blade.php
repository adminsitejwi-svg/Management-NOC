{{-- Panel untuk membuat tema sendiri (js/pembuat-tema.js). Tersimpan di browser ini. --}}
<div popover="manual" id="pembuat" class="pembuat" role="dialog" aria-labelledby="pembuat-judul">
    <div class="pembuat-kepala"><h2 id="pembuat-judul">{{ __('Tema kustom') }}</h2><button type="button" class="bulat bulat-polos" data-batal aria-label="{{ __('Batal') }}"><x-ikon nama="silang" /></button></div>
    <div class="pembuat-isi">
        <h3>{{ __('Mulai dari') }}</h3>
        <div class="pembuat-awal"></div>
        <h3>{{ __('Warna') }}</h3>
        @foreach (['utama' => 'Warna utama', 'latar' => 'Latar halaman', 'sisi' => 'Sidebar', 'isi' => 'Kartu dan kolom', 'tinta' => 'Tulisan'] as $bagian => $label)
            <div class="pembuat-warna">
                <label for="k-{{ $bagian }}">{{ __($label) }}</label>
                <input type="text" data-hex="{{ $bagian }}" maxlength="7" spellcheck="false" autocomplete="off" aria-label="{{ __('Kode warna :nama', ['nama' => Str::lower(__($label))]) }}">
                <input type="color" id="k-{{ $bagian }}" data-bagian="{{ $bagian }}">
            </div>
        @endforeach
        <label class="pembuat-otomatis"><span>{{ __('Atur warna tulisan otomatis') }}</span><input type="checkbox" role="switch" class="saklar" id="k-otomatis" checked></label>
        <div class="pembuat-peringatan" role="status" hidden>{{ __('Tulisan sulit dibaca dengan warna ini.') }} <button type="button" id="k-perbaiki">{{ __('Perbaiki') }}</button></div>
        <button type="button" class="pembuat-hapus" id="k-hapus">{{ __('Hapus tema kustom') }}</button>
    </div>
    <div class="pembuat-kaki"><button type="button" data-batal>{{ __('Batal') }}</button><button type="button" class="utama" id="k-simpan">{{ __('Simpan tema') }}</button></div>
</div>
