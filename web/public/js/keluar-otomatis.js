// Keluar otomatis bila tidak ada aktivitas (mouse, keyboard, sentuhan) selama data-batas detik, lalu ke halaman login.
// Waktu terakhirnya dipakai bersama semua tab, jadi tab yang diam tidak mengeluarkan pengguna yang bekerja di tab lain.
window.KeluarOtomatis = (() => {
    const atur = document.currentScript.dataset;
    const BATAS = Number(atur.batas) * 1000;
    const KABAR = Math.min(60000, BATAS / 3); // paling sering server diberi kabar
    const KUNCI = 'aktivitas';

    let terakhir = Date.now();
    let dikabari = Date.now(); // membuka halaman sudah dicatat server
    let keluarBerjalan = false;

    const catat = () => {
        terakhir = Date.now();
        try { localStorage.setItem(KUNCI, terakhir); } catch { /* penyimpanan diblokir: dihitung per tab */ }
    };
    const diam = () => {
        try { terakhir = Math.max(terakhir, Number(localStorage.getItem(KUNCI)) || 0); } catch { /* lihat di atas */ }
        return Date.now() - terakhir >= BATAS;
    };
    const kirim = (alamat, isi = {}) => fetch(alamat, {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': atur.token },
        body: JSON.stringify(isi),
    });

    const api = {
        /** Diisi halaman yang punya pekerjaan belum tersimpan; hasil false = tetap di halaman ini. */
        sebelum: null,
        aktif: null,
        pantau: null,
    };

    const keluar = async () => {
        if (keluarBerjalan) {
            return;
        }
        keluarBerjalan = true;
        const pindah = (await api.sebelum?.()) !== false;
        try { await kirim(atur.keluar, { diam: 1 }); } catch { /* jaringan putus: server mengeluarkannya sendiri */ }
        if (pindah) {
            location.replace(atur.login);
            return;
        }
        catat();
        keluarBerjalan = false;
    };

    api.aktif = async () => {
        // Diperiksa dulu: gerakan pertama setelah laptop bangun tidak boleh menghidupkan sesi yang sudah lewat batas.
        if (keluarBerjalan) {
            return;
        }
        if (diam()) {
            keluar();
            return;
        }
        if (Date.now() - terakhir >= 1000) {
            catat();
        }
        if (Date.now() - dikabari >= KABAR) {
            dikabari = Date.now();
            try {
                if ((await kirim(atur.aktivitas)).status === 401) {
                    keluar();
                }
            } catch { /* dicoba lagi di kabar berikutnya */ }
        }
    };

    api.pantau = (jendela) => {
        let letak = '';
        ['pointerdown', 'keydown', 'wheel', 'touchmove'].forEach((e) => jendela.addEventListener(e, api.aktif, { capture: true, passive: true }));
        // Browser ikut mengirim pointermove saat isi halaman berubah di bawah mouse yang diam.
        jendela.addEventListener('pointermove', (e) => {
            const kini = `${e.screenX},${e.screenY}`;
            if (letak && kini !== letak) {
                api.aktif();
            }
            letak = kini;
        }, { capture: true, passive: true });
    };

    const periksa = () => diam() && keluar();

    catat();
    api.pantau(window);
    setInterval(periksa, Math.min(5000, BATAS / 10));
    document.addEventListener('visibilitychange', periksa);
    addEventListener('pageshow', periksa);

    return api;
})();
