'use strict';
/* Halaman The Dude per map: kartu setiap map dengan jumlah yang down dan lamanya; map yang dibuka menampilkan gambar peta dan daftar yang down. */
document.addEventListener('DOMContentLoaded', () => {
    const D = JSON.parse(document.getElementById('data-dude').textContent);
    const $ = (id) => document.getElementById(id);
    const kata = (k, g = {}) => Object.entries(g).reduce((t, [a, b]) => t.replace(`:${a}`, b), D.kata[k] ?? k);
    const buat = (tag, isi = {}, ...anak) => {
        const e = document.createElement(tag);
        for (const [k, v] of Object.entries(isi)) {
            if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
            else e.setAttribute(k, v);
        }
        e.append(...anak.flat().filter((a) => a !== null && a !== undefined));
        return e;
    };
    const WARNA = { tak: '#d2d2d2', up: '#1bd011', down: '#ff0606', ack: '#2b95ff', sebagian: '#ff8000' };

    let S = null, status = {}, versi = {}, selisih = 0, waktuData = 0, mati = false;
    let layananDevice = new Map(), keadaan = new Map(), ringkasan = new Map();
    let gambar = null, dibuka = null;

    const kini = () => Math.floor(Date.now() / 1000) + selisih;
    const angka = (n) => n.toLocaleString(D.bahasa);
    // Dua satuan terbesar tanpa detik, mis. "2 hari 3 jam"; di bawah satu menit baru memakai detik.
    const lama = (n) => {
        n = Math.max(0, Math.round(n));
        const b = [Math.floor(n / 86400), Math.floor(n / 3600) % 24, Math.floor(n / 60) % 60, n % 60];
        const i = b.findIndex((x) => x > 0);
        return i < 0 ? `0 ${D.satuan[3]}` : [i, i + 1].filter((k) => (k < 3 || i === 3) && b[k]).map((k) => `${angka(b[k])} ${D.satuan[k]}`).join(' ');
    };
    const sejakTeks = (t) => new Date(t * 1000).toLocaleString(D.bahasa, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    const namaDevice = (d) => S.device[d]?.n ?? '(unknown)';
    const ip = (d) => S.device[d]?.ip?.join(', ') ?? '';
    const devicePeta = (p) => [...new Set((S.item[p] || []).filter((i) => i.t === 0).map((i) => i.o))];

    // ---- Status ----
    // Status layanan: 1 up, 2 down, 3 acknowledged, 4 unstable; aturan status device sama dengan The Dude.
    function hitung() {
        keadaan = new Map();
        for (const d of Object.keys(S.device)) {
            const l = (layananDevice.get(+d) || []).map((x) => status[x]).filter((x) => x && x[0]);
            const ada = (x) => l.some(([s]) => s === x);
            const k = S.device[d].mati || !l.length ? 'tak' : l.every(([s]) => s === 2) ? 'down' : ada(2) || ada(4) ? 'sebagian' : ada(3) ? 'ack' : 'up';
            const sejak = l.filter(([s]) => s === 2 || (k === 'sebagian' && s === 4)).map(([, t]) => t);
            // Device baru benar-benar down saat layanan terakhirnya ikut down.
            keadaan.set(+d, { k, sejak: k === 'down' ? Math.max(...sejak) : k === 'sebagian' ? Math.min(...sejak) : 0 });
        }
        ringkasan = new Map(Object.keys(S.peta).map((p) => {
            const n = { up: 0, sebagian: 0, down: 0, ack: 0, tak: 0 }, bermasalah = [], isi = devicePeta(p);
            for (const d of isi) {
                const s = keadaan.get(d) || { k: 'tak' };
                n[s.k]++;
                if (s.k === 'down' || s.k === 'sebagian') bermasalah.push({ d, ...s });
            }
            // Yang baru down di atas.
            bermasalah.sort((a, b) => (a.k === b.k ? b.sejak - a.sejak : a.k === 'down' ? -1 : 1));
            const down = bermasalah.filter((b) => b.k === 'down');
            return [+p, { n, jumlah: isi.length, bermasalah, terlama: down.at(-1)?.sejak, terbaru: down[0]?.sejak }];
        }));
    }
    const downtime = (p) => {
        const r = ringkasan.get(p);
        return !r.n.down ? '' : r.n.down === 1 ? lama(kini() - r.terlama) : kata('terlama :a · terbaru :b', { a: lama(kini() - r.terlama), b: lama(kini() - r.terbaru) });
    };

    // ---- Kartu semua map ----
    function gambarKartu() {
        const cari = $('dm-cari').value.trim().toLowerCase();
        const daftar = Object.entries(S.peta).map(([p, x]) => ({ p: +p, nama: x.n, r: ringkasan.get(+p) }))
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
        keadaan.forEach((s) => { semua[s.k]++; });
        for (const k of ['down', 'sebagian', 'up', 'tak']) $(`dm-total-${k}`).textContent = angka(semua[k]);
        if (fokus) document.querySelector(`#dm-semua a[href="${fokus}"]`)?.focus({ preventScroll: true });
    }

    // ---- Satu map ----
    /* Label memakai variabel The Dude, mis. [Device.Name]. Nilai SNMP langsung (cpu, bit rate) tidak tersimpan di databasenya, jadi dikosongkan. */
    function label(t, i) {
        const x = S.device[i.o], j = S.jaringan[i.o];
        const nilai = {
            Device: () => ({ Name: namaDevice(i.o), FirstAddress: x?.ip?.[0], Type: S.jenis[x?.j]?.n, AddressesCommaList: ip(i.o), AddressesColumn: x?.ip?.join('\n'), NotesColumn: (S.catatan[i.o] || []).map(([, c]) => c).join('\n') }),
            Network: () => ({ Name: j?.[0], SubnetsColumn: j?.[1].join('\n'), SubnetsCommaList: j?.[1].join(', ') }),
            NetMap: () => { const r = ringkasan.get(i.o), n = r?.n || {}; return { Name: S.peta[i.o]?.n, DevicesCount: r?.jumlah, DevicesUp: n.up, DevicesUpCount: n.up, DevicesDownCount: n.down, DevicesPartiallyDownCount: n.sebagian, DevicesAckedCount: n.ack, DevicesUnknownCount: n.tak }; },
        };
        return t.replace(/\[(?:(Device|Network|NetMap)\.(\w+)|[^\]]*\)|Interface\.[^\]]*|Link\.[^\]]*)\]/g, (_, k, n) => (k ? nilai[k]()[n] ?? '' : '')).replace(/\s+$/, '');
    }
    const statusPeta = (p) => { const n = ringkasan.get(p)?.n; return !n ? 'tak' : n.down ? 'down' : n.sebagian ? 'sebagian' : n.ack ? 'ack' : n.up ? 'up' : 'tak'; };

    function bukaGambar(p) {
        const m = () => S.peta[p] ?? { latar: '#fff', w: {}, bentuk: [0, 3, 2, 1] };
        const jenis = (i) => S.jenis[S.device[i.o]?.j];
        gambar = window.DudePeta($('dm-gambar'), {
            peta: m, ikon: (nama) => D.alamat.ikon.replace('IKON', encodeURIComponent(nama)),
            isi(i) {
                const x = m(), umum = { ikon: i.ikon ?? null, skala: i.skala ?? 100 };
                if (i.t === 0) {
                    const s = keadaan.get(i.o) || { k: 'tak' }, j = jenis(i);
                    // Lama downtime ditulis langsung di kotak device yang down.
                    const tambahan = s.k === 'down' || s.k === 'sebagian' ? `\n${s.k === 'down' ? 'down' : kata('down sebagian')} ${lama(kini() - s.sejak)}` : '';
                    return { teks: label(i.n ?? x.label, i) + tambahan, warna: i.w?.[s.k] ?? x.w[s.k], ikon: i.ikon ?? j?.ikon ?? null, skala: i.skala ?? j?.skala ?? 100, bentuk: i.bentuk ?? x.bentuk[0], depan: s.k === 'down' || s.k === 'sebagian' };
                }
                if (i.t === 1) return { ...umum, teks: label(i.n ?? x.labelJaringan, i), warna: i.w?.up ?? x.w.jaringan, bentuk: i.bentuk ?? x.bentuk[1] };
                if (i.t === 2) { const s = statusPeta(i.o); return { ...umum, teks: label(i.n ?? x.labelPeta, i), warna: i.w?.[s] ?? x.w[s], bentuk: i.bentuk ?? x.bentuk[2] }; }
                return { ...umum, teks: i.n ?? '', warna: i.w?.up ?? '#ffffff', bentuk: i.bentuk ?? x.bentuk[3] };
            },
            tebal: (i) => S.tipeTautan[S.tautan[i.l]?.[1]]?.[2] ?? S.atur.garis ?? 1,
            tip(i) {
                if (i.t === 0) {
                    const s = keadaan.get(i.o) || { k: 'tak' };
                    return [namaDevice(i.o), ip(i.o), s.sejak ? `${s.k === 'down' ? 'down' : kata('down sebagian')} ${lama(kini() - s.sejak)}\n${kata('Sejak :t', { t: sejakTeks(s.sejak) })}` : { up: 'up', ack: 'acknowledged' }[s.k] ?? 'unknown'].filter(Boolean).join('\n');
                }
                if (i.t === 2) return `${S.peta[i.o]?.n ?? ''}\n${ringkasan.get(i.o)?.n.down ?? 0} down${ringkasan.get(i.o)?.n.down ? `\nDowntime: ${downtime(i.o)}` : ''}`;
                return i.t === 1 ? S.jaringan[i.o]?.[0] ?? '' : '';
            },
            klikDua(i) { if (i.t === 2 && S.peta[i.o]) location.hash = `map-${i.o}`; },
            menu() {},
        });
        gambar.pasang(S.item[p] || [], S.peta[p]);
    }

    function tampilkan() {
        if (!S) return;
        const p = +(location.hash.match(/^#map-(\d+)$/)?.[1] ?? 0);
        const ada = S.peta[p] ? p : null;
        if (ada === dibuka && (ada === null || gambar)) return;
        gambar?.tutup();
        gambar = null;
        dibuka = ada;
        $('dm-semua').hidden = ada !== null;
        $('dm-satu').hidden = ada === null;
        if (ada === null) { gambarKartu(); return; }
        $('dm-nama').textContent = S.peta[p].n;
        bukaGambar(p);
        gambarDaftar();
        $('dm-nama').focus({ preventScroll: true });
        scrollTo(0, 0);
    }

    function gambarDaftar() {
        const r = ringkasan.get(dibuka);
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
        const i = (S.item[dibuka] || []).find((x) => x.t === 0 && x.o === d);
        if (!i) return;
        gambar.menuju(i.i);
        if (innerWidth < 900) $('dm-gambar').scrollIntoView({ block: 'nearest', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });
    }
    function segarkan() {
        if (dibuka === null) gambarKartu();
        else { gambarDaftar(); gambar.status(); }
    }

    // ---- Pembaruan ----
    const kabar = (t, galat = false) => { $('dm-kabar').textContent = t; $('dm-kabar').classList.toggle('is-galat', galat); };
    async function muat() {
        try {
            const r = await fetch(`${D.alamat.data}?${new URLSearchParams(versi)}`, { headers: { Accept: 'application/json' } });
            if ([401, 419].includes(r.status) || r.redirected) { mati = true; kabar(kata('Sesi berakhir. Muat ulang halaman ini.'), true); return; }
            if (!r.ok) throw new Error(String(r.status));
            const h = await r.json(), info = h.info;
            selisih = info.sekarang - Math.floor(Date.now() / 1000);
            waktuData = info.waktu || 0;
            if (info.log) versi.log = info.log; // log tidak dipakai di halaman ini, cukup dikirim sekali
            if (h.status) { status = h.status; versi.status = info.status; }
            if (h.struktur) {
                S = h.struktur;
                versi.struktur = info.struktur;
                layananDevice = new Map();
                for (const [l, [d, , aktif]] of Object.entries(S.layanan)) if (aktif) (layananDevice.get(d) || layananDevice.set(d, []).get(d)).push(+l);
            }
            if (S && (h.struktur || h.status)) {
                hitung();
                if (h.struktur && dibuka !== null && S.peta[dibuka]) gambar.pasang(S.item[dibuka] || [], S.peta[dibuka]);
                if ($('dm-tunggu')) { $('dm-tunggu').remove(); dibuka = undefined; }
                tampilkan();
                segarkan();
            }
            galat = info.galat ? `${kata('Data belum bisa diperbarui:')} ${info.galat}` : '';
        } catch (e) {
            if (!(e instanceof TypeError) && !/^\d+$/.test(e.message)) console.error(e);
            galat = `${kata('Data belum bisa diperbarui:')} ${e.message}`;
        }
        waktu();
    }
    let galat = '';
    const waktu = () => {
        if (mati) return;
        if (galat) kabar(galat, true);
        else if (waktuData) kabar(kata('Data server: :t (:n detik lalu)', { t: new Date(waktuData * 1000).toLocaleTimeString(D.bahasa), n: Math.max(0, kini() - waktuData) }));
    };
    setInterval(waktu, 1000);
    // Lama downtime terus berjalan walau statusnya tidak berubah.
    setInterval(() => { if (S && !document.hidden && dibuka !== undefined) segarkan(); }, 15000);
    (async function putar() {
        if (!document.hidden || !S) await muat();
        if (!mati) setTimeout(putar, S ? 5000 : 2000);
    })();
    document.addEventListener('visibilitychange', () => { if (!document.hidden && !mati) muat(); });
    addEventListener('hashchange', tampilkan);
    $('dm-cari').addEventListener('input', () => { if (S) gambarKartu(); });
    $('dm-pas').addEventListener('click', () => gambar?.pas());
    $('dm-besar').addEventListener('click', () => gambar?.perbesar(gambar.zoom() * 1.4));
    $('dm-kecil').addEventListener('click', () => gambar?.perbesar(gambar.zoom() / 1.4));
});
