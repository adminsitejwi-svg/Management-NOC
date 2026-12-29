// Halaman satu PT: pohon judul di kiri; sub judul, device, dan sensornya di kanan.
(() => {
    const { id, data, kata, bahasa, aman, ikon, lencana, alamatDevice, ambil, device, pendengar, mulaiCek, tabel, ringkasan, ekspor } = Pantau;
    const angka = (n) => n.toLocaleString(bahasa);

    // Ikon device: kotak 15 x 8 piksel dengan satu titik merah dan dua abu-abu, sama dengan dev.jwi.id.
    const IKON_DEVICE = '<svg class="ikon-judul" viewBox="0 0 15 15" aria-hidden="true">'
        + '<path fill="#fff" stroke="currentColor" d="M.5 4.5h14v7H.5z"/>'
        + '<path fill="#f0bdd3" d="M2 6h4v4H2z"/><path fill="#e07ba3" d="M3 6h2v4H3zM2 7h4v2H2z"/><path fill="#b02c5e" d="M3 7h2v2H3z"/>'
        + '<path fill="#c6c9cb" d="M7 6h5v4H7z"/><path fill="#6e7374" d="M7 7h1v2H7zM10 7h2v2h-2z"/></svg>';

    const { judul, pilihan, judulAktif, anakDari, termasuk, isiJudul, kartuJudul, pilih, hitung, mulai } = PohonJudul({
        jenis: 'device',
        akar: data.namaPt,
        ikonIsi: IKON_DEVICE,
        label: (d) => [d.hostname, d.ip],
        tampil,
        teks: {
            tambah: 'Tambah Device', jumlah: ':n device', kosong: 'Belum ada device di sini.', pilih: 'Pilih minimal satu device.',
            tanpaJudul: 'Belum ada judul. Buat judul dulu, lalu sub judul dan device bisa ditambahkan di dalamnya.',
        },
    });

    // ===== Panel kanan =====
    // Biasa: sub judul + device yang langsung berada di judul terpilih. Saat mencari atau memakai kartu angka:
    // semua device di bawahnya, termasuk yang ada di sub judulnya.
    const DASAR = ['hostname', 'ip', 'vendor', 'model', 'grup', 'status', 'ms', 'uptime', 'deskripsi'];
    const LENGKAP = ['hostname', 'ip', 'jalur', 'vendor', 'model', 'grup', 'status', 'ms', 'uptime', 'deskripsi'];
    const t = tabel({ kolom: DASAR, saring: (d) => (menyeluruh() ? termasuk(d.judul, judulAktif()) : d.judul === judulAktif()), klik: (n) => pilih('device', n) });
    function menyeluruh() {
        return t.keadaan.status !== '' || id('cari').value.trim() !== '';
    }

    function tampil() {
        const nomor = pilihan.id;
        const satu = pilihan.jenis === 'device';
        id('judul-pilihan').textContent = satu ? device.get(nomor).hostname : judul.get(nomor)?.jalur ?? data.namaPt;
        id('alat-daftar').hidden = satu;
        id('panel-device').hidden = !satu;
        if (satu) {
            id('daftar-judul').innerHTML = '';
            id('wadah-tabel').hidden = true;
            gambarDevice();
            bukaSensor();
            return;
        }
        const langsung = [...device.values()].some((d) => d.judul === nomor);
        const kartu = !menyeluruh() && (anakDari(nomor).length > 0 || !langsung);
        id('daftar-judul').innerHTML = kartu ? kartuJudul(nomor) : '';
        id('wadah-tabel').hidden = !(menyeluruh() || langsung);
        t.kolom(menyeluruh() ? LENGKAP : DASAR);
        t.dariAwal();
    }

    function gambarDevice() {
        const d = device.get(pilihan.id);
        const isi = [
            ['IP Address', aman(d.ip)],
            ['Status', lencana(d.status)],
            ['Judul / Sub Judul', aman(d.jalur)],
            ['Vendor / Model', aman([d.vendor, d.model].filter(Boolean).join(' / '))],
            ['Uptime', aman(d.uptime)],
            ['Terakhir di-poll', aman(d.poll ?? kata('Belum pernah di-poll'))],
            ...(d.galat && d.status === 'Down' ? [['Pesan terakhir', aman(d.galat)]] : []),
        ];
        const baca = document.activeElement?.closest?.('#rincian-device [data-poll]');
        id('rincian-device').innerHTML = `<dl class="pantau-rinci">${isi.map(([k, v]) => `<div><dt>${kata(k)}</dt><dd>${v || '-'}</dd></div>`).join('')}</dl>
            <div class="pantau-tombol">
                <a class="tombol tombol-utama" href="${alamatDevice(d.id)}">${ikon('mata')} ${kata('Detail lengkap')}</a>
                ${d.bisaPoll ? `<button type="button" class="tombol" data-poll="${d.id}">${ikon('segar')} ${kata('Baca sekarang')}</button>` : ''}
                <a class="tombol" href="${alamatDevice(d.id, '/ubah')}">${ikon('ubah')} ${kata('Ubah')}</a>
                <button type="button" class="tombol tombol-bahaya" data-hapus-device="${d.id}" data-nama="${aman(`${d.hostname} (${d.ip})`)}">${ikon('sampah')} ${kata('Hapus')}</button>
            </div>`;
        if (baca) {
            id('rincian-device').querySelector('[data-poll]')?.focus();
        }
    }

    // ===== Tabel sensor: ping, uptime, CPU, memory, dan semua interface =====
    const TANDA = { Down: '!!', Warning: 'W', Up: '✓', Paused: 'II', Unknown: '?' };
    const TINGKAT = Object.keys(TANDA);
    const [LEBAR, DETIK] = data.bucket;
    const awal = () => ({ list: null, gagal: false, status: '', hal: 0, urut: 'pos', turun: false, titik: {}, lebar: {}, ambil: {}, tampil: [] });
    const S = { device: 0, ke: 0, sibuk: false, ...awal() };
    const pembanding = new Intl.Collator(bahasa, { numeric: true, sensitivity: 'base' });

    function bukaSensor() {
        if (S.device === pilihan.id) {
            return;
        }
        Object.assign(S, awal(), { device: pilihan.id });
        id('sensor-cari').value = '';
        id('sensor-jenis').value = '';
        gambarSensor();
        muatSensor();
    }

    async function muatSensor() {
        const nomor = S.device;
        try {
            const r = await ambil(alamatDevice(nomor, '/sensor'));
            if (nomor !== S.device) {
                return;
            }
            S.list = r.sensor.map(([jenis, n, nama, status, pesan, label, nilai, urut], i) =>
                ({ pos: i + 1, kunci: n || jenis, jenis, id: n, nama, status, pesan, label, nilai, urut, ppp: nama.startsWith('Port <') }));
            S.gagal = false;
            gambarSensor(true);
        } catch {
            if (nomor === S.device) {
                S.gagal = true;
                gambarSensor();
            }
        }
    }

    const BANDING = {
        pos: (a, b) => a.pos - b.pos,
        nama: (a, b) => pembanding.compare(a.nama, b.nama),
        status: (a, b) => TINGKAT.indexOf(a.status) - TINGKAT.indexOf(b.status) || a.pos - b.pos,
        // Hanya sesama interface yang nilainya bisa dibandingkan; sensor sistem tetap di atas.
        nilai: (a, b) => (a.jenis === 'port') - (b.jenis === 'port') || (a.jenis === 'port' ? b.urut - a.urut : a.pos - b.pos),
    };

    // dataBaru = ada hasil polling baru: status & nilai berubah, grafiknya tetap per 5 menit.
    function gambarSensor(dataBaru = false) {
        const cari = id('sensor-cari').value.toLowerCase().split(/\s+/).filter(Boolean);
        const jenis = id('sensor-jenis').value;
        const semua = S.list ?? [];
        const dasar = semua.filter((s) => (!jenis || s.ppp === (jenis === 'hanya')) && cari.every((k) => s.nama.toLowerCase().includes(k)));
        const n = Object.groupBy ? Object.groupBy(dasar, (s) => s.status) : dasar.reduce((h, s) => { (h[s.status] ??= []).push(s); return h; }, {});
        const chip = (status, nama, jumlah) => `<button type="button" data-status="${status}" aria-pressed="${S.status === status}">${status ? `<i class="tanda" data-status="${status}" aria-hidden="true">${TANDA[status]}</i>` : ''}${nama} ${angka(jumlah)}</button>`;
        const fokus = document.activeElement?.closest?.('#sensor-chip [data-status]')?.dataset.status;
        id('sensor-chip').innerHTML = chip('', kata('Semua'), dasar.length) + TINGKAT.filter((s) => n[s] || S.status === s).map((s) => chip(s, s, n[s]?.length ?? 0)).join('');
        if (fokus !== undefined) {
            id('sensor-chip').querySelector(`button[data-status="${fokus}"]`)?.focus();
        }
        id('sensor-jenis').hidden = !semua.some((s) => s.ppp);

        const banding = BANDING[S.urut];
        const list = dasar.filter((s) => !S.status || s.status === S.status).sort((a, b) => (S.turun ? banding(b, a) : banding(a, b)));
        document.querySelectorAll('#tabel-sensor [data-urut]').forEach((b) => {
            if (b.dataset.urut === S.urut) {
                b.closest('th').setAttribute('aria-sort', S.turun ? 'descending' : 'ascending');
            } else {
                b.closest('th').removeAttribute('aria-sort');
            }
        });

        const per = Number(id('sensor-jumlah').value);
        S.hal = Math.max(0, Math.min(S.hal, Math.ceil(list.length / per) - 1));
        const mulai = S.hal * per;
        S.tampil = list.slice(mulai, mulai + per);
        const kosong = !S.list ? (S.gagal ? 'Data sensor gagal dimuat. Muat ulang halaman ini.' : 'Memuat sensor...')
            : (semua.length ? 'Tidak ada sensor yang cocok.' : 'Belum ada data sensor. Klik Baca sekarang untuk membaca perangkat ini.');
        id('tabel-sensor').tBodies[0].innerHTML = S.tampil.map((s) => `<tr data-status="${s.status}">
            <td>${s.pos}.</td>
            <td><a class="sensor-nama" href="${alamatDevice(S.device, `/sensor/${s.kunci}`)}" title="${kata('Buka halaman sensor')}"><i class="tanda" data-status="${s.status}" aria-hidden="true">${TANDA[s.status]}</i>${aman(s.nama)}</a></td>
            <td>${s.status}</td>
            <td>${aman(s.pesan)}</td>
            <td><div class="sensor-grafik" data-kunci="${s.kunci}" title="${kata('Grafik 24 jam terakhir')}"><span>${aman(s.label)}</span><svg viewBox="0 0 ${LEBAR} 24" preserveAspectRatio="none" aria-hidden="true"></svg><b>${aman(s.nilai)}</b></div></td>
        </tr>`).join('') || `<tr><td class="kosong" colspan="5">${kata(kosong)}</td></tr>`;
        id('sensor-info').textContent = kata('Menampilkan :a - :b dari :n sensor', { a: angka(list.length ? mulai + 1 : 0), b: angka(mulai + S.tampil.length), n: angka(list.length) });
        const [lalu, lanjut] = document.querySelectorAll('[data-sensor-halaman]');
        lalu.disabled = S.hal === 0;
        lanjut.disabled = mulai + per >= list.length;

        gambarGrafik();
        muatGrafik(S.tampil.filter((s) => basi(s) || (dataBaru && !S.titik[s.kunci].length)));
    }

    const basi = (s) => !(Date.now() - S.ambil[s.kunci] < DETIK * 1000);
    setInterval(() => {
        if (!document.hidden && !S.sibuk && pilihan.jenis === 'device') {
            muatGrafik(S.tampil.filter(basi));
        }
    }, 5000);

    async function muatGrafik(baris) {
        if (!baris.length) {
            return;
        }
        const ke = ++S.ke;
        S.sibuk = true;
        const port = baris.filter((s) => s.jenis === 'port').map((s) => s.id);
        try {
            const r = await ambil(alamatDevice(S.device, `/grafik?if=${port.join(',')}${port.length < baris.length ? '&sistem=1' : ''}`));
            if (ke !== S.ke) {
                return; // halaman atau saringannya sudah berganti
            }
            baris.forEach((s) => {
                S.titik[s.kunci] = r.titik[s.kunci] ?? [];
                S.lebar[s.kunci] = r.lebar;
                S.ambil[s.kunci] = Date.now();
            });
            gambarGrafik();
        } catch { /* dicoba lagi 5 detik kemudian */ } finally {
            if (ke === S.ke) {
                S.sibuk = false;
            }
        }
    }

    // Jeda tanpa data lebih dari 15 menit turun ke garis dasar.
    function gambarGrafik() {
        document.querySelectorAll('.sensor-grafik').forEach((e) => {
            const titik = S.titik[e.dataset.kunci];
            if (!titik?.length) {
                return;
            }
            const maks = Math.max(...titik.map((x) => x[1]), 0) || 1;
            // jeda data memutus garis; titik yang berdiri sendiri digambar sebagai garis pendek
            const ruas = [];
            titik.forEach(([x, v], i) => {
                if (!i || x - titik[i - 1][0] > 3) {
                    ruas.push([]);
                }
                ruas.at(-1).push([x, 22.5 - v / maks * 20]);
            });
            const garis = ruas.map((r) => window.GrafikGaris.halus(r.length > 1 ? r : [r[0], [r[0][0] + 1, r[0][1]]]));
            const isi = ruas.map((r, i) => `${garis[i]}V24H${r[0][0]}Z`);
            const svg = e.querySelector('svg');
            svg.setAttribute('viewBox', `0 0 ${S.lebar[e.dataset.kunci]} 24`);
            svg.innerHTML = `<path class="isi" d="${isi.join('')}"/><path class="garis" d="${garis.join('')}"/>`;
        });
    }

    const sensorDariAwal = () => { S.hal = 0; gambarSensor(); id('tabel-sensor').parentElement.scrollTop = 0; };
    id('sensor-cari').addEventListener('input', sensorDariAwal);
    id('sensor-jenis').addEventListener('change', sensorDariAwal);
    id('sensor-jumlah').addEventListener('change', sensorDariAwal);
    id('sensor-chip').addEventListener('click', (event) => {
        const b = event.target.closest('button');
        if (b) {
            S.status = b.dataset.status;
            sensorDariAwal();
        }
    });
    document.querySelectorAll('[data-sensor-halaman]').forEach((b) => b.addEventListener('click', () => {
        S.hal += Number(b.dataset.sensorHalaman);
        gambarSensor();
        id('tabel-sensor').parentElement.scrollTop = 0;
    }));
    id('tabel-sensor').tHead.addEventListener('click', (event) => {
        const urut = event.target.closest('[data-urut]')?.dataset.urut;
        if (urut) {
            S.turun = S.urut === urut && !S.turun;
            S.urut = urut;
            sensorDariAwal();
        }
    });

    // ===== Mulai =====
    ringkasan((s) => {
        t.keadaan.status = s;
        if (pilihan.jenis === 'device') {
            pilih('pt', 0);
        } else {
            tampil();
        }
    });
    id('cari').addEventListener('input', tampil);
    ekspor(() => {
        // Semua device di bawah judul terpilih, termasuk di sub judulnya.
        const cari = t.cocok();
        return menyeluruh() ? cari : isiJudul(judulAktif());
    }, LENGKAP, () => [data.judulEkspor, judul.get(judulAktif())?.jalur.replaceAll(' › ', ' - ')].filter(Boolean).join(' - '));

    let pollLama = null;
    pendengar.push(() => {
        hitung();
        if (pilihan.jenis === 'device') {
            gambarDevice();
            const d = device.get(pilihan.id);
            if (pollLama !== null && (pollLama[0] !== d.id || pollLama[1] !== d.poll)) {
                muatSensor();
            }
            pollLama = [d.id, d.poll];
        }
    });
    mulai();
    mulaiCek();
})();
