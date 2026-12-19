// Data Center & Interkoneksi: daftar Data Center di kiri menyaring tabel di kanan; semua form berupa pop up.
(() => {
    const id = (nama) => document.getElementById(nama);
    const D = JSON.parse(id('data-ik').textContent);
    const kata = (k, isi = {}) => (D.kata[k] ?? k).replace(/:([a-z])(?![a-z])/g, (semua, n) => isi[n] ?? semua);
    const aman = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const ikon = (nama) => id(`ikon-${nama}`).innerHTML;
    const ada = (v) => v !== null && v !== undefined && String(v).trim() !== '';
    const banding = new Intl.Collator(document.documentElement.lang === 'en' ? 'en-US' : 'id-ID', { numeric: true, sensitivity: 'base' });
    const WARNA = ['#2f6bff', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#06b6d4', '#ec4899', '#84cc16', '#f97316', '#14b8a6'];

    // ====== DATA ======
    const petaDc = new Map(D.dc.map((d) => [d.id, d]));
    D.dc.forEach((d) => {
        d.jumlah = D.ik.filter((i) => i.data_center_id === d.id).length;
        d.kunci = d.nama_dc.trim().toLowerCase();
        d.cari = `${d.nama_dc} ${d.lokasi_rak} ${d.alamat_dc}`.toLowerCase();
    });
    const namaBerkas = (i) => (i.file_dokumen ? i.file_dokumen_asli || kata('Lihat') : '');
    const tautan = (i, teks) => `<a class="ik-tautan" href="${D.alamat}/${i.id}/dokumen" target="_blank" rel="noopener" title="${aman(namaBerkas(i))}">${ikon('klip')} ${aman(teks)}</a>`;

    // ====== TABEL ======
    const tombol = (aksi, gambar, teks, i) => `<button type="button" data-aksi="${aksi}" data-jenis="ik" data-id="${i.id}" aria-label="${teks} ${aman(i.kode_interkoneksi)}">${ikon(gambar)} ${teks}</button>`;
    // [judul, teks(i) untuk cari, urut & ekspor, html(i, nomor), kelas sel]. Tanpa teks = tidak bisa diurutkan.
    const KOLOM = [
        ['No', null, (i, nomor) => nomor],
        ['Aksi', null, (i) => `<span class="rak-aksi">${tombol('ubah', 'sunting', 'Edit', i)}${tombol('hapus', 'sampah', kata('Hapus'), i)}${tombol('lihat', 'mata', 'View', i)}</span>`],
        ['Kode Interkoneksi', (i) => i.kode_interkoneksi, null, 'tebal'],
        ['Customer', (i) => i.customer, null, 'lebar'],
        ['Nama Data Center', (i) => i.nama_dc, null, 'lebar'],
        ['Lokasi Rak', (i) => i.lokasi_rak, null, 'tebal'],
        ['Sumber', (i) => i.sumber, null, 'lebar'],
        ['Tujuan', (i) => i.tujuan, null, 'lebar'],
        ['Label Kabel', (i) => i.label_kabel],
        ['Status', (i) => i.status],
        ['Note', (i) => i.note, null, 'catatan'],
        ['Dokumen', namaBerkas, (i) => (i.file_dokumen ? tautan(i, kata('Lihat')) : '-')],
    ];
    D.ik.forEach((i) => {
        const dc = petaDc.get(i.data_center_id);
        Object.assign(i, { nama_dc: dc?.nama_dc, lokasi_rak: dc?.lokasi_rak });
        i.teksCari = KOLOM.filter((k) => k[1]).map((k) => k[1](i) ?? '').join(' ').toLowerCase();
    });
    const S = { hal: 0, per: 10, urut: null, arah: 1, dc: 0 };

    const cocok = () => {
        const cari = id('cari').value.toLowerCase().split(/\s+/).filter(Boolean);
        const [customer, status] = [id('saring-customer').value, id('saring-status').value];
        const hasil = D.ik.filter((i) => (!S.dc || i.data_center_id === S.dc) && (!customer || i.customer === customer) && (!status || i.status === status)
            && cari.every((k) => i.teksCari.includes(k)));
        if (S.urut !== null) {
            const nilai = KOLOM[S.urut][1];
            hasil.sort((a, b) => S.arah * banding.compare(nilai(a) ?? '', nilai(b) ?? ''));
        }
        return hasil;
    };

    // Lebih dari 10 baris = tabelnya digulung di dalam kotak, judul kolom tetap terlihat.
    const batasiTinggi = () => {
        const kotak = id('gulir');
        const baris = kotak.querySelectorAll('tbody tr');
        kotak.style.maxHeight = '';
        if (baris.length > 10) {
            const tinggi = baris[9].getBoundingClientRect().bottom - kotak.querySelector('thead').getBoundingClientRect().top;
            kotak.style.maxHeight = `${Math.ceil(tinggi + kotak.offsetHeight - kotak.clientHeight)}px`;
        }
    };

    const gambarTabel = () => {
        const t = id('gulir').firstElementChild;
        const baris = cocok();
        const per = S.per || Math.max(1, baris.length);
        const jumlahHal = Math.max(1, Math.ceil(baris.length / per));
        S.hal = Math.min(S.hal, jumlahHal - 1);
        const mulai = S.hal * per;
        const tampak = baris.slice(mulai, mulai + per);

        t.tHead.rows[0].innerHTML = KOLOM.map(([judul, teks], n) => (teks
            ? `<th scope="col"${S.urut === n ? ` aria-sort="${S.arah > 0 ? 'ascending' : 'descending'}"` : ''}><button type="button" data-urut="${n}">${kata(judul)} ${ikon('bawah')}</button></th>`
            : `<th scope="col">${kata(judul)}</th>`)).join('');
        t.tBodies[0].innerHTML = tampak.map((i, n) => `<tr>${KOLOM.map(([, teks, html, kelas]) =>
            `<td${kelas ? ` class="${kelas}"` : ''}>${html ? html(i, mulai + n + 1) : aman(ada(teks(i)) ? teks(i) : '-')}</td>`).join('')}</tr>`).join('')
            || `<tr><td class="kosong" colspan="${KOLOM.length}">${kata(D.ik.length ? 'Tidak ada data yang cocok' : 'Data Interkoneksi belum tersedia')}</td></tr>`;

        id('info').textContent = kata('Menampilkan :a - :b dari :n data', { a: tampak.length ? mulai + 1 : 0, b: mulai + tampak.length, n: baris.length })
            + (baris.length < D.ik.length ? ` ${kata('(disaring dari :n data)', { n: D.ik.length })}` : '');
        // Halaman pertama, terakhir, dan sekitar yang sedang dibuka: 1 … 4 5 6 … 12
        const nomor = [...Array(jumlahHal).keys()].filter((i) => jumlahHal <= 7 || i === 0 || i === jumlahHal - 1 || Math.abs(i - S.hal) <= 1);
        id('nomor-halaman').innerHTML = `<button type="button" data-hal="${S.hal - 1}"${S.hal ? '' : ' disabled'}>${kata('Sebelumnya')}</button>`
            + nomor.map((i, n) => `${n && i - nomor[n - 1] > 1 ? '<span>…</span>' : ''}<button type="button" data-hal="${i}"${i === S.hal ? ' aria-current="page"' : ''}>${i + 1}</button>`).join('')
            + `<button type="button" data-hal="${S.hal + 1}"${S.hal < jumlahHal - 1 ? '' : ' disabled'}>${kata('Selanjutnya')}</button>`;
        batasiTinggi();
        id('gulir').scrollTop = 0;
    };
    const saring = () => {
        S.hal = 0;
        gambarTabel();
    };

    // ====== DAFTAR DATA CENTER: nama yang sama disatukan, isinya lokasi rak ======
    const grup = [...D.dc.reduce((m, d) => m.set(d.kunci, [...(m.get(d.kunci) ?? []), d]), new Map())];
    const jumlah = (n) => `<span class="ik-jumlah${n ? ' ada' : ''}">${n}</span>`;
    const aksiDc = (aksi, gambar, teks, n, kelas = '') => `<button type="button" class="${kelas}" data-aksi="${aksi}" data-jenis="dc" data-id="${n}" title="${kata(teks)}" aria-label="${kata(teks)}">${ikon(gambar)}</button>`;
    const tambahRak = (d) => aksiDc('rak', 'tambah', 'Tambah lokasi rak ke Data Center ini', d.id, 'is-tambah');
    const kartu = (d, anak) => `<div class="ik-item" data-item="${d.id}">
        <button type="button" class="ik-pilih" data-dc="${d.id}" aria-pressed="false"><i></i><span><b>${aman(anak ? kata('Rak :x', { x: d.lokasi_rak }) : d.nama_dc)}</b><small>${aman(anak ? d.alamat_dc : kata('Rak :x', { x: d.lokasi_rak }))}</small></span></button>
        <span class="ik-aksi">${anak ? '' : tambahRak(d)}${aksiDc('ubah', 'sunting', 'Edit Data Center', d.id)}${aksiDc('hapus', 'sampah', 'Hapus Data Center', d.id, 'is-hapus')}</span>${jumlah(d.jumlah)}</div>`;
    id('daftar-dc').innerHTML = grup.map(([, isi], n) => (isi.length === 1
        ? `<div class="ik-kartu" style="--c:${WARNA[n % WARNA.length]}">${kartu(isi[0], false)}</div>`
        : `<div class="ik-kartu ik-grup" data-grup="${n}" style="--c:${WARNA[n % WARNA.length]}">
            <div class="ik-item"><button type="button" class="ik-pilih" data-buka aria-expanded="false" aria-controls="grup-${n}"><i></i><span><b>${aman(isi[0].nama_dc)}</b><small>${kata(':n lokasi rak', { n: isi.length })}</small></span></button>
                <span class="ik-aksi">${tambahRak(isi[0])}</span>${jumlah(isi.reduce((x, d) => x + d.jumlah, 0))}<span class="ik-panah">${ikon('bawah')}</span></div>
            <div class="ik-lipat" id="grup-${n}"><div>${isi.map((d) => kartu(d, true)).join('')}</div></div></div>`)).join('');

    // Grup yang terbuka diingat selama tab browser masih dibuka.
    const KUNCI = 'interkoneksi.dc-buka';
    let terbuka = [];
    try { terbuka = JSON.parse(sessionStorage.getItem(KUNCI)) ?? []; } catch { /* penyimpanan diblokir: semua grup tertutup */ }
    const bukaGrup = (g, buka) => {
        g.classList.toggle('is-buka', buka);
        g.querySelector('[data-buka]').setAttribute('aria-expanded', buka);
        g.querySelector('.ik-lipat').inert = !buka;
    };
    const kunciGrup = (g) => grup[g.dataset.grup][0];

    const gambarDc = () => {
        const cari = id('cari-dc').value.trim().toLowerCase();
        let tampil = 0;
        id('daftar-dc').querySelectorAll('[data-item]').forEach((e) => {
            const d = petaDc.get(Number(e.dataset.item));
            e.hidden = !d.cari.includes(cari);
            tampil += e.hidden ? 0 : 1;
            e.classList.toggle('is-aktif', d.id === S.dc);
            e.querySelector('[data-dc]').setAttribute('aria-pressed', d.id === S.dc);
        });
        id('daftar-dc').querySelectorAll('.ik-kartu').forEach((k) => {
            k.hidden = !k.querySelector('[data-item]:not([hidden])');
            k.classList.toggle('is-aktif', Boolean(k.querySelector('.is-aktif')));
            if (k.dataset.grup) {
                bukaGrup(k, cari ? !k.hidden : terbuka.includes(kunciGrup(k)));
            }
        });
        id('dc-kosong').hidden = tampil > 0;
        id('dc-kosong').textContent = kata(D.dc.length ? 'Data center tidak ditemukan.' : 'Belum ada data center. Klik + untuk menambah.');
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

    const kelompok = id('kelompok');
    kelompok.append(...grup.map(([kunci, isi]) => new Option(isi[0].nama_dc, kunci)));
    let alamatTerakhir = '';
    // Kelompok dipilih = nama dikunci sama persis, supaya masuk kelompok yang sama. $isi = pilihannya baru saja diganti.
    const aturKelompok = (isi) => {
        const f = kelompok.form.elements;
        const d = new Map(grup).get(kelompok.value)?.[0];
        f.nama_dc.readOnly = Boolean(d);
        if (d) {
            f.nama_dc.value = d.nama_dc;
            f.alamat_dc.value = isi ? d.alamat_dc : f.alamat_dc.value;
        } else if (isi) {
            f.nama_dc.value = '';
            // Alamat yang sudah diubah sendiri dibiarkan.
            f.alamat_dc.value = f.alamat_dc.value === alamatTerakhir ? '' : f.alamat_dc.value;
            f.nama_dc.focus();
        }
        alamatTerakhir = d?.alamat_dc ?? '';
    };
    kelompok.addEventListener('change', () => aturKelompok(true));

    const JUDUL = { dc: 'Data Center', ik: kata('Data Interkoneksi') };
    const alamat = (jenis, n) => D.alamat + (jenis === 'dc' ? '/dc' : '') + (n ? `/${n}` : '');
    const bukaForm = (jenis, isi = {}, pesan = '') => {
        if (jenis === 'ik' && !D.dc.length) {
            return tanya(kata('Belum Bisa'), kata('Tambahkan Data Center lebih dulu.'));
        }
        const d = id(`dialog-${jenis}`);
        const f = d.querySelector('form');
        f.reset();
        f.querySelector('.rak-galat')?.remove();
        f.action = alamat(jenis, isi.id);
        f.elements._method.value = isi.id ? 'put' : 'post';
        d.querySelector('h2').textContent = isi.id ? `Edit ${JUDUL[jenis]}` : kata('Tambah :x', { x: JUDUL[jenis] });
        [...f.elements].filter((e) => e.name && !e.name.startsWith('_') && !['file', 'checkbox'].includes(e.type) && ada(isi[e.name])).forEach((e) => { e.value = isi[e.name]; });
        if (jenis === 'dc') {
            kelompok.value = String(isi.nama_dc ?? '').trim().toLowerCase();
            if (kelompok.selectedIndex < 0) {
                kelompok.value = '';
            }
            aturKelompok(false);
        } else {
            const lama = D.ik.find((i) => i.id === Number(isi.id));
            id('berkas-lama').hidden = !lama?.file_dokumen;
            if (lama?.file_dokumen) {
                const a = id('berkas-lama').querySelector('a');
                a.href = `${D.alamat}/${lama.id}/dokumen`;
                a.querySelector('span').textContent = namaBerkas(lama);
            }
        }
        if (pesan) {
            f.prepend(Object.assign(document.createElement('p'), { className: 'rak-galat', role: 'alert', textContent: pesan }));
        }
        d.showModal();
        d.scrollTop = 0;
        // Dari tombol + di sebuah Data Center: nama dan alamat sudah terisi, tinggal lokasi raknya.
        f.elements[jenis === 'dc' && !isi.id && kelompok.value ? 'lokasi_rak' : jenis === 'dc' ? 'nama_dc' : 'kode_interkoneksi'].focus();
    };

    id('dialog-ik').querySelector('form').addEventListener('submit', (e) => {
        const file = e.target.elements.file_dokumen.files[0];
        const salah = !file ? '' : !/\.(pdf|png|jpe?g)$/i.test(file.name) ? 'File Dokumen harus PDF, PNG, atau JPG.' : file.size > 10 * 1024 * 1024 ? 'File Dokumen maksimal 10 MB.' : '';
        if (salah) {
            e.preventDefault();
            tanya(kata('File Tidak Valid'), kata(salah));
        }
    });

    const AKSI = {
        ubah: bukaForm,
        rak: (jenis, d) => bukaForm('dc', { nama_dc: d.nama_dc, alamat_dc: d.alamat_dc }),
        lihat: (jenis, i) => {
            id('isi-lihat').innerHTML = [...KOLOM.filter((k) => k[1] && k[0] !== 'Dokumen').map(([j, teks]) => [j, aman(ada(teks(i)) ? teks(i) : '-'), j === 'Note']),
                ['Dokumen', i.file_dokumen ? tautan(i, namaBerkas(i)) : '-', true], ['Dibuat', aman(i.created_at ?? '-')]]
                .map(([j, v, penuh]) => `<div${penuh ? ' class="penuh"' : ''}><dt>${kata(j)}</dt><dd>${v}</dd></div>`).join('');
            id('dialog-lihat').showModal();
            id('dialog-lihat').scrollTop = 0;
        },
        hapus: (jenis, d) => {
            if (jenis === 'dc' && d.jumlah) {
                return tanya(kata('Belum Bisa Dihapus'), kata('Data Center masih dipakai :n data interkoneksi. Pindahkan atau hapus data interkoneksinya dulu.', { n: d.jumlah }));
            }
            tanya(kata('Hapus :x?', { x: JUDUL[jenis] }), kata(':x akan dihapus dan tidak dapat dikembalikan.', { x: jenis === 'dc' ? `${d.nama_dc} - ${d.lokasi_rak}` : d.kode_interkoneksi }), alamat(jenis, d.id));
        },
    };

    // ====== EKSPOR: baris yang sedang tersaring, tanpa kolom Aksi ======
    const ekspor = async (cara) => {
        const kolom = KOLOM.filter(([j]) => j !== 'Aksi');
        const baris = cocok().map((d, n) => kolom.map(([, teks]) => (teks ? String(ada(teks(d)) ? teks(d) : '-') : String(n + 1))));
        if (!baris.length) {
            return tanya(kata('Data Kosong'), kata('Tidak ada data yang bisa diexport.'));
        }
        const isi = [kolom.map(([j]) => kata(j)), ...baris];
        const nama = 'Data Interkoneksi';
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
        // Klik di luar kotak menutup pop up lihat saja; form tetap terbuka supaya isiannya tidak hilang.
        if (e.target === id('dialog-lihat')) {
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
            const d = (x.jenis === 'dc' ? D.dc : D.ik).find((i) => i.id === Number(x.id));
            // Data hasil sinkron hanya bisa diubah di portal asalnya.
            if (['ubah', 'hapus'].includes(x.aksi) && d.id < D.portal) {
                tanya(kata('Belum Bisa'), kata('portal'));
            } else {
                AKSI[x.aksi](x.jenis, d);
            }
        } else if (x.tambah) {
            bukaForm(x.tambah, x.tambah === 'ik' ? { data_center_id: S.dc || '' } : {});
        } else if (x.ekspor) {
            b.closest('details').removeAttribute('open');
            ekspor(x.ekspor);
        } else if (x.dc) {
            // Klik lagi yang sedang aktif = tampil semua.
            S.dc = S.dc === Number(x.dc) ? 0 : Number(x.dc);
            gambarDc();
            saring();
        } else if ('buka' in x && !id('cari-dc').value.trim()) {
            const g = b.closest('.ik-grup');
            const kunci = kunciGrup(g);
            terbuka = terbuka.includes(kunci) ? terbuka.filter((k) => k !== kunci) : [...terbuka, kunci];
            bukaGrup(g, terbuka.includes(kunci));
            try { sessionStorage.setItem(KUNCI, JSON.stringify(terbuka)); } catch { /* tidak diingat */ }
        } else if (x.hal) {
            S.hal = Number(x.hal);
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
    id('cari-dc').addEventListener('input', gambarDc);
    ['saring-customer', 'saring-status'].forEach((s) => id(s).addEventListener('change', saring));
    id('per').addEventListener('change', (e) => {
        S.per = Number(e.target.value); // 0 = semua
        saring();
    });
    id('reset').addEventListener('click', () => {
        ['cari', 'cari-dc', 'saring-customer', 'saring-status'].forEach((s) => { id(s).value = ''; });
        S.dc = 0;
        gambarDc();
        saring();
    });
    addEventListener('resize', batasiTinggi);
    document.fonts?.ready.then(batasiTinggi);

    // ====== AWAL ======
    S.per = Number(id('per').value); // browser bisa mengembalikan pilihan terakhir
    gambarDc();
    gambarTabel();
    requestAnimationFrame(() => requestAnimationFrame(() => id('daftar-dc').classList.add('is-siap'))); // grup yang diingat terbuka tanpa animasi
    if (D.lama) {
        bukaForm(D.lama.form, D.lama.isi, D.lama.pesan);
    }
})();
