'use strict';
/* Peta The Dude di kanvas: kotak device berwarna status, garis link, sub peta, jaringan, dan teks bebas; bisa digeser dan diperbesar. */
window.DudePeta = (() => {
    const HURUF = '"Bitstream Vera Sans", Verdana, "DejaVu Sans", Tahoma, sans-serif';
    const PAD = 3;
    const ukur = document.createElement('canvas').getContext('2d');
    const gambarSiap = new Map();

    function muatGambar(url, siap) {
        let g = gambarSiap.get(url);
        if (!g) {
            g = new Image();
            g.src = url;
            gambarSiap.set(url, g);
        }
        if (!g.complete) g.addEventListener('load', siap, { once: true });
        return g;
    }

    const campur = (w, n) => '#' + [1, 3, 5].map((i) => Math.round(parseInt(w.slice(i, i + 2), 16) * (1 - n) + 255 * n).toString(16).padStart(2, '0')).join('');

    // Urutan bentuk di The Dude: rectangle, diamond, oval, cloud, hexagon, hexagon2, triangle, triangle2.
    function jalur(c, bentuk, x, y, w, h) {
        c.beginPath();
        const sudut = (...t) => { t.forEach(([a, b], i) => c[i ? 'lineTo' : 'moveTo'](x + a * w, y + b * h)); c.closePath(); };
        if (bentuk === 1) sudut([.5, 0], [1, .5], [.5, 1], [0, .5]);
        else if (bentuk === 2) c.ellipse(x + w / 2, y + h / 2, w / 2, h / 2, 0, 0, Math.PI * 2);
        else if (bentuk === 3) {
            const t = [[.2, .82], [.02, .66, .1, .42], [.08, .14, .32, .2], [.44, -.06, .62, .14], [.86, .04, .9, .34], [1.06, .56, .84, .8], [.68, 1.06, .52, .88], [.34, 1.06, .2, .82]];
            c.moveTo(x + t[0][0] * w, y + t[0][1] * h);
            for (const [a, b, d, e] of t.slice(1)) c.quadraticCurveTo(x + a * w, y + b * h, x + d * w, y + e * h);
            c.closePath();
        } else if (bentuk === 4) sudut([.12, 0], [.88, 0], [1, .5], [.88, 1], [.12, 1], [0, .5]);
        else if (bentuk === 5) sudut([.5, 0], [1, .2], [1, .8], [.5, 1], [0, .8], [0, .2]);
        else if (bentuk === 6) sudut([.5, 0], [1, 1], [0, 1]);
        else if (bentuk === 7) sudut([0, 0], [1, 0], [.5, 1]);
        else c.rect(x, y, w, h);
    }
    // Teks di bentuk miring atau lengkung perlu ruang lebih supaya tidak keluar garis.
    const LONGGAR = { 1: [2, 2], 2: [1.4, 1.4], 3: [1.35, 1.7], 4: [1.3, 1.1], 5: [1.1, 1.6], 6: [2, 2], 7: [2, 2] };

    /* opsi: { peta, isi(item) => {teks, warna, ikon, skala, bentuk}, ikon(nama) => url, tip(item) => teks, klikDua(item), menu(item|null, x, y), gerak() }
       gelap: true = latar tembus pandang untuk wadah berlatar hitam, garis dan tanda pilih memakai warna terang. */
    return function DudePeta(wadah, opsi) {
        const kanvas = document.createElement('canvas');
        kanvas.tabIndex = 0;
        kanvas.setAttribute('role', 'img');
        const c = kanvas.getContext('2d');
        const tip = document.createElement('div');
        tip.className = 'dd-petunjuk';
        tip.hidden = true;
        wadah.append(kanvas);
        (document.fullscreenElement || document.body).append(tip);

        let simpul = [], garis = [], menurutId = new Map(), latar = null;
        let zoom = 1, gx = 0, gy = 0, W = 1, H = 1, bingkai = 0, siap = false, mode = 'grab', tampilGaris = true;
        const dipilih = new Set();
        let sorot = null, waktuSorot = 0;

        const minta = () => { if (!bingkai) bingkai = requestAnimationFrame(lukis); };

        function hitung(s) {
            const { teks, ikon, skala, bentuk, warna, depan } = opsi.isi(s.item);
            s.depan = depan ? 1 : 0;
            const [tinggi, tebal, miring] = s.item.huruf || [11, 0, 0];
            s.huruf = `${miring ? 'italic ' : ''}${tebal ? '700 ' : ''}${tinggi}px ${HURUF}`;
            s.tb = tinggi * 1.22;
            s.warna = warna;
            s.bentuk = bentuk;
            if (s.teks !== teks || !s.w || s.ikon !== ikon) {
                s.teks = teks;
                s.baris = teks === '' ? [] : teks.split('\n');
                ukur.font = s.huruf;
                const lebar = Math.max(0, ...s.baris.map((b) => ukur.measureText(b).width));
                s.ikon = ikon;
                s.g = ikon ? muatGambar(opsi.ikon(ikon), () => { ukuran(s, lebar); minta(); }) : null;
                s.skala = skala;
                ukuran(s, lebar);
            }
        }
        function ukuran(s, lebar) {
            const ada = s.g?.complete && s.g.naturalWidth;
            const k = ada ? Math.min(1, 53 / s.g.naturalHeight) * (s.skala / 100) : 0;
            s.gw = ada ? s.g.naturalWidth * k : 0;
            s.gh = ada ? s.g.naturalHeight * k : 0;
            const [lx, ly] = LONGGAR[s.bentuk] || [1, 1];
            s.w = Math.max(lebar, s.gw, 12) * lx + PAD * 2;
            s.h = (s.baris.length * s.tb + s.gh) * ly + PAD * 2;
            s.x = s.item.x - s.w / 2;
            s.y = s.item.y - s.h / 2;
        }

        // Yang perlu terlihat (down) digambar terakhir supaya tidak tertutup kotak tetangganya.
        const urutkan = () => simpul.sort((a, b) => a.depan - b.depan);

        function pasang(item, peta) {
            const lama = menurutId;
            menurutId = new Map();
            simpul = [];
            garis = [];
            for (const i of item) {
                if (i.t === 4) { garis.push(i); continue; }
                const s = lama.get(i.i) || {};
                s.item = i;
                hitung(s);
                menurutId.set(i.i, s);
                simpul.push(s);
            }
            urutkan();
            garis = garis.map((i) => ({ item: i, a: menurutId.get(i.a), b: menurutId.get(i.b), tebal: i.tebal ?? opsi.tebal(i) })).filter((g) => g.a && g.b);
            latar = peta.gambar && peta.ubin ? muatGambar(opsi.ikon(peta.gambar), () => { latarUbin = null; minta(); }) : null;
            latarUbin = null;
            minta();
        }
        let latarUbin = null;

        function batas() {
            if (!simpul.length) return [0, 0, 100, 100];
            let a = Infinity, b = Infinity, d = -Infinity, e = -Infinity;
            for (const s of simpul) { a = Math.min(a, s.x); b = Math.min(b, s.y); d = Math.max(d, s.x + s.w); e = Math.max(e, s.y + s.h); }
            return [a, b, d, e];
        }
        function atur(z, x, y) {
            zoom = Math.min(4, Math.max(.03, z));
            gx = x; gy = y;
            minta();
            opsi.gerak?.();
        }
        // Perbesar dengan titik (px, py) di layar tetap di tempat.
        function perbesar(z, px = W / 2, py = H / 2) {
            z = Math.min(4, Math.max(.03, z));
            atur(z, px - (px - gx) * z / zoom, py - (py - gy) * z / zoom);
        }
        function pas() {
            const [a, b, d, e] = batas();
            const z = Math.min(1, (W - 20) / (d - a), (H - 20) / (e - b));
            atur(z, (W - (a + d) * z) / 2, (H - (b + e) * z) / 2);
        }
        function menuju(id, z = Math.max(zoom, .9)) {
            const s = menurutId.get(id);
            if (!s) return false;
            zoom = z;
            atur(z, W / 2 - s.item.x * z, H / 2 - s.item.y * z);
            dipilih.clear();
            dipilih.add(id);
            sorot = id;
            waktuSorot = performance.now() + 1800;
            minta();
            return true;
        }

        function garisWarna(g) { return dipilih.has(g.item.i) ? (opsi.gelap ? '#5cc8ff' : '#0078d7') : opsi.gelap ? '#8b98a5' : opsi.peta().w.garis; }

        function lukis() {
            bingkai = 0;
            const p = opsi.peta();
            const r = devicePixelRatio || 1;
            c.setTransform(r, 0, 0, r, 0, 0);
            if (opsi.gelap) c.clearRect(0, 0, W, H);
            else { c.fillStyle = p.latar; c.fillRect(0, 0, W, H); }
            if (!opsi.gelap && latar?.complete && latar.naturalWidth && zoom > .15) {
                latarUbin ||= c.createPattern(latar, 'repeat');
                latarUbin.setTransform(new DOMMatrix([zoom, 0, 0, zoom, gx, gy]));
                c.fillStyle = latarUbin;
                c.fillRect(0, 0, W, H);
            }
            c.setTransform(r * zoom, 0, 0, r * zoom, r * gx, r * gy);
            const x0 = -gx / zoom, y0 = -gy / zoom, x1 = x0 + W / zoom, y1 = y0 + H / zoom;
            if (tampilGaris) {
                for (const g of garis) {
                    const { x: ax, y: ay } = g.a.item, { x: bx, y: by } = g.b.item;
                    if (Math.max(ax, bx) < x0 || Math.min(ax, bx) > x1 || Math.max(ay, by) < y0 || Math.min(ay, by) > y1) continue;
                    c.strokeStyle = garisWarna(g);
                    c.lineWidth = Math.max(g.tebal * .75, .6 / zoom);
                    c.beginPath();
                    c.moveTo(ax, ay);
                    c.lineTo(bx, by);
                    c.stroke();
                }
            }
            c.textAlign = 'center';
            c.textBaseline = 'middle';
            for (const s of simpul) {
                if (s.x > x1 || s.y > y1 || s.x + s.w < x0 || s.y + s.h < y0) continue;
                jalur(c, s.bentuk, s.x, s.y, s.w, s.h);
                const w = c.createLinearGradient(0, s.y, 0, s.y + s.h);
                w.addColorStop(0, campur(s.warna, .72));
                w.addColorStop(1, s.warna);
                c.fillStyle = w;
                c.fill();
                if (dipilih.has(s.item.i)) {
                    c.strokeStyle = opsi.gelap ? '#fff' : '#0000c0';
                    c.lineWidth = 1.5 / zoom;
                    c.setLineDash([4 / zoom, 2 / zoom]);
                    c.stroke();
                    c.setLineDash([]);
                } else if (s.bentuk) {
                    c.strokeStyle = 'rgb(0 0 0 / .35)';
                    c.lineWidth = .6;
                    c.stroke();
                }
                const mulai = s.y + (s.h - s.gh - s.baris.length * s.tb) / 2;
                if (s.gh) c.drawImage(s.g, s.x + (s.w - s.gw) / 2, mulai, s.gw, s.gh);
                if (s.tb * zoom < 2.6) continue;
                c.font = s.huruf;
                c.fillStyle = '#000';
                s.baris.forEach((b, i) => c.fillText(b, s.x + s.w / 2, mulai + s.gh + (i + .5) * s.tb));
            }
            if (sorot !== null) {
                const s = menurutId.get(sorot), sisa = waktuSorot - performance.now();
                if (s && sisa > 0) {
                    const j = 6 + 20 * ((sisa % 600) / 600);
                    c.strokeStyle = '#0078d7';
                    c.lineWidth = 2.5 / zoom;
                    c.strokeRect(s.x - j / zoom, s.y - j / zoom, s.w + 2 * j / zoom, s.h + 2 * j / zoom);
                    minta();
                } else { sorot = null; minta(); }
            }
        }

        function kena(px, py) {
            const x = (px - gx) / zoom, y = (py - gy) / zoom;
            for (let i = simpul.length - 1; i >= 0; i--) {
                const s = simpul[i];
                if (x >= s.x && x <= s.x + s.w && y >= s.y && y <= s.y + s.h) return s.item;
            }
            if (!tampilGaris) return null;
            const dekat = 5 / zoom;
            for (const g of garis) {
                const { x: ax, y: ay } = g.a.item, dx = g.b.item.x - ax, dy = g.b.item.y - ay;
                const t = Math.max(0, Math.min(1, ((x - ax) * dx + (y - ay) * dy) / (dx * dx + dy * dy || 1)));
                if (Math.hypot(x - ax - t * dx, y - ay - t * dy) < dekat) return g.item;
            }
            return null;
        }

        const jari = new Map();
        let seret = null, cubit = null, tahan = 0;
        const titik = (e) => { const k = kanvas.getBoundingClientRect(); return [e.clientX - k.left, e.clientY - k.top]; };
        const tutupTip = () => { tip.hidden = true; };
        kanvas.addEventListener('pointerdown', (e) => {
            kanvas.setPointerCapture(e.pointerId);
            jari.set(e.pointerId, titik(e));
            tutupTip();
            opsi.fokus?.();
            if (jari.size === 2) {
                const [a, b] = [...jari.values()];
                cubit = { jarak: Math.hypot(a[0] - b[0], a[1] - b[1]) || 1, zoom };
                seret = null;
                clearTimeout(tahan);
                return;
            }
            if (e.button === 2) return;
            const [x, y] = titik(e), item = kena(x, y);
            seret = { x, y, gx, gy, geser: false, item };
            // Tekan lama di layar sentuh = klik kanan.
            if (e.pointerType === 'touch') tahan = setTimeout(() => { if (seret && !seret.geser) { opsi.menu(item, e.clientX, e.clientY); seret = null; } }, 550);
            if (!e.ctrlKey && !e.shiftKey) dipilih.clear();
            if (item) dipilih.add(item.i);
            minta();
        });
        kanvas.addEventListener('pointermove', (e) => {
            const [x, y] = titik(e);
            if (jari.has(e.pointerId)) jari.set(e.pointerId, [x, y]);
            if (cubit && jari.size === 2) {
                const [a, b] = [...jari.values()];
                perbesar(cubit.zoom * Math.hypot(a[0] - b[0], a[1] - b[1]) / cubit.jarak, (a[0] + b[0]) / 2, (a[1] + b[1]) / 2);
                return;
            }
            if (seret) {
                if (!seret.geser && Math.hypot(x - seret.x, y - seret.y) < 4) return;
                clearTimeout(tahan);
                if (mode !== 'grab' && seret.item) return;
                seret.geser = true;
                kanvas.classList.add('is-geser');
                atur(zoom, seret.gx + x - seret.x, seret.gy + y - seret.y);
                return;
            }
            if (e.pointerType === 'touch') return;
            const item = kena(x, y), teks = item ? opsi.tip(item) : '';
            if (!teks) { tutupTip(); return; }
            if (tip.textContent !== teks) tip.textContent = teks;
            tip.hidden = false;
            tip.style.left = `${Math.min(e.clientX + 14, innerWidth - tip.offsetWidth - 6)}px`;
            tip.style.top = `${e.clientY + 18 + tip.offsetHeight > innerHeight ? e.clientY - tip.offsetHeight - 8 : e.clientY + 18}px`;
        });
        const lepas = (e) => {
            jari.delete(e.pointerId);
            clearTimeout(tahan);
            if (jari.size < 2) cubit = null;
            seret = null;
            kanvas.classList.remove('is-geser');
        };
        kanvas.addEventListener('pointerup', lepas);
        kanvas.addEventListener('pointercancel', lepas);
        kanvas.addEventListener('pointerleave', tutupTip);
        kanvas.addEventListener('dblclick', (e) => { const i = kena(...titik(e)); if (i) opsi.klikDua(i); });
        kanvas.addEventListener('contextmenu', (e) => {
            e.preventDefault();
            tutupTip();
            const i = kena(...titik(e));
            if (i && !dipilih.has(i.i)) { dipilih.clear(); dipilih.add(i.i); minta(); }
            opsi.menu(i, e.clientX, e.clientY);
        });
        kanvas.addEventListener('wheel', (e) => { e.preventDefault(); tutupTip(); perbesar(zoom * Math.exp(-Math.sign(e.deltaY) * .16), ...titik(e)); }, { passive: false });
        kanvas.addEventListener('keydown', (e) => {
            const g = { ArrowLeft: [60, 0], ArrowRight: [-60, 0], ArrowUp: [0, 60], ArrowDown: [0, -60] }[e.key];
            if (g) atur(zoom, gx + g[0], gy + g[1]);
            else if (e.key === '+' || e.key === '=') perbesar(zoom * 1.25);
            else if (e.key === '-') perbesar(zoom / 1.25);
            else if (e.key === '0') pas();
            else return;
            e.preventDefault();
        });

        const amati = new ResizeObserver(() => {
            const k = wadah.getBoundingClientRect();
            if (!k.width || !k.height) return;
            // Bagian tengah tetap di tengah saat ukuran panel berubah.
            if (siap) { gx += (k.width - W) / 2; gy += (k.height - H) / 2; }
            W = k.width; H = k.height;
            const r = devicePixelRatio || 1;
            kanvas.width = Math.round(W * r);
            kanvas.height = Math.round(H * r);
            if (!siap) { siap = true; const s = opsi.awal?.(); s ? atur(...s) : pas(); }
            cancelAnimationFrame(bingkai);
            lukis();
            opsi.gerak?.();
        });
        amati.observe(wadah);

        return {
            pasang, pas, menuju, perbesar,
            status() { simpul.forEach(hitung); urutkan(); minta(); },
            zoom: () => zoom,
            letak: () => [zoom, gx, gy],
            mode(m) { mode = m; kanvas.classList.toggle('is-pilih', m !== 'grab'); },
            layer(tampil) { tampilGaris = tampil; minta(); },
            pilihTetangga(id) {
                dipilih.add(id);
                garis.forEach((g) => { if (g.item.a === id || g.item.b === id) { dipilih.add(g.item.a); dipilih.add(g.item.b); dipilih.add(g.item.i); } });
                minta();
            },
            // Peta kecil di kiri bawah.
            mini(ck) {
                const k = ck.getContext('2d'), r = devicePixelRatio || 1, lw = ck.clientWidth, lh = ck.clientHeight;
                if (!lw) return null;
                if (ck.width !== Math.round(lw * r)) { ck.width = Math.round(lw * r); ck.height = Math.round(lh * r); }
                const [a, b, d, e] = batas(), z = Math.min((lw - 6) / (d - a), (lh - 6) / (e - b));
                const ox = (lw - (a + d) * z) / 2, oy = (lh - (b + e) * z) / 2;
                k.setTransform(r, 0, 0, r, 0, 0);
                k.fillStyle = '#fff';
                k.fillRect(0, 0, lw, lh);
                k.strokeStyle = '#888';
                k.lineWidth = .4;
                k.beginPath();
                for (const g of garis) { k.moveTo(ox + g.a.item.x * z, oy + g.a.item.y * z); k.lineTo(ox + g.b.item.x * z, oy + g.b.item.y * z); }
                k.stroke();
                for (const s of simpul) { k.fillStyle = s.warna; k.fillRect(ox + s.x * z, oy + s.y * z, Math.max(1.6, s.w * z), Math.max(1.2, s.h * z)); }
                k.strokeStyle = '#000';
                k.lineWidth = 1;
                k.strokeRect(ox - gx / zoom * z, oy - gy / zoom * z, W / zoom * z, H / zoom * z);
                return (px, py) => atur(zoom, W / 2 - (px - ox) / z * zoom, H / 2 - (py - oy) / z * zoom);
            },
            png: () => new Promise((ok) => { cancelAnimationFrame(bingkai); lukis(); kanvas.toBlob(ok, 'image/png'); }),
            tutup() { amati.disconnect(); cancelAnimationFrame(bingkai); clearTimeout(tahan); tip.remove(); kanvas.remove(); },
        };
    };
})();
