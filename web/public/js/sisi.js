// Keadaan sidebar, diingat di browser ini:
// 'sisi' = ditutup seluruhnya (tombol garis tiga), 'sisi-lebar' = diciutkan menjadi ikon (garis di tepi sidebar).
// Mulai 1200px mengikuti pilihan pengguna; di 900-1199px selalu mulai dari sidebar ikon; di bawahnya berupa laci.
// Dipasang di <head> tanpa defer supaya susunannya tidak bergeser setelah halaman tampil.
(() => {
    const kelas = document.documentElement.classList;
    const lebar = matchMedia('(min-width: 1200px)');
    const baca = (kunci) => { try { return localStorage.getItem(kunci); } catch { return null; } };
    const pasang = () => {
        kelas.toggle('ciut', !lebar.matches || baca('sisi-lebar') === 'ciut');
        dispatchEvent(new Event('sisiganti'));
    };
    kelas.toggle('sisi-tutup', baca('sisi') === 'tutup');
    pasang();
    lebar.addEventListener('change', pasang);
})();
