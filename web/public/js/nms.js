// NMS Management (Live Monitoring): kartu, KPI device terpilih, Live Traffic satu interface, daftar interface, dan semua device.
(() => {
    const D = JSON.parse(document.getElementById('data-nms').textContent);
    const { id, kata, aman, ikon, lokal, halus, simpanan, ambil, bps, kecepatan, waktu, lencana, info, tulisAlamat } = window.Trafik(D);
    const angka = (v, desimal, satuan) => (v === null || v === undefined ? '-' : v.toLocaleString('id-ID', { minimumFractionDigits: desimal, maximumFractionDigits: desimal }) + satuan);
    const tulis = (nama, teks) => { id(nama).textContent = teks; };
    const ukuran = (b) => {
        const [s, n] = [['GB', 2 ** 30], ['MB', 2 ** 20], ['KB', 2 ** 10]].find(([, x]) => b >= x) ?? ['B', 1];
        return angka(b / n, n === 1 ? 0 : 1, ` ${s}`);
    };

    // ====== DATA ======
    let baris = [];
    let peta = new Map();
    const pasang = (isi) => {
        baris = isi.map(([n, nama, alias, ket, speed, status, rx, tx, w, admin]) => ({
            id: n, nama, alias, speed, status, rx, tx, admin, waktu: w,
            cari: `${nama} ${alias} ${ket}`.toLowerCase(),
            util: speed > 0 && (rx !== null || tx !== null) ? Math.max(rx, tx) / (speed * 1e6) * 100 : null,
        }));
        peta = new Map(baris.map((b) => [b.id, b]));
    };
    const label = (b) => b.nama + (b.alias ? ` (${b.alias})` : '');
    // Dari alamat halaman; kalau tidak ada, interface dengan traffic terbesar.
    const terbesar = () => baris.reduce((a, b) => (!a || (b.rx ?? 0) + (b.tx ?? 0) > (a.rx ?? 0) + (a.tx ?? 0) ? b : a), null)?.id ?? 0;
    pasang(D.baris);
    let pilih = peta.has(D.pilih) ? D.pilih : terbesar();
    const device = () => D.perangkat.find((d) => d.id === D.device);

    // ====== KARTU, DEVICE TERPILIH & KPI ======
    const gambarDevice = () => {
        const jumlah = (s) => D.perangkat.filter((d) => d.status === s).length;
        const [up, down] = [jumlah('Up'), jumlah('Down')];
        Object.entries({ total: D.perangkat.length, up, down, lain: D.perangkat.length - up - down }).forEach(([k, v]) => tulis(`angka-${k}`, v));
        const d = device();
        if (!d) {
            return;
        }
        tulis('dev-nama', d.nama);
        id('dev-status').innerHTML = lencana(d.status);
        tulis('dev-info', [d.ip, [d.vendor, d.model].filter(Boolean).join(' '), d.grup, d.lokasi].filter(Boolean).join(' / '));
        tulis('dev-uptime', d.uptime ?? '-');
        tulis('dev-poll', waktu(d.poll));
        tulis('dev-interval', kata(':n detik', { n: d.interval }));
    };

    const meter = (k, v) => {
        tulis(`kpi-${k}`, angka(v, 1, '%'));
        Object.assign(id(`meter-${k}`).style, { width: `${Math.min(100, v ?? 0)}%`, background: v >= 85 ? '#ef4444' : v >= 60 ? '#f59e0b' : '#22c55e' });
    };
    /** X = hasil per detik; kosong = nilai polling terakhir. */
    const gambarKpi = (X) => {
        const d = device();
        if (!d) {
            return;
        }
        const m = X?.metrik;
        const sumber = (m ? X.sumber : d.sumber) === 'snmp' ? kata('Waktu respon SNMP') : 'ICMP ping';
        const loss = m ? m.loss : d.loss;
        tulis('kpi-latency', angka(m ? m.nilai[0] : d.latency, 2, ' ms'));
        tulis('kpi-loss', angka(loss, m ? 2 : 0, '%'));
        id('kpi-loss').classList.toggle('is-merah', loss > 0);
        tulis('ket-latency', sumber + (m ? ` · ${kata('per detik')}` : ''));
        tulis('ket-loss', sumber + (m ? ` · ${kata('rata-rata :r', { r: D.rentang[rentang].toLowerCase() })}` : ''));
        // Sampel tanpa CPU/RAM: nilai polling tetap tampil.
        meter('cpu', m?.nilai[2] ?? d.cpu);
        meter('mem', m?.nilai[3] ?? d.mem);
        tulis('ket-mem', d.mem_byte ? d.mem_byte.map(ukuran).join(' / ') : d.cpu === null && d.mem === null ? kata('SNMP tidak mengirim data CPU/RAM') : '');
    };

    // ====== LIVE TRAFFIC ======
    const G = window.NmsGrafik;
    const grafik = G.buat(id('grafik-trafik'), [], [
        { label: 'RX / Download', borderColor: G.WARNA.rx },
        { label: 'TX / Upload', borderColor: G.WARNA.tx },
    ], bps, { maks: 1000, satuan: 'bps', total: true });
    const LEBAR = { '5m': 300, '10m': 600 }; // rentang per detik: lebar jendela
    const KUNCI_RENTANG = 'nms.live.mode';
    let rentang = simpanan('localStorage', KUNCI_RENTANG);
    rentang = LEBAR[rentang] ? rentang : '1h';

    const memuat = (ya) => {
        id('panel-grafik').classList.toggle('is-muat', ya);
        id('grafik-muat').hidden = !ya;
    };
    const gambarGrafik = (perDetik, judul, rx, tx, down) => {
        memuat(false);
        G.modeDetik(grafik, perDetik);
        G.isi(grafik, judul, [rx, tx], down);
        id('grafik-kosong').hidden = [...rx, ...down].some((v) => v !== null);
        tulis('grafik-kosong', kata('Menunggu sampel traffic interface ini (:r terakhir).', { r: D.rentang[rentang].toLowerCase() }));
    };
    const kosongkanGrafik = () => gambarGrafik(false, [], [], [], []);
    const gambarKini = (rx, tx, jam) => {
        const b = peta.get(pilih);
        tulis('kini-rx', bps(rx));
        tulis('kini-tx', bps(tx));
        tulis('kini-util', angka(b?.speed > 0 && rx !== null ? Math.max(rx, tx) / (b.speed * 1e6) * 100 : null, 1, '%'));
        tulis('kini-waktu', jam);
    };

    const detik = window.TrafikDetik({
        lokal,
        kata,
        url: (sejak, lama) => `${D.alamat.detik}?interface=${pilih}&sejak=${sejak}${lama ? `&lama=${lama}` : ''}`,
        jendela: () => LEBAR[rentang] ?? 600,
        terima: (X) => {
            gambarGrafik(true, X.label, X.rx, X.tx, X.rx.map((v) => (v === null ? null : 0)));
            gambarKpi(X);
            if (X.kini) {
                gambarKini(X.kini.rx, X.kini.tx, X.kini.waktu);
            }
        },
        gagal: () => detik.data() || kosongkanGrafik(),
        status: (teks, galat) => {
            id('info-detik').classList.toggle('is-galat', galat);
            id('info-detik').lastElementChild.textContent = teks;
        },
    });

    let isiPilihan = null;
    const gambarLive = () => {
        const isi = baris.map((b) => `<option value="${b.id}">${aman(label(b))}</option>`).join('') || `<option value="">${kata('Belum ada interface')}</option>`;
        if (isi !== isiPilihan) {
            id('pilih-interface').innerHTML = isi;
            isiPilihan = isi;
        }
        id('pilih-interface').disabled = !baris.length;
        id('pilih-interface').value = pilih || '';
        const b = peta.get(pilih);
        tulis('if-nama', b ? `· ${label(b)}` : '');
        tulis('sub-util', `Speed ${b ? kecepatan(b.speed) : '-'}`);
        tulis('sub-waktu', kata(!LEBAR[rentang] ? 'Sesuai polling interval device' : lokal ? 'Diperbarui tiap detik' : 'Data per detik, diperbarui tiap 10 detik'));
        if (!detik.data()?.kini) {
            gambarKini(b?.rx ?? null, b?.tx ?? null, waktu(b?.waktu)); // nilai per detik tidak ditimpa nilai polling
        }
    };

    let nomorMuat = 0;
    /** diam = penyegaran otomatis, tanpa tanda "Memuat data...". */
    const muatGrafik = async (diam = false) => {
        const perDetik = Boolean(LEBAR[rentang]);
        if (perDetik && diam) {
            return; // sudah diperbarui sendiri
        }
        const nomor = ++nomorMuat;
        detik.mati();
        id('info-detik').hidden = !perDetik;
        gambarKpi();
        gambarLive();
        memuat(!diam);
        if (perDetik) {
            id('info-detik').classList.remove('is-galat');
            id('info-detik').lastElementChild.textContent = kata('Mengambil data per detik...');
            detik.mulai();
            return;
        }
        if (!pilih) {
            kosongkanGrafik();
            return;
        }
        try {
            const r = await ambil(`${D.alamat.grafik.replace('/0/', `/${pilih}/`)}?rentang=1h&live=1`);
            if (nomor === nomorMuat) {
                gambarGrafik(false, r.label, r.rx, r.tx, r.down);
            }
        } catch {
            // Grafik interface sebelumnya dikosongkan supaya tidak dikira milik interface yang baru dipilih.
            if (nomor === nomorMuat && !diam) {
                kosongkanGrafik();
                info(kata('Gagal'), kata('Data grafik gagal dimuat.'));
            }
        }
    };

    const tandaiRentang = () => document.querySelectorAll('[data-rentang]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.rentang === rentang));
    const gantiRentang = (baru) => {
        const lama = rentang;
        rentang = baru;
        simpanan('localStorage', KUNCI_RENTANG, baru);
        tandaiRentang();
        // 5 <-> 10 Menit: data yang sudah terkumpul dipakai lagi.
        if (LEBAR[lama] && LEBAR[baru] && detik.data()) {
            detik.susunUlang();
        } else {
            muatGrafik();
        }
    };
    const tampilkan = (n) => {
        pilih = n;
        tulisAlamat(D.device, pilih);
        gambarInterface();
        muatGrafik();
    };

    // ====== DAFTAR INTERFACE ======
    let hal = 0;
    const bawahan = (a, b) => `<b>${aman(a)}</b>${b ? `<small title="${aman(b)}">${aman(b)}</small>` : ''}`;
    const kosong = (kolom, teks) => `<tr><td class="kosong" colspan="${kolom}">${kata(teks)}</td></tr>`;
    function gambarInterface() {
        const [cari, status, per] = [id('cari-interface').value.trim().toLowerCase(), id('saring-status').value, Number(id('per').value)];
        const isi = baris.filter((b) => (!status || b.status === status) && b.cari.includes(cari));
        const jumlahHal = Math.max(1, Math.ceil(isi.length / per));
        hal = Math.max(0, Math.min(hal, jumlahHal - 1));
        const mulai = hal * per;
        const tampak = isi.slice(mulai, mulai + per);
        const fokus = document.activeElement?.dataset?.live;

        tulis('if-jumlah', kata(':n interface', { n: baris.length }) + (isi.length < baris.length ? `, ${kata(':n cocok dengan filter', { n: isi.length })}` : ''));
        id('tabel-interface').tBodies[0].innerHTML = tampak.map((b, n) => `<tr${b.id === pilih ? ' class="is-aktif"' : ''}>
            <td>${mulai + n + 1}</td>
            <td><span class="rak-aksi"><button type="button" data-aksi="lihat" data-live="${b.id}" title="${kata('Tampilkan di Live Traffic')}">${ikon('grafik-garis')} Live</button>${D.alamat.sensor
                ? `<a data-aksi="ubah" href="${D.alamat.sensor.replace(/\/0$/, `/${b.id}`)}?tab=24h" title="${kata('History traffic 24 jam')}">${ikon('riwayat')} History</a>` : ''}</span></td>
            <td>${bawahan(b.nama, b.alias)}</td><td>${kecepatan(b.speed)}</td><td>${b.admin}</td><td>${lencana(b.status)}</td><td>${bps(b.rx)}</td><td>${bps(b.tx)}</td>
            <td>${b.util === null ? '-' : `<span class="tr-bar"><i style="width:${Math.min(100, b.util)}%"></i></span>${angka(b.util, 1, '%')}`}</td><td>${waktu(b.waktu)}</td></tr>`).join('')
            || kosong(10, baris.length ? 'Tidak ada interface yang cocok dengan filter.' : 'Belum ada data interface. Traffic mulai terhitung dari polling kedua.');
        tulis('info', kata('Menampilkan :a - :b dari :n interface', { a: tampak.length ? mulai + 1 : 0, b: mulai + tampak.length, n: isi.length }));
        id('nomor-halaman').innerHTML = `<button type="button" data-hal="-1"${hal ? '' : ' disabled'}>‹ Prev</button><span>${kata('Halaman :a / :b', { a: hal + 1, b: jumlahHal })}</span>`
            + `<button type="button" data-hal="1"${hal < jumlahHal - 1 ? '' : ' disabled'}>Next ›</button>`;
        if (fokus) {
            id('tabel-interface').querySelector(`[data-live="${fokus}"]`)?.focus({ preventScroll: true });
        }
    }
    const saring = () => {
        hal = 0;
        gambarInterface();
    };
    const KUNCI_LIPAT = 'nms.ifHidden';
    const lipat = (ya) => {
        id('isi-interface').hidden = ya;
        const b = id('lipat-interface');
        b.setAttribute('aria-expanded', !ya);
        b.innerHTML = `${ikon(ya ? 'mata' : 'mata-tutup')} <span>${kata(ya ? 'Tampilkan Interface List' : 'Sembunyikan Interface List')}</span>`;
        simpanan('localStorage', KUNCI_LIPAT, ya ? '1' : '0');
    };

    // ====== SEMUA DEVICE ======
    const gambarSemua = () => {
        const cari = id('cari-device').value.trim().toLowerCase();
        id('tabel-device').tBodies[0].innerHTML = D.perangkat.filter((d) => [d.nama, d.ip, d.vendor, d.model, d.grup, d.lokasi].join(' ').toLowerCase().includes(cari)).map((d, n) => `<tr${d.id === D.device ? ' class="is-aktif"' : ''}>
            <td>${n + 1}</td><td>${bawahan(d.nama, `${d.ip} · ${d.vendor}`)}</td><td>${bawahan(d.grup, d.lokasi)}</td><td>${lencana(d.status)}</td>
            <td>${angka(d.latency, 2, ' ms')}</td><td${d.loss > 0 ? ' class="is-merah"' : ''}>${angka(d.loss, 0, '%')}</td><td>${angka(d.cpu, 1, '%')}</td><td>${angka(d.mem, 1, '%')}</td>
            <td>${aman(d.uptime ?? '-')}</td><td>${waktu(d.poll)}</td><td><span class="rak-aksi"><a data-aksi="lihat" href="${D.alamat.device}?device=${d.id}">${ikon('mata')} Detail</a></span></td></tr>`).join('')
            || kosong(11, 'Tidak ada device yang cocok.');
    };

    // ====== PEMBARUAN OTOMATIS ======
    let sibuk = null;
    const cek = () => (sibuk ??= (async () => {
        try {
            const r = await ambil(`${D.alamat.data}?versi=${D.versi}`);
            const sekarang = new Date().toLocaleTimeString('id-ID', { timeZone: 'Asia/Jakarta' });
            const sampelLama = peta.get(pilih)?.waktu;
            D.perangkat = r.perangkat;
            D.versi = r.versi;
            tulis('jam', sekarang);
            tulis('info-cek', kata('Terakhir dicek :t.', { t: sekarang }));
            gambarDevice();
            gambarSemua();
            gambarKpi(detik.data());
            if (!r.baris) {
                return;
            }
            const lama = pilih;
            pasang(r.baris);
            pilih = peta.has(pilih) ? pilih : terbesar();
            if (pilih !== lama) {
                tampilkan(pilih);
                return;
            }
            gambarInterface();
            gambarLive();
            if (peta.get(pilih)?.waktu !== sampelLama) {
                muatGrafik(true);
            }
        } finally {
            sibuk = null;
        }
    })());

    // ====== TOMBOL ======
    id('poll').addEventListener('click', async (e) => {
        const b = e.currentTarget;
        b.disabled = true;
        b.lastElementChild.textContent = kata('Polling...');
        try {
            const r = await ambil(D.alamat.poll, { method: 'POST' });
            if (!r.ok) {
                info(kata('Gagal'), r.pesan);
            }
            await sibuk?.catch(() => {}); // permintaan yang sudah berjalan bisa berisi data sebelum polling ini
            await cek();
        } catch {
            info(kata('Gagal'), kata('Polling gagal, coba lagi.'));
        }
        b.disabled = false;
        b.lastElementChild.textContent = kata('Poll Sekarang');
    });
    document.addEventListener('click', (e) => {
        const x = e.target.closest('button')?.dataset;
        if (x?.live) {
            tampilkan(Number(x.live));
            id('panel-grafik').scrollIntoView({ behavior: halus(), block: 'start' });
        } else if (x?.rentang && x.rentang !== rentang) {
            gantiRentang(x.rentang);
        } else if (x?.hal) {
            hal += Number(x.hal);
            gambarInterface();
        }
    });
    id('pilih-interface').addEventListener('change', (e) => tampilkan(Number(e.target.value)));
    id('cari-interface').addEventListener('input', saring);
    ['saring-status', 'per'].forEach((n) => id(n).addEventListener('change', saring));
    id('reset').addEventListener('click', () => {
        Object.entries({ 'cari-interface': '', 'saring-status': '', per: '25' }).forEach(([n, v]) => { id(n).value = v; });
        saring();
    });
    id('cari-device').addEventListener('input', gambarSemua);
    id('lipat-interface').addEventListener('click', () => lipat(!id('isi-interface').hidden));

    // Fullscreen: isi halaman saja (tanpa sidebar & header), cocok untuk layar NOC.
    const [halaman, penuh] = [id('nms'), id('penuh')];
    penuh.hidden = !halaman.requestFullscreen;
    penuh.addEventListener('click', () => {
        (document.fullscreenElement ? document.exitFullscreen() : halaman.requestFullscreen()).catch(() => info(kata('Gagal'), kata('Browser tidak dapat mengaktifkan fullscreen.')));
    });
    document.addEventListener('fullscreenchange', () => {
        const aktif = document.fullscreenElement === halaman;
        penuh.innerHTML = `${ikon(aktif ? 'layar-kecil' : 'layar-penuh')} <span>${aktif ? kata('Keluar Fullscreen') : 'Fullscreen'}</span>`;
    });

    // ====== AWAL ======
    lipat(simpanan('localStorage', KUNCI_LIPAT) === '1');
    tandaiRentang();
    tulisAlamat(D.device, pilih);
    gambarDevice();
    gambarInterface();
    gambarSemua();
    muatGrafik();
    cek().catch(() => {});
    setInterval(() => document.hidden || id('poll').disabled || cek().catch(() => {}), lokal ? 15000 : 60000);
})();
