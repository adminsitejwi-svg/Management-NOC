// Data Rak DC: saringan, dua tabel, gambar rak, dan pop up. Satu Data Center dan satu rak selalu terpilih sejak awal.
(() => {
    const id = (nama) => document.getElementById(nama);
    const D = JSON.parse(id('data-rak').textContent);
    const kata = (k, isi = {}) => (D.kata[k] ?? k).replace(/:([a-z])(?![a-z])/g, (semua, n) => isi[n] ?? semua);
    const aman = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const ikon = (nama) => id(`ikon-${nama}`).innerHTML;
    const banding = new Intl.Collator(document.documentElement.lang === 'en' ? 'en-US' : 'id-ID', { numeric: true, sensitivity: 'base' });
    const ada = (v) => v !== null && v !== undefined && String(v).trim() !== '';
    const satuan = (v, s) => (ada(v) ? `${Number(v)}${s}` : '');
    const labelU = (p, sela = '-') => {
        if (!ada(p.posisi_u)) {
            return '';
        }
        const atas = Math.round((p.posisi_u + p.ukuran_u - 1) * 100) / 100;
        return `U${p.posisi_u}${atas > p.posisi_u ? `${sela}U${atas}` : ''}`;
    };
    const status = (s) => kata(Number(s) ? 'Aktif' : 'Nonaktif');
    const tanggal = (t) => (t ? String(t).slice(0, 10).split('-').reverse().join('/') : '');

    // ====== DATA ======
    const warna = new Map(D.warna);
    const petaDc = new Map(D.dc.map((d) => [d.id, d]));
    D.dc.forEach((d) => { d.teks = `${d.kode_dc} - ${d.nama_dc}`; });
    D.rak.forEach((r) => {
        r.dc = petaDc.get(r.data_center_id);
        r.isi = D.perangkat.filter((p) => p.data_rak_id === r.id);
        // Perangkat yang belum ditempatkan tidak memakai U.
        r.terpakai = Math.round(r.isi.reduce((n, p) => n + (ada(p.posisi_u) ? p.ukuran_u : 0), 0) * 100) / 100;
        r.persen = Math.min(100, Math.round(r.terpakai / r.ukuran_u * 100));
    });
    const urutRak = (a, b) => banding.compare(a.dc.kode_dc, b.dc.kode_dc) || banding.compare(a.kode_rak, b.kode_rak);
    D.rak.sort(urutRak);
    const petaRak = new Map(D.rak.map((r) => [r.id, r]));
    D.perangkat.forEach((p) => { p.rak = petaRak.get(p.data_rak_id); });
    D.perangkat.sort((a, b) => urutRak(a.rak, b.rak) || (b.posisi_u ?? -1) - (a.posisi_u ?? -1));
    const daftar = { dc: D.dc, rak: D.rak, perangkat: D.perangkat };
    const cariData = (jenis, n) => daftar[jenis].find((x) => x.id === Number(n));

    // ====== SARINGAN (tetap sama setelah simpan / hapus) ======
    const F = { dc: 0, rak: 0, cari: '', cariRak: '', cariPerangkat: '' };
    const KUNCI = 'rak-dc.saring';
    const KUNCI_GULIR = 'rak-dc.gulir';
    const simpanSesi = (k, v) => { try { sessionStorage.setItem(k, JSON.stringify(v)); } catch { /* penyimpanan diblokir: saringan kembali ke awal */ } };
    const bacaSesi = (k) => { try { return JSON.parse(sessionStorage.getItem(k)); } catch { return null; } };
    const dcPertama = () => D.dc[0]?.id ?? 0;
    const rakPertama = () => D.rak.find((r) => r.data_center_id === F.dc)?.id ?? 0;

    // ====== TABEL ======
    const aksi = (jenis, d, kode, tulis) => `<span class="rak-aksi">${[['ubah', 'sunting', 'Edit'], ['hapus', 'sampah', kata('Hapus')], ['lihat', 'mata', tulis ? 'View' : kata('Lihat')]].map(([a, i, t]) =>
        `<button type="button" data-aksi="${a}" data-jenis="${jenis}" data-id="${d.id}" title="${t}" aria-label="${t} ${aman(kode)}">${ikon(i)}${tulis ? ` ${t}` : ''}</button>`).join('')}</span>`;
    const lencana = (s) => `<span class="rak-lencana ${Number(s) ? 'hijau' : 'merah'}">${status(s)}</span>`;
    const potong = (v) => `<span class="rak-nama" title="${aman(v)}">${aman(ada(v) ? v : '-')}</span>`;
    const pilihRak = (r) => `<button type="button" class="rak-pilih-rak" data-rak="${r.id}" title="${kata('Lihat di Visual Rak')}">${aman(r.kode_rak)}</button>`;
    const warnaPakai = (r) => (r.persen >= 90 ? '#f87171' : r.persen >= 70 ? '#fcb859' : 'var(--rak-aksen)');
    const namaDc = (r) => `${r.dc.kode_dc} ${r.dc.nama_dc}`;

    // Tiap kolom: [judul, teks(d) untuk cari, ekspor & urut, html(d, nomor), nilai(d) untuk urut]. Tanpa teks = tidak bisa diurutkan.
    const KOLOM = {
        rak: [
            ['Kode', (r) => r.kode_rak, pilihRak],
            ['Aksi', null, (r) => aksi('rak', r, r.kode_rak, false)],
            ['Nama', (r) => r.nama_rak, (r) => potong(r.nama_rak)],
            ['Kapasitas yang Dipakai', (r) => `${r.terpakai} / ${r.ukuran_u}U ${r.persen}%`, (r) => `<span class="rak-kapsul" style="--c:${warnaPakai(r)};--isi-persen:${r.persen}%"><span>${r.terpakai} / ${r.ukuran_u}U <b>${r.persen}%</b></span><i></i></span>`, (r) => r.persen],
            ['Data Center', namaDc],
            ['Ukuran', (r) => `${r.ukuran_u}U`],
            ['Tinggi', (r) => satuan(r.tinggi_cm, ' cm')],
            ['Lebar', (r) => satuan(r.lebar_cm, ' cm')],
            ['Kedalaman', (r) => satuan(r.kedalaman_cm, ' cm')],
            ['Lokasi Rak', (r) => r.lokasi_rak],
            ['Kapasitas Listrik', (r) => r.kapasitas_listrik],
            ['Jumlah Perangkat', (r) => r.isi.length],
            ['Status', (r) => status(r.status), (r) => lencana(r.status)],
            ['Keterangan', (r) => r.keterangan, (r) => potong(r.keterangan)],
        ],
        perangkat: [
            ['No', null, (p, nomor) => nomor],
            ['Aksi', null, (p) => aksi('perangkat', p, p.kode_perangkat, true)],
            ['Data Center', (p) => namaDc(p.rak)],
            ['Rak', (p) => p.rak.kode_rak, (p) => pilihRak(p.rak)],
            ['Posisi', (p) => labelU(p) || kata('Belum ditempatkan'), (p) => labelU(p) || `<span class="rak-lencana kuning">${kata('Belum ditempatkan')}</span>`, (p) => p.posisi_u ?? -1],
            ['Kode', (p) => p.kode_perangkat],
            ['Nama Perangkat', (p) => p.nama_perangkat],
            ['Jenis', (p) => p.jenis_perangkat],
            ['Merk / Model', (p) => [p.merk, p.model].filter(ada).join(' ')],
            ['Serial Number', (p) => p.serial_number],
            ['IP Address', (p) => p.ip_address],
            ['MAC Address', (p) => p.mac_address],
            ['Tanggal Pasang', (p) => tanggal(p.tanggal_pasang), null, (p) => p.tanggal_pasang ?? ''],
            ['Status', (p) => status(p.status), (p) => lencana(p.status)],
        ],
    };
    Object.entries(KOLOM).forEach(([jenis, kolom]) => daftar[jenis].forEach((d) => {
        d.teksCari = kolom.filter((k) => k[1]).map((k) => k[1](d) ?? '').join(' ').toLowerCase();
    }));
    const T = { rak: { hal: 0, per: 5, urut: null, arah: 1 }, perangkat: { hal: 0, per: 10, urut: null, arah: 1 } };

    const cocok = (jenis) => {
        const semua = F.cari.toLowerCase().split(/\s+/).filter(Boolean);
        const sendiri = (jenis === 'rak' ? F.cariRak : F.cariPerangkat).trim().toLowerCase();
        // Rak yang dipilih hanya menyaring perangkat; daftar rak di Data Center itu tetap tampil semua.
        const hasil = daftar[jenis].filter((d) => (jenis === 'rak' ? d : d.rak).data_center_id === F.dc
            && (jenis === 'rak' || d.data_rak_id === F.rak)
            && semua.every((k) => d.teksCari.includes(k)) && d.teksCari.includes(sendiri));
        const { urut, arah } = T[jenis];
        if (urut !== null) {
            const nilai = KOLOM[jenis][urut][3] ?? KOLOM[jenis][urut][1];
            hasil.sort((a, b) => {
                const [x, y] = [nilai(a) ?? '', nilai(b) ?? ''];
                return arah * (typeof x === 'number' ? x - y : banding.compare(x, y));
            });
        }
        return hasil;
    };

    // Halaman pertama, terakhir, dan sekitar yang sedang dibuka: 1 … 4 5 6 … 12
    const nomorHalaman = (kini, n) => [...Array(n).keys()].filter((i) => n <= 7 || i === 0 || i === n - 1 || Math.abs(i - kini) <= 1);

    const gambarTabel = (jenis) => {
        const t = id(`tabel-${jenis}`);
        const s = T[jenis];
        const baris = cocok(jenis);
        const per = s.per || Math.max(1, baris.length);
        const jumlahHal = Math.max(1, Math.ceil(baris.length / per));
        s.hal = Math.min(s.hal, jumlahHal - 1);
        const mulai = s.hal * per;
        const tampak = baris.slice(mulai, mulai + per);

        t.tHead.rows[0].innerHTML = KOLOM[jenis].map(([judul, teks], i) => (teks
            ? `<th scope="col"${s.urut === i ? ` aria-sort="${s.arah > 0 ? 'ascending' : 'descending'}"` : ''}><button type="button" data-urut="${i}">${kata(judul)} ${ikon('bawah')}</button></th>`
            : `<th scope="col">${kata(judul)}</th>`)).join('');
        t.tBodies[0].innerHTML = tampak.map((d, n) => `<tr${jenis === 'rak' && d.id === F.rak ? ' class="is-aktif"' : ''}>${KOLOM[jenis].map(([, teks, html]) =>
            `<td>${html ? html(d, mulai + n + 1) : aman(ada(teks(d)) ? teks(d) : '-')}</td>`).join('')}</tr>`).join('')
            || `<tr><td class="kosong" colspan="${KOLOM[jenis].length}">${kata(daftar[jenis].length ? 'Tidak ada data yang cocok' : 'Data belum tersedia')}</td></tr>`;

        const panel = id(`panel-${jenis}`);
        panel.querySelector('[data-info]').textContent = kata('Menampilkan :a - :b dari :n data', { a: tampak.length ? mulai + 1 : 0, b: mulai + tampak.length, n: baris.length })
            + (baris.length < daftar[jenis].length ? ` ${kata('(disaring dari :n data)', { n: daftar[jenis].length })}` : '');
        const nomor = nomorHalaman(s.hal, jumlahHal);
        panel.querySelector('[data-halaman]').innerHTML = `<button type="button" data-hal="${s.hal - 1}"${s.hal ? '' : ' disabled'}>${kata('Sebelumnya')}</button>`
            + nomor.map((i, n) => `${n && i - nomor[n - 1] > 1 ? '<span>…</span>' : ''}<button type="button" data-hal="${i}"${i === s.hal ? ' aria-current="page"' : ''}>${i + 1}</button>`).join('')
            + `<button type="button" data-hal="${s.hal + 1}"${s.hal < jumlahHal - 1 ? '' : ' disabled'}>${kata('Selanjutnya')}</button>`;
    };

    // ====== KOTAK DATA CENTER ======
    id('dc-pils').innerHTML = D.dc.map((d, i) => {
        const rak = D.rak.filter((r) => r.dc === d);
        return `<button type="button" class="dc-pil" style="--c:${D.palet[i % D.palet.length]}" data-dc="${d.id}" title="${kata('Klik untuk menampilkan data Data Center ini')}">${ikon('gedung')}<b>${aman(d.kode_dc)}</b><span>${aman(d.nama_dc)}</span>
            <small>${kata(':r rak · :p perangkat', { r: rak.length, p: rak.reduce((n, r) => n + r.isi.length, 0) })}${Number(d.status) ? '' : ` · ${status(0)}`}</small></button>`;
    }).join('') || `<p class="rk-meta">${kata('Belum ada Data Center.')}</p>`;

    // ====== VISUAL RAK ======
    const tombolPerangkat = (p, kelas, gaya, isi) => `<button type="button" class="${kelas}" style="--c:${warna.get(p.jenis_perangkat)};${gaya}" data-aksi="lihat" data-jenis="perangkat" data-id="${p.id}" title="${aman(`${p.kode_perangkat} - ${p.nama_perangkat}${ada(p.posisi_u) ? ` (${labelU(p)})` : ''}`)}">${isi}</button>`;
    const gambarRak = () => {
        const dc = petaDc.get(F.dc);
        const r = petaRak.get(F.rak);
        id('rk-dc').textContent = r ? dc.teks : '';
        if (!r) {
            id('rk-area').innerHTML = dc
                ? `<p class="rk-meta">${aman(kata(':x belum punya rak.', { x: dc.teks }))} <button type="button" data-tambah="rak">${kata('Tambah Rak')}</button></p>`
                : `<p class="rk-kosong">${ikon('server')}${kata('Tambahkan Data Center dan Rak untuk melihat visualnya.')}</p>`;
            return;
        }
        const tinggi = Math.ceil(r.ukuran_u);
        const nomor = Array.from({ length: tinggi }, (_, i) => tinggi - i);
        const deret = (sisi) => `<div class="rk-nomor ${sisi}" aria-hidden="true">${nomor.map((u) => `<span style="--i:${u}">${u}</span>`).join('')}</div>`;
        const info = [['Tinggi', satuan(r.tinggi_cm, ' cm')], ['Lebar', satuan(r.lebar_cm, ' cm')], ['Kedalaman', satuan(r.kedalaman_cm, ' cm')], ['Lokasi Rak', r.lokasi_rak], ['Kapasitas Listrik', r.kapasitas_listrik]];
        const lepas = r.isi.filter((p) => !ada(p.posisi_u));

        id('rk-area').innerHTML = `<div class="rk-rak${Number(r.status) ? '' : ' is-nonaktif'}">
            <div class="rk-kepala"><div>
                <div class="rk-nama" title="${aman(r.nama_rak)}">${aman(r.kode_rak)} · ${aman(r.nama_rak)}</div>
                <dl class="rk-info">${info.map(([j, v]) => `<div><dt>${kata(j)}</dt><dd title="${aman(v)}">${aman(ada(v) ? v : '-')}</dd></div>`).join('')}</dl>
            </div><button type="button" class="rk-detail" data-aksi="lihat" data-jenis="rak" data-id="${r.id}" title="${kata('Detail rak')}" aria-label="${kata('Detail rak')} ${aman(r.kode_rak)}">${ikon('mata')}</button></div>
            <p class="rk-meta">${kata('Terpakai :a dari :b (:c%) · :n perangkat', { a: r.terpakai, b: `${r.ukuran_u}U`, c: r.persen, n: r.isi.length })}</p>
            <span class="rk-bar" style="--c:${r.persen >= 90 ? '#dc2626' : r.persen >= 70 ? '#d97706' : '#16a34a'};--isi-persen:${r.persen}%"></span>
            <div class="rk-bingkai"><div>${deret('kiri')}${deret('kanan')}<div class="rk-badan" style="--n:${r.ukuran_u}">
                ${nomor.map((u) => `<button type="button" class="rk-slot" style="--i:${u}" data-slot="${u}">+ ${kata('Tambah di U:n', { n: u })}</button>`).join('')}
                ${r.isi.filter((p) => ada(p.posisi_u)).map((p) => tombolPerangkat(p, `rk-alat${Number(p.status) ? '' : ' is-nonaktif'}`, `--p:${p.posisi_u - 1};--s:${p.ukuran_u}`, `<b>${aman(p.kode_perangkat)}</b><span>${aman(p.nama_perangkat)}</span><small>${labelU(p)}</small>`)).join('')}
            </div></div></div>
            ${lepas.length ? `<div class="rk-lepas">${kata('Belum ditempatkan (:n):', { n: lepas.length })}<br>${lepas.map((p) => tombolPerangkat(p, '', '', aman(p.kode_perangkat))).join('')}</div>` : ''}
        </div>`;
    };

    // Yang tidak cocok dengan pencarian diredupkan.
    const tandai = () => {
        const k = F.cari.trim().toLowerCase();
        const memuat = (isi) => isi.join(' ').toLowerCase().includes(k);
        id('rk-area').classList.toggle('is-mencari', k !== '');
        id('rk-area').querySelectorAll('[data-jenis="perangkat"]').forEach((e) => {
            const p = cariData('perangkat', e.dataset.id);
            e.classList.toggle('is-cocok', memuat([p.kode_perangkat, p.nama_perangkat, p.jenis_perangkat, p.merk, p.model, p.serial_number, p.ip_address, p.mac_address]));
        });
        document.querySelectorAll('.dc-pil').forEach((e) => {
            const d = petaDc.get(Number(e.dataset.dc));
            e.setAttribute('aria-pressed', d.id === F.dc);
            e.classList.toggle('is-redup', !memuat([d.kode_dc, d.nama_dc, d.gedung, d.pic, d.alamat]));
        });
    };

    let tergambar = null;
    const terapkan = () => {
        id('cari-semua').value = F.cari;
        id('cari-rak').value = F.cariRak;
        id('cari-perangkat').value = F.cariPerangkat;
        id('dc-aksi').hidden = !F.dc;
        if (tergambar !== `${F.dc}/${F.rak}`) {
            tergambar = `${F.dc}/${F.rak}`;
            gambarRak();
        }
        tandai();
        // Rak yang dipilih selalu ada di halaman tabel yang tampil.
        T.rak.hal = Math.max(0, Math.floor(cocok('rak').findIndex((r) => r.id === F.rak) / T.rak.per));
        T.perangkat.hal = 0;
        gambarTabel('rak');
        gambarTabel('perangkat');
        simpanSesi(KUNCI, F);
    };
    // Di layar sempit panelnya tidak punya gulungan sendiri, jadi halamannya yang digeser.
    const tampilkanRak = () => {
        const panel = id('panel-visual');
        const rak = id('rk-area').firstElementChild;
        if (getComputedStyle(panel).overflowY === 'visible') {
            rak.scrollIntoView({ block: 'start' });
        } else {
            panel.scrollTop += rak.getBoundingClientRect().top - id('judul-visual').getBoundingClientRect().bottom - 12;
        }
    };

    // ====== POP UP ======
    /** Tanpa hapus = pemberitahuan saja. */
    const tanya = (judul, teks, hapus = null) => {
        const d = id('dialog-tanya');
        d.querySelector('h2').textContent = judul;
        d.querySelector('p').textContent = teks;
        d.querySelector('[data-ya]').hidden = !hapus;
        d.querySelector('[data-tutup]').textContent = hapus ? kata('Batal') : 'OK';
        if (hapus) {
            d.querySelector('form').action = hapus;
        }
        d.showModal();
    };
    const JENIS = { dc: ['Data Center', 'kode_dc'], rak: [kata('Rak'), 'kode_rak'], perangkat: [kata('Perangkat'), 'kode_perangkat'] };
    const alamat = (jenis, n) => `${D.alamat}/${jenis}${n ? `/${n}` : ''}`;

    const isiPilihanRak = (dc) => {
        const pilihan = D.rak.filter((r) => r.data_center_id === Number(dc));
        const petunjuk = !dc ? '-- Pilih Data Center dulu --' : pilihan.length ? '-- Pilih Rak --' : 'Data Center ini belum punya rak';
        id('perangkat-data_rak_id').replaceChildren(new Option(kata(petunjuk), ''), ...pilihan.map((r) => new Option(`${r.kode_rak} - ${r.nama_rak} (${r.ukuran_u}U)`, r.id)));
    };

    // Rentang U yang masih kosong, dihitung dalam seperseratus U.
    let sedangDiubah = 0;
    const sisaU = () => {
        const r = petaRak.get(Number(id('perangkat-data_rak_id').value));
        if (!r) {
            id('sisa-u').textContent = '';
            return;
        }
        const batas = Math.round((r.ukuran_u + 1) * 100);
        const kosong = [];
        let kursor = 100;
        r.isi.filter((p) => ada(p.posisi_u) && p.id !== sedangDiubah)
            .map((p) => [Math.round(p.posisi_u * 100), Math.round((p.posisi_u + p.ukuran_u) * 100)])
            .sort((a, b) => a[0] - b[0])
            .forEach(([a, b]) => {
                if (a > kursor) {
                    kosong.push([kursor, a]);
                }
                kursor = Math.max(kursor, b);
            });
        if (kursor < batas) {
            kosong.push([kursor, batas]);
        }
        const teks = kosong.map(([a, b]) => `U${a / 100}${b - 100 > a ? `-U${(b - 100) / 100}` : ''}`).join(', ');
        id('sisa-u').textContent = `${kata('Tinggi rak :u.', { u: `${r.ukuran_u}U` })} ${teks ? kata('U kosong: :x', { x: teks }) : kata('Rak sudah penuh.')}`;
    };
    id('perangkat-data_center_id').addEventListener('change', (e) => { isiPilihanRak(e.target.value); sisaU(); });
    id('perangkat-data_rak_id').addEventListener('change', sisaU);

    const bukaForm = (jenis, data = {}, pesan = '') => {
        if (jenis === 'rak' && !D.dc.length) {
            return tanya(kata('Belum Bisa'), kata('Tambahkan Data Center lebih dulu.'));
        }
        if (jenis === 'perangkat' && !D.rak.length) {
            return tanya(kata('Belum Bisa'), kata('Tambahkan Rak lebih dulu.'));
        }
        const isi = { ...data };
        const d = id(`dialog-${jenis}`);
        const f = d.querySelector('form');
        f.reset();
        f.querySelector('.rak-galat')?.remove();
        f.action = alamat(jenis, isi.id);
        f.elements._method.value = isi.id ? 'put' : 'post';
        d.querySelector('h2').textContent = isi.id ? `Edit ${JENIS[jenis][0]}` : kata('Tambah :x', { x: JENIS[jenis][0] });
        if (jenis === 'dc') {
            isi.kode_dc = isi.id ? cariData('dc', isi.id)?.kode_dc : D.kodeBaru;
        }
        if (jenis === 'perangkat') {
            isi.data_center_id = petaRak.get(Number(isi.data_rak_id))?.data_center_id ?? isi.data_center_id ?? '';
            isiPilihanRak(isi.data_center_id);
        }
        [...f.elements].filter((e) => e.name && !e.name.startsWith('_') && ada(isi[e.name])).forEach((e) => {
            e.value = e.name === 'status' ? Number(isi.status) : isi[e.name];
        });
        if (jenis === 'perangkat') {
            sedangDiubah = Number(isi.id ?? 0);
            sisaU();
        }
        if (pesan) {
            f.prepend(Object.assign(document.createElement('p'), { className: 'rak-galat', role: 'alert', textContent: pesan }));
        }
        d.showModal();
        d.scrollTop = 0;
    };

    // [judul, isi, selebar pop up]
    const DETAIL = {
        dc: (d) => [['Kode DC', d.kode_dc], ['Nama DC', d.nama_dc], ['Gedung', d.gedung], ['Lantai', d.lantai], ['PIC', d.pic], ['Kontak', d.kontak], ['Status', status(d.status)], ['Dibuat', d.created_at], ['Alamat', d.alamat, true], ['Keterangan', d.keterangan, true]],
        rak: (r) => [['Data Center', r.dc.teks], ['Kode Rak', r.kode_rak], ['Nama Rak', r.nama_rak], ['Ukuran', `${r.ukuran_u}U`], ['Tinggi', satuan(r.tinggi_cm, ' cm')], ['Lebar', satuan(r.lebar_cm, ' cm')], ['Kedalaman', satuan(r.kedalaman_cm, ' cm')],
            ['Lokasi Rak', r.lokasi_rak], ['Kapasitas Listrik', r.kapasitas_listrik], ['Status', status(r.status)], ['Keterangan', r.keterangan, true]],
        perangkat: (p) => [['Data Center', p.rak.dc.teks], ['Rak', `${p.rak.kode_rak} - ${p.rak.nama_rak}`], ['Posisi', labelU(p, ' - ') || kata('Belum ditempatkan')], ['Ukuran', `${p.ukuran_u}U`], ['Kode Perangkat', p.kode_perangkat], ['Nama Perangkat', p.nama_perangkat],
            ['Jenis', p.jenis_perangkat], ['Merk', p.merk], ['Model', p.model], ['Serial Number', p.serial_number], ['IP Address', p.ip_address], ['MAC Address', p.mac_address], ['Tanggal Pasang', tanggal(p.tanggal_pasang)], ['Status', status(p.status)], ['Keterangan', p.keterangan, true]],
    };
    const AKSI = {
        lihat: (jenis, d) => {
            const dialog = id('dialog-detail');
            id('judul-detail').textContent = kata('Detail :x', { x: JENIS[jenis][0] });
            id('isi-detail').innerHTML = DETAIL[jenis](d).map(([j, v, penuh]) => `<div${penuh ? ' class="penuh"' : ''}><dt>${kata(j)}</dt><dd>${aman(ada(v) ? v : '-')}</dd></div>`).join('');
            dialog.querySelectorAll('[data-aksi]').forEach((b) => Object.assign(b.dataset, { jenis, id: d.id }));
            dialog.showModal();
            dialog.scrollTop = 0;
        },
        ubah: bukaForm,
        hapus: (jenis, d) => tanya(kata('Hapus :x?', { x: JENIS[jenis][0] }), kata(':x akan dihapus dan tidak dapat dikembalikan.', { x: d[JENIS[jenis][1]] }), alamat(jenis, d.id)),
    };
    const TAMBAH = {
        dc: {},
        rak: () => ({ data_center_id: F.dc }),
        perangkat: () => ({ data_center_id: F.dc, data_rak_id: F.rak, ukuran_u: 1 }),
    };

    // ====== EKSPOR: baris yang sedang tersaring, tanpa kolom Aksi ======
    const ekspor = async (jenis, cara) => {
        const kolom = KOLOM[jenis].filter(([j]) => j !== 'Aksi');
        const baris = cocok(jenis).map((d, i) => kolom.map(([, teks]) => (teks ? String(ada(teks(d)) ? teks(d) : '-') : String(i + 1))));
        if (!baris.length) {
            return tanya(kata('Data Kosong'), kata('Tidak ada data yang bisa diexport.'));
        }
        const isi = [kolom.map(([j]) => kata(j)), ...baris];
        const nama = `Data Rak DC - Data ${jenis === 'rak' ? 'Rak' : 'Perangkat'}`;
        const E = window.Ekspor;
        if (cara === 'pdf') {
            return E.cetak(nama, isi);
        }
        if (cara !== 'salin') {
            return E.unduh(`${nama}.${cara}`, E[cara](isi));
        }
        try {
            await navigator.clipboard.writeText(isi.map((b) => b.map((s) => s.replace(/\s+/g, ' ')).join('\t')).join('\n'));
            return tanya(kata('Data disalin'), kata(':n baris disalin.', { n: baris.length }));
        } catch {
            return tanya(kata('Belum Bisa'), kata('Data gagal disalin.'));
        }
    };

    // ====== TOMBOL ======
    document.addEventListener('click', (e) => {
        document.querySelectorAll('.rak-ekspor[open]').forEach((x) => x.contains(e.target) || x.removeAttribute('open'));
        // Klik di luar kotak menutup pop up detail saja; form tetap terbuka supaya isiannya tidak hilang.
        if (e.target === id('dialog-detail')) {
            const k = e.target.getBoundingClientRect();
            if (e.clientX < k.left || e.clientX > k.right || e.clientY < k.top || e.clientY > k.bottom) {
                e.target.close();
            }
        }
        const b = e.target.closest('button');
        const x = b?.dataset;
        if (!x) {
            return;
        }
        if ('tutup' in x) {
            b.closest('dialog').close();
        } else if (x.aksi) {
            const jenis = x.jenis ?? 'dc';
            const d = cariData(jenis, x.id ?? F.dc);
            b.closest('dialog')?.close();
            // Data hasil sinkron hanya bisa diubah di portal asalnya.
            if (x.aksi !== 'lihat' && d.id < D.portal) {
                tanya(kata('Belum Bisa'), kata('portal'));
            } else {
                AKSI[x.aksi](jenis, d);
            }
        } else if (x.tambah) {
            const awal = TAMBAH[x.tambah];
            bukaForm(x.tambah, typeof awal === 'function' ? awal() : awal);
        } else if (x.slot) {
            bukaForm('perangkat', { data_rak_id: F.rak, posisi_u: x.slot, ukuran_u: 1 });
        } else if (x.ekspor) {
            b.closest('details').removeAttribute('open');
            ekspor(x.tabel, x.ekspor);
        } else if (x.dc) {
            // Kotak yang sedang aktif diklik lagi = kembali ke Data Center pertama.
            F.dc = F.dc === Number(x.dc) ? dcPertama() : Number(x.dc);
            F.rak = rakPertama();
            terapkan();
        } else if (x.rak) {
            const tabel = b.closest('table').id;
            F.rak = tabel === 'tabel-rak' && F.rak === Number(x.rak) ? rakPertama() : Number(x.rak);
            terapkan();
            tampilkanRak();
            id(tabel).querySelector(`[data-rak="${x.rak}"]`)?.focus({ preventScroll: true });
        } else if (x.urut || x.hal) {
            const panel = b.closest('.rak-panel');
            const jenis = panel.id.replace('panel-', '');
            const s = T[jenis];
            if (x.hal) {
                s.hal = Number(x.hal);
            } else {
                s.arah = s.urut === Number(x.urut) ? -s.arah : 1;
                s.urut = Number(x.urut);
                s.hal = 0;
            }
            gambarTabel(jenis);
            panel.querySelector('.rak-gulir').scrollTop = 0;
            panel.querySelector(x.hal ? '[aria-current]' : `[data-urut="${x.urut}"]`).focus({ preventScroll: true });
        }
    });
    [['cari-semua', 'cari'], ['cari-rak', 'cariRak'], ['cari-perangkat', 'cariPerangkat']].forEach(([kotak, k]) => id(kotak).addEventListener('input', (e) => {
        F[k] = e.target.value;
        terapkan();
    }));
    id('rak-reset').addEventListener('click', () => {
        Object.assign(F, { dc: dcPertama(), cari: '', cariRak: '', cariPerangkat: '' });
        F.rak = rakPertama();
        terapkan();
    });
    id('per-perangkat').addEventListener('change', (e) => {
        T.perangkat.per = Number(e.target.value); // 0 = semua
        T.perangkat.hal = 0;
        gambarTabel('perangkat');
    });

    // Halaman dimuat ulang setelah simpan / hapus: kembali ke letak gulungan terakhir.
    const GULIR = ['#panel-visual', '#panel-rak .rak-gulir', '#panel-perangkat .rak-gulir'];
    document.querySelectorAll('.rak-dialog form').forEach((f) => f.addEventListener('submit', () => simpanSesi(KUNCI_GULIR, [scrollY, ...GULIR.map((g) => document.querySelector(g).scrollTop)])));

    // ====== AWAL ======
    const lama = bacaSesi(KUNCI) ?? {};
    F.dc = petaDc.has(lama.dc) ? lama.dc : dcPertama();
    F.rak = petaRak.get(lama.rak)?.data_center_id === F.dc ? lama.rak : rakPertama();
    ['cari', 'cariRak', 'cariPerangkat'].forEach((k) => { F[k] = typeof lama[k] === 'string' ? lama[k] : ''; });
    T.perangkat.per = Number(id('per-perangkat').value); // browser bisa mengembalikan pilihan terakhir
    terapkan();

    const gulir = bacaSesi(KUNCI_GULIR);
    if (gulir) {
        scrollTo({ top: gulir[0], behavior: 'instant' });
        GULIR.forEach((g, i) => { document.querySelector(g).scrollTop = gulir[i + 1]; });
        simpanSesi(KUNCI_GULIR, null);
    }
    if (D.lama) {
        bukaForm(D.lama.form, D.lama.isi, D.lama.pesan);
    }
})();
