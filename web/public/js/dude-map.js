'use strict';
/* Halaman The Dude per map: kartu setiap map dengan jumlah yang down dan lamanya; map yang dibuka menampilkan gambar peta dan daftar yang down. */
document.addEventListener('DOMContentLoaded', () => {
    const T = window.DudeData(JSON.parse(document.getElementById('data-dude').textContent));
    const { kata, buat, kini, angka, lama, sejakTeks, namaDevice, ip, downtime } = T;
    const $ = (id) => document.getElementById(id);
    let gambar = null, dibuka = null;

    // ---- Kartu semua map ----
    function gambarKartu() {
        const cari = $('dm-cari').value.trim().toLowerCase();
        const daftar = Object.entries(T.S.peta).map(([p, x]) => ({ p: +p, nama: x.n, r: T.ringkasan.get(+p) }))
            .filter((x) => x.nama.toLowerCase().includes(cari))
            .sort((a, b) => b.r.n.down - a.r.n.down || b.r.n.sebagian - a.r.n.sebagian || a.nama.localeCompare(b.nama));
        const fokus = document.activeElement?.closest?.('#dm-semua a')?.hash;
        const masalah = daftar.filter((x) => x.r.n.down || x.r.n.sebagian), normal = daftar.filter((x) => !masalah.includes(x));
        const baris = (n, isi) => buat('span', { class: 'dm-baris' }, buat('span', {}, n), buat('b', {}, isi));
        $('dm-kartu').replaceChildren(...masalah.map(({ p, nama, r }) => buat('a', { class: `dm-kartu ${r.n.down ? 'is-down' : 'is-sebagian'}`, href: `#map-${p}` },
            buat('strong', {}, nama),
            buat('span', { class: 'dm-angka' }, buat('b', {}, angka(r.n.down || r.n.sebagian)), r.n.down ? ' down' : ` ${kata('down sebagian')}`),
            r.n.down > 1 ? [baris(kata('Downtime terlama'), lama(kini() - r.terlama)), baris(kata('Downtime terbaru'), lama(kini() - r.terbaru))]
                : baris('Downtime', lama(kini() - r.bermasalah[0].sejak)),
            buat('small', {}, kata(':a dari :b device up', { a: angka(r.n.up), b: angka(r.jumlah) })))));
        $('dm-normal').replaceChildren(...normal.map(({ p, nama, r }) => buat('a', { href: `#map-${p}` },
            buat('i', { class: r.n.up ? 'is-up' : '' }), buat('span', {}, nama), buat('small', {}, r.jumlah ? `${angka(r.jumlah)} device` : kata('Tidak ada device')))));
        $('dm-bagian-down').hidden = !masalah.length;
        $('dm-bagian-normal').hidden = !normal.length;
        $('dm-jumlah-down').textContent = angka(masalah.length);
        $('dm-jumlah-normal').textContent = angka(normal.length);
        $('dm-nihil').hidden = daftar.length > 0;

        const semua = { up: 0, sebagian: 0, down: 0, ack: 0, tak: 0 };
        T.keadaan.forEach((s) => { semua[s.k]++; });
        for (const k of ['down', 'sebagian', 'up', 'tak']) $(`dm-total-${k}`).textContent = angka(semua[k]);
        if (fokus) document.querySelector(`#dm-semua a[href="${fokus}"]`)?.focus({ preventScroll: true });
    }

    // ---- Satu map ----
    function tampilkan() {
        if (!T.S) return;
        const p = +(location.hash.match(/^#map-(\d+)$/)?.[1] ?? 0);
        const ada = T.S.peta[p] ? p : null;
        if (ada === dibuka && (ada === null || gambar)) return;
        gambar?.tutup();
        gambar = null;
        dibuka = ada;
        $('dm-semua').hidden = ada !== null;
        $('dm-satu').hidden = ada === null;
        if (ada === null) { gambarKartu(); return; }
        $('dm-nama').textContent = T.S.peta[p].n;
        gambar = T.gambar($('dm-gambar'), p, (q) => { location.hash = `map-${q}`; });
        gambarDaftar();
        $('dm-nama').focus({ preventScroll: true });
        scrollTo(0, 0);
    }

    function gambarDaftar() {
        const r = T.ringkasan.get(dibuka);
        $('dm-ket').className = `dm-ket${r.n.down ? ' is-down' : r.n.sebagian ? ' is-sebagian' : ''}`;
        $('dm-ket').replaceChildren(buat('b', {}, `${angka(r.n.down)} down`, r.n.sebagian ? buat('small', {}, ` + ${angka(r.n.sebagian)} ${kata('down sebagian')}`) : ''), buat('span', {}, r.n.down ? `Downtime: ${downtime(dibuka)}` : kata('Tidak ada yang down')));
        $('dm-banyak').textContent = angka(r.bermasalah.length);
        const fokus = document.activeElement?.dataset?.device;
        $('dm-daftar').replaceChildren(...r.bermasalah.map((b) => {
            const t = buat('button', { type: 'button', class: `is-${b.k}`, 'data-device': b.d, title: kata('Sejak :t', { t: sejakTeks(b.sejak) }), onclick: () => sorot(b.d) },
                buat('strong', { title: namaDevice(b.d) }, namaDevice(b.d)), buat('small', {}, `${ip(b.d)}${b.k === 'sebagian' ? ` · ${kata('down sebagian')}` : ''}`), buat('em', {}, lama(kini() - b.sejak)));
            return buat('li', {}, t);
        }));
        if (!r.bermasalah.length) $('dm-daftar').append(buat('li', { class: 'redup' }, kata('Tidak ada yang down')));
        if (fokus) $('dm-daftar').querySelector(`[data-device="${fokus}"]`)?.focus({ preventScroll: true });
    }
    function sorot(d) {
        const i = (T.S.item[dibuka] || []).find((x) => x.t === 0 && x.o === d);
        if (!i) return;
        gambar.menuju(i.i);
        if (innerWidth < 900) $('dm-gambar').scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    }
    function segarkan() {
        if (dibuka === null) gambarKartu();
        else { gambarDaftar(); gambar.status(); }
    }

    // ---- Pembaruan ----
    const waktu = () => {
        const [t, galat] = T.kabar();
        $('dm-kabar').textContent = t;
        $('dm-kabar').classList.toggle('is-galat', galat);
    };
    async function muat() {
        const baru = await T.muat();
        if (baru) {
            if (baru === 'struktur' && dibuka !== null && gambar && T.S.peta[dibuka]) gambar.pasang(T.S.item[dibuka] || [], T.S.peta[dibuka]);
            if ($('dm-tunggu')) { $('dm-tunggu').remove(); dibuka = undefined; }
            tampilkan();
            segarkan();
        }
        waktu();
    }
    setInterval(waktu, 1000);
    // Lama downtime terus berjalan walau statusnya tidak berubah.
    setInterval(() => { if (T.S && !document.hidden && dibuka !== undefined) segarkan(); }, 15000);
    (async function putar() {
        if (!document.hidden || !T.S) await muat();
        if (!T.mati) setTimeout(putar, T.S ? 5000 : 2000);
    })();
    document.addEventListener('visibilitychange', () => { if (!document.hidden && !T.mati) muat(); });
    addEventListener('hashchange', tampilkan);
    $('dm-cari').addEventListener('input', () => { if (T.S) gambarKartu(); });
    $('dm-pas').addEventListener('click', () => gambar?.pas());
    $('dm-besar').addEventListener('click', () => gambar?.perbesar(gambar.zoom() * 1.4));
    $('dm-kecil').addEventListener('click', () => gambar?.perbesar(gambar.zoom() / 1.4));
});
