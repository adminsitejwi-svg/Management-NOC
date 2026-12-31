// Data Toko: tabel dengan saringan dan urutan, pop up lihat, impor, ekspor, dan hapus.
(() => {
    const id = (nama) => document.getElementById(nama);
    const D = JSON.parse(id('data-toko').textContent);
    const kata = (k, isi = {}) => (D.kata[k] ?? k).replace(/:([a-z]+)/g, (semua, n) => isi[n] ?? semua);
    const aman = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const ikon = (nama) => document.querySelector(`template[data-ikon="${nama}"]`).innerHTML;
    const waktu = (t, pilihan) => new Date(`${t}T00:00:00`).toLocaleDateString(D.bahasa === 'en' ? 'en-GB' : 'id-ID', pilihan);
    const alamatLink = (v) => typeof v === 'string' && /^https?:\/\//i.test(v);
    const drive = (v) => /(drive|docs)\.google\.com/i.test(v);
    const nama = (k) => D.bagian[k]?.nama ?? k ?? '';
    const peta = (t) => `https://www.google.com/maps?q=${t.replace(/\s/g, '')}`;
    const taut = (url, i, teks) => `<a href="${aman(url)}" target="_blank" rel="noopener noreferrer">${i ? ikon(i) : ''}<span>${aman(teks)}</span></a>`;
    const potong = (s) => (s.length > 40 ? `${s.slice(0, 39)}…` : s);

    // ====== KOLOM: [judul, isi sel, nilai urut, nilai cari] ======
    const teks = (k) => ({ html: (b) => aman(b[k] ?? '-'), nilai: (b) => String(b[k] ?? '') });
    const KOLOM = {
        ...Object.fromEntries(Object.keys(D.umum).map((k) => [k, { judul: D.umum[k], ...teks(k) }])),
        koneksi: { judul: kata('Koneksi'), html: (b) => `<span class="tk-koneksi" data-k="${b.kategori}">${ikon(`k-${b.kategori}`)}${aman(nama(b.kategori))}</span>`, nilai: (b) => nama(b.kategori) },
        ...Object.fromEntries(Object.entries(D.isian).map(([k, [, jenis, judul]]) => [k, { judul, ...teks(k), ...(jenis === 'dok' ? {
            html: (b) => { const v = b[k]; return !v ? '-' : (v.url ? taut(v.url, 'dokumen', kata('Lihat File')) : (alamatLink(v) ? taut(v, 'sambung', kata('Buka Link')) : `<span title="${aman(v)}">${aman(potong(v))}</span>`)); },
            nilai: (b) => b[k]?.url ?? b[k] ?? '',
            cari: (b) => (typeof b[k] === 'string' && !alamatLink(b[k]) ? b[k] : ''), // isi link tidak ikut dicari
        } : {}) }])),
        titik: { judul: kata('Titik Koordinat'), html: (b) => (b.titik ? taut(peta(b.titik), '', b.titik) : '-'), nilai: (b) => b.titik ?? '' },
    };
    KOLOM.sharelock_tikor_alamat.html = (b) => { const v = b.sharelock_tikor_alamat; return alamatLink(v) && !/\s/.test(v) ? taut(v, 'sambung', kata('Buka Link')) : aman(v ?? '-'); };
    KOLOM.tanggal.html = (b) => aman(waktu(b.tanggal, { day: 'numeric', month: 'long', year: 'numeric' }));
    const kunci = Object.keys(KOLOM);
    D.baris.forEach((b) => { b.cari = kunci.map((k) => (KOLOM[k].cari ?? KOLOM[k].nilai)(b)).concat(waktu(b.tanggal, { day: 'numeric', month: 'long', year: 'numeric' })).join('\n').toLowerCase(); });

    // ====== SARINGAN ======
    const S = { hal: 0, urut: '', turun: false };
    const banding = new Intl.Collator(D.bahasa, { numeric: true, sensitivity: 'base' });
    const rapi = (s) => String(s ?? '').trim().toLowerCase();
    const unik = (k) => [...new Map(D.baris.filter((b) => b[k]).map((b) => [rapi(b[k]), b[k]])).values()].sort(banding.compare);
    const opsi = (el, semua, daftar) => { id(el).innerHTML = [['', kata(semua)], ...daftar].map(([v, t]) => `<option value="${aman(v)}">${aman(t)}</option>`).join(''); };
    opsi('tk-bulan', 'Semua Bulan', [...new Set(D.baris.map((b) => b.tanggal.slice(0, 7)))].sort().reverse().map((b) => [b, waktu(`${b}-01`, { month: 'long', year: 'numeric' })]));
    opsi('tk-branch', 'Semua Branch', unik('branch').map((b) => [rapi(b), b]));
    opsi('tk-perusahaan', 'Semua Perusahaan', [...new Set([...D.perusahaan, ...unik('perusahaan')])].map((p) => [rapi(p), p]));
    const cocok = () => {
        const [bulan, koneksi, branch, pt] = ['bulan', 'koneksi', 'branch', 'perusahaan'].map((k) => id(`tk-${k}`).value);
        const cari = id('tk-cari').value.toLowerCase().split(/\s+/).filter(Boolean);
        const hasil = D.baris.filter((b) => (!bulan || b.tanggal.startsWith(bulan)) && (!koneksi || b.kategori === koneksi) && (!branch || rapi(b.branch) === branch) && (!pt || rapi(b.perusahaan) === pt) && cari.every((c) => b.cari.includes(c)));
        const nilai = KOLOM[S.urut]?.nilai;
        return nilai ? hasil.sort((a, b) => banding.compare(nilai(a), nilai(b)) * (S.turun ? -1 : 1)) : hasil;
    };

    // ====== TABEL ======
    const tabel = id('tk-tabel');
    const aksi = (b) => [['lihat', 'mata', 'Lihat'], ['ubah', 'sunting', 'Ubah'], ['hapus', 'sampah', 'Hapus']].map(([a, i, t]) => {
        const isi = `data-aksi="${a}" data-id="${b.id}" title="${kata(t)}" aria-label="${kata(t)} ${aman(b.kode_toko)}"`;
        return a === 'ubah' ? `<a href="${D.alamat}/${b.id}/ubah" ${isi}>${ikon(i)}</a>` : `<button type="button" ${isi}>${ikon(i)}</button>`;
    }).join('');
    const nomor = (jumlah) => { // 1 … 4 5 6 … 78
        const h = [...new Set([0, S.hal - 1, S.hal, S.hal + 1, jumlah - 1])].filter((n) => n >= 0 && n < jumlah);
        return h.map((n, i) => `${i && n - h[i - 1] > 1 ? '<span>…</span>' : ''}<button type="button" data-hal="${n}"${n === S.hal ? ' aria-current="page"' : ''}>${n + 1}</button>`).join('');
    };
    // Lebih dari 10 baris = tabelnya digulung di dalam kotak, judul kolom tetap terlihat.
    const batasiTinggi = () => {
        const kotak = tabel.parentElement;
        const baris = tabel.tBodies[0].rows;
        kotak.style.maxHeight = '';
        if (baris.length > 10) {
            const tinggi = baris[9].getBoundingClientRect().bottom - tabel.tHead.getBoundingClientRect().top;
            kotak.style.maxHeight = `${Math.ceil(tinggi + kotak.offsetHeight - kotak.clientHeight)}px`;
        }
    };
    const gambar = () => {
        const daftar = cocok();
        const per = Number(id('tk-per').value) || daftar.length || 1;
        const jumlah = Math.max(1, Math.ceil(daftar.length / per));
        S.hal = Math.min(S.hal, jumlah - 1);
        const mulai = S.hal * per;
        const tampak = daftar.slice(mulai, mulai + per);
        tabel.tHead.innerHTML = `<tr><th scope="col">${kata('No')}</th><th scope="col">${kata('Aksi')}</th>${kunci.map((k) => `<th scope="col"${S.urut === k ? ` aria-sort="${S.turun ? 'descending' : 'ascending'}"` : ''}><button type="button" data-urut="${k}">${aman(KOLOM[k].judul)}${ikon('bawah')}</button></th>`).join('')}</tr>`;
        tabel.tBodies[0].innerHTML = tampak.map((b, i) => `<tr><td>${mulai + i + 1}</td><td><span class="rak-aksi">${aksi(b)}</span></td>${kunci.map((k) => `<td data-c="${k}">${KOLOM[k].html(b)}</td>`).join('')}</tr>`).join('')
            || `<tr><td class="kosong" colspan="${kunci.length + 2}"><span>${kata(D.baris.length ? 'Tidak ada yang cocok dengan pencarian.' : 'Data toko belum tersedia. Klik Tambah atau Import untuk mengisinya.')}</span></td></tr>`;
        id('tk-info').textContent = kata('Menampilkan :a - :b dari :n data', { a: tampak.length ? mulai + 1 : 0, b: mulai + tampak.length, n: daftar.length }) + (daftar.length < D.baris.length ? ` ${kata('(disaring dari :n data)', { n: D.baris.length })}` : '');
        id('tk-hal').innerHTML = `<button type="button" data-hal="${S.hal - 1}"${S.hal ? '' : ' disabled'}>${kata('Sebelumnya')}</button>${nomor(jumlah)}<button type="button" data-hal="${S.hal + 1}"${S.hal < jumlah - 1 ? '' : ' disabled'}>${kata('Selanjutnya')}</button>`;
        id('tk-kabar').textContent = '';
        tabel.parentElement.scrollTop = 0;
        batasiTinggi();
    };
    const dariAwal = () => { S.hal = 0; gambar(); };

    // ====== LIHAT ======
    const detail = (b, k) => {
        const v = b[k];
        const jenis = D.isian[k]?.[1];
        const isi = !v ? '-' : (jenis !== 'dok' && !(jenis === 'area' && alamatLink(v) && !/\s/.test(v)) ? aman(v) : (v.url ? taut(v.url, 'dokumen', `${kata(/^docx?$/.test(v.jenis) ? 'Unduh Dokumen' : 'Lihat File')} (${v.jenis.toUpperCase()})`)
            : (alamatLink(v) ? taut(v, 'sambung', kata(drive(v) ? 'Buka di Google Drive' : 'Buka Link')) : aman(v))));
        return `<div${jenis === 'area' || k === 'nama_toko' ? ' class="penuh"' : ''}><dt>${aman(D.isian[k]?.[0] ?? D.umum[k])}</dt><dd>${isi}</dd></div>`;
    };
    const lihat = (b) => {
        const d = id('tk-lihat');
        const grup = Object.entries(D.bagian[b.kategori].grup);
        const lain = Object.keys(D.isian).filter((k) => b[k] && !grup.some(([, kolom]) => kolom.includes(k)));
        id('judul-lihat').textContent = kata('Lihat :a', { a: nama(b.kategori) });
        id('tk-detail').innerHTML = `<dl class="rak-detail">${Object.keys(D.umum).map((k) => detail({ ...b, tanggal: waktu(b.tanggal, { day: 'numeric', month: 'long', year: 'numeric' }) }, k)).join('')}</dl>
            ${[...grup, ...(lain.length ? [[kata('Data Lama'), lain]] : [])].map(([judul, kolom]) => `<h3>${aman(judul)}</h3><dl class="rak-detail">${kolom.map((k) => detail(b, k)).join('')}</dl>`).join('')}
            <h3>${kata('Titik Koordinat')}</h3><dl class="rak-detail"><div><dt>${kata('Titik Koordinat')}</dt><dd>${b.titik ? taut(peta(b.titik), '', b.titik) : '-'}</dd></div><div><dt>${kata('Dibuat')}</dt><dd>${aman(b.dibuat || '-')}</dd></div></dl>`;
        d.showModal();
        d.scrollTop = 0;
    };

    // ====== PERTANYAAN ======
    const tanya = (judul, isi, ya) => new Promise((selesai) => {
        const d = id('tk-tanya');
        id('judul-tanya').textContent = judul;
        d.querySelector('p').textContent = isi;
        d.querySelector('[value="ya"]').textContent = ya;
        d.returnValue = '';
        d.addEventListener('close', () => selesai(d.returnValue === 'ya'), { once: true });
        d.showModal();
    });
    const T = id('tk-hapus').dataset;
    const hapus = async (b) => {
        if (await tanya(T.judul, kata('":x" yang dihapus tidak dapat dikembalikan.', { x: `${b.kode_toko} - ${b.nama_toko}` }), T.ya)) {
            id('tk-hapus').action = `${D.alamat}/${b.id}`;
            id('tk-hapus').submit();
        }
    };

    // ====== IMPOR ======
    const impor = id('tk-impor').querySelector('form');
    const galat = impor.querySelector('.rak-galat');
    const salah = (pesan) => { galat.textContent = pesan; galat.hidden = !pesan; };
    let sibuk = false;
    impor.addEventListener('submit', async (e) => {
        e.preventDefault();
        const [berkas, pt] = [impor.elements.file.files[0], impor.elements.perusahaan.value];
        salah(!berkas ? kata('Pilih file Excel terlebih dahulu.') : (berkas.size > 5 * 1024 * 1024 ? kata('Ukuran file maksimal 5 MB.') : (pt ? '' : kata('Pilih perusahaan untuk data di file ini.'))));
        if (!galat.hidden || sibuk) {
            return;
        }
        const isi = new FormData(impor);
        const a = nama(isi.get('kategori'));
        if (isi.get('mode') === 'ganti' && D.baris.some((b) => b.kategori === isi.get('kategori') && b.perusahaan === pt)
            && !await tanya(kata('Ganti data :a?', { a }), kata('Semua data :a :b akan dihapus lalu diisi ulang dari file.', { a, b: pt }), T.impor)) {
            return;
        }
        const tombol = impor.querySelector('.rak-biru');
        sibuk = tombol.disabled = true;
        tombol.textContent = kata('Memproses...');
        try {
            const r = await fetch(impor.action, { method: 'POST', body: isi, headers: { Accept: 'application/json' } });
            const j = await r.json().catch(() => ({}));
            if (!r.ok) {
                throw new Error(r.status < 500 && j.message ? j.message : kata('Import gagal, coba lagi.'));
            }
            sibuk = false;
            id('tk-impor').close();
            if (j.dilewati.length) { // ditampilkan dulu supaya bisa dicek manual
                id('tk-lewat').querySelector('ul').innerHTML = j.dilewati.map((x) => `<li>${aman(x)}</li>`).join('');
                id('tk-lewat').showModal();
                await new Promise((lanjut) => { id('tk-lewat').addEventListener('close', lanjut, { once: true }); });
            }
            location.reload();
        } catch (x) {
            salah(x instanceof TypeError ? kata('Import gagal, coba lagi.') : x.message);
            sibuk = tombol.disabled = false;
            tombol.textContent = kata('Import');
        }
    });

    // ====== EKSPOR: yang sedang tersaring, urut seperti di tabel ======
    const selPdf = (b, k) => {
        const v = b[k];
        if (v?.url) {
            const foto = /^(jpe?g|png)$/.test(v.jenis);
            return { html: `<a href="${aman(v.url)}">${foto ? `<img src="${aman(v.url)}" alt="">` : aman(kata('Unduh Dokumen'))}</a>` };
        }
        return alamatLink(v) ? { html: `<a href="${aman(v)}">${aman(kata(drive(v) ? 'Buka di Google Drive' : 'Buka Link'))}</a>` } : (KOLOM[k].nilai(b) || '-');
    };
    const ekspor = async (cara) => {
        const daftar = cocok();
        const E = window.Ekspor;
        const isi = (sel) => [[kata('No'), ...kunci.map((k) => KOLOM[k].judul)], ...daftar.map((b, i) => [String(i + 1), ...kunci.map((k) => sel(b, k))])];
        const polos = (b, k) => (k === 'tanggal' ? waktu(b.tanggal, { day: 'numeric', month: 'long', year: 'numeric' }) : KOLOM[k].nilai(b) || '-');
        if (!daftar.length) {
            id('tk-kabar').textContent = kata('Tidak ada data yang bisa diexport.');
        } else if (cara === 'xlsx') { // dibuat di server: foto tertanam dan link bisa diklik
            id('tk-excel').elements.ids.value = daftar.map((b) => b.id).join(',');
            id('tk-excel').submit();
        } else if (cara === 'pdf') {
            E.cetak(D.judul, isi((b, k) => (k === 'tanggal' ? polos(b, k) : selPdf(b, k))), 'A3');
        } else if (cara === 'csv') {
            E.unduh(`${D.judul}.csv`, E.csv(isi(polos)));
        } else {
            try {
                await navigator.clipboard.writeText(isi(polos).map((b) => b.map((s) => s.replace(/\s+/g, ' ')).join('\t')).join('\n'));
                id('tk-kabar').textContent = kata(':n baris disalin.', { n: daftar.length });
            } catch {
                id('tk-kabar').textContent = kata('Data gagal disalin.');
            }
        }
    };

    // ====== TOMBOL ======
    document.addEventListener('click', (e) => {
        document.querySelectorAll('.tk .ekspor[open]').forEach((x) => x.contains(e.target) || x.removeAttribute('open'));
        const t = e.target.closest('button');
        const x = t?.dataset;
        if (!x) {
            return;
        }
        if (x.buka) {
            if (x.buka === 'tk-impor') {
                impor.reset();
                salah('');
            }
            id(x.buka).showModal();
        } else if (x.aksi) {
            ({ lihat, hapus })[x.aksi](D.baris.find((b) => b.id === Number(x.id)));
        } else if (x.urut) {
            S.turun = S.urut === x.urut && !S.turun;
            S.urut = x.urut;
            dariAwal();
            tabel.querySelector(`[data-urut="${x.urut}"]`).focus({ preventScroll: true });
        } else if (x.hal) {
            S.hal = Number(x.hal);
            gambar();
        } else if (x.ekspor) {
            t.closest('details').removeAttribute('open');
            ekspor(x.ekspor);
        } else if (t.id === 'tk-reset') {
            ['bulan', 'koneksi', 'branch', 'perusahaan', 'cari'].forEach((k) => { id(`tk-${k}`).value = ''; });
            S.urut = '';
            dariAwal();
        }
    });
    id('tk-cari').addEventListener('input', dariAwal);
    ['per', 'bulan', 'koneksi', 'branch', 'perusahaan'].forEach((k) => id(`tk-${k}`).addEventListener('change', dariAwal));
    document.querySelectorAll('dialog[id^="tk-"]').forEach((d) => {
        let luar = false; // menarik pilihan teks sampai ke luar kotak tidak menutup pop up
        d.addEventListener('pointerdown', (e) => { luar = e.target === d; });
        d.addEventListener('cancel', (e) => sibuk && e.preventDefault());
        d.addEventListener('click', (e) => {
            if (!sibuk && ((e.target === d && luar) || e.target.closest('[data-tutup]'))) {
                d.close();
            }
        });
    });

    addEventListener('resize', batasiTinggi);
    document.fonts?.ready.then(batasiTinggi);
    gambar();
})();
