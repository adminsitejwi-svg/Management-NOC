/* Grafik "5 Menit" & "10 Menit" per detik (Traffic Monitoring & NMS Management), dari nms-detik.js di portal dev.jwi.id.
   Meminta titik baru lalu menyusun jendela grafik; penyangganya selalu 600 detik supaya ganti 5 <-> 10 Menit tidak mengulang.
   o.url(sejak, lama), o.jendela() (detik), o.terima(D), o.gagal(), o.status(teks, galat), o.lokal, o.kata(k) */
window.TrafikDetik = (o) => {
    const JENDELA = 600;          // detik
    const WIB = 7 * 3600 * 1000;  // jam selalu WIB, sama dengan server
    const LAMA = o.lokal ? 0 : 9; // lewat internet: satu permintaan per 10 detik, supaya kuota ngrok tidak cepat habis
    const jam = (detik) => new Date(detik * 1000 + WIB).toISOString().slice(11, 19);

    let titik = new Map(); // detik -> [rx, tx]
    let metrik = new Map(); // detik -> [latency, loss, cpu, ram]; hanya NMS
    let akhirMetrik = 0;
    let [akhir, terakhir, jalan, versi, timer, batal, gagal, ke] = [0, null, false, 0, null, null, 0, 0];

    const ringkas = (data) => {
        const v = data.filter((x) => x !== null);
        return { n: v.length, rata: v.length ? v.reduce((a, b) => a + b, 0) / v.length : null, maks: v.length ? Math.max(...v) : null };
    };

    const susun = (sekarang) => {
        const ujung = Math.floor(sekarang / 1000);
        [titik, metrik].forEach((m) => m.forEach((_, k) => k <= ujung - JENDELA && m.delete(k)));
        const [label, rx, tx, loss] = [[], [], [], []];
        for (let s = ujung - o.jendela() + 1; s <= ujung; s++) {
            const t = titik.get(s);
            label.push(jam(s));
            rx.push(t ? t[0] : null);
            tx.push(t ? t[1] : null);
            loss.push(metrik.get(s)?.[1] ?? null);
        }
        const t = titik.get(Math.floor(akhir / 1000));
        const m = metrik.get(Math.floor(akhirMetrik / 1000));
        return { sekarang, label, rx, tx, kini: t ? { rx: t[0], tx: t[1], waktu: jam(Math.floor(akhir / 1000)) } : null, ringkas: { rx: ringkas(rx), tx: ringkas(tx) }, metrik: m ? { nilai: m, loss: ringkas(loss).rata } : null };
    };

    /** Titik terbaru yang sudah dimiliki; deret yang masih kosong tidak ikut dihitung. */
    const sejak = () => (akhir && akhirMetrik ? Math.min(akhir, akhirMetrik) : akhir || akhirMetrik);

    const jadwalkan = (ms) => {
        clearTimeout(timer);
        if (jalan) {
            timer = setTimeout(minta, ms);
        }
    };

    async function minta() {
        if (!jalan || document.hidden) {
            return; // tab tidak terlihat: berhenti, dilanjutkan saat dibuka lagi
        }
        const [v, mulai, kontrol] = [versi, performance.now(), new AbortController()];
        batal = kontrol;
        const habis = setTimeout(() => kontrol.abort(), 10000 + LAMA * 1000);
        let tunggu = 1000;
        try {
            const r = await fetch(o.url(sejak(), ke++ ? LAMA : 0), { signal: kontrol.signal, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!r.ok) {
                throw new Error(r.status);
            }
            const isi = await r.json();
            if (v !== versi) {
                return;
            }
            gagal = 0;
            isi.traffic.forEach(([t, rx, tx]) => {
                titik.set(Math.floor(t / 1000), [rx, tx]);
                akhir = Math.max(akhir, t);
            });
            isi.metrik?.forEach(([t, ...nilai]) => {
                metrik.set(Math.floor(t / 1000), nilai);
                akhirMetrik = Math.max(akhirMetrik, t);
            });
            terakhir = { ...susun(isi.sekarang), sumber: isi.sumber };
            o.terima(terakhir);
            o.status(isi.pesan || o.kata(o.lokal ? 'Diperbarui tiap detik' : 'Data per detik, diperbarui tiap 10 detik'), Boolean(isi.pesan));
            tunggu = isi.pesan ? 5000 : 1000;
        } catch {
            if (v !== versi) {
                return;
            }
            gagal++;
            if (gagal >= 2) {
                o.status(o.kata('Data per detik belum bisa diambil, mencoba lagi...'), true);
            }
            o.gagal();
            tunggu = Math.min(10000, 1000 * (gagal + 1));
        } finally {
            clearTimeout(habis);
            if (v === versi) {
                batal = null;
            }
        }
        jadwalkan(Math.max(50, tunggu - (performance.now() - mulai)));
    }

    const kosongkan = () => {
        versi++;
        clearTimeout(timer);
        batal?.abort();
        titik = new Map();
        metrik = new Map();
        akhirMetrik = 0;
        [akhir, terakhir, batal, gagal, ke] = [0, null, null, 0, 0];
    };

    document.addEventListener('visibilitychange', () => jalan && !document.hidden && !batal && jadwalkan(0));

    return {
        mulai() {
            kosongkan();
            jalan = true;
            jadwalkan(0);
        },
        mati() {
            jalan = false;
            kosongkan();
        },
        aktif: () => jalan,
        data: () => terakhir,
        /** Lebar jendela berubah: disusun ulang tanpa menunggu permintaan berikutnya. */
        susunUlang() {
            terakhir = { ...susun(terakhir.sekarang), sumber: terakhir.sumber };
            o.terima(terakhir);
        },
    };
};
