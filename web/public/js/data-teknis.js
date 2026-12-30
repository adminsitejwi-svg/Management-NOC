/* Latar halaman Data Teknis: bintang yang bergerak pelan, garis antar bintang yang berdekatan, dan segi enam samar.
   Warnanya diambil dari tema: tulisan (color) dan warna utama (outline-color) milik kanvasnya. */
(() => {
    const kanvas = document.getElementById('dt-bintang');
    const c = kanvas.getContext('2d');
    const diam = matchMedia('(prefers-reduced-motion: reduce)');
    const acak = (a, b) => a + Math.random() * (b - a);
    const JARAK = 130;
    let lebar = 0, tinggi = 0, bintang = [], segi = [], bingkai = 0, tinta, utama;

    function warna() {
        const g = getComputedStyle(kanvas);
        [tinta, utama] = [g.color, g.outlineColor];
        gambar();
    }

    function susun() {
        const r = kanvas.getBoundingClientRect(), skala = Math.min(devicePixelRatio || 1, 2);
        const [l, t] = [Math.round(r.width), Math.round(r.height)];
        if (l === lebar && t === tinggi) return;
        [lebar, tinggi] = [l, t];
        kanvas.width = l * skala;
        kanvas.height = t * skala;
        c.setTransform(skala, 0, 0, skala, 0, 0);
        bintang = Array.from({ length: Math.min(60, Math.round(l * t / 22000)) }, (_, i) => ({
            x: acak(0, l), y: acak(0, t), vx: acak(-.12, .12), vy: acak(-.12, .12), r: acak(1, i % 5 ? 1.7 : 3), utama: i % 4 === 0,
        }));
        segi = [[.03, .08, 26], [.92, .74, 30], [.74, .03, 34], [.33, .92, 22]].map(([x, y, r]) => ({ x: x * l, y: y * t, r }));
        gambar();
    }

    function gambar() {
        c.clearRect(0, 0, lebar, tinggi);
        c.lineWidth = 1;
        c.strokeStyle = tinta;
        c.globalAlpha = .1;
        for (const s of segi) {
            c.beginPath();
            for (let i = 0; i < 6; i++) c.lineTo(s.x + s.r * Math.sin(i * Math.PI / 3), s.y + s.r * Math.cos(i * Math.PI / 3));
            c.closePath();
            c.stroke();
        }
        bintang.forEach((a, i) => {
            c.strokeStyle = utama;
            for (const b of bintang.slice(i + 1)) {
                const d = Math.hypot(a.x - b.x, a.y - b.y);
                if (d > JARAK) continue;
                c.globalAlpha = .45 * (1 - d / JARAK);
                c.beginPath();
                c.moveTo(a.x, a.y);
                c.lineTo(b.x, b.y);
                c.stroke();
            }
            c.fillStyle = a.utama ? utama : tinta;
            if (a.r > 1.7) {
                c.globalAlpha = .12;
                c.beginPath();
                c.arc(a.x, a.y, a.r * 2.6, 0, 7);
                c.fill();
            }
            c.globalAlpha = .7;
            c.beginPath();
            c.arc(a.x, a.y, a.r, 0, 7);
            c.fill();
        });
    }

    function gerak() {
        for (const b of bintang) {
            b.x = (b.x + b.vx + lebar) % lebar;
            b.y = (b.y + b.vy + tinggi) % tinggi;
        }
        gambar();
        bingkai = requestAnimationFrame(gerak);
    }

    function mulai() {
        cancelAnimationFrame(bingkai);
        if (!diam.matches) bingkai = requestAnimationFrame(gerak);
    }

    new ResizeObserver(susun).observe(kanvas);
    // Tema diganti: warnanya beralih selama 0,35 detik, jadi dibaca lagi sesudahnya.
    let tunda;
    new MutationObserver(() => { warna(); clearTimeout(tunda); tunda = setTimeout(warna, 450); }).observe(document.documentElement, { attributes: true });
    diam.addEventListener('change', mulai);
    warna();
    susun();
    mulai();
})();
