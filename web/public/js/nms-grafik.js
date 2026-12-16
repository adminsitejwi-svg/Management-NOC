/* Grafik garis semua halaman monitoring (Chart.js): Traffic Monitoring, NMS Management + laporan PDF, Screen,
   Dashboard Netmon, NetMon ZTE. Tampilan mengikuti public/d/tampilan Graffik.jpg (PRTG): bidang putih, kotak abu tipis,
   jam tegak di bawah, satuan di samping, area toska untuk seri utama, sumbu Downtime merah di kanan, titik + teks Max & Min.
   Mode gelap: bentuk sama dengan warna gelap, berganti langsung mengikuti tombol tema.

   NmsGrafik.buat(canvas, label, sets, fmtY, opsi) -> Chart;  sets = [{ label, data, borderColor, area }]
     opsi: satuan 'bps' | '%' | 'ms' | 'dBm', maks = puncak sumbu Y paling kecil, total = true menambah seri RX + TX,
           down = data downtime (%) | false = tanpa sumbu Downtime, bebas = sumbu Y tidak mulai dari 0, dpr
   NmsGrafik.isi(chart, label, [data tiap set], down) mengganti isinya */
(function () {
    const TEMA = {
        terang: { panel: '#ffffff', plot: '#fcfcfc', grid: '#e5e5e5', teks: '#1a1a1a', redup: '#666666', bingkai: '#333333', kotak: 'rgba(255,255,255,.72)', garis: '#d4d4d4', tooltip: '#ffffff', bantu: 'rgba(0,0,0,.35)', rx: '#00225a' },
        gelap: { panel: '#101a2b', plot: '#0c1524', grid: '#223049', teks: '#e6ebf4', redup: '#a3b0c6', bingkai: '#8494b0', kotak: 'rgba(12,21,36,.72)', garis: '#33435f', tooltip: '#1a2740', bantu: 'rgba(230,235,244,.45)', rx: '#9cc0ff' }
    };
    const gelap = () => document.documentElement.dataset.tema === 'gelap';
    const T = () => gelap() ? TEMA.gelap : TEMA.terang;
    // rx berubah di mode gelap (biru tua tidak terbaca), jadi disimpan sebagai nama lalu dibaca lewat warna()
    const WARNA = { utama: '#5bc4bf', rx: 'rx', tx: '#f06eaa', down: '#d71920' };
    const warna = w => w === 'rx' ? T().rx : w;
    const BAWAH = 0.024; // ruang di bawah garis nol

    // warna panel & ikon di halaman: var(--gfx-...)
    const css = t => '--gfx-panel:' + t.panel + ';--gfx-teks:' + t.teks + ';--gfx-redup:' + t.redup + ';--gfx-garis:' + t.garis + ';--gfx-rx:' + t.rx + ';--gfx-tx:' + WARNA.tx + ';--gfx-utama:' + WARNA.utama;
    const gaya = document.createElement('style');
    gaya.textContent = ':root{' + css(TEMA.terang) + '}:root[data-tema="gelap"]{' + css(TEMA.gelap) + '}';
    document.head.appendChild(gaya);

    const ada = v => typeof v === 'number' && isFinite(v);
    const angka = (v, d) => v.toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
    const persen = v => v.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + '%';
    const kecil = c => c.height < 190 || c.width < 420;
    const huruf = c => kecil(c) ? 9 : 11;
    const HURUF = 'Tahoma, Verdana, sans-serif';

    // ===================== SATUAN & SUMBU Y =====================
    function satuan(c, puncak) {
        const s = c.$opsi.satuan;
        if (s !== 'bps') return { nama: s || '', bagi: 1 };
        for (const [nama, bagi, batas] of [['Gbit/s', 1e9, 1e10], ['Mbit/s', 1e6, 1e6], ['kbit/s', 1e3, 1e3]]) {
            if (puncak >= batas) return { nama: nama, bagi: bagi };
        }
        return { nama: 'bit/s', bagi: 1 };
    }

    const desimal = v => v === 0 ? 0 : Math.abs(v) < 10 ? 2 : Math.abs(v) < 100 ? 1 : 0;

    function langkahBulat(kasar) {
        const p = Math.pow(10, Math.floor(Math.log10(kasar)));
        return [1, 2, 5, 10].map(x => x * p).find(x => x >= kasar * 0.999);
    }

    function batasY(s) {
        if (s.chart.$opsi.bebas) return;
        s.max = Math.max(ada(s.max) ? s.max : 0, s.chart.$opsi.maks || 0, 1e-6) * 1.06;
        s.min = -s.max * BAWAH;
    }

    function tandaY(s) {
        const c = s.chart, u = c.$satuan.bagi, bebas = c.$opsi.bebas;
        const jumlah = Math.max(2, Math.min(8, Math.floor(c.height * 0.7 / (kecil(c) ? 20 : 30))));
        const awal = bebas ? s.min : 0, atas = bebas ? s.max : s.max / 1.06;
        const langkah = langkahBulat((atas - awal) / u / jumlah) || 1;
        c.$desY = langkah >= 1 ? 0 : Math.min(4, Math.ceil(-Math.log10(langkah) - 1e-9));
        s.ticks = [];
        for (let i = Math.ceil(awal / u / langkah - 1e-9); i * langkah * u <= s.max + langkah * u * 1e-6; i++) s.ticks.push({ value: i * langkah * u || 0 });
    }

    // Downtime selalu 0 - 100 %, angka nolnya sejajar dengan sumbu kiri
    function tandaDown(s) {
        const langkah = kecil(s.chart) ? 50 : 20;
        s.ticks = [];
        for (let v = 0; v <= 100; v += langkah) s.ticks.push({ value: v });
    }

    // ===================== SUMBU WAKTU =====================
    const LANGKAH = [1, 2, 5, 10, 15, 30, 60, 120, 180, 240, 360, 720, 1440, 2880, 7200, 14400]; // menit

    // label 'H:i', 'H:i:s' atau 'd/m H:i' -> menit yang selalu naik
    function menit(label) {
        let lalu = -1, tambah = 0;
        return label.map(l => {
            const m = String(l).match(/(?:(\d\d)\/(\d\d)\D+)?(\d\d)[:.](\d\d)(?:[:.](\d\d))?/);
            if (!m) return lalu;
            let v = +m[3] * 60 + +m[4] + (+(m[5] || 0)) / 60;
            if (m[1]) v += Date.UTC(2024, +m[2] - 1, +m[1]) / 60000;
            if (v + tambah < lalu - 1) tambah += m[1] ? 366 * 1440 : 1440; // lewat tengah malam / ganti tahun
            return lalu = Math.max(lalu, v + tambah);
        });
    }

    const dua = v => String(v).padStart(2, '0');

    // tanda di jam / menit bulat, serapat yang muat (tulisan tegak)
    function tandaX(s) {
        const c = s.chart, m = c.$menit || [];
        s.ticks = [];
        c.$teksX = {};
        if (!m.length) return;
        const muat = Math.max(2, Math.min(26, Math.floor((c.width - 90) / (kecil(c) ? 15 : 21))));
        const langkah = LANGKAH.find(x => (m[m.length - 1] - m[0]) / x <= muat) || 43200;
        m.forEach((v, i) => {
            const n = Math.floor(v / langkah + 1e-9);
            if (i ? n <= Math.floor(m[i - 1] / langkah + 1e-9) : v % langkah > 1e-6) return;
            const d = new Date(n * langkah * 60000);
            const jam = dua(d.getUTCHours()) + '.' + dua(d.getUTCMinutes()), tgl = dua(d.getUTCDate()) + '/' + dua(d.getUTCMonth() + 1);
            c.$teksX[i] = !c.$tanggal ? jam : langkah >= 1440 ? tgl : tgl + ' ' + jam;
            s.ticks.push({ value: i });
        });
    }

    // ===================== GAMBAR TAMBAHAN =====================
    const dasar = {
        id: 'gfxDasar',
        beforeDraw(c) { // latar ikut digambar: Chrome mencetak canvas transparan menjadi putih
            const k = c.ctx, a = c.chartArea, t = T();
            k.save();
            k.fillStyle = t.panel;
            k.fillRect(0, 0, c.width, c.height);
            k.fillStyle = t.plot;
            k.fillRect(a.left, a.top, a.width, a.height);
            k.restore();
        },
        beforeDatasetsDraw(c) { // bingkai hitam, sumbu kanan & garis nol merah
            const k = c.ctx, a = c.chartArea, adaDown = c.$opsi.down !== false;
            const garis = (w, tebal, p) => {
                k.beginPath();
                k.strokeStyle = w;
                k.lineWidth = tebal;
                p.forEach(([x, y], i) => i ? k.lineTo(x, y) : k.moveTo(x, y));
                k.stroke();
            };
            k.save();
            garis(T().bingkai, 1.5, [[a.right, a.top], [a.left, a.top], [a.left, a.bottom], [a.right, a.bottom]].concat(adaDown ? [] : [[a.right, a.top]]));
            if (adaDown) {
                const y0 = c.scales.y2.getPixelForValue(0);
                garis(WARNA.down, 1.5, [[a.right, a.top], [a.right, a.bottom]]);
                garis(WARNA.down, 1, [[a.left, y0], [a.right, y0]]);
            }
            k.restore();
        },
        afterDatasetsDraw(c) {
            garisBantu(c);
            puncak(c);
        }
    };

    // garis bantu tegak mengikuti kursor
    function garisBantu(c) {
        const aktif = c.tooltip && c.tooltip.getActiveElements ? c.tooltip.getActiveElements() : [];
        if (!aktif.length) return;
        const x = aktif[0].element.x, a = c.chartArea, k = c.ctx;
        k.save();
        k.beginPath();
        k.lineWidth = 1;
        k.strokeStyle = T().bantu;
        k.moveTo(x, a.top);
        k.lineTo(x, a.bottom);
        k.stroke();
        k.restore();
    }

    // titik di nilai tertinggi (pertama) & terendah (terakhir) tiap seri; teks Max / Min hanya untuk seri utama
    function puncak(c) {
        const k = c.ctx, a = c.chartArea, f = huruf(c), r = kecil(c) ? 2 : 3;
        const DS = c.data.datasets, tampak = DS.map((s, i) => i).filter(i => c.isDatasetVisible(i) && DS[i].data.some(ada));
        const utama = tampak.filter(i => !DS[i].$down).sort((x, y) => DS[y].$utama - DS[x].$utama)[0];
        const tulisan = [];
        const teks = (isi, x, y) => {
            k.font = f + 'px ' + HURUF;
            const l = k.measureText(isi).width + 8, t = f + 5;
            x = Math.min(a.right - l - 2, Math.max(a.left + 2, x - l / 2));
            y = Math.min(a.bottom - t - 2, Math.max(a.top + 1, y));
            k.fillStyle = T().kotak;
            k.fillRect(x, y, l, t);
            k.fillStyle = T().teks;
            k.textBaseline = 'middle';
            k.textAlign = 'left';
            k.fillText(isi, x + 4, y + t / 2 + 0.5);
        };
        const sebut = v => {
            v = v / c.$satuan.bagi;
            return angka(v, desimal(v)) + (c.$satuan.nama ? ' ' + c.$satuan.nama : '');
        };
        k.save();
        tampak.forEach(i => {
            const s = DS[i], titik = c.getDatasetMeta(i).data;
            let atas = -1, bawah = -1;
            s.data.forEach((v, n) => {
                if (!ada(v)) return;
                if (atas < 0 || v > s.data[atas]) atas = n;
                if (bawah < 0 || v <= s.data[bawah]) bawah = n;
            });
            k.fillStyle = warna(s.$warna);
            (atas === bawah ? [atas] : [atas, bawah]).forEach(n => {
                if (!titik[n]) return;
                k.beginPath();
                k.arc(titik[n].x, titik[n].y, r, 0, 7);
                k.fill();
            });
            if (i !== utama || !titik[atas] || !titik[bawah]) return;
            if (s.data[bawah] < s.data[atas]) tulisan.push(['Min: ' + sebut(s.data[bawah]), titik[bawah].x, titik[bawah].y + r + 2]);
            tulisan.push(['Max: ' + sebut(s.data[atas]), titik[atas].x, titik[atas].y - f - r - 7]);
        });
        tulisan.forEach(x => teks(x[0], x[1], x[2]));
        k.restore();
    }

    // ===================== LEGENDA =====================
    // angka ringkas tiap seri: nilai terakhir, min, rata-rata, maks (null diabaikan)
    function ringkas(data) {
        const v = data.filter(ada);
        if (!v.length) return null;
        let min = v[0], maks = v[0], jml = 0;
        v.forEach(x => { if (x < min) min = x; if (x > maks) maks = x; jml += x; });
        return { akhir: v[v.length - 1], min: min, rata: jml / v.length, maks: maks };
    }

    // makin sempit grafik, makin ringkas teksnya (Screen 4x4, HP)
    function teksLegenda(c, s, f) {
        const r = ringkas(s.data);
        if (!r) return s.label;
        if (s.$down) return s.label + (c.width >= 500 ? ': ' + persen(r.rata) : '');
        const lebar = c.width / (c.data.datasets.length || 1);
        if (lebar >= 400) return s.label + '    Last: ' + f(r.akhir) + '    Min: ' + f(r.min) + '    Avg: ' + f(r.rata) + '    Max: ' + f(r.maks);
        if (lebar >= 270) return s.label + '   Last: ' + f(r.akhir) + '   Avg: ' + f(r.rata) + '   Max: ' + f(r.maks);
        return (kecil(c) ? s.label.split(' /')[0] : s.label) + ': ' + f(r.akhir);
    }

    // seri tanpa data tidak ikut di legenda
    function legenda(c, fmtY) {
        return c.data.datasets.map((s, i) => ({
            text: teksLegenda(c, s, fmtY), datasetIndex: i, hidden: !c.isDatasetVisible(i), fontColor: T().teks,
            pointStyle: 'line', strokeStyle: warna(s.$warna), fillStyle: warna(s.$warna), lineWidth: 3
        })).filter(x => c.data.datasets[x.datasetIndex].data.some(ada));
    }

    // ===================== ISI =====================
    function pasang(c, label, data, down) {
        const rx = data[0] || [], tx = data[1] || [];
        let atas = c.$opsi.maks || 0;
        c.data.labels = label;
        c.data.datasets.forEach((s, i) => {
            s.data = s.$down ? (down || [])
                : i < c.$jumlahSet ? (data[i] || [])
                : rx.map((v, n) => ada(v) || ada(tx[n]) ? (v || 0) + (tx[n] || 0) : null); // Total
            s.$satu = s.data.filter(ada).length === 1; // satu titik saja tidak membentuk garis, digambar sebagai titik
            if (!s.$down) s.data.forEach(v => { if (v > atas) atas = v; });
        });
        c.$menit = menit(label);
        c.$tanggal = label.length > 0 && /\d\/\d/.test(label[0]);
        c.$satuan = satuan(c, atas);
    }

    function isi(c, label, data, down) {
        if (!c) return;
        pasang(c, label, data, down);
        c.update('none');
    }

    // ya = jendela per detik (lihat nms-detik.js): tooltip mengambil titik terdekat karena bisa ada detik tanpa sampel
    function modeDetik(c, ya) {
        if (!c || !!c.$detik === !!ya) return;
        c.$detik = !!ya;
        c.options.interaction = ya ? { intersect: false, mode: 'nearest', axis: 'x' } : { intersect: false, mode: 'index' };
    }

    function dataset(s, bebas, lain) {
        const w = s.borderColor;
        return Object.assign({
            label: s.label, data: s.data || [], $warna: w, $utama: s.area ? 1 : 0,
            borderColor: () => warna(w), backgroundColor: () => warna(w) + '40',
            fill: s.area ? (bebas ? 'start' : { value: 0 }) : false, order: s.area ? 2 : 1,
            spanGaps: true, // waktu tanpa data disambung: garis selalu menyatu
            tension: 0, borderWidth: x => kecil(x.chart) ? 1.2 : 1.6, borderJoinStyle: 'round',
            pointRadius: x => x.dataset.$satu ? 2.5 : 0,
            pointBackgroundColor: () => warna(w), pointBorderWidth: 0,
            pointHoverRadius: 4, pointHoverBackgroundColor: () => warna(w), pointHoverBorderColor: () => T().panel, pointHoverBorderWidth: 2,
            pointHitRadius: 12
        }, lain || {});
    }

    const semua = new Set();

    function buat(el, label, sets, fmtY, opsi) {
        if (!el || !window.Chart) return null;
        opsi = opsi || {};
        const adaDown = opsi.down !== false;
        // seri utama = area toska: Total (RX + TX) bila diminta, selain itu seri yang ditandai area
        const ds = sets.map(s => dataset(s, opsi.bebas));
        if (opsi.total) ds.push(dataset({ label: 'Total', borderColor: WARNA.utama, area: true }));
        if (adaDown) ds.push(dataset({ label: 'Downtime', borderColor: WARNA.down }, false, { $down: true, yAxisID: 'y2', order: 0 }));
        const f = x => ({ size: huruf(x.chart), family: HURUF });
        const teks = () => T().teks;
        const judul = t => ({ display: true, text: t, color: teks, font: f, padding: 2 });
        const tanda = w => ({ color: () => T().grid, tickColor: w || (() => T().bingkai), tickLength: 5 });
        const siap = {
            id: 'gfxSiap',
            beforeInit(c) {
                c.$opsi = opsi;
                c.$jumlahSet = sets.length;
                pasang(c, label, sets.map(s => s.data || []), opsi.down || []);
            },
            afterDestroy(c) { semua.delete(c); }
        };
        const c = new Chart(el, {
            type: 'line',
            data: { labels: label, datasets: ds },
            options: {
                responsive: true, maintainAspectRatio: false, animation: false,
                devicePixelRatio: opsi.dpr || undefined,
                layout: { padding: { top: 6, right: adaDown ? 2 : 10, left: 2, bottom: 2 } },
                interaction: { intersect: false, mode: 'index' },
                plugins: {
                    legend: {
                        position: 'bottom', align: 'center',
                        labels: { usePointStyle: true, pointStyleWidth: 20, boxHeight: 6, padding: 10, font: f, generateLabels: x => legenda(x, fmtY) }
                    },
                    tooltip: {
                        backgroundColor: () => T().tooltip, borderColor: () => T().garis, borderWidth: 1, titleColor: () => T().redup, bodyColor: teks,
                        cornerRadius: 4, padding: 10, caretSize: 0, caretPadding: 12, boxPadding: 6, bodySpacing: 5,
                        usePointStyle: true, titleFont: { size: 11, weight: '500' }, bodyFont: { size: 12, weight: '600' },
                        callbacks: {
                            label: x => ' ' + x.dataset.label + ': ' + (x.dataset.$down ? persen(x.parsed.y) : fmtY(x.parsed.y)),
                            labelPointStyle: () => ({ pointStyle: 'circle', rotation: 0 }),
                            labelColor: x => ({ borderColor: warna(x.dataset.$warna), backgroundColor: warna(x.dataset.$warna) })
                        }
                    }
                },
                scales: {
                    x: {
                        afterBuildTicks: tandaX, border: { display: false }, grid: tanda(),
                        ticks: { color: teks, font: f, autoSkip: false, minRotation: 90, maxRotation: 90, padding: 2, callback(v) { return (this.chart.$teksX || {})[v] || ''; } }
                    },
                    y: {
                        bounds: 'data', afterDataLimits: batasY, afterBuildTicks: tandaY, border: { display: false }, grid: tanda(),
                        title: judul(x => x.chart.$satuan.nama),
                        ticks: { color: teks, font: f, autoSkip: false, padding: 3, callback(v) { return angka(v / this.chart.$satuan.bagi, this.chart.$desY || 0); } }
                    },
                    y2: {
                        display: adaDown, position: 'right', bounds: 'data', min: -103.5 * BAWAH, max: 103.5, afterBuildTicks: tandaDown, border: { display: false },
                        grid: Object.assign(tanda(WARNA.down), { drawOnChartArea: false }),
                        title: judul('%'),
                        ticks: { color: teks, font: f, autoSkip: false, padding: 3, callback: v => angka(v, 2) }
                    }
                }
            },
            plugins: [siap, dasar]
        });
        semua.add(c);
        return c;
    }

    // tombol tema: semua grafik digambar ulang dengan warna baru (laporan cetak selalu terang karena tidak punya data-tema)
    let tadi = gelap();
    new MutationObserver(() => {
        if (gelap() === tadi) return;
        tadi = gelap();
        requestAnimationFrame(() => semua.forEach(c => c.update('none')));
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-tema'] });

    window.NmsGrafik = { buat: buat, isi: isi, modeDetik: modeDetik, WARNA: WARNA };
})();
