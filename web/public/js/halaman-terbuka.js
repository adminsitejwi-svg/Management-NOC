// Melapor ke server saat tab ini ditutup; setelah tab terakhir ditutup, pengguna harus login lagi.
// Aplikasi browser yang dimatikan paksa tidak sempat melapor, jadi tab yang baru dibuka juga memeriksa apakah masih ada tab lain.
(() => {
    const { id, buka, tutup, token, baru } = document.currentScript.dataset;
    const KUNCI = 'halaman-tab'; // sessionStorage: 'terbuka', atau waktu (ms) halaman terakhir di tab ini ditinggalkan
    const NAMA = 'halaman-terbuka'; // Web Lock yang dipegang setiap halaman selama masih hidup
    const PINDAH = 30000; // pindah atau memuat ulang halaman tidak pernah selama ini
    let lepas = null;
    let keluar = false;

    const tulis = (isi) => { try { sessionStorage.setItem(KUNCI, isi); } catch { /* penyimpanan diblokir: cukup laporan ke server */ } };
    const tabLama = () => {
        try {
            const isi = sessionStorage.getItem(KUNCI);
            return isi === 'terbuka' ? document.wasDiscarded === true : Date.now() - Number(isi ?? 0) < PINDAH;
        } catch {
            return true;
        }
    };
    const kirim = (alamat, isi) => fetch(alamat, {
        method: 'POST',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
        body: JSON.stringify(isi),
    });
    const pegang = () => {
        tulis('terbuka');
        navigator.locks?.request(NAMA, { mode: 'shared' }, () => new Promise((selesai) => { lepas = selesai; })).catch(() => {});
    };
    const lapor = async () => {
        try {
            if ([401, 419].includes((await kirim(buka, { id })).status)) {
                keluar = true;
                location.reload(); // server mengarahkan ke login
            }
        } catch { /* jaringan putus */ }
    };

    const mulai = async () => {
        if (baru === undefined && navigator.locks && !tabLama()) {
            document.documentElement.style.visibility = 'hidden';
            const { held } = await navigator.locks.query();
            if (!held.some((k) => k.name === NAMA)) {
                let status = 0;
                try { ({ status } = await kirim(tutup, { semua: true })); } catch { /* halaman yang dimuat ulang memeriksa lagi */ }
                // Ditolak server = sesinya tidak keluar; memuat ulang hanya akan berputar terus.
                if (status < 400 || [401, 419].includes(status)) {
                    keluar = true;
                    location.reload();
                    return;
                }
            }
            document.documentElement.style.visibility = '';
        }
        pegang();
    };

    addEventListener('pagehide', () => {
        if (keluar) {
            return;
        }
        tulis(Date.now());
        lepas?.();
        const isi = new FormData();
        isi.set('_token', token);
        isi.set('id', id);
        navigator.sendBeacon(tutup, isi);
    });
    addEventListener('pageshow', (event) => {
        if (event.persisted) { // tombol Kembali: halaman lama tampil lagi tanpa meminta ke server
            pegang();
            lapor();
        }
    });

    if (document.prerendering) { // dimuat lebih dulu oleh browser, belum tentu dibuka
        document.addEventListener('prerenderingchange', () => mulai().then(() => keluar || lapor()), { once: true });
    } else {
        mulai();
    }
})();
