/* Grafik garis semua halaman monitoring (Chart.js): Traffic Monitoring, NMS Management, Screen, NetMon ZTE.
   Garis halus, isian rata di bawah garis, garis bantu samar, dan downtime sebagai pita merah.
   Latar dan tulisannya mengikuti tema halaman (css/app.css), termasuk tema buatan sendiri.

   NmsGrafik.buat(canvas, label, sets, fmtY, opsi) -> Chart;  sets = [{ label, data, borderColor, area }]
     opsi: satuan 'bps' | '%' | 'ms' | 'dBm', maks = puncak sumbu Y paling kecil, total = true menambah seri RX + TX,
           down = data downtime (%) | false = tanpa Downtime, bebas = sumbu Y tidak mulai dari 0, dpr
   NmsGrafik.isi(chart, label, [data tiap set], down) mengganti isinya */
(function () {
    const gelap = () => document.documentElement.dataset.tema === 'gelap';
    // Tiap mode punya warna sendiri; sudah diuji untuk buta warna dan kontras.
    const SERI = {
        terang: { utama: '#06aac8', rx: '#8b5cf6', tx: '#e8662a', down: '#e5484d' },
        gelap: { utama: '#22d3ee', rx: '#a78bfa', tx: '#e76624', down: '#eb6263' }
    };
    const WARNA = { utama: 'utama', rx: 'rx', tx: 'tx', down: 'down' }; // nama, dibaca lewat warna()
    const warna = w => SERI[gelap() ? 'gelap' : 'terang'][w] || w;
    const tembus = (w, a) => warna(w) + Math.round(a * 255).toString(16).padStart(2, '0');

    // warna panel & ikon di halaman: var(--gfx-...)
    const css = m => '--gfx-rx:' + m.rx + ';--gfx-tx:' + m.tx + ';--gfx-utama:' + m.utama;
    const gaya = document.createElement('style');
    gaya.textContent = ':root{--gfx-panel:var(--melayang);--gfx-teks:var(--tinta);--gfx-redup:var(--redup);--gfx-garis:var(--garis);' + css(SERI.terang) + '}:root[data-tema="gelap"]{' + css(SERI.gelap) + '}';
    document.head.appendChild(gaya);

    // Canvas tidak mengenal var(), jadi warna tema dibaca dulu dan disimpan sampai temanya berganti.
    let tema = null;
    const T = () => {
        if (tema) return tema;
        const contoh = document.body.appendChild(document.createElement('i'));
        const baca = w => { contoh.style.color = w; return getComputedStyle(contoh).color; };
        contoh.style.transition = 'none';
        tema = {
            teks: baca('var(--tinta)'), redup: baca('var(--redup)'), garis: baca('var(--garis)'), tooltip: baca('var(--melayang)'),
            grid: baca('color-mix(in srgb, var(--garis) 45%, transparent)'), huruf: getComputedStyle(document.body).fontFamily
        };
        contoh.remove();
        return tema;
    };
    // warna di belakang canvas, untuk cincin titik saat ditunjuk kursor
    function latar(c) {
        if (c.$latar) return c.$latar;
        for (let e = c.canvas; e; e = e.parentElement) {
            const w = getComputedStyle(e).backgroundColor;
            if (w && w !== 'transparent' && !/[,/] ?0\)$/.test(w)) return c.$latar = w;
        }
        return c.$latar = T().tooltip;
    }

    const ada = v => typeof v === 'number' && isFinite(v);
    const angka = (v, d) => v.toLocaleString('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d });
    const persen = v => v.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + '%';
    const kecil = c => c.height < 190 || c.width < 420;
    const huruf = c => kecil(c) ? 9 : 11;

    // ===================== SATUAN & SUMBU Y =====================
    function satuan(c, puncak) {
        const s = c.$opsi.satuan;
        if (s !== 'bps') return { nama: s || '', bagi: 1 };
        for (const [nama, bagi, batas] of [['Gbit/s', 1e9, 1e10], ['Mbit/s', 1e6, 1e6], ['kbit/s', 1e3, 1e3]]) {
            if (puncak >= batas) return { nama: nama, bagi: bagi };
        }
        return { nama: 'bit/s', bagi: 1 };
    }


    function langkahBulat(kasar) {
        const p = Math.pow(10, Math.floor(Math.log10(kasar)));
        return [1, 2, 5, 10].map(x => x * p).find(x => x >= kasar * 0.999);
    }

    function batasY(s) {
        if (s.chart.$opsi.bebas) return;
        s.max = Math.max(ada(s.max) ? s.max : 0, s.chart.$opsi.maks || 0, 1e-6) * 1.06;
        s.min = 0;
    }

    function tandaY(s) {
        const c = s.chart, u = c.$satuan.bagi, bebas = c.$opsi.bebas;
        const jumlah = Math.max(2, Math.min(6, Math.floor(c.height * 0.7 / (kecil(c) ? 28 : 42))));
        const awal = bebas ? s.min : 0, atas = bebas ? s.max : s.max / 1.06;
        const langkah = langkahBulat((atas - awal) / u / jumlah) || 1;
        c.$desY = langkah >= 1 ? 0 : Math.min(4, Math.ceil(-Math.log10(langkah) - 1e-9));
        s.ticks = [];
        for (let i = Math.ceil(awal / u / langkah - 1e-9); i * langkah * u <= s.max + langkah * u * 1e-6; i++) s.ticks.push({ value: i * langkah * u || 0 });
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

    // tanda di jam / menit bulat, serapat yang muat (tulisan mendatar)
    function tandaX(s) {
        const c = s.chart, m = c.$menit || [];
        s.ticks = [];
        c.$teksX = {};
        if (!m.length) return;
        const muat = Math.max(2, Math.min(14, Math.floor((c.width - 80) / ((kecil(c) ? 44 : 64) * (c.$tanggal ? 1.5 : 1)))));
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
        beforeDatasetsDraw(c) { // satuan di atas sumbu, lalu pita downtime di belakang garis
            const k = c.ctx;
            k.save();
            k.font = '600 ' + huruf(c) + 'px ' + T().huruf;
            k.fillStyle = T().redup;
            k.textBaseline = 'top';
            k.fillText(c.$satuan.nama, 2, 2);
            pitaDown(c);
            k.restore();
        },
        afterDatasetsDraw(c) {
            garisBantu(c);
        }
    };

    // waktu down: pita merah setinggi grafik, makin lama down makin pekat
    function pitaDown(c) {
        const i = c.data.datasets.findIndex(s => s.$down);
        if (i < 0 || !c.isDatasetVisible(i)) return;
        const k = c.ctx, a = c.chartArea, x = c.scales.x, isi = c.data.datasets[i].data;
        const tepi = n => Math.min(a.right, Math.max(a.left, isi.length > 1 ? (x.getPixelForValue(n - 1) + x.getPixelForValue(n)) / 2 : n ? a.right : a.left));
        for (let n = 0; n < isi.length; n++) {
            const v = isi[n];
            if (!(v > 0)) continue;
            const awal = n;
            while (isi[n + 1] === v) n++;
            const kiri = awal ? tepi(awal) : a.left, lebar = Math.max(1.5, (n === isi.length - 1 ? a.right : tepi(n + 1)) - kiri);
            k.fillStyle = tembus('down', 0.07 + 0.15 * Math.min(100, v) / 100);
            k.fillRect(kiri, a.top, lebar, a.height);
            k.fillStyle = warna('down');
            k.fillRect(kiri, a.bottom - 3, lebar, 3);
        }
    }

    // garis bantu tegak mengikuti kursor
    function garisBantu(c) {
        const aktif = c.tooltip && c.tooltip.getActiveElements ? c.tooltip.getActiveElements() : [];
        if (!aktif.length) return;
        const x = aktif[0].element.x, a = c.chartArea, k = c.ctx;
        k.save();
        k.beginPath();
        k.lineWidth = 1;
        k.setLineDash([4, 4]);
        k.strokeStyle = T().redup;
        k.moveTo(x, a.top);
        k.lineTo(x, a.bottom);
        k.stroke();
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
            pointStyle: 'circle', strokeStyle: warna(s.$warna), fillStyle: warna(s.$warna), lineWidth: 0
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
            label: s.label, data: s.data || [], $warna: w,
            borderColor: () => warna(w), backgroundColor: () => tembus(w, .13),
            fill: w === WARNA.tx ? false : bebas ? 'start' : { value: 0 }, order: s.area ? 2 : 1,
            spanGaps: true, // waktu tanpa data disambung: garis selalu menyatu
            cubicInterpolationMode: 'monotone', borderWidth: x => kecil(x.chart) ? 1.3 : 1.6, borderJoinStyle: 'round', borderCapStyle: 'round',
            pointRadius: 0,
            pointBackgroundColor: () => warna(w), pointBorderWidth: 0,
            pointHoverRadius: 4, pointHoverBackgroundColor: () => warna(w), pointHoverBorderColor: x => latar(x.chart), pointHoverBorderWidth: 2,
            pointHitRadius: 12
        }, lain || {});
    }

    const semua = new Set();

    function buat(el, label, sets, fmtY, opsi) {
        if (!el || !window.Chart) return null;
        opsi = opsi || {};
        const adaDown = opsi.down !== false;
        // seri utama = garis sian: Total (RX + TX) bila diminta, selain itu seri yang ditandai area
        const ds = sets.map(s => dataset(s, opsi.bebas));
        if (opsi.total) ds.push(dataset({ label: 'Total', borderColor: WARNA.utama, area: true }));
        if (adaDown) ds.push(dataset({ label: 'Downtime', borderColor: WARNA.down }, false, { $down: true, fill: false, yAxisID: 'y2', borderWidth: 0, pointHoverRadius: 0 }));
        const f = x => ({ size: huruf(x.chart), family: T().huruf });
        const teks = () => T().teks, redup = () => T().redup;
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
                layout: { padding: x => ({ top: huruf(x.chart) + 11, right: 14, left: 2, bottom: 2 }) },
                interaction: { intersect: false, mode: 'index' },
                plugins: {
                    legend: {
                        position: 'bottom', align: opsi.bebas ? 'start' : 'center', // bebas = popup ONU di NetMon ZTE
                        labels: { usePointStyle: true, pointStyleWidth: 11.3, boxHeight: 8, padding: 14, font: f, generateLabels: x => legenda(x, fmtY) }
                    },
                    tooltip: {
                        backgroundColor: () => T().tooltip, borderColor: () => T().garis, borderWidth: 1, titleColor: () => T().redup, bodyColor: teks,
                        cornerRadius: 10, padding: 12, caretSize: 0, caretPadding: 12, boxPadding: 6, bodySpacing: 5,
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
                        afterBuildTicks: tandaX, border: { display: false }, grid: { color: () => T().grid, drawTicks: false },
                        ticks: { color: redup, font: f, autoSkip: false, maxRotation: 0, padding: 6, callback(v) { return (this.chart.$teksX || {})[v] || ''; } }
                    },
                    y: {
                        bounds: 'data', afterDataLimits: batasY, afterBuildTicks: tandaY, border: { display: false }, grid: { color: () => T().grid, drawTicks: false },
                        ticks: { color: redup, font: f, autoSkip: false, padding: 8, callback(v) { return angka(v / this.chart.$satuan.bagi, this.chart.$desY || 0); } }
                    },
                    y2: { display: false, min: 0, max: 100 } // hanya supaya downtime (%) tidak ikut skala kiri
                }
            },
            plugins: [siap, dasar]
        });
        semua.add(c);
        return c;
    }

    // ganti tema: warna dibaca ulang, sekali langsung dan sekali setelah peralihan warnanya (0,35 detik) selesai
    let tunggu;
    const segarkan = () => {
        tema = null;
        semua.forEach(c => { c.$latar = null; c.update('none'); });
    };
    new MutationObserver(() => {
        clearTimeout(tunggu);
        requestAnimationFrame(segarkan);
        tunggu = setTimeout(segarkan, 420);
    }).observe(document.documentElement, { attributes: true, attributeFilter: ['data-tema', 'data-gaya', 'style'] });

    window.NmsGrafik = { buat: buat, isi: isi, modeDetik: modeDetik, WARNA: WARNA };
})();
