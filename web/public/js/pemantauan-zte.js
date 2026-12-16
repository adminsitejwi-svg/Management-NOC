// NetMon ZTE: pilihan PON, tabel ONU, muat ulang otomatis, akun SSH, dan detail satu ONU beserta grafik Rx-nya.
(() => {
    const { id, data, kata, bahasa, aman, ikon, ambil, eksporBaris } = Pantau;
    const Z = data.zte;
    const MUTU = { normal: ['Normal', 'baik', 'Normal', 'var(--baik)'], lemah: ['Lemah', 'waspada', 'Weak', 'var(--waspada)'], sangat: ['Sangat lemah', 'bahaya', 'Very Weak', 'var(--bahaya)'], kuat: ['Terlalu kuat', 'bahaya', 'Too Strong', '#c2418f'], na: ['Tidak terbaca', '', 'N/A', 'var(--samar)'] };
    const pembanding = new Intl.Collator(bahasa, { numeric: true, sensitivity: 'base' });
    const wib = (t, pilihan) => new Date(t * 1000).toLocaleString(bahasa, { timeZone: 'Asia/Jakarta', ...pilihan });
    const ingat = (kunci, nilai) => { try { return nilai === undefined ? localStorage.getItem(kunci) : localStorage.setItem(kunci, nilai); } catch { return null; } };

    // Jawaban server selalu { ok, pesan }; kegagalan lain disamakan bentuknya.
    const minta = async (alamat, isi = {}, pilihan) => {
        try {
            return await ambil(pilihan ? alamat : `${alamat}?${new URLSearchParams(isi)}`, pilihan);
        } catch (g) {
            return { ok: false, pesan: g instanceof SyntaxError ? kata('Sesi habis. Muat ulang halaman ini.') : Object.values(g.isi?.errors ?? {})[0]?.[0] ?? g.isi?.message ?? kata('Permintaan gagal, coba lagi.') };
        }
    };

    // ===== Akun SSH =====
    const dialogAkun = id('dialog-akun');
    id('zte-ubah-akun').addEventListener('click', () => dialogAkun.showModal());
    dialogAkun.querySelector('form').addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        const [simpan, galat] = [form.querySelector('[data-simpan]'), form.querySelector('.galat')];
        const tulisan = simpan.textContent;
        simpan.disabled = true;
        simpan.textContent = kata('Menguji login...');
        galat.hidden = true;
        const r = await minta(Z.alamat.akun, {}, { method: 'POST', body: new FormData(form) });
        if (r.ok) {
            location.reload();
            return;
        }
        galat.textContent = r.pesan;
        galat.hidden = false;
        simpan.disabled = false;
        simpan.textContent = tulisan;
    });
    if (!Z.akun) {
        return;
    }

    const [pilihPon, status, isi, tombolSegar] = ['zte-pon', 'zte-status', 'zte-isi', 'zte-segar'].map(id);
    const tulisStatus = (teks = '', galat = false) => {
        status.textContent = teks;
        status.classList.toggle('galat', galat);
    };

    // ===== Pilihan PON =====
    const teksPon = (p) => [`gpon_olt-${p.pon}`, p.onu === null ? '' : `${p.onu} ONU`, p.masalah ? kata(':n bermasalah', { n: p.masalah }) : '', p.na ? `${p.na} N/A` : '', p.mati ? kata('port down') : ''].filter(Boolean).join(' · ');
    let semuaPon = Z.pon;
    const gambarPon = (terpilih) => {
        const kartu = Map.groupBy ? Map.groupBy(semuaPon, (p) => p.pon.replace(/\/\d+$/, '')) : semuaPon.reduce((m, p) => { const k = p.pon.replace(/\/\d+$/, ''); return m.set(k, [...(m.get(k) ?? []), p]); }, new Map());
        pilihPon.replaceChildren(...[...kartu].map(([k, daftar]) => {
            const g = Object.assign(document.createElement('optgroup'), { label: kata('Kartu :k (:n PON)', { k, n: daftar.length }) });
            g.append(...daftar.map((p) => new Option(teksPon(p), p.pon)));
            return g;
        }));
        pilihPon.value = semuaPon.some((p) => p.pon === terpilih) ? terpilih : (semuaPon.find((p) => p.onu) ?? semuaPon[0])?.pon ?? '';
        pilihPon.disabled = !semuaPon.length;
        tombolSegar.disabled = !semuaPon.length;
    };

    // ===== Tabel =====
    const tabel = id('tabel-onu');
    const s = { baris: [], pon: null, hal: 0, urut: null, arah: 1 };
    const tanpaNama = (b) => b.nama === '' || b.nama === '-';
    const TANPA = '\u0000';
    const cocok = () => {
        const [mutu, nama] = [id('zte-mutu').value, id('zte-nama').value];
        const cari = id('cari').value.toLowerCase().split(/\s+/).filter(Boolean);
        const hasil = s.baris.filter((b) => (!mutu || b.mutu === mutu) && (!nama || (nama === TANPA ? tanpaNama(b) : b.nama === nama))
            && cari.every((c) => `gpon_onu-${b.id} ${b.nama ?? ''} ${b.teks} ${kata(MUTU[b.mutu][0])}`.toLowerCase().includes(c)));
        if (s.urut) {
            const nilai = { id: (b) => b.id, nama: (b) => b.nama ?? '', rx: (b) => b.rx ?? -999, mutu: (b) => Object.keys(MUTU).indexOf(b.mutu) }[s.urut];
            hasil.sort((a, b) => s.arah * (typeof nilai(a) === 'number' ? nilai(a) - nilai(b) : pembanding.compare(nilai(a), nilai(b))));
        }
        return hasil;
    };
    const gambar = () => {
        const daftar = cocok();
        const per = Number(id('jumlah').value);
        s.hal = Math.min(s.hal, Math.max(0, Math.ceil(daftar.length / per) - 1));
        const mulai = s.hal * per;
        const tampak = daftar.slice(mulai, mulai + per);
        const fokus = document.activeElement?.dataset?.onu;
        tabel.tBodies[0].innerHTML = tampak.map((b, i) => `<tr><td>${mulai + i + 1}</td><td>gpon_onu-${aman(b.id)}</td>
            <td>${b.nama === null ? '<span class="menunggu">...</span>' : aman(b.nama || '-')}</td><td>${aman(b.teks || 'N/A')}</td>
            <td><span class="lencana${MUTU[b.mutu][1] ? ` lencana-${MUTU[b.mutu][1]}` : ''}">${kata(MUTU[b.mutu][0])}</span></td>
            <td><button type="button" class="tombol" data-onu="${aman(b.id)}">${kata('Detail')}</button></td></tr>`).join('')
            || `<tr><td class="kosong" colspan="6">${kata('Tidak ada ONU yang cocok.')}</td></tr>`;
        if (fokus) {
            tabel.querySelector(`[data-onu="${fokus}"]`)?.focus({ preventScroll: true });
        }
        tabel.querySelectorAll('th').forEach((th) => {
            const b = th.querySelector('[data-urut]');
            if (b && b.dataset.urut === s.urut) { th.setAttribute('aria-sort', s.arah > 0 ? 'ascending' : 'descending'); } else { th.removeAttribute('aria-sort'); }
        });
        id('info-tabel').textContent = kata('Menampilkan :a - :b dari :n ONU', { a: daftar.length ? mulai + 1 : 0, b: mulai + tampak.length, n: daftar.length });
        const [lalu, lanjut] = document.querySelectorAll('[data-halaman]');
        lalu.disabled = s.hal === 0;
        lanjut.disabled = mulai + per >= daftar.length;
        document.querySelectorAll('#zte-angka button').forEach((b) => b.setAttribute('aria-pressed', b.dataset.mutu === id('zte-mutu').value));
    };
    const gambarAngka = () => {
        const n = (m) => s.baris.filter((b) => b.mutu === m).length;
        id('zte-angka').innerHTML = [['', 'Total ONUs', 'var(--utama)', s.baris.length], ...Object.entries(MUTU).map(([m, x]) => [m, x[2], x[3], n(m)])]
            .map(([m, label, warna, angka]) => `<button type="button" data-mutu="${m}"><span><i style="--warna:${warna}"></i>${label}</span><strong>${angka}</strong></button>`).join('');
    };
    const gambarNama = () => {
        const pilih = id('zte-nama');
        const dipilih = pilih.value;
        const nama = [...new Set(s.baris.filter((b) => b.nama !== null && !tanpaNama(b)).map((b) => b.nama))].sort(pembanding.compare);
        const tanpa = s.baris.filter(tanpaNama).length;
        pilih.replaceChildren(new Option(kata('Semua Pelanggan (:n)', { n: nama.length }), ''), ...nama.map((n) => new Option(n, n)), ...(tanpa ? [new Option(kata('Tanpa nama (:n)', { n: tanpa }), TANPA)] : []));
        pilih.value = [...pilih.options].some((o) => o.value === dipilih) ? dipilih : '';
    };
    const dariAwal = () => { s.hal = 0; gambar(); };
    const kosongkan = () => ['zte-mutu', 'zte-nama', 'cari'].forEach((x) => { id(x).value = ''; });
    id('zte-angka').addEventListener('click', (e) => {
        const b = e.target.closest('button');
        if (b) { id('zte-mutu').value = b.dataset.mutu; dariAwal(); }
    });
    ['zte-mutu', 'zte-nama', 'jumlah'].forEach((x) => id(x).addEventListener('change', dariAwal));
    id('cari').addEventListener('input', dariAwal);
    id('zte-reset').addEventListener('click', () => { kosongkan(); s.urut = null; dariAwal(); });
    document.querySelectorAll('[data-halaman]').forEach((b) => b.addEventListener('click', () => { s.hal += Number(b.dataset.halaman); gambar(); }));
    tabel.addEventListener('click', (e) => {
        const urut = e.target.closest('[data-urut]')?.dataset.urut;
        if (urut) {
            s.arah = s.urut === urut ? -s.arah : 1;
            s.urut = urut;
            dariAwal();
        }
        const onu = e.target.closest('[data-onu]')?.dataset.onu;
        if (onu) { bukaOnu(onu); }
    });
    eksporBaris(() => [['No', 'ONU', kata('Nama / No. Pelanggan'), 'Rx Power (dBm)', 'Status'], ...cocok().map((b, i) => [i + 1, `gpon_onu-${b.id}`, b.nama ?? '', b.rx ?? b.teks, kata(MUTU[b.mutu][0])])],
        () => `${Z.olt} PON ${s.pon}`);

    // ===== Memuat satu PON =====
    let sibuk = false;
    let antre = null;
    let giliran = 0; // pembacaan nama PON sebelumnya berhenti begitu PON lain dimuat
    /** mode: db | auto | live (lihat PemantauanZteController::onu); tetap = filter & halaman tabel dipertahankan. */
    const muat = async (mode, tetap = false) => {
        if (sibuk) {
            antre = tetap ? antre : mode;
            return;
        }
        const pon = pilihPon.value;
        if (!pon) {
            return;
        }
        sibuk = true;
        isi.classList.add('memuat-data');
        tombolSegar.disabled = true;
        if (mode === 'live') {
            tombolSegar.lastElementChild.textContent = kata('Membaca OLT...');
        }
        if (!tetap) {
            tulisStatus(kata('Mohon Ditunggu Sebentar'));
        }
        const r = await minta(Z.alamat.onu, { pon, mode });
        sibuk = false;
        isi.classList.remove('memuat-data');
        tombolSegar.disabled = false;
        tombolSegar.lastElementChild.textContent = kata('Refresh dari OLT');
        mulaiHitung();
        if (antre) {
            const m = antre;
            antre = null;
            muat(m);
            return;
        }
        if (!r.ok) {
            if (s.pon !== pon) { isi.hidden = true; }
            tulisStatus(r.pesan, true);
            return;
        }
        tampilkan(r, tetap);
    };
    const tampilkan = (r, tetap) => {
        const nomor = ++giliran;
        const p = semuaPon.find((x) => x.pon === r.pon);
        if (s.pon !== r.pon || !tetap) {
            kosongkan();
            s.hal = 0;
        }
        s.pon = r.pon;
        s.baris = r.baris;
        const mentah = id('zte-mentah');
        mentah.hidden = r.mentah === null;
        mentah.querySelector('pre').textContent = r.mentah ?? '';
        isi.hidden = !r.baris.length;
        if (!r.baris.length) {
            tulisStatus(kata(p?.mati ? 'PON :pon belum ada ONU (port down).' : r.sumber === 'db' && p?.onu !== 0 ? 'Belum ada data tersimpan untuk PON :pon. Tekan "Refresh dari OLT" untuk membacanya langsung.' : 'Tidak ada ONU di PON :pon.', { pon: r.pon }));
            return;
        }
        tulisStatus();
        if (p) {
            Object.assign(p, { onu: r.baris.length, masalah: r.baris.filter((b) => ['lemah', 'sangat', 'kuat'].includes(b.mutu)).length, na: r.baris.filter((b) => b.mutu === 'na').length });
            [...pilihPon.options].find((o) => o.value === r.pon).textContent = teksPon(p);
        }
        id('zte-judul').textContent = `${r.baris.length} ${r.baris.length === 1 ? 'ONU' : 'ONUs'} on PON ${r.pon}`;
        id('zte-sumber').textContent = `${r.sumber === 'db' ? 'Auto sync' : 'Live from OLT'} · ${wib(r.waktu)}`;
        gambarAngka();
        gambarNama();
        gambar();
        bacaNama(nomor);
    };

    // Nama yang belum ada / sudah lama dibaca di belakang layar, 32 ONU per permintaan; nama lama tetap tampil sementara.
    const bacaNama = async (nomor) => {
        const perlu = s.baris.filter((b) => b.basi);
        const total = s.baris.length;
        for (let i = 0; i < perlu.length; i += 32) {
            tulisStatus(kata('Membaca nama pelanggan dari OLT: :a / :n', { a: total - perlu.length + i, n: total }));
            const bagian = perlu.slice(i, i + 32);
            const kirim = new FormData();
            bagian.forEach((b) => kirim.append('onu[]', b.id));
            const r = await minta(Z.alamat.nama, {}, { method: 'POST', body: kirim });
            if (nomor !== giliran) {
                return;
            }
            bagian.forEach((b) => { b.nama = r.nama?.[b.id] ?? b.nama ?? ''; b.basi = false; });
            gambarNama();
            gambar();
            if (!r.ok) {
                perlu.forEach((b) => { b.nama ??= ''; });
                gambar();
                tulisStatus(r.pesan, true);
                return;
            }
        }
        if (perlu.length) {
            tulisStatus();
        }
    };

    // ===== Muat ulang otomatis =====
    const otomatis = id('zte-otomatis');
    let nanti = Infinity;
    const mulaiHitung = () => { nanti = Number(otomatis.value) ? Date.now() + otomatis.value * 60000 : Infinity; };
    const simpanan = ingat('zte-otomatis');
    if ([...otomatis.options].some((o) => o.value === simpanan)) {
        otomatis.value = simpanan;
    }
    otomatis.addEventListener('change', () => { ingat('zte-otomatis', otomatis.value); mulaiHitung(); });
    setInterval(() => {
        if (!document.hidden && s.pon && !sibuk && !id('dialog-onu').open && Date.now() >= nanti) {
            muat('auto', true);
        }
    }, 1000);

    pilihPon.addEventListener('change', () => muat('auto'));
    tombolSegar.addEventListener('click', () => muat('live'));

    // ===== Pembukaan halaman; selama sinkron pertama, PON ditunggu sampai muncul =====
    const tungguPon = async () => {
        const r = await minta(Z.alamat.pon);
        if (r.ok && r.pon.some((p) => p.onu)) {
            semuaPon = r.pon;
            gambarPon(pilihPon.value || Z.terakhir);
            if (!s.pon) { muat('db'); }
            // Sinkron pertama masih menambah PON lain.
            if (Date.now() - dibuka < 300000) { setTimeout(tungguPon, 15000); }
            return;
        }
        tulisStatus(r.ok ? r.galat ?? kata('Membaca semua ONU dari OLT untuk pertama kali. PON muncul di sini satu per satu, selesai dalam beberapa menit.') : r.pesan, !r.ok || Boolean(r.galat));
        setTimeout(tungguPon, r.galat ? 20000 : 4000);
    };
    const dibuka = Date.now();
    gambarPon(Z.terakhir);
    if (semuaPon.some((p) => p.onu)) {
        muat('db');
    } else {
        tungguPon();
    }

    // ===== Detail satu ONU (popup) =====
    // Susunan & tampilannya sama dengan dev.jwi.id/NetmonZte; grafiknya memakai js/nms-grafik.js dari sana.
    const dialog = id('dialog-onu');
    const popup = id('isi-onu');
    let nomorOnu = 0; // naik tiap popup dibuka/ditutup: jawaban untuk popup sebelumnya diabaikan
    let nomorRiwayat = 0;
    let grafik = null;
    const tutupOnu = () => dialog.close();
    dialog.addEventListener('close', () => {
        nomorOnu++;
        nomorRiwayat++;
        grafik?.destroy();
        grafik = null;
        popup.replaceChildren();
    });
    dialog.addEventListener('click', (e) => {
        if (e.target.closest('.onu-ok') || (e.target === dialog && !popup.querySelector('.onu-putar'))) {
            tutupOnu();
        }
    });
    const isiPopup = (judul, html, tombol = '<button type="button" class="onu-ok">OK</button>') => {
        popup.innerHTML = `<h2 id="judul-onu" tabindex="-1">${aman(judul)}</h2><div class="onu-html">${html}</div><div class="onu-aksi">${tombol}</div>`;
        (popup.querySelector('.onu-ok') ?? id('judul-onu')).focus({ preventScroll: true });
        dialog.scrollTop = 0;
    };

    const baris = (label, nilai) => (nilai === undefined || nilai === null || nilai === '' ? '' : `<tr><th scope="row">${kata(label)}</th><td>${aman(nilai)}</td></tr>`);
    const seksi = (judul) => `<tr class="onu-seksi"><th colspan="2" scope="colgroup">${kata(judul)}</th></tr>`;
    const bukaOnu = async (onu) => {
        const nomor = ++nomorOnu;
        popup.classList.add('kecil');
        isiPopup(kata('Membaca ONU :onu', { onu }), kata('Menghubungi OLT...'), '<span class="onu-putar"></span>');
        dialog.showModal();
        const r = await minta(Z.alamat.detail, { onu });
        if (nomor !== nomorOnu) {
            return;
        }
        if (!r.ok) {
            isiPopup(kata('Gagal'), aman(r.pesan));
            popup.insertAdjacentHTML('afterbegin', '<span class="onu-silang" aria-hidden="true"></span>');
            return;
        }
        const { detail: d, redaman: a, ip } = r;
        const arah = (x, dbm) => x && `${dbm} dBm · ${kata('atenuasi :n dB', { n: x.atten })}`;
        popup.classList.remove('kecil');
        isiPopup(`ONU ${onu}`, `<div class="onu-acs"><span class="onu-tanda${r.acs ? ' ada' : ''}">${ikon(r.acs ? 'awan-ada' : 'awan-mati')} ${kata(r.acs ? 'Terkoneksi ke ACS' : 'Belum terkoneksi ke ACS')}</span></div>
            <table class="onu-info"><colgroup><col><col></colgroup><tbody>
                ${seksi('Informasi ONU')}${[['Nama / No. Pelanggan', d.name], ['Serial Number', d.sn], ['Tipe ONU', d.type], ['Status Admin', d.admin], ['Phase', d.phase], ['Config', d.config], ['Jarak', d.distance], ['Online', d.online], ['Deskripsi', d.description]].map((x) => baris(...x)).join('')}
                ${a.down || a.up ? seksi('Redaman') + baris('Down (ONU Rx)', arah(a.down, a.down?.onu_rx)) + baris('Up (ONU Tx)', arah(a.up, a.up?.onu_tx)) : ''}
                ${seksi('IP Management ONT')}${[['IP Address', ip.ip], ['Subnet Mask', ip.mask], ['Gateway', ip.gateway], ['Primary DNS', ip.dns1], ['Second DNS', ip.dns2], ['MAC Address', ip.mac], ['DHCP', ip.dhcp]].map((x) => baris(...x)).join('')}
                ${ip.ip || ip.mac ? '' : `<tr><td colspan="2" class="onu-info-kosong">${kata('IP management tidak terbaca.')}</td></tr>`}
            </tbody></table>${panelRiwayat()}`);
        popup.querySelectorAll('[data-rentang]').forEach((b) => b.addEventListener('click', () => riwayat(onu, b.dataset.rentang)));
        const rentang = ingat('zte-rentang');
        riwayat(onu, Z.rentang[rentang] ? rentang : '24h');
    };

    const dbm = (v) => (typeof v === 'number' ? `${v.toFixed(2)} dBm` : '-');
    const KARTU = [['antena', '#2f6bff', 'Rx Terakhir'], ['rata-rata', '#16a34a', 'Rata-rata'], ['tren-turun', '#dc2626', 'Terendah (terburuk)'], ['tren-naik', '#f59e0b', 'Tertinggi']];
    const panelRiwayat = () => `<section class="onu-riw">
        <div class="onu-riw-atas"><h3>${ikon('grafik-garis')} ${kata('Riwayat Rx Power')}</h3>
            <div class="onu-rentang" role="group" aria-label="${kata('Rentang grafik')}">${Object.entries(Z.rentang).map(([k, v]) => `<button type="button" data-rentang="${k}">${kata(v)}</button>`).join('')}</div></div>
        <div class="onu-kartu">${KARTU.map(([i, w, l]) => `<div><span style="--w:${w}">${ikon(i)} ${kata(l)}</span><strong>-</strong><small>&nbsp;</small></div>`).join('')}</div>
        <div class="onu-grafik"><canvas role="img" aria-label="${kata('Riwayat Rx Power')}"></canvas><p class="onu-kosong" role="status" hidden>${ikon('grafik-garis')} <span></span></p><p class="onu-muat">${kata('Memuat data...')}</p></div>
        <p class="onu-live" role="status" hidden>${ikon('aktivitas')} <span></span></p>
        <p class="onu-catat">${ikon('info')} <span>${aman(kata('5 Menit = live dari OLT. Rentang lain dari sinkron otomatis tiap 5 menit. Garis putus: batas Lemah -25 dBm & Sangat lemah -28 dBm (tampil bila masuk skala).'))}</span></p>
    </section>`;

    // Batas Lemah & Sangat lemah digambar terpisah (bukan seri) supaya skala sumbu Y tetap mengikuti data.
    Chart.register({
        id: 'zteBatas',
        afterDatasetsDraw(c) {
            if (!c.$batas) {
                return;
            }
            const { ctx: k, chartArea: a, scales: { y } } = c;
            [[-25, '#d97706', 'Lemah'], [-28, '#e24d42', 'Sangat lemah']].filter(([v]) => v >= y.min && v <= y.max).forEach(([v, w, label]) => {
                const py = y.getPixelForValue(v);
                k.save();
                k.setLineDash([5, 4]);
                k.strokeStyle = w;
                k.beginPath();
                k.moveTo(a.left, py);
                k.lineTo(a.right, py);
                k.stroke();
                k.fillStyle = w;
                k.font = '600 10px sans-serif';
                k.textAlign = 'right';
                k.fillText(`${kata(label)} ${v}`, a.right - 4, py - 4);
                k.restore();
            });
        },
    });

    const angkaSaja = (a) => a.filter((v) => typeof v === 'number');
    const warnaRx = (v) => (typeof v !== 'number' ? '' : v >= -8 ? 'kuat' : v < -28 ? 'sangat' : v < -25 ? 'lemah' : 'normal');
    const jam = (t, pilihan) => new Date(t * 1000).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', ...pilihan });
    /** titik = [detik unix, Rx ONU, Rx OLT?]. angka & jumlah dari server dihitung dari semua bacaan, bukan titik grafik yang sudah dirata-rata. */
    const gambarRiwayat = (titik, rentang, { angka, jumlah } = {}) => {
        const rx = angkaSaja(titik.map((t) => t[1]));
        const nilai = angka ?? [rx.at(-1), rx.length ? rx.reduce((a, b) => a + b, 0) / rx.length : null, rx.length ? Math.min(...rx) : null, rx.length ? Math.max(...rx) : null];
        const akhir = titik.findLast((t) => typeof t[1] === 'number');
        popup.querySelectorAll('.onu-kartu > div').forEach((k, i) => {
            k.querySelector('strong').textContent = dbm(nilai[i]);
            k.querySelector('strong').dataset.mutu = warnaRx(nilai[i]);
            k.querySelector('small').textContent = i ? kata(':r terakhir (:n sampel)', { r: kata(Z.rentang[rentang]), n: jumlah ?? rx.length }) : akhir ? kata('Sampel :t', { t: jam(akhir[0], { timeStyle: 'medium' }) }) : '-';
        });

        const langsung = rentang === '5m';
        const waktu = { hour: '2-digit', minute: '2-digit', ...(langsung ? { second: '2-digit' } : rentang.endsWith('d') ? { day: '2-digit', month: '2-digit' } : {}) };
        const semua = [...rx, ...angkaSaja(titik.map((t) => t[2]))];
        const y = grafik.options.scales.y;
        const jarak = Math.max(.5, (Math.max(...semua) - Math.min(...semua)) * .25);
        [y.min, y.max] = semua.length ? [Math.floor((Math.min(...semua) - jarak) * 2) / 2, Math.ceil((Math.max(...semua) + jarak) * 2) / 2] : [-30, -15];
        NmsGrafik.isi(grafik, titik.map((t) => jam(t[0], waktu)), [titik.map((t) => t[1]), langsung ? titik.map((t) => t[2] ?? null) : []]);
        popup.querySelector('.onu-kosong').hidden = semua.length > 0;
    };

    const riwayat = async (onu, rentang) => {
        const nomor = ++nomorRiwayat;
        const masih = () => nomor === nomorRiwayat;
        const langsung = rentang === '5m';
        if (!langsung) {
            ingat('zte-rentang', rentang); // 5 menit tidak diingat: ia terus membaca OLT selama terbuka
        }
        const panel = popup.querySelector('.onu-riw');
        panel.querySelectorAll('[data-rentang]').forEach((b) => b.setAttribute('aria-pressed', b.dataset.rentang === rentang));
        const info = (teks = '', galat = false) => {
            const el = panel.querySelector('.onu-live');
            el.hidden = !teks;
            el.classList.toggle('galat', galat);
            el.lastElementChild.textContent = teks;
        };
        const kosong = (teks) => { panel.querySelector('.onu-kosong span').textContent = teks; };
        if (!grafik) {
            grafik = NmsGrafik.buat(panel.querySelector('canvas'), [], [
                { label: 'Rx ONU (down)', borderColor: NmsGrafik.WARNA.utama, area: true },
                { label: 'Rx OLT (up)', borderColor: NmsGrafik.WARNA.rx },
            ], dbm, { satuan: 'dBm', bebas: true, down: false });
            grafik.$batas = true;
        }
        info();
        kosong(kata('Belum ada riwayat Rx pada rentang ini.'));
        panel.classList.add('memuat-data');

        if (!langsung) {
            const r = await minta(Z.alamat.riwayat, { onu, rentang });
            if (masih()) {
                panel.classList.remove('memuat-data');
                if (!r.ok) { kosong(r.pesan); }
                gambarRiwayat(r.titik ?? [], rentang, r);
            }
            return;
        }

        let titik = [];
        gambarRiwayat(titik, rentang);
        info(kata('Mengambil Rx langsung dari OLT...'));
        for (let gagal = 0; masih();) {
            const r = document.hidden ? null : await minta(Z.alamat.live, { onu });
            if (!masih()) {
                return;
            }
            if (r) {
                panel.classList.remove('memuat-data');
            }
            if (r?.ok) {
                gagal = 0;
                titik = [...titik, ...r.titik].filter((t) => t[0] >= Date.now() / 1000 - 300);
                gambarRiwayat(titik, rentang);
                info(kata('Live dari OLT · sampel tiap ±2 detik · :n sampel', { n: titik.length }));
                continue;
            }
            if (r) {
                info(kata('Gagal membaca OLT (:pesan), mencoba lagi...', { pesan: r.pesan }), true);
                if (++gagal >= 5) {
                    info(kata('Berhenti: OLT tidak bisa dibaca 5 kali berturut-turut. Pilih 5 Menit lagi untuk mencoba.'), true);
                    return;
                }
            }
            await new Promise((x) => setTimeout(x, 3000));
        }
    };
})();
