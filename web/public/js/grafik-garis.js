// Bentuk bersama untuk grafik SVG (halaman sensor, laporan History + PDF, grafik kecil di daftar sensor).
window.GrafikGaris = (() => {
    const n = (v) => v.toFixed(1);

    /** Titik [[x, y], ...] menjadi garis halus yang tidak pernah melewati nilai aslinya (monotone cubic). */
    const halus = (p) => {
        if (p.length < 3) {
            return `M${p.map((q) => `${n(q[0])} ${n(q[1])}`).join('L')}`;
        }
        const lebar = [], miring = [];
        for (let i = 0; i < p.length - 1; i++) {
            lebar[i] = p[i + 1][0] - p[i][0];
            miring[i] = lebar[i] > 0 ? (p[i + 1][1] - p[i][1]) / lebar[i] : 0;
        }
        const arah = p.map((_, i) => {
            const [a, b] = [miring[i - 1] ?? miring[i], miring[i] ?? miring[i - 1]];
            return a * b <= 0 ? 0 : Math.sign(a) * Math.min(Math.abs(a + b) / 2, 3 * Math.min(Math.abs(a), Math.abs(b)));
        });
        let d = `M${n(p[0][0])} ${n(p[0][1])}`;
        for (let i = 0; i < p.length - 1; i++) {
            const s = lebar[i] / 3;
            d += `C${n(p[i][0] + s)} ${n(p[i][1] + arah[i] * s)} ${n(p[i + 1][0] - s)} ${n(p[i + 1][1] - arah[i + 1] * s)} ${n(p[i + 1][0])} ${n(p[i + 1][1])}`;
        }
        return d;
    };

    /** Downtime sebagai pita merah setinggi grafik; makin lama down, makin pekat. daftar = [[x awal, x akhir, persen], ...] urut dari kiri. */
    const pita = (daftar, atas, tinggi, warna) => {
        const gabung = [];
        daftar.filter((q) => q[2] > 0).forEach((q) => {
            const lalu = gabung.at(-1);
            if (lalu && lalu[2] === q[2] && q[0] - lalu[1] < .6) {
                lalu[1] = q[1];
            } else {
                gabung.push([...q]);
            }
        });
        return gabung.map(([a, b, v]) => {
            const l = Math.max(1.5, b - a);
            return `<rect x="${n(a)}" y="${n(atas)}" width="${n(l)}" height="${n(tinggi)}" fill="${warna}" opacity="${(.07 + .15 * Math.min(100, v) / 100).toFixed(2)}"/><rect x="${n(a)}" y="${n(atas + tinggi - 3)}" width="${n(l)}" height="3" rx="1.5" fill="${warna}"/>`;
        }).join('');
    };

    /** Titik dengan cincin sewarna latar, untuk nilai yang ditunjuk kursor. */
    const titik = (x, y, r, warna, latar) => `<circle cx="${n(x)}" cy="${n(y)}" r="${n(r)}" fill="${warna}" stroke="${latar}" stroke-width="1.5"/>`;

    return { halus, pita, titik };
})();
