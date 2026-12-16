// Menggambar laporan history satu sensor (kepala, grafik, tabel, riwayat status) dari App\Services\Pemantauan\LaporanSensor: LaporanSensor.isi(data).
window.LaporanSensor = (function() {
    const wadah = document.getElementById('lp');
    const kata = wadah.dataset; // kalimat yang ikut bahasa halaman
    const bahasa = document.documentElement.lang === 'en' ? 'en-US' : 'id-ID';
    const aman = s => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    const angka = (v, d) => Number(v).toLocaleString(bahasa, { minimumFractionDigits: d, maximumFractionDigits: d });
    // [nama, satuan, warna, kolom baris data, sumbu kanan]; Downtime dulu, lalu kolom sensor. SERI = yang digambar di grafik.
    let KOLOM = [], SERI = [];
    function susun() {
        const utama = D.kolom[0].satuan, kanan = s => s === '%' && utama !== '%'; // satuan sensornya sendiri % = cukup satu sumbu
        KOLOM = D.kolom.map((k, i) => [k.nama, k.satuan, `var(--lp-${k.warna})`, i + 2, kanan(k.satuan), k.grafik]);
        SERI = [['Downtime', '%', 'var(--lp-down)', D.kolom.length + 2, kanan('%'), true], ...KOLOM.filter(k => k[5])];
    }
    const STATUS = { Up: '#b4cc38', Down: '#d71920', Warning: '#ffcb05', Unknown: '#808282' };
    let D = null, lebar = 0;

    // waktu server (WIB), tidak tergantung zona waktu komputer
    const w = t => new Date((t + D.zona) * 1000).toISOString();
    const tgl = t => w(t).slice(0, 10).split('-').reverse().join('/');
    const jam = (t, detik) => w(t).slice(11, detik ? 19 : 16).replace(/:/g, '.');
    const tglJam = t => tgl(t) + ' ' + jam(t, true);
    function nilai(v, sat) {
        if (v === null) return '';
        if (sat === 'd') return v >= 1 ? angka(Math.floor(v), 0) + ' d' : v * 24 >= 1 ? angka(Math.floor(v * 24), 0) + ' h' : angka(Math.floor(v * 1440), 0) + ' m';
        if (sat === 'Mbit/s') return (v > 0 && v < .01 ? '<' + angka(.01, 2) : angka(v, v > 0 && v < 10 ? 2 : 0)) + ' ' + sat;
        return (v > 0 && v < 1 ? '<1' : sat === '%' && v > 99 && v < 100 ? '>99' : angka(v, 0)) + ' ' + sat;
    }
    const rinci = v => angka(v, v === 0 ? 0 : v < .01 ? 4 : v < 10 ? 2 : v < 100 ? 1 : 0);
    const persen = v => v === null ? '-' : angka(v, v > 0 && v < 100 ? 2 : 0) + ' %';

    function lama(s, spasi) {
        const b = [[Math.floor(s / 86400), 'd'], [Math.floor(s / 3600) % 24, 'h'], [Math.floor(s / 60) % 60, 'm'], [s % 60, 's']];
        let i = b.findIndex(x => x[0] > 0);
        if (i < 0) i = 3;
        return b.slice(i, spasi ? i + 2 : 4).filter((x, k) => !spasi || !k || x[0] > 0).map(x => spasi ? x[0] + ' ' + x[1] : x[0] + x[1]).join(spasi ? ' ' : '');
    }
    const rata = () => { const b = D.bucket; return b >= 86400 ? b / 86400 + ' d' : b >= 3600 ? b / 3600 + ' h' : b >= 60 ? b / 60 + ' m' : b + ' s'; };

    // ====== GRAFIK ======
    function tandaY(maks, jumlah, cadangan) {
        if (!(maks > 0)) maks = cadangan;
        const kasar = maks / jumlah, p = 10 ** Math.floor(Math.log10(kasar));
        const langkah = [1, 2, 5, 10].map(x => x * p).find(x => x >= kasar * .999);
        const hasil = [];
        for (let i = 0; i * langkah <= maks * 1.001; i++) hasil.push(i * langkah);
        return { atas: maks * 1.05, hasil, des: Math.max(0, Math.ceil(-Math.log10(langkah) - 1e-9)) };
    }

    function svg(lw, f, h) {
        const n = v => v.toFixed(1);
        const B = D.baris, maks = kn => Math.max(0, ...SERI.filter(s => s[4] === kn).flatMap(s => B.map(r => r[s[3]] ?? 0)));
        const jml = Math.max(3, Math.min(6, Math.round(h / (f * 4))));
        const kiri = tandaY(maks(false), jml, 1), kanan = tandaY(maks(true), jml, 100);
        kanan.des = Math.max(kanan.des, 2);
        const panjang = s => Math.max(...s.hasil.map(v => angka(v, s.des).length)) * f * .56;
        const dua = SERI.some(s => s[4]); // ada sumbu kanan
        const L = panjang(kiri) + f * 2.6 + 8, R = dua ? panjang(kanan) + f * 2.4 + 8 : f, T = 4;

        const hari = D.bucket >= 86400, campur = !hari && D.sampai - D.dari > 100000, dtk = D.bucket < 60;
        const tulisX = t => hari ? tgl(t - 1).slice(0, 5) : (campur ? tgl(t).slice(0, 5) + ' ' : '') + jam(t, dtk); // per hari: tanggal datanya
        const bawah = Math.max(0, ...B.map(r => tulisX(r[1]).length)) * f * .56 + 14;
        const pw = lw - L - R, ph = h - T - bawah, nol = T + ph * .976;
        // titik diletakkan di akhir rentangnya, seperti PRTG
        const x = i => L + (B.length > 1 ? i / (B.length - 1) : .5) * pw;
        const y = (v, kn) => nol - v / (kn ? kanan : kiri).atas * (nol - T);

        let o = `<rect x="${n(L)}" y="${T}" width="${n(pw)}" height="${n(ph)}" fill="var(--lp-plot)"/>`;
        const loncat = Math.max(1, Math.ceil(B.length * f * 1.5 / pw));
        B.forEach((r, i) => {
            if ((B.length - 1 - i) % loncat) return;
            o += `<path d="M${n(x(i))} ${T}v${n(ph)}" stroke="var(--lp-grid)"/><path d="M${n(x(i))} ${n(T + ph)}v5" stroke="var(--lp-bingkai)"/><text transform="translate(${n(x(i) + f * .36)} ${n(T + ph + 9)}) rotate(-90)" text-anchor="end">${tulisX(r[1])}</text>`;
        });
        kiri.hasil.forEach(v => o += `<path d="M${n(L)} ${n(y(v))}h${n(pw)}" stroke="var(--lp-grid)"/><path d="M${n(L - 5)} ${n(y(v))}h5" stroke="var(--lp-bingkai)"/><text x="${n(L - 9)}" y="${n(y(v) + f * .36)}" text-anchor="end">${angka(v, kiri.des)}</text>`);
        if (dua) kanan.hasil.forEach(v => o += `<path d="M${n(L + pw)} ${n(y(v, true))}h5" stroke="var(--lp-bingkai)"/><text x="${n(L + pw + 9)}" y="${n(y(v, true) + f * .36)}">${angka(v, kanan.des)}</text>`);
        o += `<text transform="translate(${n(f)} ${n(T + ph / 2)}) rotate(-90)" text-anchor="middle">${KOLOM[0][1]}</text>${dua ? `<text transform="translate(${n(lw - 3)} ${n(T + ph / 2)}) rotate(-90)" text-anchor="middle">%</text>` : ''}`;

        const tebal = Math.max(1.3, f / 11);
        let titik = '', tulisan = '';
        const garis = s => {
            const p = [];
            let atas = null, rendah = null;
            B.forEach((r, i) => {
                const v = r[s[3]];
                if (v === null) return; // waktu tanpa data disambung ke titik berikutnya
                const q = [x(i), y(v, s[4]), v];
                p.push(q);
                if (!atas || v > atas[2]) atas = q;
                if (!rendah || v < rendah[2]) rendah = q;
            });
            if (!p.length) return;
            const d = 'M' + p.map(q => n(q[0]) + ' ' + n(q[1])).join('L');
            if (s[3] === 2) {
                o += `<path d="${d}L${n(p[p.length - 1][0])} ${n(nol)}L${n(p[0][0])} ${n(nol)}Z" fill="${s[2]}" opacity=".25"/><path d="M${n(p[0][0])} ${n(nol)}V${n(p[0][1])}" stroke="${s[2]}" stroke-width="${tebal}"/>`;
                const tulis = (awal, q, py) => {
                    const isi = awal + rinci(q[2]) + ' ' + s[1], l = isi.length * f * .54 + 8;
                    const px = Math.min(L + pw - l / 2 - 2, Math.max(L + l / 2 + 2, q[0]));
                    py = Math.min(T + ph - 5, Math.max(T + f + 2, py));
                    return `<rect x="${n(px - l / 2)}" y="${n(py - f)}" width="${n(l)}" height="${n(f * 1.35)}" fill="var(--lp-plot)" opacity=".72"/><text x="${n(px)}" y="${n(py)}" text-anchor="middle">${isi}</text>`;
                };
                tulisan = (rendah[2] < atas[2] ? tulis('Min: ', rendah, rendah[1] + f * 1.5) : '') + tulis('Max: ', atas, atas[1] - f * .7);
            }
            if (p.length > 1) o += `<path d="${d}" fill="none" stroke="${s[2]}" stroke-width="${n(tebal)}" stroke-linejoin="round"/>`;
            titik += [atas, rendah].map(q => `<circle cx="${n(q[0])}" cy="${n(q[1])}" r="${n(Math.max(2.5, f * .24))}" fill="${s[2]}"/>`).join('');
        };
        SERI.slice(1).sort((a, b) => (a[3] !== 2) - (b[3] !== 2)).forEach(garis); // kolom utama paling bawah karena berisi warna
        o += `<path d="M${n(L)} ${n(nol)}h${n(pw)}" stroke="var(--lp-down)" stroke-width="${n(tebal)}"/>`;
        garis(SERI[0]);
        o += `<rect x="${n(L)}" y="${T}" width="${n(pw)}" height="${n(ph)}" fill="none" stroke="var(--lp-bingkai)" stroke-width="1.6"/>`;
        if (!D.nilai) o += `<text x="${n(L + pw / 2)}" y="${n(T + ph / 2)}" text-anchor="middle">No data</text>`;
        return { isi: `<svg viewBox="0 0 ${lw} ${n(h)}" font-size="${n(f)}" role="img" aria-label="${aman(D.nama)}">${o}${titik}${tulisan}<path class="lp-tanda" d="" stroke="var(--lp-redup)" stroke-dasharray="3 3"/></svg>`, L, pw, T, ph, f };
    }

    const TINGGI_KERTAS = 194 / 25.4 * 96 - 6; // isi A4 landscape (210 mm - margin 2 x 8 mm, lihat @page di pemantauan/cetak) dalam px, dikurangi sedikit agar tidak terdorong ke halaman 2
    let ukuran = null;

    function gambar() {
        const g = wadah.querySelector('.lp-grafik');
        if (!D || !g) return;
        const gbr = g.querySelector('.lp-svg'), cetak = document.body.classList.contains('cetak');
        lebar = Math.max(300, g.clientWidth);
        const f = cetak ? lebar / 64 : Math.max(11, Math.min(22, lebar / 80));
        wadah.querySelector('.lp-judul').style.fontSize = Math.max(14, f * 1.05) + 'px';
        wadah.querySelector('.lp-catat').style.fontSize = Math.max(10, f * .72) + 'px';
        let h = Math.max(260, Math.min(640, lebar * .29));
        if (cetak) { // grafik mengisi sisa halaman pertama sampai keterangan warna
            gbr.innerHTML = '';
            h = Math.max(220, TINGGI_KERTAS - (wadah.querySelector('.lp-ket').getBoundingClientRect().bottom + window.scrollY));
        }
        ukuran = svg(lebar, f, h);
        gbr.innerHTML = ukuran.isi;
        g.querySelector('.lp-tip').hidden = true;
    }

    // nilai saat grafik ditunjuk kursor / disentuh
    function tunjuk(e) {
        const g = e.target.closest('.lp-svg');
        const tip = wadah.querySelector('.lp-tip'), tanda = wadah.querySelector('.lp-tanda');
        if (!tip || !tanda) return;
        if (!g || !ukuran || !D.baris.length) {
            tip.hidden = true;
            tanda.setAttribute('d', '');
            return;
        }
        const k = g.getBoundingClientRect(), px = (e.clientX - k.left) / k.width * lebar, N = D.baris.length;
        const i = Math.max(0, Math.min(N - 1, Math.round((px - ukuran.L) / ukuran.pw * (N - 1)))), r = D.baris[i];
        const gx = ukuran.L + (N > 1 ? i / (N - 1) : .5) * ukuran.pw;
        tanda.setAttribute('d', `M${gx.toFixed(1)} ${ukuran.T}v${ukuran.ph.toFixed(1)}`);
        tip.innerHTML = `<b>${rentang(r)}</b>` + [SERI[0], ...KOLOM].map(s => `<div><i style="background:${s[5] ? s[2] : 'none'}"></i>${s[0]}: ${r[s[3]] === null ? '-' : rinci(r[s[3]]) + ' ' + s[1]}</div>`).join('');
        tip.hidden = false;
        const kiri = gx / lebar * k.width;
        tip.style.left = Math.max(0, kiri + 14 + tip.offsetWidth > k.width ? kiri - 14 - tip.offsetWidth : kiri + 14) + 'px';
        tip.style.top = '24px';
    }
    wadah.addEventListener('pointermove', tunjuk);
    wadah.addEventListener('pointerleave', tunjuk);

    // ====== TABEL ======
    const rentang = r => tglJam(r[0]) + ' – ' + (tgl(r[1]) === tgl(r[0]) || D.bucket < 86400 ? jam(r[1], true) : tglJam(r[1]));
    const sel = v => [...KOLOM.map(k => k[1]), '%', '%'].map((sat, i) => `<td>${nilai(v[i], sat)}</td>`).join('');

    function kepala() {
        const kotak = (label, [p, n], isi, buruk) => `<td>${label}</td><td class="is-angka">${persen(p)}<i${buruk && p > 0 ? ' class="is-buruk"' : ''}></i></td><td class="is-lama">[${isi(n)}]</td>`;
        const angkaN = n => angka(n, 0);
        return `<table class="lp-kop"><tbody>
            <tr><td>Report Time Span:</td><td colspan="6">${tglJam(D.dari)} - ${tglJam(D.sampai)}</td></tr>
            <tr><td>Sensor Type:</td><td colspan="6">${aman(D.tipe)}</td></tr>
            <tr><td>Probe, Group, Device:</td><td colspan="6">${aman(D.jalur)}</td></tr>
            <tr><td>Uptime Stats:</td>${kotak('Up:', D.up, s => lama(s))}${kotak('Down:', D.down, s => lama(s), true)}</tr>
            <tr><td>Request Stats:</td>${kotak('Good:', D.good, angkaN)}${kotak('Failed:', D.failed, angkaN, true)}</tr>
            ${D.rata.map(([label, v, sat]) => `<tr><td>${label}</td><td colspan="6">${nilai(v, sat) || '-'}</td></tr>`).join('')}
        </tbody></table>`;
    }

    function tabel() {
        const kop = `<thead><tr>${['Date Time', ...KOLOM.map(k => k[0]), 'Downtime', 'Coverage'].map(k => `<th>${k}</th>`).join('')}</tr></thead>`, down = KOLOM.length + 2;
        const total = D.status.reduce((a, s) => a + s[2] - s[1], 0) || 1;
        return `<div class="lp-gulir">
                <table class="lp-data">${kop}<tbody><tr><td><b>Averages (of ${D.nilai} values)</b></td>${sel(D.rerata)}</tr></tbody></table>
                <table class="lp-data">${kop}<tbody>${D.baris.map(r => `<tr${r[down] >= 100 ? ' class="is-down"' : ''}><td>${rentang(r)}</td>${sel(r.slice(2))}</tr>`).join('')}</tbody></table>
            </div>
            <h2 class="lp-sub">Sensor Status History</h2>
            <div class="lp-gulir"><table class="lp-status"><thead><tr><th>Status</th><th>Date Time</th></tr></thead><tbody>
                ${D.status.map(([s, a, b]) => `<tr><td><i style="background:${STATUS[s]}"></i>${s}</td><td><span class="lp-lama">${tglJam(a)} – ${tglJam(b)}<u style="width:${((b - a) / total * 90).toFixed(1)}px;background:${STATUS[s]}"></u><small>(=${lama(b - a, true)})</small></span></td></tr>`).join('') || '<tr><td colspan="2">${aman(kata.kosong)}</td></tr>'}
            </tbody></table></div>
            ${D.langkah ? `<p class="lp-redup">${aman(kata.rekap)}</p>` : ''}
            ${D.nStatus > D.status.length ? `<p class="lp-redup">${aman(kata.sisa.replace(':a', D.status.length).replace(':b', D.nStatus))}</p>` : ''}`;
    }

    const catatan = () => `${tglJam(D.waktu)} - ${rata()} Average - ID ${D.id}`;

    /** hanyaGrafik = kepala & grafik saja yang diperbarui (periode per detik), tabel dibiarkan. */
    function isi(data, hanyaGrafik) {
        D = data;
        susun();
        if (!wadah.querySelector('.lp-atas')) {
            hanyaGrafik = false;
            wadah.innerHTML = `<div class="lp-atas"><h2>Report for ${aman(D.nama)}</h2><div class="lp-gulir" data-kepala></div>
                <div class="lp-judul"></div>
                <div class="lp-grafik"><div class="lp-svg"></div><div class="lp-tip" hidden></div></div>
                <div class="lp-catat"><span>${aman(kata.aplikasi)}</span><span data-catat></span></div>
                <div class="lp-ket">${SERI.map(s => `<span><i style="background:${s[2]}"></i>${s[0]}<em>(${s[1]})</em></span>`).join('')}</div></div>
                <div data-tabel></div>`;
        }
        wadah.querySelector('[data-kepala]').innerHTML = kepala();
        wadah.querySelector('.lp-judul').innerHTML = `Sensor: ${aman(D.nama)}<br>${aman(D.device)}`;
        wadah.querySelector('[data-catat]').textContent = catatan();
        gambar();
        if (!hanyaGrafik) wadah.querySelector('[data-tabel]').innerHTML = tabel();
    }

    function kosong(teks) {
        D = null;
        wadah.innerHTML = `<div class="lp-kosong">${aman(teks)}</div>`;
    }

    new ResizeObserver(() => {
        const g = wadah.querySelector('.lp-grafik');
        if (g && g.clientWidth && Math.max(300, g.clientWidth) !== lebar) gambar();
    }).observe(wadah);

    return { isi, kosong, gambar };
})();
