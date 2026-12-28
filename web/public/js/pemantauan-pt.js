// Halaman satu PT: pohon judul di kiri; sub judul, device, dan sensornya di kanan.
(() => {
    const { id, data, kata, bahasa, aman, ikon, lencana, alamatDevice, ambil, info, device, pendengar, mulaiCek, tabel, ringkasan, ekspor, pilihJudul } = Pantau;
    const judul = new Map(data.judul.map((j) => [j.id, j]));
    const angka = (n) => n.toLocaleString(bahasa);
    const pohon = id('pohon');

    // jenis: 'pt' | 'judul' | 'device'
    let pilihan = { jenis: 'pt', id: 0 };
    const judulAktif = () => (pilihan.jenis === 'device' ? device.get(pilihan.id).judul : pilihan.id);
    const anakDari = (induk) => [...judul.values()].filter((j) => (j.parent_id ?? 0) === induk);
    // Judul sama dengan pilihan atau berada di bawahnya; pilihan 0 = seluruh PT.
    const termasuk = (j, dipilih) => dipilih === 0 || j === dipilih || Boolean(judul.get(j)?.leluhur.includes(dipilih));
    const isiJudul = (j) => [...device.values()].filter((d) => termasuk(d.judul, j));

    // Ikon PT, judul, dan sub judul: gambar piksel 15 x 15, sama dengan Device Monitoring di dev.jwi.id.
    const IKON_JUDUL = '<svg class="ikon-judul" viewBox="0 0 15 15" aria-hidden="true">'
        + '<path fill="none" stroke="currentColor" d="M.5 5V.5h10V3"/>'
        + '<path fill="#fff" d="M4 4h11v6H4z"/><path fill="none" stroke="currentColor" d="M4.5 8V4.5h10v5H13"/>'
        + '<path fill="#e58fb0" d="M6 6h5v2H6z"/><path fill="#b5b5b5" d="M12 6h1v2h-1z"/>'
        + '<path fill="#fff" stroke="currentColor" d="M.5 9.5h10v5H.5z"/>'
        + '<path fill="#b0607f" d="M2 11h3v2H2z"/><path fill="#8f8f8f" d="M7 11h2v2H7z"/></svg>';
    // Ikon device: kotak 15 x 8 piksel dengan satu titik merah dan dua abu-abu, sama dengan dev.jwi.id.
    const IKON_DEVICE = '<svg class="ikon-judul" viewBox="0 0 15 15" aria-hidden="true">'
        + '<path fill="#fff" stroke="currentColor" d="M.5 4.5h14v7H.5z"/>'
        + '<path fill="#f0bdd3" d="M2 6h4v4H2z"/><path fill="#e07ba3" d="M3 6h2v4H3zM2 7h4v2H2z"/><path fill="#b02c5e" d="M3 7h2v2H3z"/>'
        + '<path fill="#c6c9cb" d="M7 6h5v4H7z"/><path fill="#6e7374" d="M7 7h1v2H7zM10 7h2v2h-2z"/></svg>';

    // ===== Pohon =====
    const cabang = (induk) => {
        const isi = anakDari(induk).map((j) => grup('judul', j.id, j.nama, cabang(j.id)))
            .concat([...device.values()].filter((d) => d.judul === induk).map((d) =>
                `<li><button type="button" class="pohon-item" data-jenis="device" data-id="${d.id}" title="${aman(d.hostname)} - ${aman(d.ip)}">${IKON_DEVICE}<span>${aman(d.hostname)}<small>${aman(d.ip)}</small></span></button></li>`));
        return isi.length ? `<ul>${isi.join('')}</ul>` : '';
    };
    const grup = (jenis, nomor, nama, isi) => `<li class="pohon-grup"><div>
        <button type="button" class="pohon-buka" aria-expanded="false" aria-label="${aman(kata('Buka atau tutup isi :nama', { nama }))}"${isi ? '' : ' disabled'}></button>
        <button type="button" class="pohon-item" data-jenis="${jenis}" data-id="${nomor}" title="${aman(nama)}">${IKON_JUDUL}<span>${aman(nama)}</span><em></em></button></div>${isi}</li>`;
    pohon.innerHTML = `<ul>${grup('pt', 0, data.namaPt, cabang(0))}</ul>`;

    const buka = (li, ya) => {
        li.classList.toggle('terbuka', ya);
        li.querySelector('.pohon-buka').setAttribute('aria-expanded', ya);
    };
    const hitungPohon = () => pohon.querySelectorAll('.pohon-item').forEach((e) => {
        const nomor = Number(e.dataset.id);
        if (e.dataset.jenis === 'device') {
            e.dataset.status = device.get(nomor).status;
            return;
        }
        const isi = isiJudul(nomor);
        const em = e.querySelector('em');
        const down = isi.filter((d) => d.status === 'Down').length;
        em.textContent = isi.length;
        em.classList.toggle('ada-down', down > 0);
        em.title = kata(':n device', { n: isi.length }) + (down ? `, ${down} Down` : '');
    });

    pohon.addEventListener('click', (event) => {
        const panah = event.target.closest('.pohon-buka');
        if (panah) {
            const li = panah.closest('li');
            buka(li, !li.classList.contains('terbuka'));
            return;
        }
        const item = event.target.closest('.pohon-item');
        if (item) {
            pilih(item.dataset.jenis, Number(item.dataset.id));
            // Di HP isinya berada di bawah pohon.
            if (matchMedia('(max-width: 1099px)').matches && item.dataset.jenis === 'device') {
                id('judul-pilihan').scrollIntoView({ block: 'center' });
            }
        }
    });

    id('cari-pohon').addEventListener('input', (event) => {
        const cari = event.target.value.trim().toLowerCase();
        pohon.querySelectorAll('li').forEach((li) => { li.hidden = false; });
        if (!cari) {
            return;
        }
        const ada = (li) => li.querySelector('.pohon-item').textContent.toLowerCase().includes(cari);
        pohon.querySelectorAll('li:not(.pohon-grup)').forEach((li) => { li.hidden = !ada(li); });
        // Dari yang terdalam ke atas; judul yang cocok menampilkan seluruh isinya.
        [...pohon.querySelectorAll('.pohon-grup')].reverse().forEach((li) => {
            if (ada(li)) {
                li.querySelectorAll('li').forEach((x) => { x.hidden = false; });
            }
            const isi = [...li.querySelectorAll(':scope > ul > li')].some((x) => !x.hidden);
            li.hidden = !ada(li) && !isi;
            if (isi) {
                buka(li, true);
            }
        });
    });

    function pilih(jenis, nomor) {
        if ((jenis === 'judul' && !judul.has(nomor)) || (jenis === 'device' && !device.has(nomor))) {
            jenis = 'pt';
            nomor = 0;
        }
        pilihan = { jenis, id: nomor };
        id('cari').value = '';

        pohon.querySelector('[aria-current]')?.removeAttribute('aria-current');
        const item = pohon.querySelector(`[data-jenis="${jenis}"][data-id="${nomor}"]`);
        item.setAttribute('aria-current', 'true');
        for (let li = item.closest('.pohon-grup'); li; li = li.parentElement.closest('.pohon-grup')) {
            buka(li, true);
        }

        // Ikut di alamat supaya tetap sama saat halaman dimuat ulang.
        const u = new URL(location.href);
        u.searchParams.delete('judul');
        u.searchParams.delete('device');
        if (nomor) {
            u.searchParams.set(jenis, nomor);
        }
        history.replaceState(history.state, '', u);
        tampil();
    }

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

    function kartuJudul(nomor) {
        const isi = anakDari(nomor);
        const tombol = (aksi, gambar, teks, n, kelas = '') => `<button type="button" class="tombol ${kelas}" data-aksi="${aksi}" data-id="${n}" title="${kata(teks)}" aria-label="${kata(teks)}: ${aman(judul.get(n)?.nama)}">${ikon(gambar)}</button>`;
        if (isi.length) {
            return `<h3>${kata(nomor ? 'Daftar Sub Judul' : 'Daftar Judul')}</h3><ul class="kartu-judul">${isi.map((j) => {
                const sub = anakDari(j.id).length;
                const n = isiJudul(j.id).length;
                return `<li><button type="button" class="kartu-nama" data-aksi="buka" data-id="${j.id}">${IKON_JUDUL}<strong>${aman(j.nama)}</strong>
                    ${sub ? `<span class="lencana">${kata(':n sub judul', { n: sub })}</span>` : ''}${n ? `<span class="lencana lencana-biru">${kata(':n device', { n })}</span>` : ''}</button>
                    <span class="aksi-baris">${tombol('device-baru', 'tambah', 'Tambah Device', j.id)}${tombol('sub-baru', 'folder-tambah', 'Tambah Sub Judul', j.id)}${tombol('judul-ubah', 'ubah', 'Ubah', j.id)}${tombol('judul-hapus', 'sampah', 'Hapus', j.id, 'tombol-bahaya')}</span></li>`;
            }).join('')}</ul>`;
        }
        return nomor
            ? `<div class="pantau-kosong"><p>${kata('Belum ada device di sini.')}</p><button type="button" class="tombol tombol-utama" data-aksi="device-baru" data-id="${nomor}">${ikon('tambah')} ${kata('Tambah Device')}</button> <button type="button" class="tombol" data-aksi="sub-baru" data-id="${nomor}">${ikon('folder-tambah')} ${kata('Tambah Sub Judul')}</button></div>`
            : `<div class="pantau-kosong"><p>${kata('Belum ada judul. Buat judul dulu, lalu sub judul dan device bisa ditambahkan di dalamnya.')}</p><button type="button" class="tombol tombol-utama" data-aksi="judul-baru">${ikon('folder-tambah')} ${kata('Tambah Judul')}</button></div>`;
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

    // ===== Judul & device =====
    const dialogJudul = id('dialog-judul');
    const isiInduk = pilihJudul(dialogJudul, dialogJudul.querySelector('[name=parent_id]'));
    const daftarJudul = () => [...judul.values()];

    // nomor diisi = ubah; sub = di bawah judul lain.
    const formJudul = ({ induk = 0, nomor = 0, sub = induk > 0 }) => {
        const j = judul.get(nomor);
        const form = dialogJudul.querySelector('form');
        form.action = `${data.alamat.pt}/judul${j ? `/${nomor}` : ''}`;
        form.elements._method.value = j ? 'put' : 'post';
        form.elements.nama.value = j?.nama ?? '';
        id('nama-dialog-judul').textContent = kata(`${j ? 'Ubah' : 'Tambah'} ${sub ? 'Sub Judul' : 'Judul'}`);
        dialogJudul.querySelector('[data-label]').textContent = kata(sub ? 'Sub Judul' : 'Judul');
        dialogJudul.querySelectorAll('[data-sub]').forEach((e) => { e.hidden = !sub; });
        dialogJudul.querySelector('[data-judul]').required = sub;
        isiInduk(daftarJudul(), induk, { sub: kata('Langsung di bawah Judul'), lewati: nomor });
        dialogJudul.showModal();
        (sub && !induk ? dialogJudul.querySelector('[data-judul]') : form.elements.nama).focus();
    };

    const dialogPilih = id('dialog-pilih');
    const isiTujuan = pilihJudul(dialogPilih, dialogPilih.querySelector('[name=judul_id]'));
    const saringPilih = () => {
        const cari = dialogPilih.querySelector('[data-cari]').value.trim().toLowerCase();
        dialogPilih.querySelectorAll('.pilih-device label').forEach((l) => { l.hidden = !l.textContent.toLowerCase().includes(cari); });
    };
    dialogPilih.querySelector('[data-cari]').addEventListener('input', saringPilih);
    dialogPilih.querySelector('[data-cari]').addEventListener('keydown', (event) => event.key === 'Enter' && event.preventDefault());
    const sahkan = () => {
        const kotak = [...dialogPilih.querySelectorAll('[name="device[]"]')];
        kotak[0]?.setCustomValidity(kotak.some((k) => k.checked) ? '' : kata('Pilih minimal satu device.'));
    };
    dialogPilih.addEventListener('change', sahkan);

    document.addEventListener('click', (event) => {
        const tombol = event.target.closest('[data-aksi]');
        if (!tombol) {
            return;
        }
        const aksi = tombol.dataset.aksi;
        const nomor = Number(tombol.dataset.id ?? 0);
        if (aksi === 'buka') {
            pilih('judul', nomor);
        } else if (aksi === 'judul-baru' || (!judul.size && aksi !== 'buka')) {
            // Device dan sub judul selalu berada di dalam judul, jadi judulnya dibuat dulu.
            formJudul({});
        } else if (aksi === 'sub-baru') {
            formJudul({ induk: nomor || judulAktif(), sub: true });
        } else if (aksi === 'judul-ubah') {
            const induk = judul.get(nomor).parent_id ?? 0;
            formJudul({ nomor, induk });
        } else if (aksi === 'judul-hapus') {
            const dialog = id('dialog-hapus-judul');
            dialog.querySelector('form').action = `${data.alamat.pt}/judul/${nomor}`;
            dialog.querySelector('strong').textContent = judul.get(nomor).jalur;
            dialog.showModal();
        } else if (aksi === 'device-baru') {
            const n = nomor || judulAktif();
            location.href = `${data.alamat.tambah}?pt=${data.alamat.pt.split('/').pop()}${n ? `&judul=${n}` : ''}`;
        } else if (aksi === 'pilih-device') {
            isiTujuan(daftarJudul(), judulAktif());
            dialogPilih.querySelectorAll('[type=checkbox]').forEach((k) => { k.checked = false; });
            dialogPilih.querySelector('[data-cari]').value = '';
            saringPilih();
            sahkan();
            dialogPilih.showModal();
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
        hitungPohon();
        if (pilihan.jenis === 'device') {
            gambarDevice();
            const d = device.get(pilihan.id);
            if (pollLama !== null && (pollLama[0] !== d.id || pollLama[1] !== d.poll)) {
                muatSensor();
            }
            pollLama = [d.id, d.poll];
        }
    });
    hitungPohon();

    const q = new URLSearchParams(location.search);
    pilih(q.get('device') ? 'device' : q.get('judul') ? 'judul' : 'pt', Number(q.get('device') ?? q.get('judul') ?? 0));
    mulaiCek();
})();
