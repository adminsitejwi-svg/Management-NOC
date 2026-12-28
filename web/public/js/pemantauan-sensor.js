// Halaman satu sensor: Overview, Live Data, 24 hours, 30 days, 365 days. Dipindahkan dari portal dev.jwi.id (DeviceMonitoring/_sensor).
(() => {
    const { data: ISI, kata, bahasa, lokal, ambil } = Pantau;
    const URL_DATA = ISI.sensor.alamat;
    const URL_STATUS = ISI.alamat.status;
    const DEVICE = ISI.sensor.device;
    const INDUK = ISI.sensor.induk;
    const PORT = ISI.sensor.port;
    const KANAL = ISI.sensor.kanal; // warnanya var(--sd-1) dst. dari SensorDetail::KANAL, supaya ikut mode gelap
    const { halus, pita, titik: bulat } = window.GrafikGaris;
    const DOWN = { id: -4, nama: 'Downtime', satuan: '%', warna: 'var(--sd-down)' };
    const WARNA = { Up: ['#b4cc38', '#111', '✓'], Down: ['#d71920', '#fff', '!!'], Warning: ['#ffcb05', '#111', 'W'], Paused: ['#447fc1', '#fff', 'II'], Unknown: ['#808282', '#fff', '?'] };
    const JUDUL = { live: 'Live Graph, 5 minutes', '24h': '24 hours', '30d': '30 days', '365d': '365 days' };
    const RATA = { live: '', '24h': '5 m Average - ', '30d': '1 h Average - ', '365d': '24 h Average - ' };
    const PILIHAN_BARIS = [20, 50, 100]; // baris tabel per halaman, terbaru dulu
    const SEGAR = 300000; // selain live diperbarui tiap 5 menit

    const $ = id => document.getElementById(id);
    const aman = s => String(s ?? '').replace(/[&<>"']/g, c => '&#' + c.charCodeAt(0) + ';');
    const S = { tab: ISI.sensor.tab, kepala: null, data: {}, geser: 0, hal: 0, per: PILIHAN_BARIS[0], naik: false, jendela: null, sembunyi: new Set() };

    // ====== FORMAT ANGKA & WAKTU ======
    const angka = (v, des = 0) => v.toLocaleString(bahasa, { minimumFractionDigits: des, maximumFractionDigits: des });
    const dua = n => String(n).padStart(2, '0');
    const jam = (t, detik) => { const d = new Date(t); return dua(d.getHours()) + '.' + dua(d.getMinutes()) + (detik ? '.' + dua(d.getSeconds()) : ''); };
    const tanggal = t => { const d = new Date(t); return dua(d.getDate()) + '/' + dua(d.getMonth() + 1) + '/' + d.getFullYear(); };

    function nilai(v, satuan) {
        if (v === null || v === undefined) return '';
        if (satuan === '%') return (v > 0 && v < 1 ? '<1' : v > 99 && v < 100 ? '>99' : angka(v)) + ' %';
        if (satuan === 'd') return v >= 1 ? angka(Math.floor(v)) + ' d' : v * 24 >= 1 ? angka(Math.floor(v * 24)) + ' h' : angka(Math.floor(v * 1440)) + ' m';
        if (satuan === 'Mbit/s') return (v > 0 && v < 0.01 ? '< ' + angka(0.01, 2) : angka(v, v > 0 && v < 10 ? 2 : 0)) + ' Mbit/s';
        return angka(v) + ' ' + satuan;
    }
    const volume = (mbit, detik) => mbit === null ? null : mbit * 1e6 * detik / 8 / 1024;

    function lalu(t) {
        if (!t) return '-';
        const s = Math.max(0, Math.round((Date.now() + S.geser - t) / 1000));
        return s < 120 ? s + ' s' : s < 7200 ? Math.floor(s / 60) + ' m' : s < 172800 ? Math.floor(s / 3600) + ' h' : Math.floor(s / 86400) + ' d';
    }

    // ====== BAGIAN ATAS ======
    function gambarKepala() {
        const k = S.kepala;
        if (!k) return;
        const [warna, tulis, tanda] = WARNA[k.status] || WARNA.Unknown;
        $('sd').style.setProperty('--sd-status', warna);
        $('sd').style.setProperty('--sd-tulis', tulis);
        $('sdIc').textContent = tanda;
        $('sdPesan').textContent = k.pesan;
        const p4 = v => v === null ? '-' : angka(v, 4) + '%';
        $('sdInfo').innerHTML = [
            ['Last Scan', lalu(k.scan)],
            ['Last Up', lalu(k.up)],
            ['Last Down', lalu(k.down)],
            ['Uptime', k.downtime === null ? '-' : p4(100 - k.downtime)],
            ['Downtime', p4(k.downtime)],
            ['Coverage', k.coverage === null ? '-' : Math.round(k.coverage) + '%'],
            ['Sensor Type', k.tipe],
            ['Dependency', 'Parent (' + INDUK + ')'],
            ['Interval', 'every ' + k.interval + ' s'],
            ['ID', '#' + k.id]
        ].map(([a, b]) => `<div><span>${a}:</span><b>${aman(b)}</b></div>`).join('');
    }

    // ====== GRAFIK ======
    const MENIT = 60000, JAM = 3600000, HARI = 86400000;
    const LANGKAH_X = [MENIT, 2 * MENIT, 5 * MENIT, 10 * MENIT, 15 * MENIT, 30 * MENIT, JAM, 2 * JAM, 3 * JAM, 6 * JAM, 12 * JAM, HARI, 2 * HARI, 5 * HARI];

    function tandaX(a, b, pxPerMs, minPx) {
        const langkah = LANGKAH_X.find(l => l * pxPerMs >= minPx);
        const t = new Date(a);
        t.setHours(0, 0, 0, 0);
        const hasil = [];
        if (!langkah) { // per bulan
            t.setDate(1);
            for (; +t <= b; t.setMonth(t.getMonth() + 1)) if (+t >= a) hasil.push(+t);
            return { hasil, hari: true };
        }
        if (langkah >= HARI) {
            for (; +t <= b; t.setDate(t.getDate() + langkah / HARI)) if (+t >= a) hasil.push(+t);
            return { hasil, hari: true };
        }
        for (let x = +t + Math.ceil((a - t) / langkah) * langkah; x <= b; x += langkah) hasil.push(x);
        return { hasil, hari: false };
    }

    function tandaY(maks, jumlah, satuan) {
        const kosong = !(maks > 0);
        if (kosong) maks = satuan === '%' ? 100 : 1;
        const kasar = maks / jumlah, p = 10 ** Math.floor(Math.log10(kasar));
        const langkah = [1, 2, 5, 10].map(x => x * p).find(x => x >= kasar * .999);
        const des = kosong ? 2 : langkah >= 1 ? 0 : Math.min(4, Math.ceil(-Math.log10(langkah) - 1e-9));
        const hasil = [];
        for (let i = 0; i * langkah <= maks * 1.001; i++) hasil.push([i * langkah, angka(i * langkah, des)]);
        return { atas: maks * 1.06, hasil };
    }

    /** Satu grafik sebagai SVG: garis halus, isian rata di bawah garis, dan downtime sebagai pita merah. */
    let ukuran = null; // letak grafik besar, dipakai garis bantu saat ditunjuk kursor
    function grafik(rentang, w, h, kecil) {
        const D = S.data[rentang];
        const [a, b] = !kecil && S.jendela ? S.jendela : [D.dari, D.sampai];
        const rapat = kecil && w < 480; // grafik Overview yang lebar memakai ukuran huruf grafik besar
        const f = rapat ? 10 : 11.5;
        const baris = D.baris.filter(r => r[0] >= a - D.bucket * 1000 && r[0] <= b).reverse();
        const semuaPersen = KANAL.every(k => k.satuan === '%');
        const seri = KANAL.map((k, i) => ({ k, ambil: r => r[1][i], kanan: !semuaPersen && k.satuan === '%' }));
        const tampil = seri.filter(s => kecil || !S.sembunyi.has(s.k.id));
        const maks = Math.max(0, ...tampil.filter(s => !s.kanan).flatMap(s => baris.map(r => s.ambil(r) ?? 0)));
        const satuanKiri = (KANAL.find(k => semuaPersen || k.satuan !== '%')).satuan;

        const T = f + 18, B = f + 16, ph = h - T - B;
        const kiri = tandaY(maks, Math.max(3, Math.min(6, Math.round(ph / (rapat ? 34 : 46)))), satuanKiri);
        const adaKanan = seri.some(s => s.kanan); // kanal persen di samping satuan lain: selalu 0 - 100 %
        const L = Math.max(...kiri.hasil.map(t => t[1].length)) * f * .58 + 12, R = adaKanan ? f * 2.4 + 12 : 12;
        const pw = w - L - R, minPx = f * 5;
        const X = tandaX(a, b, pw / (b - a), minPx);
        X.hasil = X.hasil.filter((_, i) => i % Math.max(1, Math.ceil(minPx * X.hasil.length / pw)) === 0);
        const x = t => L + (Math.min(b, Math.max(a, t)) - a) / (b - a) * pw;
        const nol = T + ph;
        const y = (v, kn) => nol - v / (kn ? 106 : kiri.atas) * ph;
        const n = v => v.toFixed(1);
        const redup = 'style="fill:var(--sd-redup)"';

        let o = '';
        if (kecil) o += `<text x="2" y="${f + 3}" font-size="${f + 2}" font-weight="700">${JUDUL[rentang]}</text><text x="${w - 2}" y="${f + 3}" text-anchor="end" ${redup}>${satuanKiri}${adaKanan ? ' · %' : ''}</text>`;
        else o += `<text x="2" y="${f + 1}" font-weight="600" ${redup}>${satuanKiri}</text>${adaKanan ? `<text x="${w - 2}" y="${f + 1}" text-anchor="end" font-weight="600" ${redup}>%</text>` : ''}`;
        o += kiri.hasil.map(([v, l]) => `<path d="M${n(L)} ${n(y(v))}h${n(pw)}" stroke="var(--sd-grid)" opacity=".7"/><text x="${n(L - 9)}" y="${n(y(v) + f * .36)}" text-anchor="end" ${redup}>${l}</text>`).join('');
        if (adaKanan) o += (ph < 130 ? [0, 50, 100] : [0, 25, 50, 75, 100]).map(v => `<text x="${n(L + pw + 9)}" y="${n(y(v, true) + f * .36)}" ${redup}>${v}</text>`).join('');
        o += X.hasil.map(t => {
            const isi = X.hari ? tanggal(t).slice(0, 5) : b - a > 1.5 * HARI && new Date(t).getHours() === 0 ? tanggal(t).slice(0, 5) : jam(t);
            return `<path d="M${n(x(t))} ${n(T)}v${n(ph)}" stroke="var(--sd-grid)" opacity=".7"/><text x="${n(Math.min(w - f * 1.6, x(t)))}" y="${n(nol + f + 9)}" text-anchor="middle" ${redup}>${isi}</text>`;
        }).join('');
        if (kecil || !S.sembunyi.has(DOWN.id)) o += pita(baris.map(r => [x(r[0]), x(r[0] + D.bucket * 1000), r[2] ?? 0]), T, ph, DOWN.warna);

        // kanal utama digambar paling dulu; waktu tanpa data disambung ke titik berikutnya
        tampil.forEach((s) => {
            const p = [];
            baris.forEach(r => {
                const v = s.ambil(r);
                if (v === null) return;
                p.push([x(r[0]), y(v, s.kanan)]);
            });
            if (!p.length) return;
            const warna = s.k.warna, d = halus(p);
            // kanal oranye hanya garis, supaya isiannya tetap satu nada
            if (warna !== 'var(--sd-3)') o += `<path d="${d}L${n(p[p.length - 1][0])} ${n(nol)}L${n(p[0][0])} ${n(nol)}Z" fill="${warna}" opacity=".13"/>`;
            o += `<path d="${d}" fill="none" stroke="${warna}" stroke-width="${rapat ? 1.3 : 1.6}" stroke-linejoin="round" stroke-linecap="round"/>`;
        });
        if (!baris.length) o += `<text x="${n(L + pw / 2)}" y="${n(T + ph / 2 + 4)}" text-anchor="middle" ${redup}>No data</text>`;
        if (!kecil) ukuran = { baris, tampil, x, y, w, T, ph };
        return `<svg viewBox="0 0 ${w} ${n(h)}" font-size="${f}" style="fill:var(--sd-teks)" role="img" aria-label="Graph ${JUDUL[rentang]}">${o}${kecil ? '' : '<g class="sd-tanda"></g>'}</svg>`;
    }

    // garis bantu dan nilai saat grafik besar ditunjuk kursor / disentuh; tetap di tempatnya saat data live masuk
    let kursor = null;
    function tunjuk() {
        const tip = $('sdTip'), tanda = document.querySelector('.sd-tanda'), g = $('sdGrafik');
        if (!tip || !tanda) return;
        const U = ukuran;
        tip.hidden = kursor === null || !U.baris.length;
        if (tip.hidden) { tanda.innerHTML = ''; return; }
        const k = g.getBoundingClientRect(), px = (kursor - k.left) / k.width * U.w;
        const r = U.baris.reduce((s, q) => Math.abs(U.x(q[0]) - px) < Math.abs(U.x(s[0]) - px) ? q : s), gx = U.x(r[0]);
        tanda.innerHTML = `<path d="M${gx.toFixed(1)} ${U.T}v${U.ph.toFixed(1)}" stroke="var(--sd-redup)" stroke-dasharray="4 4"/>` +
            U.tampil.filter(s => s.ambil(r) !== null).map(s => bulat(gx, U.y(s.ambil(r), s.kanan), 4, s.k.warna, 'var(--sd-kartu)')).join('');
        const detail = [...U.tampil.map(s => [s.k, s.ambil(r)]), ...(S.sembunyi.has(DOWN.id) ? [] : [[DOWN, r[2]]])];
        tip.innerHTML = `<small>${tanggal(r[0])} ${jam(r[0], S.tab === 'live')}</small>` + detail.map(([c, v]) => `<div><i style="background:${c.warna}"></i>${aman(c.nama)}<b>${nilai(v, c.satuan) || '-'}</b></div>`).join('');
        const kiri = gx / U.w * k.width;
        tip.style.left = Math.max(0, kiri + 16 + tip.offsetWidth > k.width ? kiri - 16 - tip.offsetWidth : kiri + 16) + 'px';
    }
    ['pointermove', 'pointerdown'].forEach(j => $('sd').addEventListener(j, e => {
        const x = e.target.closest('#sdGrafik') ? e.clientX : null;
        if (x === kursor) return;
        kursor = x;
        tunjuk();
    }));
    $('sd').addEventListener('pointerleave', () => { kursor = null; tunjuk(); });

    // cincin: skala 0 sampai nilai tertinggi yang pernah tercatat (persen: sampai 100)
    function meter(v, maks, { satuan, warna }, besar) {
        const bagian = maks > 0 && v !== null ? Math.min(1, Math.max(0, v / maks)) : 0;
        const busur = (panjang, warna) => `<circle cx="80" cy="76" r="60" fill="none" stroke="${warna}" stroke-width="${besar ? 13 : 18}" stroke-linecap="round" pathLength="100" stroke-dasharray="${panjang.toFixed(2)} 100" transform="rotate(135 80 76)"/>`;
        const isi = nilai(v, satuan) || 'No data';
        return `<svg viewBox="0 0 160 ${besar ? 150 : 144}" aria-hidden="true">${busur(75, 'var(--sd-grid)')}${bagian > 0 ? busur(75 * bagian, warna) : ''}
            ${besar ? `<text x="80" y="83" text-anchor="middle" font-weight="700" font-size="${Math.min(24, 98 / (isi.length * .56)).toFixed(1)}" style="fill:var(--sd-teks)">${isi}</text>
            <text x="37" y="146" text-anchor="middle" font-size="11" style="fill:var(--sd-redup)">0</text><text x="123" y="146" text-anchor="middle" font-size="11" style="fill:var(--sd-redup)">${maks === null ? '' : nilai(maks, satuan)}</text>` : ''}
        </svg>`;
    }

    // ====== OVERVIEW ======
    function gambarOverview() {
        const k = S.kepala;
        const nk = i => k ? k.kanal[i] : [null, null, null];
        const kotak = i => {
            const [akhir, , maks] = nk(i);
            return `${KANAL[i].nama}${i ? `<p>${nilai(akhir, KANAL[i].satuan) || 'No data'}</p>` : ''}${meter(akhir, KANAL[i].satuan === '%' ? 100 : maks, KANAL[i], i === 0)}`;
        };
        const kecil = KANAL.slice(1).map((_, i) => `<div>${kotak(i + 1)}</div>`);
        while (kecil.length < 2) kecil.push('<div></div>');

        const urut = KANAL.map((x, i) => [x, nk(i)]).sort((a, b) => a[0].nama.localeCompare(b[0].nama));
        const kolom = PORT ? ['Last Value (volume)', 'Last Value (speed)'] : ['Last Value'];
        const tabel = `<div class="sd-gulir"><table class="sd-t"><thead><tr><th>Channel</th><th>ID</th>${kolom.map(x => `<th>${x}</th>`).join('')}<th>Minimum</th><th>Maximum</th></tr></thead><tbody>
            <tr><td>Downtime</td><td>${DOWN.id}</td>${kolom.map(() => '<td></td>').join('')}<td></td><td></td></tr>
            ${urut.map(([x, [akhir, min, maks]]) => `<tr><td>${x.nama}</td><td>${x.id}</td>${PORT ? `<td>${akhir === null ? '' : angka(volume(akhir, k.interval)) + ' KByte'}</td>` : ''}<td>${nilai(akhir, x.satuan)}</td><td>${nilai(min, x.satuan)}</td><td>${nilai(maks, x.satuan)}</td></tr>`).join('')}
        </tbody></table></div>`;

        $('sdIsi').innerHTML = `<div class="sd-ov">
            <div class="sd-meter-wadah"><div class="sd-meter"><div class="is-utama">${kotak(0)}</div>${kecil.join('')}<div class="is-lebar"></div><div class="is-lebar"></div></div></div>
            <div>${tabel}</div>
            <div class="sd-mini-wadah">
                ${Object.keys(JUDUL).map(r => `<div class="sd-mini" data-buka="${r}" role="button" tabindex="0" title="${JUDUL[r]}"><div class="sd-kosong">${kata('Memuat data...')}</div></div>`).join('')}
                <div class="sd-ket">${[DOWN, ...KANAL].map(x => `<span><i style="background:${x.warna}"></i>${x.nama}</span><em>(${x.satuan})</em>`).join('')}</div>
            </div>
        </div>`;
        Object.keys(JUDUL).forEach(gambarMini);
    }

    // grafik Overview mengikuti lebar tempatnya; makin lebar, sedikit makin tinggi
    function gambarMini(r) {
        const m = document.querySelector(`[data-buka="${r}"]`);
        if (!m || !S.data[r]) return;
        const w = Math.max(240, Math.round(m.clientWidth - 28)); // 28 = jarak tepi .sd-mini
        m.innerHTML = r === 'live' ? grafik(r, w, Math.max(180, Math.min(270, w * .3)), true) : grafik(r, w, Math.max(150, Math.min(230, w * .25)), true);
    }

    // lebar berubah (layar diputar, jendela diubah, sidebar dibuka / ditutup): digambar ulang, tulisannya tidak ikut mengecil
    let lebarIsi = 0;
    new ResizeObserver(() => {
        const w = $('sdIsi').clientWidth;
        if (!w || w === lebarIsi) return;
        lebarIsi = w;
        if (S.tab === 'overview') Object.keys(JUDUL).forEach(gambarMini);
        else if ($('sdGrafik')) gambarBesar();
    }).observe($('sdIsi'));

    // ====== LIVE DATA, 24 HOURS, 30 DAYS, 365 DAYS ======
    const keterangan = r => `${tanggal(S.data[r].waktu)} ${jam(S.data[r].waktu, true)} - ${RATA[r]}ID ${S.kepala ? S.kepala.id : ''}`;

    function gambarRentang(r) {
        const D = S.data[r];
        if (!D) {
            $('sdIsi').innerHTML = '<div class="sd-kosong">' + kata('Memuat data...') + '</div>';
            return;
        }
        $('sdIsi').innerHTML = `<div class="sd-besar">
                <div class="sd-bidang"><div id="sdGrafik"></div><div class="sd-tip" id="sdTip" hidden></div></div>
                <div class="sd-catat"><span>Management NOC</span><span id="sdWaktu">${keterangan(r)}</span></div>
                <div class="sd-nav">${[['awal', '«', 'Ke data paling awal'], ['mundur', '‹', 'Geser ke kiri'], ['besar', '+', 'Perbesar'], ['reset', '×', 'Tampilan awal'], ['kecil', '-', 'Perkecil'], ['maju', '›', 'Geser ke kanan'], ['akhir', '»', 'Ke data terbaru']].map(([a, t, j]) => `<button type="button" data-nav="${a}" title="${kata(j)}" aria-label="${kata(j)}">${t}</button>`).join('')}</div>
                <div class="sd-pilih">
                    ${[DOWN, ...KANAL].map(x => `<label><input type="checkbox" data-kanal="${x.id}" style="--w:${x.warna}" ${S.sembunyi.has(x.id) ? '' : 'checked'}>${x.nama}<em>(${x.satuan})</em></label>`).join('')}
                    <button type="button" data-semua="1" style="margin-left:auto">Show all</button><button type="button" data-semua="0">Hide all</button>
                </div>
            </div>
            <div id="sdTabel"></div>`;
        gambarBesar();
        gambarTabel();
    }

    function gambarBesar() {
        const D = S.data[S.tab];
        // selebar tempatnya; makin lebar, makin tinggi
        const w = Math.max(280, $('sdGrafik').clientWidth || 830);
        $('sdGrafik').innerHTML = grafik(S.tab, w, Math.max(270, Math.min(400, w * .27)), false);
        tunjuk();
        const [a, b] = S.jendela || [D.dari, D.sampai];
        document.querySelectorAll('[data-nav]').forEach(t => t.disabled = {
            awal: a <= D.dari, mundur: a <= D.dari, akhir: b >= D.sampai, maju: b >= D.sampai,
            reset: !S.jendela, kecil: !S.jendela, besar: b - a <= D.bucket * 10000
        }[t.dataset.nav]);
    }

    function gambarTabel() {
        const r = S.tab, D = S.data[r], n = D.baris.length;
        if (!n) {
            $('sdTabel').innerHTML = `<div class="sd-kosong">${kata(r === 'live' ? 'Belum ada data dalam 5 menit terakhir.' : 'Belum ada data untuk rentang ini. Data terkumpul otomatis dari hasil polling.')}</div>`;
            return;
        }
        const kolom = KANAL.flatMap((k, i) => PORT
            ? [[k.nama + ' (volume)', b => volume(b[1][i], b[4]), v => v === null ? '' : angka(v) + ' KByte', true], [k.nama + ' (speed)', b => b[1][i], v => nilai(v, k.satuan)]]
            : [[k.nama, b => b[1][i], v => nilai(v, k.satuan)]]);
        kolom.push(['Downtime', b => b[2], v => nilai(v, '%')], ['Coverage', b => b[3], v => nilai(v, '%')]);
        const jumlah = ambil => D.baris.map(ambil).filter(v => v !== null);
        const total = v => v.reduce((a, b) => a + b, 0);
        const lebar = `<colgroup><col style="width:19%">${kolom.map(k => `<col style="width:${/Downtime|Coverage/.test(k[0]) ? 6 : 69 / (kolom.length - 2)}%">`).join('')}</colgroup>`;
        const kop = kolom.map(k => `<th>${k[0]}</th>`).join('');

        const halAkhir = Math.ceil(n / S.per) - 1;
        S.hal = Math.min(S.hal, halAkhir);
        const urut = S.naik ? [...D.baris].reverse() : D.baris;
        const awal = S.hal * S.per;
        const isi = urut.slice(awal, awal + S.per);
        const waktu = t => tanggal(t) + ' ' + jam(t, true) + (r === '24h' || r === '30d' ? ' – ' + jam(t + D.bucket * 1000, true) : '');
        const tombol = (ke, ikon, label, mati) => `<button type="button" data-hal="${ke}" aria-label="${kata(label)}" title="${kata(label)}" ${mati ? 'disabled' : ''}>${ikon}</button>`;

        $('sdTabel').innerHTML = `<div class="sd-gulir">
            <table class="sd-t sd-jumlah">${lebar}<thead><tr><th>Date Time</th>${kop}</tr></thead><tbody>
                ${PORT ? `<tr><td><b>Sums (of ${angka(n)} values)</b></td>${kolom.map(k => `<td>${k[3] ? k[2](total(jumlah(k[1]))) : ''}</td>`).join('')}</tr>` : ''}
                <tr><td><b>Averages (of ${angka(n)} values)</b></td>${kolom.map(k => { const v = jumlah(k[1]); return `<td>${v.length ? k[2](total(v) / v.length) : ''}</td>`; }).join('')}</tr>
            </tbody></table>
            <div class="sd-hal">${tombol(0, '«', 'Halaman pertama', !S.hal)}${tombol(S.hal - 1, '‹', 'Halaman sebelumnya', !S.hal)}
                <span>${angka(awal + 1)} to ${angka(awal + isi.length)} of ${angka(n)}</span>
                ${tombol(S.hal + 1, '›', 'Halaman berikutnya', S.hal >= halAkhir)}${tombol(halAkhir, '»', 'Halaman terakhir', S.hal >= halAkhir)}<label>Items: <select data-per aria-label="${kata('Jumlah baris per halaman')}">${PILIHAN_BARIS.map(x => `<option ${x === S.per ? 'selected' : ''}>${x}</option>`).join('')}</select></label></div>
            <table class="sd-t">${lebar}<thead><tr><th aria-sort="${S.naik ? 'ascending' : 'descending'}"><button type="button" data-urut>Date Time ${S.naik ? '▼' : '▲'}</button></th>${kop}</tr></thead><tbody>
                ${isi.map(b => `<tr class="${b[2] >= 100 ? 'is-down' : ''}"><td>${waktu(b[0])}</td>${kolom.map(k => `<td>${k[2](k[1](b))}</td>`).join('')}</tr>`).join('')}
            </tbody></table></div>`;
    }

    // ====== DATA ======
    function gambar() {
        gambarKepala();
        if (S.tab === 'history') return; // digambar pemantauan-history.js
        S.tab === 'overview' ? gambarOverview() : gambarRentang(S.tab);
    }

    function muat(rentang, kepala) {
        return ambil(URL_DATA + '?rentang=' + rentang + (kepala ? '&kepala=1' : ''))
            .then(r => {
                S.geser = r.kini - Date.now();
                if (r.kepala) S.kepala = r.kepala;
                S.data[rentang] = Object.assign(r.data, { waktu: r.kini, ambil: Date.now() });
                // jendela zoom tetap; tampilan penuh ikut bergeser
                gambar();
            });
    }

    // tab History hanya butuh bagian atas halaman, yang ikut dikirim bersama data live
    const perlu = () => S.tab === 'history' ? (S.kepala ? [] : ['live']) : (S.tab === 'overview' ? Object.keys(JUDUL) : [S.tab]).filter(r => !S.data[r] || Date.now() - S.data[r].ambil >= SEGAR);

    function muatPerlu() {
        const gagal = () => { if (!S.kepala) $('sdPesan').textContent = kata('Data sensor gagal dimuat. Muat ulang halaman ini.'); };
        perlu().forEach((r, i) => muat(r, i === 0).catch(gagal));
    }

    // ====== LIVE 5 MENIT, PER DETIK ======
    // Di komputer ini: satu permintaan per detik. Lewat internet: server membaca tiap detik selama 9 detik lalu mengirimnya
    // sekaligus, dan hanya di tab Live Data, supaya kuota ngrok tidak cepat habis.
    let tabelLive = 0;
    async function putaranLive() {
        const mulai = performance.now(), D = S.data.live;
        let tunggu = 1000;
        if (!document.hidden && D && (S.tab === 'live' || (lokal && S.tab === 'overview'))) {
            try {
                const r = await ambil(URL_DATA + '?rentang=live&sejak=' + (D.baris.length ? D.baris[0][0] : 0) + (lokal ? '' : '&lama=9'));
                const L = S.data.live, akhir = L.baris.length ? L.baris[0][0] : 0; // bisa sudah diganti muat() selama menunggu
                L.baris = r.data.baris.filter(b => b[0] > akhir).concat(L.baris).filter(b => b[0] >= r.data.dari);
                Object.assign(L, { dari: r.data.dari, sampai: r.data.sampai, waktu: r.kini, ambil: Date.now() });
                S.geser = r.kini - Date.now();
                if (S.tab === 'live' && $('sdGrafik')) {
                    if (S.jendela && S.jendela[0] < L.dari) S.jendela = null;
                    gambarBesar();
                    $('sdWaktu').textContent = keterangan('live');
                    if (Date.now() - tabelLive >= 5000 && !document.activeElement?.matches('[data-per]')) { gambarTabel(); tabelLive = Date.now(); } // tombol tabel tetap enak diklik
                } else if (S.tab === 'overview') {
                    gambarMini('live');
                }
            } catch (e) { tunggu = 5000; }
        }
        setTimeout(putaranLive, Math.max(50, tunggu - (performance.now() - mulai)));
    }

    // status device berkala; digambar ulang kalau device ini punya data baru
    let sibuk = false;
    setInterval(async () => {
        if (document.hidden || sibuk) return;
        sibuk = true;
        try {
            const r = await ambil(URL_STATUS);
            const d = (r.device || []).find(x => x.id === DEVICE);
            const lama = S.poll;
            S.poll = d && d.poll;
            if (d && lama !== S.poll) await muat(['overview', 'live', 'history'].includes(S.tab) ? 'live' : S.tab, true);
            muatPerlu();
        } catch (e) {} finally {
            sibuk = false;
        }
    }, lokal ? 15000 : 60000);
    setInterval(gambarKepala, 1000); // Last Scan, Last Up, Last Down berjalan

    // ====== TOMBOL ======
    // layar kecil: tab yang aktif digeser sampai terlihat
    function tampilkanTab() {
        const baris = document.querySelector('.sd-tab'), b = baris.querySelector('[aria-selected="true"]');
        baris.scrollLeft += b.getBoundingClientRect().left - baris.getBoundingClientRect().left - (baris.clientWidth - b.offsetWidth) / 2;
    }

    function bukaTab(t) {
        Object.assign(S, { tab: t, hal: 0, naik: false, jendela: null });
        document.querySelectorAll('.sd-tab button').forEach(b => b.setAttribute('aria-selected', b.dataset.tab === t));
        tampilkanTab();
        const u = new URL(location.href);
        u.searchParams.set('tab', t);
        history.replaceState(history.state, '', u);
        $('sdIsi').hidden = t === 'history';
        if ($('sdHistory')) $('sdHistory').hidden = t !== 'history';
        document.dispatchEvent(new CustomEvent('tab-sensor', { detail: t }));
        gambar();
        muatPerlu();
    }

    function geserJendela(aksi) {
        const D = S.data[S.tab];
        let [a, b] = S.jendela || [D.dari, D.sampai];
        const l = b - a, tengah = (a + b) / 2;
        if (aksi === 'reset') { S.jendela = null; return gambarBesar(); }
        if (aksi === 'besar') [a, b] = [tengah - l / 4, tengah + l / 4];
        if (aksi === 'kecil') [a, b] = [tengah - l, tengah + l];
        if (aksi === 'mundur') [a, b] = [a - l / 2, b - l / 2];
        if (aksi === 'maju') [a, b] = [a + l / 2, b + l / 2];
        if (aksi === 'awal') [a, b] = [D.dari, D.dari + l];
        if (aksi === 'akhir') [a, b] = [D.sampai - l, D.sampai];
        const lebar = Math.min(b - a, D.sampai - D.dari);
        a = Math.max(D.dari, Math.min(a, D.sampai - lebar));
        S.jendela = lebar >= D.sampai - D.dari ? null : [a, a + lebar];
        gambarBesar();
    }

    $('sd').addEventListener('click', e => {
        const t = e.target.closest('button, [data-buka]');
        if (!t) return;
        const x = t.dataset;
        if (x.tab) bukaTab(x.tab);
        else if (x.buka) bukaTab(x.buka);
        else if (x.nav) geserJendela(x.nav);
        else if (x.hal) { S.hal = +x.hal; gambarTabel(); }
        else if ('urut' in x) { S.naik = !S.naik; S.hal = 0; gambarTabel(); }
        else if (x.semua) {
            S.sembunyi = new Set(x.semua === '1' ? [] : [DOWN, ...KANAL].map(k => k.id));
            document.querySelectorAll('[data-kanal]').forEach(c => c.checked = x.semua === '1');
            gambarBesar();
        }
    });
    $('sd').addEventListener('keydown', e => {
        if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('[data-buka]')) { e.preventDefault(); bukaTab(e.target.dataset.buka); }
    });
    $('sd').addEventListener('change', e => {
        if ('per' in e.target.dataset) {
            // baris teratas yang sedang dilihat tetap tampil
            S.hal = Math.floor(S.hal * S.per / e.target.value);
            S.per = +e.target.value;
            return gambarTabel();
        }
        const id = e.target.dataset.kanal;
        if (id === undefined) return;
        S.sembunyi[e.target.checked ? 'delete' : 'add'](+id);
        gambarBesar();
    });

    tampilkanTab();
    gambar();
    muatPerlu();
    putaranLive();
})();
