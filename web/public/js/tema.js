// Tema dan warna utama. Dipasang di <head> tanpa defer supaya warnanya benar sebelum halaman tampil.
(() => {
    const akar = document.documentElement;
    const sistemGelap = matchMedia('(prefers-color-scheme: dark)');
    const simpan = (kunci, nilai) => { try { localStorage.setItem(kunci, nilai); } catch { /* tetap berlaku di halaman ini */ } };
    const baca = (kunci) => { try { return localStorage.getItem(kunci); } catch { return null; } };

    // Nama tema: [mode, warna utama bawaannya].
    const TEMA = {
        terang: ['terang', 'biru'], gelap: ['gelap', 'langit'],
        luxury: ['terang', 'merah'], retro: ['terang', 'batu'], arctic: ['terang', 'toska'], nature: ['terang', 'hijau'],
        ember: ['gelap', 'persik'], dracula: ['gelap', 'ungu'], midnight: ['gelap', 'senja'],
    };
    const WARNA = Object.values(TEMA).map(([, warna]) => warna);

    // Tema buatan pengguna: lima warna, sisanya dihitung supaya tulisan selalu terbaca.
    const BAGIAN = ['utama', 'latar', 'sisi', 'isi', 'tinta'];
    const sah = (k) => k && BAGIAN.every((b) => /^#[0-9a-f]{6}$/i.test(k[b]));
    const rgb = (hex) => [1, 3, 5].map((i) => parseInt(hex.slice(i, i + 2), 16));
    const terang = (hex) => {
        const [m, h, b] = rgb(hex).map((x) => (x / 255 <= .04045 ? x / 255 / 12.92 : ((x / 255 + .055) / 1.055) ** 2.4));
        return .2126 * m + .7152 * h + .0722 * b;
    };
    const kontras = (a, b) => {
        const [x, y] = [terang(a), terang(b)].sort((p, q) => q - p);
        return (x + .05) / (y + .05);
    };
    const campur = (a, b, bagian) => `#${rgb(a).map((x, i) => Math.round(x * bagian + rgb(b)[i] * (1 - bagian)).toString(16).padStart(2, '0')).join('')}`;
    const tulisan = (latar) => (kontras('#1b2124', latar) >= kontras('#f3f7f9', latar) ? '#1b2124' : '#f3f7f9');
    // Warna utama digeser ke arah warna tulisan sampai cukup jelas di atas latarnya.
    const sebagaiTulisan = (warnaUtama, latar) => {
        const tuju = tulisan(latar);
        let hasil = warnaUtama;
        for (let n = 1; n > 0 && kontras(hasil, latar) < 4.8; n -= .05) {
            hasil = campur(warnaUtama, tuju, n);
        }
        return hasil;
    };
    const pasangKustom = (k) => {
        const nilai = {
            ...Object.fromEntries(BAGIAN.map((b) => [b, k[b]])),
            'di-utama': kontras('#ffffff', k.utama) >= 3.6 ? '#ffffff' : '#06080a',
            'utama-teks': sebagaiTulisan(k.utama, k.latar),
            'sisi-tinta': tulisan(k.sisi),
            'sisi-utama-teks': sebagaiTulisan(k.utama, k.sisi),
        };
        Object.entries(nilai).forEach(([b, v]) => akar.style.setProperty(`--k-${b}`, v));
    };
    let kustom = null;
    try { kustom = JSON.parse(baca('tema-kustom')); } catch { /* isinya rusak: anggap belum ada */ }
    kustom = sah(kustom) ? kustom : null;

    let nama = baca('tema');
    nama = nama === 'sistem' || TEMA[nama] || (nama === 'kustom' && kustom) ? nama : 'terang';
    let warna = WARNA.includes(baca('warna')) ? baca('warna') : null; // null: ikut warna bawaan tema

    const pasang = () => {
        if (kustom) {
            pasangKustom(kustom);
        }
        if (nama === 'kustom') {
            akar.dataset.tema = terang(kustom.latar) < .18 ? 'gelap' : 'terang';
            akar.dataset.gaya = akar.dataset.warna = 'kustom';
            dispatchEvent(new Event('temaganti'));
            return;
        }
        const dipakai = nama === 'sistem' ? (sistemGelap.matches ? 'gelap' : 'terang') : nama;
        akar.dataset.tema = TEMA[dipakai][0];
        akar.dataset.gaya = dipakai;
        akar.dataset.warna = warna ?? TEMA[dipakai][1];
        dispatchEvent(new Event('temaganti'));
    };
    window.Tema = {
        get nama() { return nama; },
        get gelap() { return akar.dataset.tema === 'gelap'; },
        get warna() { return akar.dataset.warna; },
        get kustom() { return kustom; },
        kontras,
        tulisan,
        campur,
        atur(nilai) {
            nama = nilai;
            warna = null;
            simpan('tema', nilai);
            simpan('warna', '');
            pasang();
        },
        aturWarna(nilai) {
            warna = nilai;
            simpan('warna', nilai);
            pasang();
        },
    };
    /** Memperlihatkan warna tanpa menyimpan; null mengembalikan tema yang tersimpan. */
    Tema.pratinjau = (k) => {
        if (k) {
            pasangKustom(k);
            akar.dataset.tema = terang(k.latar) < .18 ? 'gelap' : 'terang';
            akar.dataset.gaya = akar.dataset.warna = 'kustom';
        } else {
            pasang();
        }
    };
    Tema.simpanKustom = (k) => {
        kustom = k;
        nama = 'kustom';
        simpan('tema-kustom', JSON.stringify(k));
        simpan('tema', nama);
        pasang();
    };
    Tema.hapusKustom = () => {
        kustom = null;
        simpan('tema-kustom', '');
        if (nama === 'kustom') {
            Tema.atur('terang');
        } else {
            pasang();
        }
    };
    pasang();
    sistemGelap.addEventListener('change', pasang);

    // Tombol bulan/matahari di halaman akun.
    document.addEventListener('DOMContentLoaded', () => {
        const tombol = document.querySelector('.ganti-tema');
        if (!tombol) {
            return;
        }
        const beriNama = () => {
            tombol.title = Tema.gelap ? tombol.dataset.terang : tombol.dataset.gelap;
            tombol.setAttribute('aria-label', tombol.title);
        };
        tombol.addEventListener('click', () => Tema.atur(Tema.gelap ? 'terang' : 'gelap'));
        addEventListener('temaganti', beriNama);
        beriNama();
    });
})();
