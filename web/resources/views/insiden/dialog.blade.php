{{-- Pop up lihat dan hapus untuk js/sla.js. $sebutan = nama satu data. --}}
<dialog class="rak-dialog is-detail" id="dialog-lihat" aria-labelledby="judul-lihat">
    <div class="rak-dialog-kepala">
        <h2 id="judul-lihat">View {{ $sebutan }}</h2>
        <button type="button" data-tutup aria-label="{{ __('Tutup') }}"><x-ikon nama="silang" /></button>
    </div>
    <dl class="rak-detail" id="isi-lihat"></dl>
    <div class="rak-dialog-aksi is-kanan"><button type="button" class="rak-abu" data-tutup>{{ __('Tutup') }}</button></div>
</dialog>

{{-- Tanpa hapus = pemberitahuan saja. --}}
<dialog class="rak-dialog is-tanya" id="dialog-tanya" aria-labelledby="judul-tanya">
    <span class="rak-seru" aria-hidden="true">!</span>
    <h2 id="judul-tanya"></h2>
    <p></p>
    <form method="post">
        @csrf
        @method('delete')
        <div class="rak-dialog-aksi">
            <button class="rak-merah" data-ya>{{ __('Ya, Hapus!') }}</button>
            <button type="button" class="rak-abu" data-tutup autofocus></button>
        </div>
    </form>
</dialog>
