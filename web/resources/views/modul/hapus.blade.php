{{-- Dibuka tombol [data-sop-hapus]; alamat dan namanya diisi js/sop.js. --}}
<dialog class="rak-dialog is-tanya" id="sop-tanya" aria-labelledby="sop-tanya-judul">
    <div class="rak-seru" aria-hidden="true">!</div>
    <h2 id="sop-tanya-judul">{{ __('Hapus judul ini?') }}</h2>
    <p>{{ __('Judul ini beserta semua bab dan gambarnya akan dihapus dan tidak dapat dikembalikan.') }}</p>
    <p><strong></strong></p>
    <form method="post" class="rak-dialog-aksi">
        @csrf @method('delete')
        <button class="rak-merah">{{ __('Hapus') }}</button>
        <button type="button" class="rak-abu" data-batal autofocus>{{ __('Batal') }}</button>
    </form>
</dialog>
