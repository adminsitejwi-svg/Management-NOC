// FTP Client: menyambung ke server, menjelajah folder, dan import file / folder / ZIP per potongan.
(() => {
    const id = (nama) => document.getElementById(nama);
    const D = JSON.parse(id('data-ftp').textContent);
    const kata = (k, isi = {}) => (D.kata[k] ?? k).replace(/:([a-z])(?![a-z])/g, (semua, n) => isi[n] ?? semua);
    const aman = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const ikon = (nama) => document.querySelector(`template[data-ikon="${nama}"]`).innerHTML;
    const gabung = (folder, nama) => `${folder === '/' ? '' : folder}/${nama}`;
    const S = { folder: '/', isi: [], pilih: new Set(), urut: 'nama', turun: false, batas: 500, sibuk: false, henti: false };
    const TAMBAH = 500; // file yang digambar sekali tampil

    // ====== PESAN DAN PERTANYAAN ======
    const pesan = (jenis, teks) => {
        document.querySelector('#pesan-atas')?.remove();
        const w = document.createElement('div');
        w.id = 'pesan-atas';
        w.className = 'pesan-atas';
        w.popover = 'manual';
        w.innerHTML = `<div class="pesan-kotak pesan-${jenis}" role="${jenis === 'gagal' ? 'alert' : 'status'}">${ikon({ sukses: 'centang', info: 'info', gagal: 'segitiga' }[jenis])}<p><strong>${kata({ sukses: 'Berhasil', info: 'Info', gagal: 'Gagal' }[jenis])}</strong>${aman(teks)}</p><button type="button" aria-label="${kata('Tutup pesan')}">${ikon('silang')}</button><i></i></div>`;
        document.body.append(w);
        w.showPopover();
        w.querySelector('i').addEventListener('animationend', () => w.remove());
        w.querySelector('button').addEventListener('click', () => w.remove());
    };
    // Hasil: true / teks isiannya; null kalau dibatalkan.
    const tanya = ({ judul, teks = '', ya, isian }) => new Promise((jawab) => {
        const d = id('ft-tanya');
        const kotak = d.querySelector('input');
        const tombol = d.querySelector('[value="ya"]');
        const adaIsian = isian !== undefined;
        d.querySelector('h2').textContent = judul;
        d.querySelector('p').textContent = teks;
        d.querySelector('.rak-seru').hidden = adaIsian;
        d.querySelector('.rak-isian').hidden = !adaIsian;
        kotak.disabled = !adaIsian;
        kotak.required = adaIsian;
        kotak.value = isian ?? '';
        tombol.textContent = ya;
        tombol.className = adaIsian ? 'rak-biru' : 'rak-merah';
        d.returnValue = '';
        d.addEventListener('close', () => jawab(d.returnValue === 'ya' ? (adaIsian ? kotak.value.trim() || null : true) : null), { once: true });
        d.showModal();
        if (adaIsian) {
            kotak.focus();
            const titik = kotak.value.lastIndexOf('.');
            kotak.setSelectionRange(0, titik > 0 ? titik : kotak.value.length); // nama tanpa akhirannya
        } else {
            d.querySelector('[data-batal]').focus();
        }
    });
    id('ft-tanya').querySelector('[data-batal]').addEventListener('click', () => id('ft-tanya').close());

    // Hasil gagal selalu {gagal: pesan}, tidak pernah melempar.
    const minta = async (jalur, isi, cara = isi ? 'POST' : 'GET') => {
        const kepala = { Accept: 'application/json', 'X-CSRF-TOKEN': D.token };
        if (isi && !(isi instanceof FormData)) {
            kepala['Content-Type'] = 'application/json';
            isi = JSON.stringify(isi);
        }
        let r;
        try {
            r = await fetch(D.alamat + jalur, { method: cara, headers: kepala, body: isi });
        } catch {
            return { gagal: kata('Tidak dapat menghubungi server aplikasi.') };
        }
        const j = await r.json().catch(() => null);
        if (r.ok && j) {
            return j;
        }
        if (r.status === 409) { // sambungannya sudah tidak diingat server
            terputus();
        }
        const teks = r.status === 401 || r.status === 419 ? 'Sesi login berakhir. Muat ulang halaman.' : r.status === 413 ? 'Ukuran kiriman melebihi batas server.' : null;
        return { gagal: teks ? kata(teks) : (r.status < 500 && j?.message) || kata('Terjadi galat di server aplikasi. Coba lagi.'), selesai: [401, 409, 419].includes(r.status) };
    };
    // Garis miring di ujung menjaga nama yang diakhiri spasi; server merapikannya lagi.
    const jalurKirim = (p) => `${p}/`;

    // ====== AKUN DAN SAMBUNGAN ======
    const form = id('ft-form');
    const isian = form.elements;
    const gambarAkun = () => {
        id('ft-akun').innerHTML = D.akun.map((a) => `<li data-akun="${a.id}"${Number(isian.akun_id.value) === a.id ? ' class="is-aktif"' : ''}>
            <span class="ft-lambang">${ikon('server')}</span>
            <div><b>${aman(a.nama)}</b><small>${aman(a.protokol.toUpperCase())} · ${aman(a.host)}:${a.port}</small><small>${aman(a.username)}</small></div>
            <div class="ft-akun-aksi"><button type="button" class="rak-biru" data-pakai>${kata('Hubungkan')}</button>
            <button type="button" data-ubah-akun title="${kata('Ubah')}" aria-label="${kata('Ubah')} ${aman(a.nama)}">${ikon('sunting')}</button>
            <button type="button" data-hapus-akun title="${kata('Hapus')}" aria-label="${kata('Hapus')} ${aman(a.nama)}">${ikon('sampah')}</button></div></li>`).join('')
            || `<li class="ft-kosong">${kata('Belum ada akun tersimpan. Centang "Simpan akun ini" saat menghubungkan.')}</li>`;
    };
    const galat = (teks = '') => {
        id('ft-galat').textContent = teks;
        id('ft-galat').hidden = !teks;
    };
    const aturForm = () => {
        id('ft-pasif').hidden = isian.protokol.value === 'sftp';
        isian.nama_akun.hidden = !isian.simpan.checked;
        isian.port.placeholder = D.port[isian.protokol.value];
        const a = D.akun.find((x) => x.id === Number(isian.akun_id.value));
        id('ft-dari').hidden = !a;
        id('ft-dari').firstElementChild.textContent = a?.nama ?? '';
        isian.password.placeholder = a ? kata('Tersimpan, kosongkan untuk memakainya') : '';
    };
    const isiForm = (a) => {
        form.reset();
        isian.akun_id.value = a?.id ?? '';
        if (a) {
            isian.protokol.value = a.protokol;
            ['host', 'port', 'username', 'folder_awal'].forEach((k) => { isian[k].value = a[k] ?? ''; });
            isian.pasif.checked = a.pasif;
            isian.nama_akun.value = a.nama;
        }
        galat();
        aturForm();
        gambarAkun();
    };
    const terhubung = (s) => {
        D.sambungan = s;
        id('ft-mulai').hidden = Boolean(s);
        id('ft-jelajah').hidden = !s;
        if (s) {
            const a = D.akun.find((x) => x.id === s.akun_id);
            id('ft-server').textContent = a?.nama ?? `${s.username}@${s.host}`;
            id('ft-server-info').textContent = `${s.protokol.toUpperCase()} · ${a ? `${s.username}@` : ''}${s.host}:${s.port}`;
        }
    };
    const terputus = () => {
        S.isi = [];
        S.pilih.clear();
        terhubung(null);
        isiForm();
        history.replaceState(null, '', D.alamat);
    };
    const sambung = async (tombol) => {
        galat();
        const teks = tombol.querySelector('span') ?? tombol;
        const semula = teks.textContent;
        teks.textContent = kata('Menghubungkan...');
        const semua = id('ft-mulai').querySelectorAll('button');
        const kirim = new FormData(form); // dibaca sebelum tombolnya dikunci
        semua.forEach((b) => { b.disabled = true; });
        const r = await minta('/sambung', kirim);
        semua.forEach((b) => { b.disabled = false; });
        teks.textContent = semula;
        if (r.gagal) {
            galat(r.gagal);
            id('ft-galat').scrollIntoView({ block: 'nearest' });
            return;
        }
        D.akun = r.akun;
        isiForm();
        terhubung(r.sambungan);
        tampil(r.folder, r.isi, true);
        pesan('sukses', r.pesan);
    };
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        sambung(id('ft-sambung'));
    });
    form.addEventListener('change', (e) => {
        aturForm();
        if (e.target.name === 'protokol' && Object.values(D.port).includes(Number(isian.port.value))) {
            isian.port.value = ''; // port bawaan protokol sebelumnya
        }
        if (e.target.name === 'simpan' && e.target.checked) {
            isian.nama_akun.focus();
        }
    });

    // ====== ISI FOLDER ======
    const ukuran = (b) => {
        let i = 0;
        for (b = Number(b); b >= 1024 && i < 4; i++) {
            b /= 1024;
        }
        return `${i ? b.toLocaleString(document.documentElement.lang, { maximumFractionDigits: b < 10 ? 2 : 1 }) : b} ${['B', 'KB', 'MB', 'GB', 'TB'][i]}`;
    };
    const waktu = (t) => (t ? new Date(t * 1000).toLocaleString(document.documentElement.lang, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '-');
    const JENIS = { dok: 'pdf doc docx ppt pptx odt rtf', tabel: 'xls xlsx csv ods', arsip: 'zip rar 7z gz tar tgz bz2', gambar: 'jpg jpeg png gif webp svg bmp mp4 mp3 avi mkv', data: 'sql json xml kmz kml rsc backup cfg conf yml yaml' };
    const lencana = (x) => {
        const e = x.tipe === 'tautan' ? kata('tautan') : (/[^.]\.([a-z0-9]{1,6})$/i.exec(x.nama)?.[1] ?? '').toLowerCase();
        return `<span class="ft-jenis" data-j="${Object.keys(JENIS).find((k) => JENIS[k].split(' ').includes(e)) ?? ''}">${aman(e.slice(0, 6) || 'file')}</span>`;
    };
    const cekKotak = (x) => `<input type="checkbox" data-pilih="${aman(x.nama)}" aria-label="${kata('Pilih')} ${aman(x.nama)}"${S.pilih.has(x.nama) ? ' checked' : ''}>`;
    const tombolAksi = (aksi, gambar, teks, x) => `<button type="button" data-aksi="${aksi}" data-nama="${aman(x.nama)}" title="${kata(teks)}" aria-label="${kata(teks)} ${aman(x.nama)}">${ikon(gambar)}</button>`;
    const ubahHapus = (x) => tombolAksi('nama', 'sunting', 'Ganti nama', x) + tombolAksi('hapus', 'sampah', 'Hapus', x);

    const gambar = () => {
        const cari = id('ft-cari').value.trim().toLowerCase();
        const cocok = S.isi.filter((x) => x.nama.toLowerCase().includes(cari));
        const urut = (a, b) => (S.urut === 'nama' ? a.nama.localeCompare(b.nama, undefined, { numeric: true, sensitivity: 'base' }) : (a[S.urut] ?? 0) - (b[S.urut] ?? 0)) * (S.turun ? -1 : 1);
        const folder = cocok.filter((x) => x.tipe === 'folder').sort(S.urut === 'ukuran' ? undefined : urut);
        const file = cocok.filter((x) => x.tipe !== 'folder').sort(urut);
        id('ft-folder').innerHTML = folder.slice(0, S.batas).map((x) => `<div class="ft-kotak${S.pilih.has(x.nama) ? ' is-pilih' : ''}">${cekKotak(x)}<button type="button" class="ft-buka" data-aksi="buka" data-nama="${aman(x.nama)}">${ikon('folder')}<span><b>${aman(x.nama)}</b><small>${waktu(x.waktu)}</small></span></button><span class="ft-aksi">${ubahHapus(x)}</span></div>`).join('');
        id('ft-tabel').querySelector('tbody').innerHTML = file.slice(0, S.batas).map((x) => {
            const unduh = `${D.alamat}/unduh?path=${encodeURIComponent(jalurKirim(gabung(S.folder, x.nama)))}`;
            const nama = x.tipe === 'tautan' ? `<button type="button" data-aksi="buka" data-nama="${aman(x.nama)}">${aman(x.nama)}</button>` : `<a href="${unduh}" data-tanpa-memuat data-unduh>${aman(x.nama)}</a>`;
            return `<tr${S.pilih.has(x.nama) ? ' class="is-aktif"' : ''}><td>${cekKotak(x)}</td><td><span class="ft-nama">${lencana(x)}${nama}</span></td><td>${ukuran(x.ukuran)}</td><td>${waktu(x.waktu)}</td><td>${aman(x.izin || '-')}</td>
                <td><span class="ft-aksi"><a href="${unduh}" data-tanpa-memuat data-unduh title="${kata('Unduh')}" aria-label="${kata('Unduh')} ${aman(x.nama)}">${ikon('unduh')}</a>${ubahHapus(x)}</span></td></tr>`;
        }).join('');
        id('ft-tabel').hidden = !file.length;
        id('ft-tabel').querySelectorAll('[data-urut]').forEach((t) => (t.dataset.urut === S.urut ? t.parentElement.setAttribute('aria-sort', S.turun ? 'descending' : 'ascending') : t.parentElement.removeAttribute('aria-sort')));
        id('ft-kosong').hidden = cocok.length > 0;
        id('ft-kosong').textContent = kata(S.isi.length ? 'Tidak ada yang cocok dengan pencarian.' : 'Folder ini kosong. Seret file atau folder ke sini untuk mengimport.');
        const sisa = Math.max(folder.length, file.length) - S.batas;
        id('ft-lagi').hidden = sisa <= 0;
        id('ft-lagi').textContent = kata('Tampilkan :n lagi', { n: Math.min(sisa, TAMBAH) });
        id('ft-info').textContent = kata(':a folder, :b file (:c)', { a: folder.length, b: file.length, c: ukuran(file.reduce((n, x) => n + x.ukuran, 0)) });

        id('ft-terpilih').hidden = !S.pilih.size;
        id('ft-terpilih').firstElementChild.textContent = kata(':n dipilih', { n: S.pilih.size });
        id('ft-semua').checked = cocok.length > 0 && cocok.every((x) => S.pilih.has(x.nama));
        id('ft-semua').indeterminate = S.pilih.size > 0 && !id('ft-semua').checked;
    };
    const tampil = (folder, isi, catat) => {
        S.folder = folder;
        S.isi = isi;
        S.batas = TAMBAH;
        S.pilih.clear();
        id('ft-cari').value = '';
        const bagian = folder.split('/').filter(Boolean);
        id('ft-jejak').innerHTML = `<button type="button" data-ke="/" title="${kata('Folder paling atas')}" aria-label="${kata('Folder paling atas')}">${ikon('rumah')}</button>${bagian.map((b, i) => `<button type="button" data-ke="${aman(`/${bagian.slice(0, i + 1).join('/')}`)}">${aman(b)}</button>`).join('')}`;
        id('ft-jejak').lastElementChild.setAttribute('aria-current', 'location');
        const alamat = `${D.alamat}?folder=${encodeURIComponent(folder)}`;
        if (catat && location.href !== new URL(alamat, location).href) {
            history.pushState(null, '', alamat);
        }
        gambar();
    };
    let giliran = 0; // jawaban folder yang lama tidak menimpa folder yang dibuka sesudahnya
    const sibuk = (ya) => id('ft-lepas').setAttribute('aria-busy', ya);
    const buka = async (folder, catat = true) => {
        const ini = ++giliran;
        sibuk(true);
        const r = await minta(`/isi?path=${encodeURIComponent(jalurKirim(folder))}`);
        if (ini !== giliran) {
            return false;
        }
        sibuk(false);
        if (r.gagal) {
            pesan('gagal', r.gagal);
            return false;
        }
        tampil(r.folder, r.isi, catat);
        return true;
    };
    const lakukan = async (jalur, isi) => {
        sibuk(true);
        const folder = S.folder;
        const r = await minta(jalur, isi);
        sibuk(false);
        pesan(r.gagal ? 'gagal' : 'sukses', r.gagal ?? r.pesan);
        if (!r.selesai && S.folder === folder) {
            await buka(folder, false); // juga setelah gagal: sebagian mungkin sudah berubah
        }
    };
    const hapus = async (nama) => {
        const item = S.isi.filter((x) => nama.includes(x.nama));
        const dari = S.folder;
        const ya = await tanya({
            judul: item.length === 1 ? kata('Hapus ":a"?', { a: item[0].nama }) : kata('Hapus :n item?', { n: item.length }),
            teks: `${item.some((x) => x.tipe === 'folder') ? `${kata('Folder dihapus beserta seluruh isinya.')} ` : ''}${kata('File di server FTP yang dihapus tidak dapat dikembalikan.')}`,
            ya: kata('Ya, Hapus!'),
        });
        if (ya) {
            lakukan('/hapus', { item: item.map((x) => ({ path: jalurKirim(gabung(dari, x.nama)), folder: x.tipe === 'folder' })) });
        }
    };

    // ====== IMPORT ======
    const antre = id('ft-antre');
    const acak = () => Array.from(crypto.getRandomValues(new Uint8Array(12)), (b) => b.toString(16).padStart(2, '0')).join('');
    const kirimSatu = async (it, tujuan, maju) => {
        const kode = acak();
        let mulai = 0;
        do {
            if (S.henti) {
                return { gagal: kata('Dibatalkan.') };
            }
            const f = new FormData();
            const potongan = it.file.slice(mulai, mulai + D.potongan);
            Object.entries({ id: kode, mulai, ukuran: it.file.size, path: jalurKirim(tujuan), jalur: it.jalur, ...(it.bongkar ? { bongkar: 1 } : {}) }).forEach(([k, v]) => f.append(k, v));
            f.append('potongan', potongan, 'potongan');
            const r = await minta('/unggah', f);
            mulai += potongan.size;
            maju(mulai);
            if (!r.lanjut) {
                return r;
            }
        } while (true);
    };
    const impor = async (daftar) => {
        if (!daftar.length) {
            return;
        }
        if (S.sibuk) {
            pesan('gagal', kata('Import masih berjalan. Tunggu sampai selesai.'));
            return;
        }
        S.sibuk = true;
        const tujuan = S.folder;
        // Yang namanya sudah ada di folder ini ditanyakan dulu.
        const atas = [...new Set(daftar.map((x) => (x.bongkar ? x.jalur.replace(/\.zip$/i, '') : x.jalur.split('/')[0])))];
        const ada = atas.filter((n) => S.isi.some((x) => x.nama === n));
        if (ada.length && !await tanya({ judul: kata('Timpa yang sudah ada?'), teks: kata(':a sudah ada di folder ini. Isinya yang bernama sama akan ditimpa.', { a: ada.length > 1 ? kata(':a dan :n lainnya', { a: ada[0], n: ada.length - 1 }) : ada[0] }), ya: kata('Ya, Timpa') })) {
            S.sibuk = false;
            return;
        }
        S.henti = false;
        const [judul, kini, persen] = [antre.querySelector('b'), ...antre.querySelectorAll('p span')];
        const [stop, tutup] = [antre.querySelector('[data-stop]'), antre.querySelector('[data-tutup-antre]')];
        const total = daftar.reduce((n, x) => n + x.file.size, 0) || 1;
        const maju = (b) => {
            const p = Math.min(100, Math.floor((b / total) * 100));
            antre.querySelector('progress').value = p;
            persen.textContent = `${p}%`;
        };
        antre.querySelector('ul').innerHTML = '';
        judul.textContent = kata('Mengimport :n file ke :a', { n: daftar.length, a: tujuan });
        [antre.hidden, stop.hidden, tutup.hidden] = [false, false, true];
        maju(0);
        let [lewat, ok, gagal] = [0, 0, 0];
        for (const it of daftar) {
            kini.textContent = it.jalur;
            const r = await kirimSatu(it, tujuan, (b) => maju(lewat + b));
            lewat += it.file.size;
            maju(lewat);
            if (S.henti && r.gagal) {
                break;
            }
            r.gagal ? gagal++ : ok++;
            antre.querySelector('ul').insertAdjacentHTML('afterbegin', `<li${r.gagal ? ' class="is-gagal"' : ''}>${ikon(r.gagal ? 'silang' : 'centang')}<span>${aman(it.jalur)}${r.gagal || it.bongkar ? `<small>${aman(r.gagal ?? r.pesan)}</small>` : ''}</span></li>`);
            if (r.selesai) { // sesi atau sambungannya hilang: sisanya pasti gagal juga
                gagal = daftar.length - ok;
                break;
            }
        }
        S.sibuk = false;
        kini.textContent = '';
        judul.textContent = kata(S.henti ? 'Import dibatalkan: :a berhasil' : gagal ? 'Import selesai: :a berhasil, :b gagal' : 'Import selesai: :a berhasil', { a: ok, b: gagal });
        [stop.hidden, tutup.hidden] = [true, false];
        if (D.sambungan && S.folder === tujuan) {
            buka(tujuan, false);
        }
    };
    id('pilih-file').addEventListener('change', (e) => {
        impor([...e.target.files].map((f) => ({ file: f, jalur: f.name })));
        e.target.value = '';
    });
    id('pilih-folder').addEventListener('change', (e) => {
        impor([...e.target.files].map((f) => ({ file: f, jalur: f.webkitRelativePath || f.name })));
        e.target.value = '';
    });
    id('pilih-zip').addEventListener('change', (e) => {
        const file = [...e.target.files];
        const zip = file.filter((f) => /\.zip$/i.test(f.name));
        if (zip.length < file.length) {
            pesan('gagal', kata('Hanya file .zip yang bisa diekstrak.'));
        }
        impor(zip.map((f) => ({ file: f, jalur: f.name, bongkar: true })));
        e.target.value = '';
    });

    // Seret dan lepas, termasuk folder beserta isinya.
    const bacaMasukan = async (m, jalur = '') => {
        if (m.isFile) {
            return new Promise((ok) => { m.file((f) => ok([{ file: f, jalur: jalur + f.name }]), () => ok([])); });
        }
        const pembaca = m.createReader();
        const anak = [];
        for (;;) { // readEntries memberi paling banyak 100 sekali panggil
            const isi = await new Promise((ok) => { pembaca.readEntries(ok, () => ok([])); });
            if (!isi.length) {
                break;
            }
            anak.push(...isi);
        }
        const hasil = [];
        for (const a of anak) {
            hasil.push(...await bacaMasukan(a, `${jalur}${m.name}/`));
        }
        return hasil;
    };
    const area = id('ft-lepas');
    const bawaFile = (e) => e.dataTransfer?.types.includes('Files');
    let dalam = 0;
    area.addEventListener('dragenter', (e) => { if (bawaFile(e)) { e.preventDefault(); dalam++; area.classList.add('is-seret'); } });
    area.addEventListener('dragover', (e) => bawaFile(e) && e.preventDefault());
    area.addEventListener('dragleave', (e) => { if (bawaFile(e) && --dalam <= 0) { dalam = 0; area.classList.remove('is-seret'); } });
    area.addEventListener('drop', async (e) => {
        if (!bawaFile(e)) {
            return;
        }
        e.preventDefault();
        dalam = 0;
        area.classList.remove('is-seret');
        const masukan = [...e.dataTransfer.items].map((i) => i.webkitGetAsEntry?.()).filter(Boolean);
        const file = [...e.dataTransfer.files];
        impor(masukan.length ? (await Promise.all(masukan.map((m) => bacaMasukan(m)))).flat() : file.map((f) => ({ file: f, jalur: f.name })));
    });

    // ====== TOMBOL ======
    document.addEventListener('click', async (e) => {
        document.querySelectorAll('.ft .ekspor[open]').forEach((x) => x.contains(e.target) || x.removeAttribute('open'));
        if (e.target.closest('[data-unduh]')) {
            S.unduh = Date.now();
            pesan('info', kata('Menyiapkan unduhan...'));
            return;
        }
        const t = e.target.closest('button');
        const x = t?.dataset;
        if (!x) {
            return;
        }
        const akun = D.akun.find((a) => a.id === Number(t.closest('[data-akun]')?.dataset.akun));
        if ('pakai' in x) {
            isiForm(akun);
            sambung(document.querySelector(`[data-akun="${akun.id}"] [data-pakai]`));
        } else if ('ubahAkun' in x) {
            isiForm(akun);
            isian.simpan.checked = true;
            aturForm();
            isian.host.focus();
        } else if ('hapusAkun' in x) {
            if (await tanya({ judul: kata('Hapus akun tersimpan?'), teks: kata('Akun ":a" dihapus dari daftar. File di servernya tidak berubah.', { a: akun.nama }), ya: kata('Ya, Hapus!') })) {
                const r = await minta(`/akun/${akun.id}`, undefined, 'DELETE');
                pesan(r.gagal ? 'gagal' : 'sukses', r.gagal ?? r.pesan);
                if (r.akun) {
                    D.akun = r.akun;
                    isiForm();
                }
            }
        } else if ('lepas' in x) {
            isiForm();
            isian.host.focus();
        } else if ('putus' in x) {
            if (S.sibuk) {
                pesan('gagal', kata('Import masih berjalan. Tunggu sampai selesai.'));
                return;
            }
            const r = await minta('/putus', {});
            if (r.gagal) {
                pesan('gagal', r.gagal);
            } else {
                terputus();
                pesan('sukses', r.pesan);
            }
        } else if (x.ke) {
            buka(x.ke);
        } else if ('segar' in x) {
            buka(S.folder, false);
        } else if ('folderBaru' in x) {
            const folder = S.folder;
            const nama = await tanya({ judul: kata('Folder Baru'), ya: kata('Buat'), isian: '' });
            if (nama) {
                lakukan('/folder', { path: jalurKirim(folder), nama });
            }
        } else if (x.import) {
            t.closest('details').removeAttribute('open');
            id(`pilih-${x.import}`).click();
        } else if (x.urut) {
            S.turun = S.urut === x.urut && !S.turun;
            S.urut = x.urut;
            gambar();
        } else if (x.aksi === 'buka') {
            buka(gabung(S.folder, x.nama));
        } else if (x.aksi === 'hapus') {
            hapus([x.nama]);
        } else if (x.aksi === 'nama') {
            const path = jalurKirim(gabung(S.folder, x.nama));
            const nama = await tanya({ judul: kata('Ganti Nama'), ya: kata('Simpan'), isian: x.nama });
            if (nama && nama !== x.nama) {
                lakukan('/nama', { path, nama });
            }
        } else if ('hapusTerpilih' in x) {
            hapus([...S.pilih]);
        } else if ('batalPilih' in x) {
            S.pilih.clear();
            gambar();
        } else if (t.id === 'ft-lagi') {
            S.batas += TAMBAH;
            gambar();
        } else if ('stop' in x) {
            S.henti = true;
            t.hidden = true;
        } else if ('tutupAntre' in x) {
            antre.hidden = true;
        }
    });
    area.addEventListener('change', (e) => {
        const nama = e.target.dataset.pilih;
        if (nama !== undefined) {
            e.target.checked ? S.pilih.add(nama) : S.pilih.delete(nama);
        } else if (e.target.id === 'ft-semua') {
            const cari = id('ft-cari').value.trim().toLowerCase();
            const cocok = S.isi.filter((x) => x.nama.toLowerCase().includes(cari));
            S.pilih = new Set(e.target.checked ? cocok.map((x) => x.nama) : []);
        } else {
            return;
        }
        gambar();
        if (nama !== undefined) { // digambar ulang: kembalikan fokus keyboard
            [...area.querySelectorAll('[data-pilih]')].find((k) => k.dataset.pilih === nama)?.focus({ preventScroll: true });
        }
    });
    id('ft-cari').addEventListener('input', () => {
        S.batas = TAMBAH;
        S.pilih.clear(); // yang tersembunyi tidak boleh ikut terhapus
        gambar();
    });

    // Import yang sedang berjalan dihitung sebagai aktivitas, dan halamannya tidak ditutup diam-diam.
    setInterval(() => S.sibuk && window.KeluarOtomatis?.aktif(), 30000);
    addEventListener('beforeunload', (e) => {
        if (S.sibuk && Date.now() - (S.unduh ?? 0) > 2000) {
            e.preventDefault();
        }
    });
    const folderAlamat = () => new URLSearchParams(location.search).get('folder');
    addEventListener('popstate', () => D.sambungan && buka(folderAlamat() ?? D.sambungan.awal, false));

    isiForm();
    terhubung(D.sambungan);
    if (D.sambungan) {
        tampil(folderAlamat() ?? D.sambungan.awal, [], false);
        id('ft-kosong').hidden = true;
        const awal = D.sambungan.awal;
        buka(S.folder, false).then((ok) => ok || !D.sambungan || S.folder === awal || buka(awal, false));
    }
})();
