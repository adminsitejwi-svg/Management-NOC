// Cegah klik ganda selama pengecekan berjalan.
document.addEventListener('submit', (event) => {
    if (event.submitter) {
        // Ditunda sebentar: tombol yang sudah mati tidak ikut mengirim nilainya.
        setTimeout(() => {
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
