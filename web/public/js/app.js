// Cegah klik ganda selama pengecekan berjalan.
document.addEventListener('submit', (event) => {
    if (event.submitter) {
        // Ditunda sebentar: tombol yang sudah mati tidak ikut mengirim nilainya.
        setTimeout(() => {
            // Tidak jadi meninggalkan halaman (ditangani skrip halamannya, atau hanya menutup dialog): tombolnya tetap bisa dipakai.
            if (event.defaultPrevented || event.submitter.formMethod === 'dialog' || event.target.method === 'dialog') {
                return;
            }
            event.submitter.disabled = true;
            event.submitter.dataset.terkirim = '';
        });
    }
});

// Aktifkan lagi tombol yang tadi dikirim bila halaman dibuka lewat tombol Kembali di browser.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('[data-terkirim]').forEach((tombol) => {
        tombol.disabled = false;
        delete tombol.dataset.terkirim;
    });
});
