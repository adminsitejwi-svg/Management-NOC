{{-- Pertanyaan hapus dan pemberitahuan dari js/sla.js. Tanpa hapus = pemberitahuan saja. --}}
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
