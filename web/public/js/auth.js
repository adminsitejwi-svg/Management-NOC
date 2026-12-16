// Tombol mata: tampilkan atau sembunyikan kata sandi.
document.querySelectorAll('.mata').forEach((tombol) => {
    const input = document.getElementById(tombol.getAttribute('aria-controls'));

    const atur = (terlihat) => {
        input.type = terlihat ? 'text' : 'password';
        tombol.setAttribute('aria-pressed', String(terlihat));
        tombol.title = terlihat ? tombol.dataset.sembunyi : tombol.dataset.tampil;
    };

    tombol.addEventListener('click', () => atur(input.type === 'password'));
    // Kembalikan ke tersembunyi saat dikirim, supaya browser tidak menyimpannya sebagai teks biasa.
    input.form.addEventListener('submit', () => atur(false));
});
