// Hitung mundur masa berlaku kode. Server tetap yang menentukan kode masih berlaku atau tidak.
(() => {
    const form = document.getElementById('form-kode');
    const hitung = document.getElementById('hitung');
    const kolom = document.getElementById('kode');
    const tombol = document.getElementById('tombol-kode');
    const sisaAwal = Number(form.dataset.sisa);
    let mulai = Date.now();

    const detak = () => {
        // Selama layar "Memuat halaman" menutupi form, waktunya belum berjalan.
        if (document.querySelector('.memuat:not(.memuat-selesai)')) {
            mulai = Date.now();
        }
        // Dihitung dari jam, bukan jumlah detak, karena tab di belakang diperlambat browser.
        const sisa = Math.max(0, Math.ceil(sisaAwal - (Date.now() - mulai) / 1000));
        hitung.querySelector('b').textContent = `${Math.floor(sisa / 60)}:${String(sisa % 60).padStart(2, '0')}`;

        if (sisa === 0) {
            clearInterval(jam);
            hitung.hidden = true;
            document.getElementById('habis').hidden = false;
            kolom.disabled = true;
            tombol.hidden = true;
        }
    };

    const jam = setInterval(detak, 250);
    detak();

    // Kembali lewat tombol Back yang diambil dari memori browser: muat ulang supaya waktunya mulai dari awal.
    window.addEventListener('pageshow', (event) => {
        if (event.persisted) {
            location.reload();
        }
    });
})();
