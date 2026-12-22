'use strict';
/* Daftar bergaya The Dude: bisa diurutkan, dicari, dicetak, dan diekspor. Hanya baris yang terlihat yang dibuat, jadi puluhan ribu baris tetap ringan. */
window.DudeTabel = (() => {
    const TINGGI = 18;
    const buat = (tag, isi = {}, ...anak) => {
        const e = document.createElement(tag);
        for (const [k, v] of Object.entries(isi)) {
            if (k === 'kelas') e.className = v;
            else if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
            else if (k in e && typeof v !== 'string') e[k] = v;
            else e.setAttribute(k, v);
        }
        e.append(...anak.filter((a) => a !== null && a !== undefined));
        return e;
    };

    /*
     * kolom: [{ n: judul, l: lebar, isi: (baris) => teks, urut?: (baris) => nilai, k?: nama kolom di server, kanan? }]
     * baris: () => larik, atau ambil: async ({ mulai, banyak, urut, naik }) => { jumlah, baris } untuk data yang diambil bertahap
     */
    return function DudeTabel({ kolom, baris, ambil, warna, buka, menu, urut = 0, naik = true, halaman = 200 }) {
        const badan = buat('tbody');
        const kepala = buat('tr');
        const el = buat('div', { kelas: 'dd-tabel', tabIndex: 0 }, buat('table', {}, buat('colgroup', {}, ...kolom.map((k) => buat('col', { style: k.l ? `width:${k.l}px` : '' }))), buat('thead', {}, kepala), badan));
        const info = buat('div', { kelas: 'dd-jumlah', role: 'status' });
        let data = [], jumlah = 0, blok = new Map(), dipilih = null, cari = '', giliran = 0;
        const lebar = kolom.reduce((n, k) => n + (k.l || 160), 0);
        el.firstChild.style.minWidth = `${lebar}px`;

        kolom.forEach((k, i) => {
            const t = buat('button', { type: 'button', onclick: () => { naik = urut === i ? !naik : true; urut = i; segarkan(); } });
            kepala.append(buat('th', { scope: 'col' }, t));
        });
        const nilai = (k, b) => (k.urut ? k.urut(b) : k.isi(b));
        const banding = (a, b) => (typeof a === 'number' && typeof b === 'number' ? a - b : String(a ?? '').localeCompare(String(b ?? ''), undefined, { numeric: true, sensitivity: 'base' }));

        function segarkan() {
            [...kepala.children].forEach((th, i) => {
                th.firstChild.textContent = kolom[i].n + (i === urut ? (naik ? ' ▴' : ' ▾') : '');
                th.setAttribute('aria-sort', i === urut ? (naik ? 'ascending' : 'descending') : 'none');
            });
            if (ambil) {
                giliran++;
                blok = new Map();
                muat(Math.floor(el.scrollTop / TINGGI / halaman), true);
                return;
            }
            const kunci = cari.toLowerCase();
            data = baris().filter((b) => !kunci || kolom.some((k) => String(k.isi(b) ?? '').toLowerCase().includes(kunci)));
            const k = kolom[urut];
            data = data.map((b) => [nilai(k, b), b]).sort((a, b) => (naik ? 1 : -1) * banding(a[0], b[0])).map((x) => x[1]);
            jumlah = data.length;
            gambar();
        }

        async function muat(n, ulang) {
            if (blok.has(n)) return;
            const milik = giliran;
            blok.set(n, null);
            try {
                const h = await ambil({ mulai: n * halaman, banyak: halaman, urut: kolom[urut].k, naik: naik ? 1 : 0, cari });
                if (milik !== giliran) return;
                blok.set(n, h.baris);
                jumlah = h.jumlah;
                if (ulang && n * halaman >= jumlah && n > 0) el.scrollTop = 0;
            } catch {
                if (milik === giliran) setTimeout(() => { if (milik === giliran) { blok.delete(n); gambar(); } }, 3000);
            }
            if (milik === giliran) gambar();
        }

        function barisKe(i) {
            if (!ambil) return data[i];
            const n = Math.floor(i / halaman);
            if (!blok.has(n)) muat(n);
            return blok.get(n)?.[i - n * halaman];
        }

        function gambar() {
            const awal = Math.max(0, Math.floor(el.scrollTop / TINGGI) - 8);
            const akhir = Math.min(jumlah, awal + Math.ceil((el.clientHeight || 400) / TINGGI) + 18);
            const jarak = (n) => buat('tr', { kelas: 'is-jarak', 'aria-hidden': 'true' }, buat('td', { colSpan: kolom.length, style: `height:${n * TINGGI}px` }));
            const isi = [jarak(awal)];
            for (let i = awal; i < akhir; i++) {
                const b = barisKe(i);
                const tr = buat('tr', { kelas: `${(b && warna?.(b)) || ''} ${i === dipilih ? 'is-dipilih' : ''}`.trim() });
                tr.dataset.i = i;
                for (const k of kolom) {
                    const t = b ? k.isi(b) ?? '' : '';
                    tr.append(buat('td', { title: String(t), style: k.kanan ? 'text-align:right' : '' }, String(t).replace(/\n+/g, ' ')));
                }
                isi.push(tr);
            }
            isi.push(jarak(Math.max(0, jumlah - akhir)));
            badan.replaceChildren(...isi);
            info.textContent = `${jumlah.toLocaleString()} items`;
        }

        let bingkai = 0;
        el.addEventListener('scroll', () => { cancelAnimationFrame(bingkai); bingkai = requestAnimationFrame(gambar); });
        const pilih = (e) => {
            const tr = e.target.closest?.('tr[data-i]');
            if (!tr) return null;
            dipilih = +tr.dataset.i;
            badan.querySelector('.is-dipilih')?.classList.remove('is-dipilih');
            tr.classList.add('is-dipilih');
            return barisKe(dipilih);
        };
        el.addEventListener('click', pilih);
        el.addEventListener('dblclick', (e) => { const b = pilih(e); if (b) buka?.(b); });
        el.addEventListener('contextmenu', (e) => { const b = pilih(e); if (b && menu) { e.preventDefault(); menu(b, e.clientX, e.clientY); } });
        el.addEventListener('keydown', (e) => {
            if (e.target !== el) return;
            if (e.key === 'Enter' && dipilih !== null) { const b = barisKe(dipilih); if (b) buka?.(b); }
            const geser = { ArrowDown: 1, ArrowUp: -1 }[e.key];
            if (!geser || !jumlah) return;
            e.preventDefault();
            dipilih = Math.min(jumlah - 1, Math.max(0, (dipilih ?? -1) + geser));
            const y = dipilih * TINGGI;
            if (y < el.scrollTop) el.scrollTop = y;
            else if (y + 40 > el.scrollTop + el.clientHeight) el.scrollTop = y + 40 - el.clientHeight;
            gambar();
        });
        const amati = new ResizeObserver(() => gambar());
        amati.observe(el);
        // Awalan ' mencegah Excel menjalankan nama yang diawali tanda rumus.
        const aman = (t) => { t = String(t ?? ''); if (/^[=+\-@\t]/.test(t)) t = `'${t}`; return `"${t.replace(/"/g, '""')}"`; };

        segarkan();
        return {
            el, info, segarkan,
            saring(t) { cari = t.trim(); el.scrollTop = 0; dipilih = null; segarkan(); },
            csv: () => '\uFEFF' + [kolom.map((k) => aman(k.n)), ...data.map((b) => kolom.map((k) => aman(k.isi(b))))].map((r) => r.join(',')).join('\r\n'),
            cetak: () => ({ kepala: kolom.map((k) => k.n), baris: (ambil ? [...blok.values()].filter(Boolean).flat() : data).map((b) => kolom.map((k) => String(k.isi(b) ?? ''))) }),
            tutup: () => { giliran++; amati.disconnect(); },
        };
    };
})();
