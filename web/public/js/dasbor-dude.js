/* Dashboard: persen toko yang up dan yang down dari The Dude. Ditanya terus-menerus, isinya hanya dikirim server kalau ada yang berubah. */
(() => {
    const wadah = document.getElementById('data-dasbor-dude');
    if (!wadah) {
        return;
    }
    const D = JSON.parse(wadah.textContent);
    const id = (nama) => document.getElementById(nama);
    const kata = (k, g = {}) => Object.entries(g).reduce((t, [a, b]) => t.replace(`:${a}`, b), D.kata[k] ?? k);
    const bahasa = document.documentElement.lang;
    const angka = (n) => n.toLocaleString(bahasa);
    // Satu toko down tidak boleh dibulatkan menjadi 100% up.
    const persen = (n, dari) => {
        const p = dari ? (n / dari) * 100 : 0;
        return `${(n && n < dari ? Math.min(99.9, Math.max(0.1, p)) : p).toLocaleString(bahasa, { maximumFractionDigits: 1 })}%`;
    };
    const buat = (tag, kelas, ...isi) => {
        const e = document.createElement(tag);
        e.className = kelas;
        e.append(...isi);
        return e;
    };
    const JEDA = ['localhost', '127.0.0.1', '[::1]'].includes(location.hostname) ? 1000 : 3000;
    const BASI = 90; // detik; The Dude menulis datanya tiap ±20 detik

    let data = null, selisih = 0, pewaktu = 0, gagal = 0;
    const kini = () => Math.floor(Date.now() / 1000) + selisih;
    const lama = (n) => {
        n = Math.max(0, n);
        const b = [Math.floor(n / 86400), Math.floor(n / 3600) % 24, Math.floor(n / 60) % 60, n % 60];
        const i = b.findIndex((x) => x > 0);
        return i < 0 ? `0 ${D.satuan[3]}` : [i, i + 1].filter((x) => x < 4 && b[x]).map((x) => `${angka(b[x])} ${D.satuan[x]}`).join(' ');
    };

    const gambar = () => {
        for (const k of ['up', 'down']) {
            id(`dd-${k}`).textContent = data.jumlah ? persen(data[k], data.jumlah) : '–';
            id(`dd-${k}-banyak`).textContent = kata(':n toko', { n: angka(data[k]) });
            id(`dd-${k}-dari`).textContent = kata('dari :n toko', { n: angka(data.jumlah) });
            id(`dd-${k}-peta`).replaceChildren(...data.peta.map((p) => {
                const isi = buat('i', '');
                isi.style.width = `${p.jumlah ? (p[k] / p.jumlah) * 100 : 0}%`;
                const baris = buat('li', '', buat('span', '', p.nama), buat('b', '', persen(p[k], p.jumlah)), buat('em', '', isi));
                baris.title = `${p.nama}: ${angka(p[k])} / ${angka(p.jumlah)}`;
                return baris;
            }));
            const baru = data[`${k}_baru`];
            id(`dd-${k}-baru`).replaceChildren(...(baru.length ? baru : [null]).map((t) => {
                if (!t) {
                    return buat('li', 'redup', kata('Belum ada.'));
                }
                const waktu = buat('time', '', lama(kini() - t.sejak));
                waktu.dataset.sejak = t.sejak;
                const nama = buat('span', '', t.nama);
                nama.title = `${t.nama} · ${t.peta}`;
                return buat('li', '', nama, waktu);
            }));
        }
    };

    const kabar = () => {
        let teks = '';
        if (gagal > 2) {
            teks = kata('Data The Dude belum bisa diambil, mencoba lagi...');
        } else if (data && kini() - data.dibaca > BASI) {
            teks = kata('Data terakhir :t yang lalu, menunggu server The Dude...', { t: lama(kini() - data.dibaca) });
        }
        document.querySelectorAll('.dd-status').forEach((p) => {
            p.textContent = teks;
            p.hidden = !teks;
        });
    };

    const ambil = async () => {
        clearTimeout(pewaktu);
        try {
            const r = await fetch(`${D.alamat}?versi=${data?.versi ?? ''}`, { headers: { Accept: 'application/json' }, signal: AbortSignal.timeout(15000) });
            if ([401, 403, 419].includes(r.status)) {
                return; // sudah keluar atau aksesnya dicabut
            }
            if (!r.ok) {
                throw new Error(r.status);
            }
            const isi = await r.json();
            selisih = isi.sekarang - Math.floor(Date.now() / 1000);
            gagal = 0;
            if (isi.peta) {
                data = isi;
                gambar();
            } else if (data) {
                data.dibaca = isi.dibaca;
            }
        } catch {
            gagal++;
        }
        kabar();
        clearTimeout(pewaktu);
        if (!document.hidden) {
            pewaktu = setTimeout(ambil, gagal ? 5000 : JEDA);
        }
    };

    setInterval(() => document.querySelectorAll('.dd-baru time').forEach((t) => { t.textContent = lama(kini() - t.dataset.sejak); }), 1000);
    document.addEventListener('visibilitychange', () => (document.hidden ? clearTimeout(pewaktu) : ambil()));
    ambil();
})();
