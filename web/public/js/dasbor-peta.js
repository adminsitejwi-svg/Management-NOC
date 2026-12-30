'use strict';
/* Dashboard: peta The Dude di balik tombol "Mau Lihat Map The dude?"; panah kiri/kanan pindah map. Datanya baru diambil setelah dibuka. */
document.addEventListener('DOMContentLoaded', () => {
    const $ = (id) => document.getElementById(id);

    // ---- Cahaya yang mengikuti kursor ----
    // Posisinya menyusul kursor sedikit demi sedikit supaya terasa meluncur; titik-titik latarnya ikut bergeser (css .spanduk).
    const kartu = $('pd'), diam = matchMedia('(prefers-reduced-motion: reduce)');
    let tuju = [0, 0], letak = null, bingkai = 0;
    function luncur() {
        const k = diam.matches ? 1 : 0.14;
        letak = letak.map((n, i) => n + (tuju[i] - n) * k);
        const sampai = letak.every((n, i) => Math.abs(tuju[i] - n) < 0.3);
        if (sampai) letak = [...tuju];
        kartu.style.setProperty('--px', `${letak[0].toFixed(1)}px`);
        kartu.style.setProperty('--py', `${letak[1].toFixed(1)}px`);
        bingkai = sampai ? 0 : requestAnimationFrame(luncur);
    }
    kartu.addEventListener('pointermove', (e) => {
        const r = kartu.getBoundingClientRect();
        tuju = [e.clientX - r.left, e.clientY - r.top];
        letak ??= [...tuju];
        kartu.classList.add('is-sorot');
        bingkai ||= requestAnimationFrame(luncur);
    });
    kartu.addEventListener('pointerleave', () => { kartu.classList.remove('is-sorot'); });

    if (!$('pd-buka')) return;
    const T = window.DudeData(JSON.parse($('data-dude').textContent));
    const TOKO = JSON.parse($('data-dasbor-dude').textContent).petaToko.map((n) => n.toLowerCase());
    let gambar = null, kini = null, daftar = [], terbuka = false, pewaktu = 0, mengambil = false;

    // Map toko lebih dulu menurut abjad, lalu map lain dari yang device-nya paling banyak. Map kosong dilewati.
    function susun() {
        const toko = (n) => TOKO.includes(n.trim().toLowerCase());
        daftar = Object.entries(T.S.peta).map(([p, x]) => ({ p: +p, nama: x.n.trim(), toko: toko(x.n), jumlah: T.ringkasan.get(+p).jumlah }))
            .filter((x) => x.jumlah)
            .sort((a, b) => b.toko - a.toko || (a.toko ? 0 : b.jumlah - a.jumlah) || a.nama.localeCompare(b.nama));
    }
    function keterangan() {
        const n = T.ringkasan.get(kini).n, i = daftar.findIndex((x) => x.p === kini);
        $('pd-ket').textContent = [`${i + 1} / ${daftar.length}`, `${T.angka(n.up)} up`, `${T.angka(n.down)} down`, n.sebagian ? `${T.angka(n.sebagian)} ${T.kata('down sebagian')}` : ''].filter(Boolean).join(' · ');
    }
    function tampilkan(p) {
        gambar?.tutup();
        kini = p;
        $('pd-nama').textContent = T.S.peta[p].n;
        $('pd-nama').hash = `map-${p}`;
        gambar = T.gambar($('pd-gambar'), p, tampilkan, true);
        keterangan();
    }
    function geser(arah) {
        const i = daftar.findIndex((x) => x.p === kini);
        tampilkan(daftar[(i + arah + daftar.length) % daftar.length].p);
    }
    const kabar = () => {
        const [t, galat] = T.kabar();
        $('pd-kabar').textContent = t;
        $('pd-kabar').classList.toggle('is-galat', galat);
    };

    async function putar() {
        clearTimeout(pewaktu);
        if (!terbuka || document.hidden || mengambil) return;
        mengambil = true;
        const baru = await T.muat();
        mengambil = false;
        if (baru === 'struktur') susun();
        if (terbuka && T.S && daftar.length) {
            if (!gambar || !daftar.some((x) => x.p === kini)) {
                $('pd-tunggu').hidden = true;
                $('pd-kiri').disabled = $('pd-kanan').disabled = daftar.length < 2;
                tampilkan(daftar.some((x) => x.p === kini) ? kini : daftar[0].p);
            } else if (baru) {
                if (baru === 'struktur') gambar.pasang(T.S.item[kini] || [], T.S.peta[kini]);
                else gambar.status();
                keterangan();
            }
        }
        kabar();
        if (!T.mati) pewaktu = setTimeout(putar, T.S ? 5000 : 2000);
    }

    function atur(buka) {
        terbuka = buka;
        $('pd').classList.toggle('is-buka', buka);
        $('pd-buka').hidden = buka;
        $('pd-isi').hidden = !buka;
        if (buka) {
            $('pd-nama').focus({ preventScroll: true });
            putar();
        } else {
            clearTimeout(pewaktu);
            gambar?.tutup();
            gambar = null;
            $('pd-buka').focus({ preventScroll: true });
        }
    }
    setInterval(() => { if (terbuka) kabar(); }, 1000);
    // Lama downtime di kotak device terus berjalan walau statusnya tidak berubah.
    setInterval(() => { if (terbuka && !document.hidden) gambar?.status(); }, 15000);
    document.addEventListener('visibilitychange', putar);
    $('pd-buka').addEventListener('click', () => atur(true));
    $('pd-tutup').addEventListener('click', () => atur(false));
    $('pd-kiri').addEventListener('click', () => geser(-1));
    $('pd-kanan').addEventListener('click', () => geser(1));
    $('pd-pas').addEventListener('click', () => gambar?.pas());
    $('pd-besar').addEventListener('click', () => gambar?.perbesar(gambar.zoom() * 1.4));
    $('pd-kecil').addEventListener('click', () => gambar?.perbesar(gambar.zoom() / 1.4));
});
