// Analisis Trafik: kartu ringkasan, grafik RX/TX satu interface, dan tabel semua interface device yang dipilih.
(() => {
    const D = JSON.parse(document.getElementById('data-trafik').textContent);
    const { id, kata, aman, ikon, lokal, halus, simpanan, ambil, bps, kecepatan, waktu, lencana, info, tulisAlamat: alamat } = window.Trafik(D);
    const banding = new Intl.Collator('id-ID', { numeric: true, sensitivity: 'base' });
    const satu = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

    // ====== DATA ======
    let baris = [];
    let peta = new Map();
    const pasang = (isi) => {
        baris = isi.map(([n, nama, alias, ket, speed, status, rx, tx, w]) => ({
            id: n, nama, alias, ket, speed, status, rx, tx, waktu: w,
            util: speed > 0 && (rx !== null || tx !== null) ? Math.round(Math.max(rx, tx) / (speed * 1e6) * 1000) / 10 : null,
        }));
        peta = new Map(baris.map((b) => [b.id, b]));
    };
    const label = (b) => b.nama + (b.alias ? ` (${b.alias})` : '');
    pasang(D.baris);
    // Dari alamat halaman; kalau tidak ada, interface dengan traffic terbesar.
    const terbesar = () => baris.reduce((a, b) => (!a || (b.rx ?? 0) + (b.tx ?? 0) > (a.rx ?? 0) + (a.tx ?? 0) ? b : a), null)?.id ?? 0;
    let pilih = peta.has(D.pilih) ? D.pilih : terbesar();

    const tulisAlamat = () => alamat(D.device.id, pilih);

    // ====== KARTU & PILIHAN INTERFACE ======
    const gambarKartu = () => {
        const up = baris.filter((b) => b.status === 'Up');
        const jumlah = (k) => bps(up.reduce((n, b) => n + (b[k] ?? 0), 0));
        Object.entries({ total: baris.length, up: up.length, down: baris.filter((b) => b.status === 'Down').length, rx: jumlah('rx'), tx: jumlah('tx') })
            .forEach(([k, v]) => { id(`angka-${k}`).textContent = v; });
        id('belum').hidden = baris.length > 0;
    };
    let isiPilihan = null;
    const gambarPilihan = () => {
        const isi = baris.map((b) => `<option value="${b.id}">${aman(label(b))}</option>`).join('') || `<option value="">${kata('Belum ada interface')}</option>`;
        if (isi !== isiPilihan) {
            id('pilih-interface').innerHTML = isi;
            isiPilihan = isi;
        }
        id('pilih-interface').disabled = !baris.length;
        id('pilih-interface').value = pilih || '';
    };

    // ====== GRAFIK ======
    const G = window.NmsGrafik;
    const grafik = G.buat(id('grafik-trafik'), [], [
        { label: 'RX / Download', borderColor: G.WARNA.rx },
        { label: 'TX / Upload', borderColor: G.WARNA.tx },
    ], bps, { maks: 1000, satuan: 'bps', total: true });
    const LEBAR = { '5m': 300, '10m': 600 }; // rentang per detik: lebar jendela
    const KUNCI_RENTANG = 'trafik.rentang';
    let rentang = simpanan('localStorage', KUNCI_RENTANG);
    rentang = Object.hasOwn(D.rentang, rentang) ? rentang : '1h';

    const memuat = (ya) => {
        id('panel-grafik').classList.toggle('is-muat', ya);
        id('grafik-muat').hidden = !ya;
    };
    const gambarGrafik = (perDetik, judul, rx, tx, down, r) => {
        memuat(false);
        G.modeDetik(grafik, perDetik);
        G.isi(grafik, judul, [rx, tx], down);
        id('grafik-kosong').hidden = [...rx, ...down].some((v) => v !== null);
        Object.entries({ 'rata-rx': r?.rx_avg, 'rata-tx': r?.tx_avg, 'maks-rx': r?.rx_max, 'maks-tx': r?.tx_max }).forEach(([k, v]) => { id(k).textContent = bps(v); });
        document.querySelectorAll('[data-lama]').forEach((e) => { e.textContent = kata(':r terakhir (:n sampel)', { r: D.rentang[rentang], n: r?.sampel ?? 0 }); });
    };
    const kosongkanGrafik = () => gambarGrafik(false, [], [], [], [], null);

    const detik = window.TrafikDetik({
        lokal,
        kata,
        url: (sejak, lama) => `${D.alamat.detik.replace('/0/', `/${pilih}/`)}?sejak=${sejak}${lama ? `&lama=${lama}` : ''}`,
        jendela: () => LEBAR[rentang] ?? 600,
        terima: ({ label: judul, rx, tx, kini, ringkas: r }) => {
            // Detik yang punya sampel = perangkat membalas.
            gambarGrafik(true, judul, rx, tx, rx.map((v) => (v === null ? null : 0)), { sampel: r.rx.n, rx_avg: r.rx.rata, tx_avg: r.tx.rata, rx_max: r.rx.maks, tx_max: r.tx.maks });
            if (kini) {
                id('kini-rx').textContent = bps(kini.rx);
                id('kini-tx').textContent = bps(kini.tx);
                id('kini-waktu').textContent = kata('Sampel :t', { t: kini.waktu });
            }
        },
        // Grafik interface sebelumnya dikosongkan supaya tidak dikira milik interface yang baru dipilih.
        gagal: () => detik.data() || kosongkanGrafik(),
        status: (teks, galat) => {
            id('info-detik').classList.toggle('is-galat', galat);
            id('info-detik').lastElementChild.textContent = teks;
        },
    });

    const gambarInfo = () => {
        const b = peta.get(pilih);
        id('if-nama').textContent = b ? label(b) : kata('Belum ada interface');
        id('if-info').textContent = b ? [D.device.nama, D.device.ip, `Speed ${kecepatan(b.speed)}`, b.ket].filter(Boolean).join(' / ') : '';
        id('if-status').innerHTML = b ? lencana(b.status) : '';
        if (detik.data()?.kini) {
            return; // nilai per detik tidak ditimpa nilai polling
        }
        id('kini-rx').textContent = bps(b?.rx);
        id('kini-tx').textContent = bps(b?.tx);
        id('kini-waktu').textContent = b?.waktu ? kata('Sampel :t', { t: waktu(b.waktu) }) : kata('Belum ada sampel');
    };

    let nomorMuat = 0;
    /** diam = penyegaran otomatis, tanpa tanda "Memuat data...". */
    const muatGrafik = async (diam = false) => {
        const perDetik = Boolean(LEBAR[rentang]);
        if (perDetik && diam) {
            return; // sudah diperbarui sendiri
        }
        const nomor = ++nomorMuat;
        id('info-detik').hidden = !perDetik || !pilih;
        detik.mati();
        gambarInfo();
        if (!pilih) {
            kosongkanGrafik();
            return;
        }
        memuat(!diam);
        if (perDetik) {
            id('info-detik').classList.remove('is-galat');
            id('info-detik').lastElementChild.textContent = kata('Mengambil data per detik...');
            detik.mulai();
            return;
        }
        try {
            const r = await ambil(`${D.alamat.grafik.replace('/0/', `/${pilih}/`)}?rentang=${rentang}`);
            if (nomor === nomorMuat) {
                gambarGrafik(false, r.label, r.rx, r.tx, r.down, r.ringkas);
            }
        } catch {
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
    const tampilkan = (n, gulir = false) => {
        pilih = n;
        gambarPilihan();
        tulisAlamat();
        id('gulir').querySelectorAll('tbody tr').forEach((tr) => tr.classList.toggle('is-aktif', Number(tr.dataset.id) === n));
        muatGrafik();
        if (gulir) {
            id('panel-grafik').scrollIntoView({ behavior: halus(), block: 'start' });
        }
    };

    // ====== TABEL ======
    const bawahan = (a, b) => `<b>${aman(a)}</b>${b ? `<small title="${aman(b)}">${aman(b)}</small>` : ''}`;
    const persen = (v) => `${satu.format(v)}%`;
    // [judul, teks(b) untuk cari & ekspor, html(b, nomor), nilai(b) untuk urut]. Tanpa teks = tidak bisa diurutkan.
    const KOLOM = [
        ['No', null, (b, n) => n],
        ['Aksi', null, (b) => `<span class="rak-aksi"><button type="button" data-aksi="lihat" data-grafik="${b.id}" title="${kata('Tampilkan grafik')}">${ikon('grafik-garis')} ${kata('Grafik')}</button></span>`],
        ['Device', () => `${D.device.nama} (${D.device.ip})`, () => bawahan(D.device.nama, D.device.ip)],
        ['Interface', label, (b) => bawahan(b.nama, b.alias)],
        ['Speed', (b) => kecepatan(b.speed), null, (b) => b.speed],
        ['Status', (b) => b.status, (b) => lencana(b.status)],
        ['RX / Download', (b) => bps(b.rx), null, (b) => b.rx ?? -1],
        ['TX / Upload', (b) => bps(b.tx), null, (b) => b.tx ?? -1],
        ['Utilisasi', (b) => (b.util === null ? '-' : persen(b.util)), (b) => (b.util === null ? '-' : `<span class="tr-bar"><i style="width:${Math.min(100, b.util)}%"></i></span>${persen(b.util)}`), (b) => b.util ?? -1],
        ['Update Terakhir', (b) => waktu(b.waktu), null, (b) => b.waktu ?? ''],
    ];
    const KUNCI_TABEL = 'trafik.tabel';
    const S = { hal: 0, urut: null, arah: 1 };

    const cocok = () => {
        const cari = id('cari').value.toLowerCase().split(/\s+/).filter(Boolean);
        const [status, ada] = [id('saring-status').value, id('ada-trafik').checked];
        const teksCari = (b) => (b.cari ??= KOLOM.filter((k) => k[1]).map((k) => k[1](b)).join(' ').toLowerCase());
        const hasil = baris.filter((b) => (!status || b.status === status) && (!ada || b.rx > 0 || b.tx > 0) && cari.every((k) => teksCari(b).includes(k)));
        if (S.urut !== null) {
            const nilai = KOLOM[S.urut][3] ?? KOLOM[S.urut][1];
            hasil.sort((a, b) => {
                const [x, y] = [nilai(a), nilai(b)];
                return S.arah * (typeof x === 'number' ? x - y : banding.compare(x, y));
            });
        }
        return hasil;
    };

    // Lebih dari 10 baris = tabelnya digulung di dalam kotak, judul kolom tetap terlihat.
    const batasiTinggi = () => {
        const kotak = id('gulir');
        const tr = kotak.querySelectorAll('tbody tr');
        const gulung = kotak.scrollTop;
        kotak.style.maxHeight = '';
        if (tr.length > 10) {
            kotak.style.maxHeight = `${Math.ceil(tr[9].getBoundingClientRect().bottom - kotak.querySelector('thead').getBoundingClientRect().top + kotak.offsetHeight - kotak.clientHeight)}px`;
            kotak.scrollTop = gulung;
        }
    };

    const gambarTabel = () => {
        const t = id('gulir').firstElementChild;
        const fokus = document.activeElement?.dataset?.grafik;
        const gulung = id('gulir').scrollTop;
        const isi = cocok();
        const per = Number(id('per').value) || Math.max(1, isi.length);
        const jumlahHal = Math.max(1, Math.ceil(isi.length / per));
        S.hal = Math.min(S.hal, jumlahHal - 1);
        const mulai = S.hal * per;
        const tampak = isi.slice(mulai, mulai + per);

        t.tHead.rows[0].innerHTML = KOLOM.map(([judul, teks], n) => (teks
            ? `<th scope="col"${S.urut === n ? ` aria-sort="${S.arah > 0 ? 'ascending' : 'descending'}"` : ''}><button type="button" data-urut="${n}">${kata(judul)} ${ikon('bawah')}</button></th>`
            : `<th scope="col">${kata(judul)}</th>`)).join('');
        t.tBodies[0].innerHTML = tampak.map((b, n) => `<tr data-id="${b.id}"${b.id === pilih ? ' class="is-aktif"' : ''}>${KOLOM.map(([, teks, html]) => `<td>${html ? html(b, mulai + n + 1) : aman(teks(b))}</td>`).join('')}</tr>`).join('')
            || `<tr><td class="kosong" colspan="${KOLOM.length}">${kata(baris.length ? 'Tidak ada interface yang cocok dengan pencarian' : 'Data interface belum tersedia')}</td></tr>`;

        id('info').textContent = kata('Menampilkan :a - :b dari :n interface', { a: tampak.length ? mulai + 1 : 0, b: mulai + tampak.length, n: isi.length })
            + (isi.length < baris.length ? ` ${kata('(disaring dari :n interface)', { n: baris.length })}` : '');
        // Halaman pertama, terakhir, dan sekitar yang sedang dibuka: 1 … 4 5 6 … 12
        const nomor = [...Array(jumlahHal).keys()].filter((i) => jumlahHal <= 7 || i === 0 || i === jumlahHal - 1 || Math.abs(i - S.hal) <= 1);
        id('nomor-halaman').innerHTML = `<button type="button" data-hal="${S.hal - 1}"${S.hal ? '' : ' disabled'}>${kata('Sebelumnya')}</button>`
            + nomor.map((i, n) => `${n && i - nomor[n - 1] > 1 ? '<span>…</span>' : ''}<button type="button" data-hal="${i}"${i === S.hal ? ' aria-current="page"' : ''}>${i + 1}</button>`).join('')
            + `<button type="button" data-hal="${S.hal + 1}"${S.hal < jumlahHal - 1 ? '' : ' disabled'}>${kata('Selanjutnya')}</button>`;
        document.querySelectorAll('[data-status]').forEach((k) => k.setAttribute('aria-pressed', k.dataset.status === id('saring-status').value));
        batasiTinggi();
        id('gulir').scrollTop = gulung;
        if (fokus) {
            id('gulir').querySelector(`[data-grafik="${fokus}"]`)?.focus({ preventScroll: true });
        }
        simpanan('sessionStorage', KUNCI_TABEL, JSON.stringify({ ...S, device: D.device.id, per: id('per').value, cari: id('cari').value, status: id('saring-status').value, ada: id('ada-trafik').checked }));
    };
    const saring = () => {
        S.hal = 0;
        id('gulir').scrollTop = 0;
        gambarTabel();
    };

    // ====== PEMBARUAN OTOMATIS ======
    let sibuk = null;
    /** true = ada hasil polling baru. */
    const cek = () => (sibuk ??= (async () => {
        try {
            const r = await ambil(`${D.alamat.data}?versi=${D.versi}`);
            id('info-cek').textContent = kata('Terakhir dicek :t.', { t: new Date().toLocaleTimeString('id-ID') });
            if (r.sama) {
                return false;
            }
            D.versi = r.versi;
            const [lama, sebelum] = [pilih, peta.get(pilih)?.waktu];
            pasang(r.baris);
            pilih = peta.has(pilih) ? pilih : terbesar();
            gambarKartu();
            gambarPilihan();
            gambarTabel();
            if (pilih !== lama) {
                tampilkan(pilih);
            } else {
                gambarInfo();
                if (peta.get(pilih)?.waktu !== sebelum) {
                    muatGrafik(true);
                }
            }
            return true;
        } finally {
            sibuk = null;
        }
    })());

    id('poll').addEventListener('click', async (e) => {
        const b = e.currentTarget;
        b.disabled = true;
        b.lastElementChild.textContent = kata('Polling...');
        try {
            const r = await ambil(D.alamat.poll, { method: 'POST' });
            if (!r.ok) {
                info(kata('Gagal'), r.pesan);
            }
            // Sinkron berjalan di belakang layar: ditunggu sampai data barunya masuk, paling lama satu menit.
            const batas = Date.now() + 60000;
            while (!(await cek()) && r.ok && Date.now() < batas) {
                await new Promise((lanjut) => { setTimeout(lanjut, lokal ? 3000 : 6000); });
            }
        } catch {
            info(kata('Gagal'), kata('Polling gagal, coba lagi.'));
        }
        b.disabled = false;
        b.lastElementChild.textContent = kata('Poll Sekarang');
    });

    // ====== EKSPOR: baris yang sedang tersaring, tanpa kolom Aksi ======
    const ekspor = async (cara) => {
        const kolom = KOLOM.filter(([j]) => j !== 'Aksi');
        const isi = cocok().map((b, n) => kolom.map(([, teks]) => (teks ? teks(b) : String(n + 1))));
        if (!isi.length) {
            return info(kata('Data Kosong'), kata('Tidak ada data yang bisa diexport.'));
        }
        const semua = [kolom.map(([j]) => kata(j)), ...isi];
        const nama = 'Data Traffic Monitoring';
        const E = window.Ekspor;
        if (cara === 'pdf') {
            return E.cetak(nama, semua);
        }
        if (cara !== 'salin') {
            return E.unduh(`${nama}.${cara}`, E[cara](semua));
        }
        try {
            await navigator.clipboard.writeText(semua.map((b) => b.join('\t')).join('\n'));
            return info(kata('Data disalin'), kata(':n baris disalin.', { n: isi.length }));
        } catch {
            return info(kata('Gagal'), kata('Data gagal disalin.'));
        }
    };

    // ====== TOMBOL ======
    document.addEventListener('click', (e) => {
        document.querySelectorAll('.rak-ekspor[open]').forEach((x) => x.contains(e.target) || x.removeAttribute('open'));
        const b = e.target.closest('button');
        const x = b?.dataset;
        if (!x) {
            return;
        }
        if (x.grafik) {
            tampilkan(Number(x.grafik), true);
        } else if (x.rentang) {
            gantiRentang(x.rentang);
        } else if ('status' in x) {
            id('saring-status').value = x.status;
            saring();
            id('panel-tabel').scrollIntoView({ behavior: halus(), block: 'start' });
        } else if (x.ekspor) {
            b.closest('details').removeAttribute('open');
            ekspor(x.ekspor);
        } else if (x.hal) {
            S.hal = Number(x.hal);
            id('gulir').scrollTop = 0;
            gambarTabel();
            id('nomor-halaman').querySelector('[aria-current]').focus({ preventScroll: true });
        } else if (x.urut) {
            S.arah = S.urut === Number(x.urut) ? -S.arah : 1;
            S.urut = Number(x.urut);
            saring();
            id('gulir').querySelector(`[data-urut="${x.urut}"]`).focus({ preventScroll: true });
        }
    });
    id('cari').addEventListener('input', saring);
    ['per', 'saring-status', 'ada-trafik'].forEach((n) => id(n).addEventListener('change', saring));
    id('reset').addEventListener('click', () => {
        id('cari').value = '';
        id('saring-status').value = '';
        id('ada-trafik').checked = false;
        S.urut = null;
        saring();
    });
    id('pilih-interface').addEventListener('change', (e) => tampilkan(Number(e.target.value)));
    addEventListener('resize', batasiTinggi);
    document.fonts?.ready.then(batasiTinggi);

    // ====== AWAL: tampilan tabel terakhir diingat selama tab browser masih dibuka ======
    const ingat = JSON.parse(simpanan('sessionStorage', KUNCI_TABEL) ?? '{}');
    id('per').value = ingat.per ?? '10';
    id('saring-status').value = ingat.status ?? '';
    id('ada-trafik').checked = Boolean(ingat.ada);
    S.urut = KOLOM[ingat.urut]?.[1] ? ingat.urut : null;
    S.arah = ingat.arah === -1 ? -1 : 1;
    // Pencarian & halaman milik device lain tidak dibawa.
    const sama = ingat.device === D.device.id;
    id('cari').value = (sama && ingat.cari) || '';
    S.hal = (sama && ingat.hal) || 0;

    tandaiRentang();
    tulisAlamat();
    gambarKartu();
    gambarPilihan();
    gambarTabel();
    muatGrafik();
    setInterval(() => document.hidden || id('poll').disabled || cek().catch(() => {}), lokal ? 15000 : 60000);
})();
