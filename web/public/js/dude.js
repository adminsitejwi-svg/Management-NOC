'use strict';
/* Halaman The Dude: Contents, panel yang bisa dibelah, jendela Settings, popup, dan pembaruan data. Hanya melihat. */
document.addEventListener('DOMContentLoaded', () => {
    const D = JSON.parse(document.getElementById('data-dude').textContent);
    const $ = (id) => document.getElementById(id);
    const akar = $('dude');
    const kata = (k, g = {}) => Object.entries(g).reduce((t, [a, b]) => t.replace(`:${a}`, b), D.kata[k] ?? k);
    const buat = (tag, isi = {}, ...anak) => {
        const e = document.createElement(tag);
        for (const [k, v] of Object.entries(isi)) {
            if (k === 'kelas') e.className = v;
            else if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
            else if (k in e && typeof v !== 'string') e[k] = v;
            else e.setAttribute(k, v);
        }
        e.append(...anak.flat().filter((a) => a !== null && a !== undefined));
        return e;
    };
    const simpan = {
        baca(k, awal) { try { return JSON.parse(localStorage.getItem(`dude.${k}`)) ?? awal; } catch { return awal; } },
        tulis(k, v) { try { localStorage.setItem(`dude.${k}`, JSON.stringify(v)); } catch { /* penyimpanan browser penuh atau dimatikan */ } },
    };
    const ikon = (nama) => D.alamat.ikon.replace('IKON', encodeURIComponent(nama));

    // ---- Ikon tombol ----
    const SVG = {
        tambah: '<path d="M6 2h4v4h4v4h-4v4H6v-4H2V6h4z" fill="#d00"/>', kurang: '<path d="M2 6h12v4H2z" fill="#888"/>',
        salin: '<path d="M2 1h7l2 2v8H2zM6 5h7l1 1v9H6z" fill="#fff" stroke="#555"/>', tempel: '<path d="M2 3h10v11H2z" fill="#c8a060" stroke="#555"/><path d="M5 1h4v3H5zM6 7h8v8H6z" fill="#fff" stroke="#555"/>',
        kunci: '<path d="M4 7V5a4 4 0 0 1 8 0v2" fill="none" stroke="#a80" stroke-width="2"/><path d="M2 7h12v8H2z" fill="#fc3" stroke="#a80"/>',
        tangan: '<path d="M5 14 2 9l1-1 2 1V3h2v4-5h2v5-4h2v5-3h2v6l-2 3z" fill="#fff" stroke="#000"/>', panah: '<path d="m4 1 9 9H8l2 5-2 1-2-5-2 3z"/>',
        cari: '<path d="M2 2h4v4H2zM10 2h4v4h-4zM1 7h6v7H1zM9 7h6v7H9zM7 8h2v3H7z"/>', cetak: '<path d="M4 1h8v4H4zM1 5h14v7H1zM4 9h8v6H4z" fill="#fff" stroke="#000"/>',
        daftar: '<path d="M1 2h14v12H1z" fill="#fff" stroke="#555"/><path d="M1 2h14v3H1z" fill="#ccc" stroke="#555"/><path d="M1 8h14M1 11h14M5 5v9M10 5v9" stroke="#999" fill="none"/>',
        berkas: '<path d="M1 4h5l1 2h8v8H1z" fill="#fc3" stroke="#a80"/><path d="m6 9 4-7 4 3-4 7z" fill="#5ad" stroke="#357"/>', catatan: '<path d="M4 1h10l-2 13H2z" fill="#fff" stroke="#357"/><path d="M5 5h6M5 8h6M4 11h6" stroke="#5ad"/>',
        gerigi: '<path d="M8 1l1.5 2 2.5-.6.4 2.4L15 6l-1.3 2L15 10l-2.6 1.2-.4 2.4-2.5-.6L8 15l-1.5-2-2.5.6-.4-2.4L1 10l1.3-2L1 6l2.6-1.2L4 2.4l2.5.6z" fill="#fd0" stroke="#860"/><circle cx="8" cy="8" r="2" fill="#fff" stroke="#860"/>',
        orang: '<circle cx="8" cy="4" r="3" fill="#0b0"/><path d="M3 15c0-9 10-9 10 0z" fill="#0b0"/>',
    };
    const gambar = (n) => { const t = document.createElement('template'); t.innerHTML = `<svg viewBox="0 0 16 16" aria-hidden="true">${SVG[n]}</svg>`; return t.content.firstChild; };
    const tombol = (nama, ikonnya, klik, mati = !klik) => buat('button', {
        type: 'button', kelas: `dd-tombol${ikonnya ? ' is-ikon' : ''}`, title: mati ? `${nama}. ${kata('Tidak bisa diubah dari web. Ubah lewat program The Dude.')}` : nama, 'aria-label': nama, disabled: mati, onclick: klik || (() => {}),
    }, ikonnya ? gambar(ikonnya) : nama);

    // ---- Data ----
    let S = null, status = {}, log = [], versi = {}, selisih = 0, waktuData = 0;
    let layananDevice = new Map(), petaDevice = new Map(), statusDevice = new Map(), itemPeta = new Map();
    const STATUS = ['unknown', 'up', 'down', 'acknowledged', 'unstable'];
    const KELAS = ['tak', 'up', 'down', 'ack', 'sebagian'];
    const NAMA = { tak: 'unknown', up: 'up', down: 'down', ack: 'acknowledged', sebagian: 'partially down' };
    const WARNA = { tak: '#d2d2d2', up: '#1bd011', down: '#ff0606', ack: '#2b95ff', sebagian: '#ff8000' };
    const teks = (e) => Object.entries(e || {});
    const id = (o) => teks(o).map(([k, v]) => ({ id: +k, v }));
    const namaDevice = (d) => S.device[d]?.n ?? '(unknown)';
    const namaProbe = (l) => S.probe[S.layanan[l]?.[1]]?.[0] ?? '(unknown)';
    const ip = (d) => S.device[d]?.ip?.join(', ') ?? '';
    const layananStatus = (l) => (S.layanan[l]?.[2] ? status[l]?.[0] ?? 0 : 0);
    const kini = () => Math.floor(Date.now() / 1000) + selisih;
    const dua = (n) => String(n).padStart(2, '0');
    const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const waktu = (t) => { const d = new Date(t * 1000); return `${BULAN[d.getMonth()]}/${dua(d.getDate())}/${d.getFullYear()} ${dua(d.getHours())}:${dua(d.getMinutes())}:${dua(d.getSeconds())}`; };
    const lama = (n) => {
        n = Math.max(0, Math.round(n));
        const h = Math.floor(n / 86400);
        return `${h ? `${h}d ` : ''}${dua(Math.floor(n / 3600) % 24)}:${dua(Math.floor(n / 60) % 60)}:${dua(n % 60)}`;
    };

    function hitungStatus() {
        statusDevice = new Map();
        for (const d of Object.keys(S.device)) {
            const s = (layananDevice.get(+d) || []).map(layananStatus).filter((x) => x !== 0);
            const ada = (x) => s.includes(x);
            statusDevice.set(+d, S.device[d].mati || !s.length ? 'tak'
                : s.every((x) => x === 2) ? 'down' : ada(2) || ada(4) ? 'sebagian' : ada(3) ? 'ack' : 'up');
        }
    }
    function susun() {
        layananDevice = new Map();
        for (const [l, [d]] of teks(S.layanan)) (layananDevice.get(d) || layananDevice.set(d, []).get(d)).push(+l);
        petaDevice = new Map();
        itemPeta = new Map();
        for (const [p, isi] of teks(S.item)) {
            for (const i of isi) {
                itemPeta.set(i.i, { ...i, peta: +p });
                if (i.t === 0) (petaDevice.get(i.o) || petaDevice.set(i.o, []).get(i.o)).push([+p, i.i]);
            }
        }
    }
    const ringkas = (daftar) => {
        const n = { up: 0, sebagian: 0, down: 0, ack: 0, tak: 0 };
        for (const d of daftar) n[statusDevice.get(d) ?? 'tak']++;
        return n;
    };
    const devicePeta = (p) => [...new Set((S.item[p] || []).filter((i) => i.t === 0).map((i) => i.o))];
    const statusPeta = (p) => { const n = ringkas(devicePeta(p)); return n.down ? 'down' : n.sebagian ? 'sebagian' : n.ack ? 'ack' : n.up ? 'up' : 'tak'; };

    /* Label memakai variabel The Dude, mis. [Device.Name]. Nilai SNMP langsung (cpu, bit rate) tidak tersimpan di databasenya, jadi dikosongkan. */
    function label(t, i) {
        const nilai = {
            Device: () => ({ Name: namaDevice(i.o), FirstAddress: S.device[i.o]?.ip?.[0] ?? '', Type: S.jenis[S.device[i.o]?.j]?.n ?? '', AddressesCommaList: ip(i.o), AddressesColumn: S.device[i.o]?.ip?.join('\n') ?? '',
                ServicesDown: (layananDevice.get(i.o) || []).filter((l) => layananStatus(l) === 2).map(namaProbe).join(', '), Status: NAMA[statusDevice.get(i.o)], NotesColumn: catatan(i.o) }),
            Network: () => ({ Name: S.jaringan[i.o]?.[0] ?? '', SubnetsColumn: S.jaringan[i.o]?.[1].join('\n') ?? '', SubnetsCommaList: S.jaringan[i.o]?.[1].join(', ') ?? '' }),
            NetMap: () => { const n = ringkas(devicePeta(i.o)); return { Name: S.peta[i.o]?.n ?? '', DevicesCount: devicePeta(i.o).length, DevicesUp: n.up, DevicesUpCount: n.up, DevicesDownCount: n.down, DevicesPartiallyDownCount: n.sebagian, DevicesAckedCount: n.ack, DevicesUnknownCount: n.tak }; },
        };
        return t.replace(/\[(?:(Device|Network|NetMap)\.(\w+)|[^\]]*\)|Interface\.[^\]]*|Link\.[^\]]*)\]/g, (_, k, n) => (k ? nilai[k]()[n] ?? '' : '')).replace(/\s+$/, '');
    }
    const catatan = (o) => (S.catatan[o] || []).map(([, t]) => t).join('\n');
    const layananInfo = (d) => (layananDevice.get(d) || []).map((l) => {
        const s = layananStatus(l);
        return `${namaProbe(l)}: ${S.layanan[l][2] ? STATUS[s] : 'disabled'}${s && status[l]?.[1] ? ` (${lama(kini() - status[l][1])})` : ''}`;
    }).join('\n');

    // ---- Menu ----
    let menuBuka = null;
    const tutupMenu = () => { menuBuka?.remove(); menuBuka = null; };
    function menu(isi, x, y) {
        tutupMenu();
        const m = buat('div', { kelas: 'dd-menu', role: 'menu' }, isi.filter(Boolean).map((b) => (b === '-' ? buat('hr') : buat('button', {
            type: 'button', role: 'menuitem', disabled: !b[1], title: b[1] ? '' : kata('Tidak bisa diubah dari web. Ubah lewat program The Dude.'), onclick: () => { tutupMenu(); b[1](); },
        }, b[0]))));
        akar.append(m);
        m.style.left = `${Math.max(2, Math.min(x, innerWidth - m.offsetWidth - 4))}px`;
        m.style.top = `${Math.max(2, Math.min(y, innerHeight - m.offsetHeight - 4))}px`;
        m.querySelector('button:enabled')?.focus();
        m.addEventListener('keydown', (e) => {
            const b = [...m.querySelectorAll('button:enabled')], k = b.indexOf(document.activeElement);
            if (e.key === 'ArrowDown') b[(k + 1) % b.length].focus();
            else if (e.key === 'ArrowUp') b.at(k - 1).focus();
            else if (e.key !== 'Escape') return;
            else tutupMenu();
            e.preventDefault();
        });
        menuBuka = m;
    }
    addEventListener('pointerdown', (e) => { if (menuBuka && !menuBuka.contains(e.target)) tutupMenu(); }, true);
    const diBawah = (t) => { const k = t.getBoundingClientRect(); return [k.left, k.bottom + 1]; };

    function menuDevice(d, x, y, dari) {
        const alamat = S.device[d]?.ip?.[0];
        menu([
            ['Settings', () => jendelaDevice(d)], ['Appearance'], '-',
            ['Services', () => jendelaDevice(d, 'Services')], ['Outages', () => jendelaDevice(d, 'Outages')], ['History', () => jendelaDevice(d, 'History')], '-',
            alamat && ['Open Web (http)', () => open(`http://${alamat}`, '_blank', 'noopener')],
            alamat && ['Copy Address', () => navigator.clipboard?.writeText(alamat)], '-',
            ['Reprobe'], ['Ack'], ['Unack'], '-',
            dari ? ['Select Adjacent', () => dari.v.pilihTetangga(dari.i)] : ['Show On Map', petaDevice.has(d) ? () => diPeta(d) : null],
            ['Remove'],
        ], x, y);
    }

    // ---- Jendela ----
    let lapis = 20, geser = 0;
    function jendela(judul, kunci, { kecil = false, tutup } = {}) {
        const ada = kunci && akar.querySelector(`.dd-jendela[data-kunci="${CSS.escape(kunci)}"]`);
        if (ada) ada.tutup();
        const isi = buat('div', { kelas: 'dd-jendela-isi' });
        const sebelumnya = document.activeElement;
        const j = buat('div', { kelas: `dd-jendela${kecil ? ' is-kecil' : ''}`, role: 'dialog', 'aria-label': judul, tabIndex: -1 });
        j.dataset.kunci = kunci;
        j.tutup = () => { tutup?.(); j.remove(); sebelumnya?.isConnected && sebelumnya.focus({ preventScroll: true }); };
        const kepala = buat('header', {}, buat('b', {}, judul), buat('button', { type: 'button', 'aria-label': 'Close', onclick: j.tutup }, '✕'));
        j.append(kepala, isi);
        akar.append(j);
        geser = (geser + 24) % 120;
        j.style.left = `${Math.max(8, Math.min((akar.clientWidth - j.offsetWidth) / 2 + geser - 48, akar.clientWidth - j.offsetWidth - 8))}px`;
        j.style.top = `${Math.max(8, Math.min(60 + geser / 2, akar.clientHeight - j.offsetHeight - 8))}px`;
        const depan = () => { j.style.zIndex = Math.min(39, ++lapis); if (lapis >= 39) { lapis = 20; akar.querySelectorAll('.dd-jendela').forEach((x) => { x.style.zIndex = x === j ? 21 : 20; }); } };
        depan();
        j.addEventListener('pointerdown', depan);
        j.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !menuBuka) { e.stopPropagation(); j.tutup(); } });
        kepala.addEventListener('pointerdown', (e) => {
            if (e.target.closest('button')) return;
            const x = e.clientX - j.offsetLeft, y = e.clientY - j.offsetTop;
            kepala.setPointerCapture(e.pointerId);
            const jalan = (g) => {
                j.style.left = `${Math.max(60 - j.offsetWidth, Math.min(g.clientX - x, akar.clientWidth - 60))}px`;
                j.style.top = `${Math.max(0, Math.min(g.clientY - y, akar.clientHeight - 40))}px`;
            };
            kepala.addEventListener('pointermove', jalan);
            kepala.addEventListener('pointerup', () => kepala.removeEventListener('pointermove', jalan), { once: true });
        });
        j.focus({ preventScroll: true });
        return { el: j, isi };
    }
    /* tab: { nama: (wadah) => fungsi penutup atau undefined } */
    function jendelaTab(judul, kunci, tab, buka) {
        let bersih;
        const w = jendela(judul, kunci, { tutup: () => bersih?.() });
        const isi = buat('div', { kelas: 'dd-jendela-isi', role: 'tabpanel' });
        const bilah = buat('div', { kelas: 'dd-tab', role: 'tablist' }, Object.keys(tab).map((n) => buat('button', { type: 'button', role: 'tab', onclick: () => pilih(n) }, n)));
        function pilih(n) {
            bersih?.();
            isi.replaceChildren();
            [...bilah.children].forEach((b) => b.setAttribute('aria-selected', b.textContent === n));
            bersih = tab[n](isi);
        }
        w.isi.replaceWith(bilah, isi);
        pilih(buka && tab[buka] ? buka : Object.keys(tab)[0]);
        return w;
    }
    const formulir = (wadah, baris) => { wadah.append(buat('dl', { kelas: 'dd-form' }, baris.filter(Boolean).flatMap(([n, v]) => [buat('dt', {}, `${n}:`), buat('dd', {}, String(v ?? ''))]))); };
    const pasangTabel = (wadah, opsi) => { const t = window.DudeTabel(opsi); wadah.append(t.el, t.info); segar.add(t.segarkan); return () => { segar.delete(t.segarkan); t.tutup(); }; };
    const segar = new Set(); // yang perlu digambar ulang saat status berubah

    function jendelaDevice(d, buka) {
        const x = S.device[d];
        if (!x) return;
        const layanan = layananDevice.get(d) || [];
        jendelaTab(`${x.n} - Device`, `device${d}`, {
            General: (w) => formulir(w, [['Name', x.n], ['Addresses', x.ip?.join('\n')], ['DNS Names', x.dns?.join('\n')], ['MAC Addresses', x.mac?.join('\n')], ['Type', S.jenis[x.j]?.n ?? 'unknown'],
                ['Parents', x.induk?.map(namaDevice).join(', ')], ['Snmp Profile', S.snmp[x.snmp]?.[0] ?? 'default'], ['Router OS', x.ros ? 'yes' : 'no'], ['Status', NAMA[statusDevice.get(d)]],
                ['Services Down', layanan.filter((l) => layananStatus(l) === 2).map(namaProbe).join(', ')], ['Maps', (petaDevice.get(d) || []).map(([p]) => S.peta[p]?.n).join('\n')], ['Notes', catatan(d)]]),
            Polling: (w) => formulir(w, [['Enabled', x.mati ? 'no' : 'yes'], ['Probe Interval', `${S.atur.jeda} s (default)`], ['Probe Timeout', `${S.atur.batas} s (default)`], ['Probe Down Count', `${S.atur.gagal} (default)`]]),
            Services: (w) => pasangTabel(w, tabelLayanan(() => layanan.map((l) => ({ id: l })))),
            Outages: (w) => pasangTabel(w, tabelGangguan({ perangkat: d }, false)),
            History: (w) => grafik(w, layanan),
        }, buka);
    }
    const jendelaLayanan = (l) => {
        const [d, p, aktif] = S.layanan[l], s = layananStatus(l);
        jendelaTab(`${namaProbe(l)} on ${namaDevice(d)} - Service`, `layanan${l}`, {
            General: (w) => formulir(w, [['Device', namaDevice(d)], ['Type', namaProbe(l)], ['Probe Port', S.probe[p]?.[2] || 'default'], ['Enabled', aktif ? 'yes' : 'no'], ['Status', STATUS[s]],
                s !== 0 && [s === 2 ? 'Time Last Down' : 'Status Since', waktu(status[l][1])], s !== 0 && [s === 2 ? 'Time Down' : 'Duration', lama(kini() - status[l][1])]]),
            Outages: (w) => pasangTabel(w, tabelGangguan({ layanan: l }, false)),
            History: (w) => grafik(w, [l]),
        });
    };

    // ---- Grafik History ----
    function grafik(wadah, layanan) {
        if (!layanan.length) { wadah.append(buat('p', { style: 'padding:10px' }, kata('Belum ada data pada rentang ini.'))); return undefined; }
        const RENTANG = { jam: 'Hour', hari: 'Day', minggu: 'Week', bulan: 'Month', tahun: 'Year' };
        let rentang = 'jam', l = layanan[0], bagan = null, batal = null, jeda = 0;
        const pesan = buat('p', { role: 'status' }), kanvas = buat('canvas');
        const bilah = buat('div', { kelas: 'dd-bilah' },
            layanan.length > 1 ? buat('label', {}, 'Service:', buat('select', { onchange: (e) => { l = +e.target.value; muat(); } }, layanan.map((x) => buat('option', { value: String(x) }, namaProbe(x))))) : null,
            Object.entries(RENTANG).map(([k, n]) => { const b = tombol(n, null, () => { rentang = k; muat(); }); b.dataset.k = k; return b; }));
        wadah.append(bilah, buat('div', { kelas: 'dd-grafik' }, kanvas, pesan));
        async function muat() {
            clearTimeout(jeda);
            batal?.abort();
            const milik = batal = new AbortController();
            bilah.querySelectorAll('[data-k]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.k === rentang));
            pesan.textContent = bagan ? '' : kata('Memuat grafik...');
            try {
                const r = await fetch(D.alamat.riwayat.replace('/0/RENTANG', `/${l}/${rentang}`), { headers: { Accept: 'application/json' }, signal: milik.signal });
                const h = await r.json();
                if (!r.ok) throw new Error(h.galat);
                gambarGrafik(h);
            } catch (e) {
                if (e.name === 'AbortError') return;
                pesan.textContent = e.message && !(e instanceof SyntaxError) && !(e instanceof TypeError) ? e.message : kata('Grafik belum bisa diambil dari server The Dude. Coba lagi.');
            }
            jeda = setTimeout(muat, 30000);
        }
        function gambarGrafik(h) {
            const isi = h.titik.map(([x, y]) => ({ x: x * 1000, y: y === null ? null : y * 1000 }));
            const nilai = isi.map((p) => p.y).filter((y) => y !== null);
            pesan.textContent = nilai.length ? '' : kata('Belum ada data pada rentang ini.');
            const rata = nilai.reduce((a, b) => a + b, 0) / (nilai.length || 1), f = (n) => `${n.toFixed(n < 10 ? 2 : 0)} ms`;
            const judul = nilai.length ? `${namaProbe(l)} @ ${namaDevice(S.layanan[l][0])}   avg: ${f(rata)}   max: ${f(Math.max(...nilai))}   last: ${f(nilai.at(-1))}` : '';
            const cap = (v) => { const d = new Date(v), j = `${dua(d.getHours())}:${dua(d.getMinutes())}`, t = `${BULAN[d.getMonth()]}/${dua(d.getDate())}`; return { jam: j, hari: j, minggu: t, bulan: t, tahun: `${BULAN[d.getMonth()]}/${d.getFullYear()}` }[rentang]; };
            bagan?.destroy();
            bagan = new window.Chart(kanvas, {
                type: 'line',
                data: { datasets: [{ data: isi, borderColor: '#e00000', backgroundColor: 'rgb(224 0 0 / .15)', fill: true, borderWidth: 1.2, pointRadius: 0, pointHitRadius: 8, spanGaps: false, stepped: false }] },
                options: {
                    animation: false, maintainAspectRatio: false, parsing: false, interaction: { mode: 'nearest', axis: 'x', intersect: false },
                    plugins: { legend: { display: false }, title: { display: !!judul, text: judul, color: '#000', font: { size: 11, weight: 'normal' } }, tooltip: { callbacks: { title: (t) => waktu(t[0].parsed.x / 1000), label: (t) => f(t.parsed.y) } } },
                    scales: { x: { type: 'linear', min: h.dari * 1000, max: h.sampai * 1000, ticks: { color: '#000', maxTicksLimit: 9, callback: cap }, grid: { color: '#ddd' } }, y: { beginAtZero: true, ticks: { color: '#000', callback: (v) => `${v} ms` }, grid: { color: '#ddd' } } },
                },
            });
        }
        muat();
        return () => { clearTimeout(jeda); batal?.abort(); bagan?.destroy(); };
    }

    // ---- Daftar ----
    const tabelLayanan = (baris) => ({
        kolom: [
            { n: 'Device', l: 210, isi: (b) => namaDevice(S.layanan[b.id][0]) }, { n: 'Type', l: 90, isi: (b) => namaProbe(b.id) },
            { n: 'Status', l: 95, isi: (b) => (S.layanan[b.id][2] ? STATUS[layananStatus(b.id)] : 'disabled') },
            { n: 'Status Since', l: 150, isi: (b) => (layananStatus(b.id) ? waktu(status[b.id][1]) : ''), urut: (b) => status[b.id]?.[1] ?? 0 },
            { n: 'Duration', l: 100, isi: (b) => (layananStatus(b.id) ? lama(kini() - status[b.id][1]) : ''), urut: (b) => -(status[b.id]?.[1] ?? 0), kanan: true },
            { n: 'Address', l: 120, isi: (b) => ip(S.layanan[b.id][0]) },
        ],
        baris, warna: (b) => `w-${KELAS[layananStatus(b.id)]}`, buka: (b) => jendelaLayanan(b.id), menu: (b, x, y) => menuDevice(S.layanan[b.id][0], x, y),
    });
    function tabelGangguan(saring, denganDevice = true) {
        const kolom = [
            { n: 'Status', l: 75, k: 'status', isi: (b) => (b[2] ? 'active' : 'resolved') }, { n: 'Time', l: 150, k: 'waktu', isi: (b) => waktu(b[0]) },
            { n: 'Duration', l: 100, k: 'lama', isi: (b) => lama(b[2] ? kini() - b[0] : b[1]), kanan: true },
            denganDevice && { n: 'Device', l: 230, k: 'perangkat', isi: (b) => namaDevice(b[3]) }, { n: 'Service', l: 90, k: 'layanan', isi: (b) => namaProbe(b[4]) },
            { n: 'Map', l: 190, k: 'peta', isi: (b) => S.peta[b[5]]?.n ?? '' },
        ].filter(Boolean);
        return {
            kolom, urut: 1, naik: false, warna: (b) => (b[2] ? 'w-down' : 'w-up'), buka: (b) => jendelaDevice(b[3], 'Outages'), menu: (b, x, y) => S.device[b[3]] && menuDevice(b[3], x, y),
            async ambil(q) {
                const r = await fetch(`${D.alamat.gangguan}?${kueri({ ...saring, ...q })}`, { headers: { Accept: 'application/json' } });
                if (!r.ok) throw new Error(String(r.status));
                return r.json();
            },
        };
    }
    const kueri = (o) => new URLSearchParams(Object.entries(o).filter(([, v]) => v !== undefined && v !== null && v !== ''));
    const garisLink = (l) => { const i = itemPeta.get(l); return i && [itemPeta.get(i.a), itemPeta.get(i.b)]; };
    const namaItem = (i) => (!i ? '' : (i.t === 0 ? namaDevice(i.o) : i.t === 1 ? S.jaringan[i.o]?.[0] : i.t === 2 ? S.peta[i.o]?.n : i.n) || '').split('\n')[0];
    const kode = (judul, t) => { const w = jendela(judul, `kode${judul}`); w.isi.append(buat('pre', { kelas: 'dd-kode' }, t)); };
    const banyakPeta = (d) => [...new Set((petaDevice.get(d) || []).map(([p]) => S.peta[p]?.n))].join(', ');
    const MIB = kata('Daftar ini tidak tersimpan di database The Dude, jadi tidak bisa ditampilkan di web.');

    /* Contents: nama => { ikon, anak?: () => [[kunci, nama]], tabel?: (panel) => opsi tabel, saring?: pilihan saringan } */
    const ISI = {
        'Address Lists': { kosong: MIB },
        Admins: { ikon: 'orang', kosong: MIB },
        Agents: { tabel: () => ({ kolom: [{ n: 'Name', l: 200, isi: () => 'default' }, { n: 'Address', l: 200, isi: () => D.server.split('@').pop() }], baris: () => [{}] }) },
        Charts: { kosong: MIB },
        Devices: {
            saring: { Status: ['All', 'Up', 'Partially down', 'Down', 'Acknowledged', 'Unknown'], Type: () => ['All', ...new Set(id(S.jenis).filter((j) => Object.values(S.device).some((d) => d.j === j.id)).map((j) => j.v.n))], Map: () => ['All', ...id(S.peta).map((p) => p.v.n).sort()] },
            tabel: (s) => ({
                kolom: [{ n: 'Name', l: 230, isi: (b) => b.v.n }, { n: 'Addresses', l: 120, isi: (b) => ip(b.id) }, { n: 'MAC', l: 125, isi: (b) => b.v.mac?.join(', ') ?? '' }, { n: 'Type', l: 105, isi: (b) => S.jenis[b.v.j]?.n ?? 'unknown' },
                    { n: 'Status', l: 90, isi: (b) => NAMA[statusDevice.get(b.id)] }, { n: 'Maps', l: 170, isi: (b) => banyakPeta(b.id) },
                    { n: 'Services Down', l: 95, isi: (b) => (layananDevice.get(b.id) || []).filter((l) => layananStatus(l) === 2).map(namaProbe).join(', ') }, { n: 'Notes', l: 120, isi: (b) => catatan(b.id) }],
                baris: () => id(S.device).filter((b) => (s.Status === 'All' || NAMA[statusDevice.get(b.id)] === s.Status.toLowerCase()) && (s.Type === 'All' || S.jenis[b.v.j]?.n === s.Type) && (s.Map === 'All' || (petaDevice.get(b.id) || []).some(([p]) => S.peta[p]?.n === s.Map))),
                warna: (b) => `w-${statusDevice.get(b.id)}`, buka: (b) => jendelaDevice(b.id), menu: (b, x, y) => menuDevice(b.id, x, y),
            }),
        },
        Files: { ikon: 'berkas', tabel: () => ({ kolom: [{ n: 'Name', l: 280, isi: (b) => b.v[0] }, { n: 'Type', l: 90, isi: (b) => (b.v[0].includes('.') ? b.v[0].split('.').pop() : 'folder') }, { n: 'Folder', l: 120, isi: (b) => S.berkas[b.v[1]]?.[0] ?? '' }],
            baris: () => id(S.berkas), buka: (b) => { if (/\.(svg|png|gif|jpe?g)$/i.test(b.v[0])) { const w = jendela(b.v[0], `gambar${b.id}`, { kecil: true }); w.isi.append(buat('img', { src: ikon(b.v[0]), alt: b.v[0], style: 'margin:20px auto;max-width:90%' })); } } }) },
        Functions: { tabel: () => ({ kolom: [{ n: 'Name', l: 210, isi: (b) => b.v[0] }, { n: 'Code', l: 480, isi: (b) => b.v[1] }, { n: 'Description', l: 180, isi: (b) => b.v[2] }], baris: () => id(S.fungsi), buka: (b) => kode(`${b.v[0]} - Function`, b.v[1]) }) },
        'History Actions': { tabel: () => tabelLog() },
        Links: { tabel: () => ({
            kolom: [{ n: 'From', l: 220, isi: (b) => namaItem(garisLink(b.v.i)?.[0]) }, { n: 'To', l: 220, isi: (b) => namaItem(garisLink(b.v.i)?.[1]) }, { n: 'Type', l: 120, isi: (b) => S.tipeTautan[S.tautan[b.v.l]?.[1]]?.[0] ?? 'default' }, { n: 'Map', l: 200, isi: (b) => S.peta[b.v.peta]?.n ?? '' }],
            baris: () => [...itemPeta.values()].filter((i) => i.t === 4).map((v) => ({ v })), buka: (b) => bukaPeta(b.v.peta, b.v.a) }) },
        'Link Types': { tabel: () => ({ kolom: [{ n: 'Name', l: 160, isi: (b) => b.v[0] }, { n: 'Style', l: 90, isi: (b) => ['solid', 'dashed', 'dotted', 'zigzag'][b.v[1]] ?? '' }, { n: 'Thickness', l: 80, isi: (b) => b.v[2] }, { n: 'Snmp Type', l: 90, isi: (b) => (b.v[3] === 4294967295 ? 'any' : b.v[3]) }, { n: 'Speed', l: 120, isi: (b) => (b.v[4] ? `${(b.v[4] / 1e6).toLocaleString()} Mbps` : 'any'), urut: (b) => b.v[4] }], baris: () => id(S.tipeTautan) }) },
        Logs: { anak: () => [['Action', 'Action'], ['Event', 'Event'], ['Syslog', 'Syslog'], ['Debug', 'Debug']], ikonAnak: 'catatan' },
        'Mib Nodes': { kosong: MIB },
        'Network Maps': {
            anak: () => id(S.peta).sort((a, b) => a.v.n.localeCompare(b.v.n)).map((p) => [p.id, p.v.n]),
            tabel: () => ({ kolom: [{ n: 'Name', l: 280, isi: (b) => b.v.n }, { n: 'Devices', l: 75, isi: (b) => devicePeta(b.id).length, kanan: true }, { n: 'Up', l: 60, isi: (b) => ringkas(devicePeta(b.id)).up, kanan: true }, { n: 'Partially Down', l: 95, isi: (b) => ringkas(devicePeta(b.id)).sebagian, kanan: true },
                { n: 'Down', l: 60, isi: (b) => ringkas(devicePeta(b.id)).down, kanan: true }, { n: 'Acked', l: 60, isi: (b) => ringkas(devicePeta(b.id)).ack, kanan: true }, { n: 'Unknown', l: 70, isi: (b) => ringkas(devicePeta(b.id)).tak, kanan: true }],
            baris: () => id(S.peta), warna: (b) => `w-${statusPeta(b.id)}`, buka: (b) => bukaPeta(b.id) }),
        },
        Networks: { tabel: () => ({ kolom: [{ n: 'Name', l: 260, isi: (b) => b.v[0] }, { n: 'Subnets', l: 180, isi: (b) => b.v[1].join(', ') }, { n: 'Map', l: 220, isi: (b) => S.peta[b.v[2]]?.n ?? '' }], baris: () => id(S.jaringan) }) },
        Notifications: { tabel: () => ({ kolom: [{ n: 'Name', l: 200, isi: (b) => b.v[0] }, { n: 'Type', l: 130, isi: (b) => ({ 3: 'popup', 4: 'flash', 5: 'beep', 6: 'sound', 10: 'log' })[b.v[1]] ?? `type ${b.v[1]}` }, { n: 'Enabled', l: 70, isi: (b) => (b.v[2] ? 'yes' : 'no') }], baris: () => id(S.notifikasi) }) },
        Outages: { saring: { Status: ['All', 'Active', 'Resolved'] }, csv: true, tabel: (s) => tabelGangguan({ status: { Active: 1, Resolved: 0 }[s.Status] }) },
        Panels: { tabel: () => ({ kolom: [{ n: 'Name', l: 320, isi: (b) => b.v[0].replace('::ffff:', '') }], baris: () => id(S.panel) }) },
        Probes: { tabel: () => ({ kolom: [{ n: 'Name', l: 180, isi: (b) => b.v[0] }, { n: 'Type', l: 110, isi: (b) => ['', 'icmp', 'random', 'tcp', 'dns', 'snmp', 'udp', 'logic', 'function'][b.v[1]] ?? '' }, { n: 'Default Port', l: 90, isi: (b) => b.v[2] || '', kanan: true }, { n: 'Services', l: 80, isi: (b) => Object.values(S.layanan).filter((l) => l[1] === b.id).length, kanan: true }], baris: () => id(S.probe) }) },
        Services: { ikon: 'gerigi', saring: { Status: ['All', 'up', 'unstable', 'down', 'acknowledged', 'unknown'], Type: () => ['All', ...new Set(Object.keys(S.layanan).map((l) => namaProbe(l)))] },
            tabel: (s) => tabelLayanan(() => id(S.layanan).filter((b) => (s.Status === 'All' || STATUS[layananStatus(b.id)] === s.Status) && (s.Type === 'All' || namaProbe(b.id) === s.Type))) },
        Tools: { tabel: () => ({ kolom: [{ n: 'Name', l: 200, isi: (b) => b.v[0] }], baris: () => id(S.alat) }) },
    };
    const tabelLog = () => ({ kolom: [{ n: 'Time', l: 150, isi: (b) => b[0] }, { n: 'Event', l: 560, isi: (b) => b[1] }], baris: () => log, naik: false });
    const LOG = {
        Action: { tabel: tabelLog },
        // Kejadian up/down disusun dari tabel Outages.
        Event: {
            tabel: () => {
                const t = tabelGangguan({});
                return { ...t, urut: 0, kolom: [{ n: 'Time', l: 150, k: 'waktu', isi: (b) => waktu(b[2] ? b[0] : b[0] + b[1]) }, { n: 'Address', l: 120, k: 'perangkat', isi: (b) => ip(b[3]) },
                    { n: 'Event', l: 560, k: 'status', isi: (b) => `Service ${namaProbe(b[4])} on ${namaDevice(b[3])} is now ${b[2] ? 'down' : `up (was down ${lama(b[1])})`}` }] };
            },
        },
        Syslog: { kosong: MIB },
        Debug: { kosong: MIB },
    };

    // ---- Panel ----
    let aktif = null;
    const daftarPanel = new Set();
    /* Isi panel: { j: 'peta', id } | { j: 'daftar', n } | { j: 'log', n } */
    function panel(isiAwal) {
        const judul = buat('button', { type: 'button', 'aria-haspopup': 'menu' });
        const isi = buat('div', { kelas: 'dd-panel-isi' });
        const p = { isi: null, buka, peta: null, segarkan: null, tutup: null };
        const el = p.el = buat('section', { kelas: 'dd-panel' }, buat('div', { kelas: 'dd-panel-judul' }, judul,
            buat('button', { type: 'button', title: 'Split Vertically', 'aria-label': 'Split Vertically', onclick: () => belah(false) }, '◫'),
            buat('button', { type: 'button', title: 'Split Horizontally', 'aria-label': 'Split Horizontally', onclick: () => belah(true) }, '⊟'),
            buat('button', { type: 'button', title: 'Close', 'aria-label': 'Close', onclick: hapus }, '✕')), isi);
        judul.addEventListener('click', () => menu([...Object.keys(ISI).filter((n) => ISI[n].tabel).map((n) => [n, () => buka({ j: 'daftar', n })]), '-', ...ISI['Network Maps'].anak().map(([k, n]) => [`Map: ${n}`, () => buka({ j: 'peta', id: k })])], ...diBawah(judul)));
        el.addEventListener('pointerdown', () => jadiAktif(p), true);
        el.addEventListener('focusin', () => jadiAktif(p));

        function buka(x, menuju) {
            p.tutup?.();
            p.tutup = p.peta = p.segarkan = null;
            isi.replaceChildren();
            if (x.j === 'peta' && !S.peta[x.id]) x = { j: 'daftar', n: 'Network Maps' };
            p.isi = x;
            if (x.j === 'peta') isiPeta(p, isi, x.id, menuju);
            else isiDaftar(p, isi, x.j === 'log' ? LOG[x.n] : ISI[x.n], x.n);
            judul.textContent = `▾ ${x.j === 'peta' ? S.peta[x.id].n : x.n}`;
            jadiAktif(p);
            tandaiPohon();
            gambarMini();
            ingat();
        }
        function belah(tegak) {
            if (daftarPanel.size >= 6) return;
            const kotak = buat('div', { kelas: `dd-belah${tegak ? ' is-tegak' : ''}` });
            el.replaceWith(kotak);
            const baru = panel({ j: 'daftar', n: p.isi.j === 'peta' ? 'Outages' : 'Network Maps' });
            kotak.append(el, baru.el);
            ingat();
        }
        function hapus() {
            if (daftarPanel.size === 1) return;
            p.tutup?.();
            daftarPanel.delete(p);
            const induk = el.parentElement;
            el.remove();
            if (induk.classList.contains('dd-belah') && induk.children.length === 1) induk.replaceWith(induk.firstChild);
            jadiAktif([...daftarPanel][0]);
            ingat();
        }
        daftarPanel.add(p);
        buka(isiAwal);
        return p;
    }
    function jadiAktif(p) {
        if (aktif === p && p.el.classList.contains('is-aktif')) return;
        aktif = p;
        daftarPanel.forEach((x) => x.el.classList.toggle('is-aktif', x === p));
        tandaiPohon();
        gambarMini();
    }
    const susunan = (el) => (el.classList.contains('dd-belah') ? { tegak: el.classList.contains('is-tegak'), isi: [...el.children].map(susunan) } : [...daftarPanel].find((p) => p.el === el)?.isi);
    const ingat = () => { const x = $('dd-kanan').firstElementChild; if (x) simpan.tulis('panel', susunan(x)); };
    function bangun(x) {
        if (!x?.isi) return panel(x?.j === 'peta' || (x?.j === 'daftar' && ISI[x.n]) || (x?.j === 'log' && LOG[x.n]) ? x : { j: 'peta', id: petaUtama() }).el;
        return buat('div', { kelas: `dd-belah${x.tegak ? ' is-tegak' : ''}` }, x.isi.map(bangun));
    }
    const petaUtama = () => +Object.keys(S.peta).sort((a, b) => (S.item[b]?.length || 0) - (S.item[a]?.length || 0))[0];
    function bukaPeta(p, item) {
        // Pakai panel peta yang sudah ada supaya daftar yang sedang dibaca tidak tertutup.
        const w = aktif?.peta ? aktif : [...daftarPanel].find((x) => x.isi.j === 'peta') || aktif;
        if (w.isi.j === 'peta' && w.isi.id === p) { if (item) w.peta.menuju(item); jadiAktif(w); } else w.buka({ j: 'peta', id: p }, item);
    }
    const diPeta = (d) => { const [p, i] = petaDevice.get(d)[0]; bukaPeta(p, i); };

    function isiDaftar(p, isi, x, nama) {
        if (!x.tabel) { isi.append(buat('div', { kelas: 'dd-kosong' }, x.kosong)); return; }
        const s = {}, wadah = buat('div', { kelas: 'dd-panel-isi' });
        let t, cari = '';
        const pasang = () => { t?.tutup(); t = window.DudeTabel(x.tabel(s)); wadah.replaceChildren(t.el, t.info); if (cari) t.saring(cari); };
        const pilihan = Object.entries(x.saring || {}).map(([n, d]) => {
            s[n] = 'All';
            return buat('label', {}, `${n}:`, buat('select', { style: 'max-width:150px', onchange: (e) => { s[n] = e.target.value; pasang(); } }, (typeof d === 'function' ? d() : d).map((v) => buat('option', {}, v))));
        });
        let jeda = 0;
        const kotak = buat('input', { type: 'search', 'aria-label': 'Filter', style: 'width:150px', oninput: () => { clearTimeout(jeda); jeda = setTimeout(() => { cari = kotak.value; t.saring(cari); }, 250); } });
        const unduhCsv = () => {
            if (x.csv) { location.href = `${D.alamat.gangguan}?${kueri({ csv: 1, cari, status: { Active: 1, Resolved: 0 }[s.Status] })}`; return; }
            unduh(new Blob([t.csv()], { type: 'text/csv;charset=utf-8' }), `dude-${nama.toLowerCase().replace(/\s+/g, '-')}.csv`);
        };
        isi.append(buat('div', { kelas: 'dd-bilah' }, tombol('Add', 'tambah'), tombol('Remove', 'kurang'), tombol('Copy', 'salin'), tombol('Paste', 'tempel'), tombol('Find', 'cari', () => kotak.focus()), tombol('Print', 'cetak', () => cetak(nama, t.cetak())), tombol('CSV', null, unduhCsv),
            buat('label', {}, 'Filter:', kotak), pilihan), wadah);
        pasang();
        p.segarkan = () => t.segarkan();
        p.tutup = () => { clearTimeout(jeda); t.tutup(); };
    }
    function unduh(isi, nama) {
        const a = buat('a', { href: URL.createObjectURL(isi), download: nama });
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 10000);
    }
    function cetak(judul, { kepala, baris }) {
        const b = buat('iframe', { style: 'position:fixed;width:0;height:0;border:0', 'aria-hidden': 'true' });
        document.body.append(b);
        const d = b.contentDocument;
        d.title = `The Dude - ${judul}`;
        const gaya = d.createElement('style');
        gaya.textContent = 'body{font:11px Tahoma,sans-serif}table{border-collapse:collapse;width:100%}td,th{border:1px solid #999;padding:2px 5px;text-align:left}';
        d.head.append(gaya);
        d.body.append(buat('h3', {}, judul), buat('table', {}, buat('thead', {}, buat('tr', {}, kepala.map((k) => buat('th', {}, k)))), buat('tbody', {}, baris.map((r) => buat('tr', {}, r.map((s) => buat('td', {}, s)))))));
        b.contentWindow.addEventListener('afterprint', () => b.remove());
        b.contentWindow.print();
    }

    function isiPeta(p, isi, idPeta, menuju) {
        const wadah = buat('div', { kelas: 'dd-kanvas' });
        const kunci = `letak.${idPeta}`;
        const tangan = tombol('Grab', 'tangan', () => mode('grab')), panah = tombol('Select', 'panah', () => mode('select'));
        const besar = buat('select', { 'aria-label': 'Zoom', onchange: () => { besar.value === 'fit' ? v.pas() : v.perbesar(+besar.value / 100); } });
        const mode = (m) => { v.mode(m); tangan.setAttribute('aria-pressed', m === 'grab'); panah.setAttribute('aria-pressed', m !== 'grab'); };
        const alat = tombol('Tools', null, () => menu([
            ['Export Image (PNG)', async () => unduh(await v.png(), `${S.peta[idPeta].n}.png`)], ['Fit', () => v.pas()], '-', ['Layout'], ['Reprobe'], ['Ack'], ['Unack'],
        ], ...diBawah(alat)));
        const kotak = buat('input', { type: 'search', placeholder: 'Find', 'aria-label': 'Find', style: 'width:130px', onkeydown: (e) => { if (e.key === 'Enter') { e.preventDefault(); cari(e.shiftKey ? -1 : 1); } } });
        let ke = -1, kataLama = '';
        function cari(arah) {
            const k = kotak.value.trim().toLowerCase();
            if (!k) { kotak.focus(); return; }
            const ada = S.item[idPeta].filter((i) => i.t !== 4 && `${namaItem(i)} ${i.t === 0 ? ip(i.o) : ''} ${i.n ?? ''}`.toLowerCase().includes(k));
            if (k !== kataLama) { ke = -1; kataLama = k; }
            hasil.textContent = ada.length ? '' : kata('Tidak ditemukan');
            if (!ada.length) return;
            ke = (ke + arah + ada.length) % ada.length;
            hasil.textContent = `${ke + 1}/${ada.length}`;
            v.menuju(ada[ke].i);
        }
        const hasil = buat('span', { role: 'status' });
        isi.append(buat('div', { kelas: 'dd-bilah' }, tombol('Add', 'tambah'), tombol('Remove', 'kurang'), tombol('Copy', 'salin'), tombol('Paste', 'tempel'), tombol('Lock', 'kunci'), tangan, panah,
            tombol('Settings', null, () => jendelaPeta(idPeta)), tombol('Discover', null), alat, kotak, tombol('Find', 'cari', () => cari(1)), hasil,
            buat('label', {}, 'Layer:', buat('select', { onchange: (e) => v.layer(e.target.value === 'links') }, buat('option', {}, 'links'), buat('option', {}, 'dependencies'))),
            buat('label', {}, 'Zoom:', besar)), wadah);

        let jeda = 0;
        const ikonDevice = (i) => { const j = S.jenis[S.device[i.o]?.j]; return i.ikon ? [i.ikon, i.skala ?? j?.skala ?? 100] : [j?.ikon ?? null, i.skala ?? j?.skala ?? 100]; };
        const v = p.peta = window.DudePeta(wadah, {
            peta: () => S.peta[idPeta] ?? { latar: '#fff', w: {} }, ikon,
            isi(i) {
                const m = S.peta[idPeta];
                if (i.t === 0) { const s = statusDevice.get(i.o) ?? 'tak', [g, k] = ikonDevice(i); return { teks: label(i.n ?? m.label, i), warna: i.w?.[s] ?? m.w[s], ikon: g, skala: k, bentuk: i.bentuk ?? m.bentuk[0] }; }
                if (i.t === 1) return { teks: label(i.n ?? m.labelJaringan, i), warna: i.w?.up ?? m.w.jaringan, ikon: i.ikon ?? null, skala: i.skala ?? 100, bentuk: i.bentuk ?? m.bentuk[1] };
                if (i.t === 2) { const s = statusPeta(i.o); return { teks: label(i.n ?? m.labelPeta, i), warna: i.w?.[s] ?? m.w[s], ikon: i.ikon ?? null, skala: i.skala ?? 100, bentuk: i.bentuk ?? m.bentuk[2] }; }
                return { teks: i.n ?? '', warna: i.w?.up ?? '#ffffff', ikon: i.ikon ?? null, skala: i.skala ?? 100, bentuk: i.bentuk ?? m.bentuk[3] };
            },
            tebal: (i) => S.tipeTautan[S.tautan[i.l]?.[1]]?.[2] ?? S.atur.garis,
            tip(i) {
                if (i.t === 0) return [`Device ${namaDevice(i.o)} (${S.jenis[S.device[i.o]?.j]?.n ?? 'unknown'})`, `IP: ${ip(i.o)}`, S.device[i.o]?.mac && `MAC: ${S.device[i.o].mac.join(', ')}`, layananInfo(i.o), catatan(i.o) && `Notes:\n${catatan(i.o)}`].filter(Boolean).join('\n');
                if (i.t === 1) return `Network ${S.jaringan[i.o]?.[0] ?? ''}\nSubnets: ${S.jaringan[i.o]?.[1].join(', ') ?? ''}`;
                if (i.t === 2) { const n = ringkas(devicePeta(i.o)); return `Network Map ${S.peta[i.o]?.n}\nUp: ${n.up}\nPartially down: ${n.sebagian}\nDown: ${n.down}\nAcked: ${n.ack}\nUnknown: ${n.tak}`; }
                if (i.t === 4) { const a = garisLink(i.i); return `Link: ${namaItem(a[0])} - ${namaItem(a[1])}\nType: ${S.tipeTautan[S.tautan[i.l]?.[1]]?.[0] ?? 'default'}`; }
                return '';
            },
            klikDua(i) {
                if (i.t === 0) jendelaDevice(i.o);
                else if (i.t === 2) p.buka({ j: 'peta', id: i.o });
                else if (i.t !== 4) menuItem(i);
            },
            menu(i, x, y) {
                if (!i) menu([['Add Device'], ['Add Network'], ['Add Submap'], ['Add Static'], ['Add Link'], '-', ['Fit', () => v.pas()], ['Zoom 100%', () => v.perbesar(1)], ['Settings', () => jendelaPeta(idPeta)]], x, y);
                else if (i.t === 0) menuDevice(i.o, x, y, { v, i: i.i });
                else if (i.t === 2) menu([['Open', () => p.buka({ j: 'peta', id: i.o })], ['Settings', () => jendelaPeta(i.o)], ['Appearance'], ['Remove']], x, y);
                else menu([['Settings', i.t === 4 ? null : () => menuItem(i)], ['Appearance'], ['Remove']], x, y);
            },
            fokus: () => jadiAktif(p),
            awal: () => (menuju ? null : simpan.baca(kunci, null)),
            gerak() {
                const z = Math.round(v?.zoom() * 100) || 100;
                besar.replaceChildren(...[...new Set([z, 400, 200, 150, 100, 75, 50, 25, 10])].map((n) => buat('option', { value: String(n) }, `${n}%`)), buat('option', { value: 'fit' }, 'Fit'));
                besar.value = String(z);
                clearTimeout(jeda);
                jeda = setTimeout(() => simpan.tulis(kunci, v.letak()), 500);
                mintaMini();
            },
        });
        const muatIsi = () => v.pasang(S.item[idPeta] || [], S.peta[idPeta]);
        muatIsi();
        mode('grab');
        if (!(S.item[idPeta] || []).length) wadah.append(buat('div', { kelas: 'dd-kosong' }, kata('Peta ini kosong.')));
        if (menuju) requestAnimationFrame(() => requestAnimationFrame(() => v.menuju(menuju)));
        p.segarkan = (struktur) => { if (!S.peta[idPeta]) { p.buka({ j: 'daftar', n: 'Network Maps' }); return; } struktur ? muatIsi() : v.status(); mintaMini(); };
        p.tutup = () => { clearTimeout(jeda); v.tutup(); };
        const menuItem = (i) => { const w = jendela(i.t === 1 ? 'Network' : 'Static', `item${i.i}`, { kecil: true }); formulir(w.isi, i.t === 1 ? [['Name', S.jaringan[i.o]?.[0]], ['Subnets', S.jaringan[i.o]?.[1].join('\n')], ['Notes', catatan(i.o)]] : [['Label', i.n]]); };
    }
    function jendelaPeta(p) {
        const x = S.peta[p], isi = devicePeta(p), n = ringkas(isi), item = S.item[p] || [];
        const w = jendela(`${x.n} - Network Map`, `peta${p}`, { kecil: true });
        formulir(w.isi, [['Name', x.n], ['Devices', isi.length], ['Up', n.up], ['Partially Down', n.sebagian], ['Down', n.down], ['Acked', n.ack], ['Unknown', n.tak], ['Links', item.filter((i) => i.t === 4).length], ['Submaps', item.filter((i) => i.t === 2).length], ['Notes', catatan(p)]]);
    }

    // ---- Contents ----
    const terbuka = new Set(simpan.baca('buka', ['Network Maps']));
    function gambarPohon() {
        const baris = (nama, tujuan, ikonnya, lipat, down) => {
            const b = buat('div', { role: 'treeitem', tabIndex: 0, title: nama }, buat('button', { type: 'button', tabIndex: -1, kelas: `dd-lipat${lipat ? '' : ' is-kosong'}`, 'aria-label': 'Expand', onclick: (e) => { e.stopPropagation(); lipat?.(); } }, lipat ? (terbuka.has(nama) ? '−' : '+') : ''), gambar(ikonnya), nama, down ? buat('em', {}, String(down)) : null);
            if (lipat) b.setAttribute('aria-expanded', terbuka.has(nama));
            b.dataset.k = JSON.stringify(tujuan);
            const buka = () => { if (tujuan) { (aktif ?? [...daftarPanel][0]).buka(tujuan); $('dd-kiri').classList.remove('is-buka'); } else lipat?.(); };
            b.addEventListener('click', buka);
            b.addEventListener('keydown', (e) => { if (e.key === 'Enter') buka(); else if (lipat && ((e.key === 'ArrowRight') !== terbuka.has(nama)) && /Arrow(Left|Right)/.test(e.key)) lipat(); });
            return b;
        };
        const gulir = $('dd-pohon').scrollTop;
        $('dd-pohon').replaceChildren(buat('ul', { role: 'group' }, Object.entries(ISI).map(([n, x]) => {
            const lipat = x.anak && (() => { terbuka.has(n) ? terbuka.delete(n) : terbuka.add(n); simpan.tulis('buka', [...terbuka]); gambarPohon(); });
            const li = buat('li', { role: 'none' }, baris(n, n === 'Logs' ? null : { j: 'daftar', n }, x.ikon || 'daftar', lipat));
            if (x.anak && terbuka.has(n)) li.append(buat('ul', { role: 'group' }, x.anak().map(([k, t]) => buat('li', { role: 'none' }, baris(t, n === 'Logs' ? { j: 'log', n: k } : { j: 'peta', id: k }, x.ikonAnak || 'daftar', null, n === 'Network Maps' && ringkas(devicePeta(k)).down)))));
            return li;
        })));
        $('dd-pohon').scrollTop = gulir;
        tandaiPohon();
    }
    function tandaiPohon() {
        const k = aktif && JSON.stringify(aktif.isi.j === 'peta' ? { j: 'peta', id: aktif.isi.id } : aktif.isi);
        $('dd-pohon').querySelectorAll('[data-k]').forEach((b) => b.setAttribute('aria-selected', b.dataset.k === k));
    }
    let pindahMini = null, bingkaiMini = 0;
    function gambarMini() { bingkaiMini = 0; const v = (aktif?.peta ? aktif : [...daftarPanel].find((x) => x.peta))?.peta; if (v) pindahMini = v.mini($('dd-mini')); }
    const mintaMini = () => { if (!bingkaiMini) bingkaiMini = requestAnimationFrame(gambarMini); };
    const miniKe = (e) => { if (e.buttons) pindahMini?.(e.offsetX, e.offsetY); };
    $('dd-mini').addEventListener('pointerdown', (e) => { e.target.setPointerCapture(e.pointerId); miniKe(e); });
    $('dd-mini').addEventListener('pointermove', miniKe);

    // ---- Popup ----
    const setelan = simpan.baca('setelan', { popup: true, suara: false });
    let suara = null;
    function bunyi() {
        try {
            suara ||= new AudioContext();
            const o = suara.createOscillator(), g = suara.createGain();
            o.frequency.value = 880;
            g.gain.setValueAtTime(.15, suara.currentTime);
            g.gain.exponentialRampToValueAtTime(.001, suara.currentTime + .5);
            o.connect(g).connect(suara.destination);
            o.start();
            o.stop(suara.currentTime + .5);
        } catch { /* browser belum mengizinkan suara */ }
    }
    function popup(kelas, isi) {
        const w = $('dd-popup'), e = buat('div', { kelas: `w-${kelas}` }, buat('span', {}, isi), buat('button', { type: 'button', 'aria-label': 'Close', onclick: () => e.remove() }, '✕'));
        w.append(e);
        while (w.children.length > 5) w.firstChild.remove();
        setTimeout(() => e.remove(), 12000);
    }
    function kabarkan(lamaStatus) {
        const ubah = Object.keys(status).filter((l) => S.layanan[l]?.[2] && lamaStatus[l] && lamaStatus[l][0] !== status[l][0] && [1, 2].includes(status[l][0]) && !(lamaStatus[l][0] === 4 && status[l][0] === 1));
        if (setelan.popup) {
            ubah.slice(0, 5).forEach((l) => popup(KELAS[status[l][0]], `Service ${namaProbe(l)} on ${namaDevice(S.layanan[l][0])} is now ${STATUS[status[l][0]]}`));
            if (ubah.length > 5) popup('tak', `+${ubah.length - 5}`);
        }
        if (setelan.suara && ubah.some((l) => status[l][0] === 2)) bunyi();
    }

    // ---- Pembaruan ----
    let info = {}, mati = false;
    async function muat() {
        try {
            const r = await fetch(`${D.alamat.data}?${kueri(versi)}`, { headers: { Accept: 'application/json' } });
            if ([401, 419].includes(r.status) || r.redirected) { mati = true; kaki(kata('Sesi berakhir. Muat ulang halaman ini.'), true); return; }
            if (!r.ok) throw new Error(String(r.status));
            const h = await r.json();
            info = h.info;
            selisih = info.sekarang - Math.floor(Date.now() / 1000);
            waktuData = info.waktu || 0;
            const pertama = !S, lamaStatus = status;
            if (h.log) { log = h.log; versi.log = info.log; }
            if (h.status) { status = h.status; versi.status = info.status; }
            if (h.struktur) { S = h.struktur; versi.struktur = info.struktur; susun(); }
            if (S && (h.struktur || h.status)) {
                hitungStatus();
                const n = ringkas(Object.keys(S.device).map(Number));
                $('dd-ringkas').replaceChildren(...Object.entries(n).map(([k, v]) => buat('span', {}, buat('i', { style: `background:${WARNA[k]}` }), `${NAMA[k]}: `, buat('b', {}, v.toLocaleString()))));
                if (pertama) $('dd-kanan').replaceChildren(bangun(simpan.baca('panel', { j: 'peta', id: petaUtama() })));
                else { daftarPanel.forEach((p) => p.segarkan?.(!!h.struktur)); segar.forEach((f) => f()); if (h.status) kabarkan(lamaStatus); }
                gambarPohon();
            } else if (h.log) daftarPanel.forEach((p) => p.isi.j !== 'peta' && p.segarkan?.());
            kaki(info.galat ? `${kata('Data belum bisa diperbarui:')} ${info.galat}` : S ? `${kata('Terhubung')} - ${D.server}` : kata('Memuat data dari server The Dude...'), !!info.galat);
        } catch (e) {
            if (!(e instanceof TypeError) && !/^\d+$/.test(e.message)) console.error(e);
            kaki(`${kata('Data belum bisa diperbarui:')} ${e.message}`, true);
        }
    }
    function kaki(t, galat) { $('dd-sambungan').textContent = t; $('dd-sambungan').classList.toggle('is-galat', galat); }
    setInterval(() => { if (waktuData) $('dd-waktu').textContent = kata('Data server: :t (:n detik lalu)', { t: waktu(waktuData).split(' ')[1], n: Math.max(0, kini() - waktuData) }); }, 1000);
    (async function putar() {
        if (!document.hidden || !S) await muat();
        if (!mati) setTimeout(putar, S ? 5000 : 2000);
    })();
    document.addEventListener('visibilitychange', () => { if (!document.hidden && !mati) muat(); });

    // ---- Bilah atas ----
    $('dd-penuh').addEventListener('click', () => (document.fullscreenElement ? document.exitFullscreen() : akar.requestFullscreen?.()));
    $('dd-buka-isi').addEventListener('click', () => $('dd-kiri').classList.toggle('is-buka'));
    $('dd-bantuan').addEventListener('click', () => open('https://help.mikrotik.com/docs/spaces/ROS/pages/8978441/The+Dude', '_blank', 'noopener'));
    $('dd-preferensi').addEventListener('click', () => {
        const w = jendela('Preferences', 'preferensi', { kecil: true });
        const centang = (k, n) => buat('label', { style: 'display:flex;gap:8px;padding:6px 12px' }, buat('input', { type: 'checkbox', checked: setelan[k], onchange: (e) => { setelan[k] = e.target.checked; simpan.tulis('setelan', setelan); if (k === 'suara' && e.target.checked) bunyi(); } }), n);
        w.isi.append(centang('popup', kata('Tampilkan popup saat status berubah')), centang('suara', kata('Bunyikan suara saat ada yang down')), buat('p', { style: 'margin:0;padding:6px 12px 12px;color:#666' }, kata('Pengaturan ini tersimpan di browser ini.')));
    });
    $('dd-server').addEventListener('click', () => {
        if (!S) return;
        jendelaTab('Server Configuration', 'server', {
            General: (w) => formulir(w, [['Server', D.server], ['Devices', Object.keys(S.device).length], ['Services', Object.keys(S.layanan).length], ['Network Maps', Object.keys(S.peta).length], ['Links', Object.keys(S.tautan).length]]),
            SNMP: (w) => pasangTabel(w, { kolom: [{ n: 'Name', l: 160, isi: (b) => b.v[0] }, { n: 'Version', l: 80, isi: (b) => ({ 0: '1', 1: '2c', 2: '3' })[b.v[1]] ?? 'none' }, { n: 'Port', l: 70, isi: (b) => b.v[2] || '', kanan: true }], baris: () => id(S.snmp) }),
            Polling: (w) => formulir(w, [['Probe Interval', `${S.atur.jeda} s`], ['Probe Timeout', `${S.atur.batas} s`], ['Probe Down Count', S.atur.gagal]]),
            Map: (w) => formulir(w, [['Link Thickness', S.atur.garis], ...Object.entries(WARNA).map(([k, v]) => [NAMA[k], v])]),
        });
    });
});
