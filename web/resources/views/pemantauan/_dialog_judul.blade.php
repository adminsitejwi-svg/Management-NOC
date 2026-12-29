{{-- Dialog untuk js/pohon-judul.js: tambah/ubah judul, hapus judul, dan memindahkan isi yang sudah ada.
     $aksi = alamat pemindahan, $isian = nama isiannya, $baris = [id, nama, keterangan, tempat], $perusahaan boleh tidak ada. --}}
<dialog class="dialog dialog-akses dialog-sempit" id="dialog-judul" aria-labelledby="nama-dialog-judul">
    <form method="post">
        @csrf
        <input type="hidden" name="_method" value="post"><input type="hidden" name="parent_id">
        <header><h2 id="nama-dialog-judul"></h2><button type="button" class="tutup" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button></header>
        <div class="dialog-isi">
            @isset($perusahaan)<label>{{ __('Perusahaan') }}<input value="{{ $perusahaan }}" readonly tabindex="-1"></label>@endisset
            <label data-sub>{{ __('Judul') }}<select data-judul></select></label>
            <label data-sub>{{ __('Induk Sub Judul') }}<select data-subjudul></select><small class="redup">{{ __('Pilih bila sub judul ini berada di dalam sub judul lain.') }}</small></label>
            <label><span data-label></span><input name="nama" required maxlength="150" autocomplete="off"></label>
        </div>
        <div class="dialog-aksi"><button type="button" class="tombol" data-tutup>{{ __('Batal') }}</button><button class="tombol tombol-utama">{{ __('Simpan') }}</button></div>
    </form>
</dialog>

<dialog class="dialog" id="dialog-hapus-judul" aria-labelledby="judul-hapus-judul">
    <form method="post">
        @csrf
        @method('delete')
        <h2 id="judul-hapus-judul">{{ __('Hapus judul?') }}</h2>
        <p><strong></strong><br>{{ $teks['hapus'] }}</p>
        <div class="dialog-aksi"><button type="button" class="tombol" data-tutup autofocus>{{ __('Batal') }}</button><button class="tombol tombol-bahaya">{{ __('Ya, hapus') }}</button></div>
    </form>
</dialog>

<dialog class="dialog dialog-akses" id="dialog-pilih" aria-labelledby="judul-pilih">
    <form method="post" action="{{ $aksi }}">
        @csrf
        <input type="hidden" name="judul_id">
        <header><h2 id="judul-pilih">{{ $teks['judul'] }}</h2><button type="button" class="tutup" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button></header>
        <div class="dialog-isi">
            <div class="dua">
                <label>{{ __('Judul') }}<select data-judul required></select></label>
                <label>{{ __('Sub Judul') }}<select data-subjudul></select></label>
            </div>
            <label>{{ $teks['label'] }}<input type="search" data-cari placeholder="{{ $teks['cari'] }}" autocomplete="off"></label>
            <div class="pilih-device">
                @forelse ($baris as [$nomor, $nama, $ket, $tempat])
                    <label><input type="checkbox" name="{{ $isian }}[]" value="{{ $nomor }}"><span><strong>{{ $nama }}</strong> ({{ $ket }})<small>{{ $tempat }}</small></span></label>
                @empty
                    <p class="redup">{{ $teks['kosong'] }}</p>
                @endforelse
            </div>
            <small class="redup">{{ $teks['catatan'] }}</small>
        </div>
        <div class="dialog-aksi"><button type="button" class="tombol" data-tutup>{{ __('Batal') }}</button><button class="tombol tombol-utama">{{ __('Simpan') }}</button></div>
    </form>
</dialog>
