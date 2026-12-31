// Data AP: tabel dengan saringan dan urutan, ceklis whitelist langsung tersimpan, pop up lihat, impor, ekspor, dan hapus.
(() => {
    const id = (nama) => document.getElementById(nama);
    const D = JSON.parse(id('data-ap').textContent);
    const kata = (k, isi = {}) => (D.kata[k] ?? k).replace(/:([a-z]+)/g, (semua, n) => isi[n] ?? semua);
    const aman = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const ikon = (nama) => document.querySelector(`template[data-ikon="${nama}"]`).innerHTML;
    const waktu = (t, pilihan) => new Date(`${t}T00:00:00`).toLocaleDateString(D.bahasa === 'en' ? 'en-GB' : 'id-ID', pilihan);
    const taut = (url, i, teks) => `<a href="${aman(url)}" target="_blank" rel="noopener noreferrer">${ikon(i)}<span>${aman(teks)}</span></a>`;
    const namaLink = (v) => kata(/(drive|docs)\.google\.com/i.test(v) ? 'Google Drive' : 'Buka Link');
    const satu = (n) => D.baris.find((b) => b.id === Number(n));

    // ====== KOLOM: nilai untuk urut, cari, dan ekspor; html untuk tabel dan pop up ======
    const KOLOM = Object.fromEntries(Object.keys(D.kolom).map((k) => [k, { nilai: (b) => String(b[k] ?? ''), html: (b) => aman(b[k] || '-') }]));
    KOLOM.tanggal.html = (b) => aman(waktu(b.tanggal, { day: 'numeric', month: 'long', year: 'numeric' }));
    KOLOM.tanggal.teks = (b) => waktu(b.tanggal, { day: 'numeric', month: 'long', year: 'numeric' });
    [['foto_kondisi', 'link_kondisi'], ['foto_sn', 'link_sn']].forEach(([foto, link]) => {
        KOLOM[foto] = {
            nilai: (b) => b[link] ?? b[foto] ?? '',
            cari: () => '',
            html: (b) => [b[foto] && taut(b[foto], 'gambar', kata('Lihat Foto')), b[link] && taut(b[link], 'sambung', namaLink(b[link]))].filter(Boolean).join(' ') || '-',
            pdf: (b) => [b[foto] && `<a href="${aman(b[foto])}"><img src="${aman(b[foto])}" alt=""></a>`, b[link] && `<a href="${aman(b[link])}">${aman(namaLink(b[link]))}</a>`].filter(Boolean).join(' ') || '-',
        };
    });
    ['whitelist_edc', 'whitelist_pdt'].forEach((k) => {
        const teks = (b) => kata(b[k] ? 'Sudah' : 'Belum');
        KOLOM[k] = {
            nilai: teks, cari: () => '',
            html: (b) => `<label class="ap-centang"><input type="checkbox" data-kolom="${k}" data-id="${b.id}"${b[k] ? ' checked' : ''} aria-label="${aman(D.kolom[k])} ${aman(b.kode_toko)}"><span>${teks(b)}</span></label>`,
        };
    });
    const alamat = (b) => (b.ip ? `${b.ip}${b.port ? `:${b.port}` : ''}` : '');
    KOLOM.ip = { nilai: alamat, html: (b) => (b.ip ? `<a href="http://${aman(alamat(b))}" target="_blank" rel="noopener noreferrer" title="${aman(kata('Buka AP :a', { a: alamat(b) }))}">${ikon('keluar-tab')}<span>${aman(alamat(b))}</span></a>` : '-') };
    KOLOM.status_remote = { nilai: (b) => D.status[b.status_remote] ?? '', html: (b) => (b.status_remote ? `<span class="ap-status" data-s="${Object.keys(D.status).indexOf(b.status_remote)}">${aman(D.status[b.status_remote] ?? b.status_remote)}</span>` : '-') };
    const kunci = Object.keys(KOLOM);
    const teks = (b, k) => (KOLOM[k].teks ?? KOLOM[k].nilai)(b);
    D.baris.forEach((b) => { b.cari = kunci.map((k) => (KOLOM[k].cari ?? KOLOM[k].teks ?? KOLOM[k].nilai)(b)).join('\n').toLowerCase(); });

    // ====== SARINGAN ======
    const S = { hal: 0, urut: '', turun: false };
    const SARING = ['bulan', 'toko', 'whitelist', 'status'];
    const banding = new Intl.Collator(D.bahasa, { numeric: true, sensitivity: 'base' });
    id('tk-bulan').innerHTML = [['', kata('Semua Bulan')], ...[...new Set(D.baris.map((b) => b.tanggal.slice(0, 7)))].sort().reverse().map((b) => [b, waktu(`${b}-01`, { month: 'long', year: 'numeric' })])]
        .map(([v, t]) => `<option value="${v}">${aman(t)}</option>`).join('');
    const cocok = () => {
        const [bulan, toko, wl, status] = SARING.map((k) => id(`tk-${k}`).value);
        const cari = id('tk-cari').value.toLowerCase().split(/\s+/).filter(Boolean);
        const hasil = D.baris.filter((b) => (!bulan || b.tanggal.startsWith(bulan)) && (!toko || b.toko === toko) && (!status || (b.status_remote ?? '-') === status)
            && (!wl || (wl === 'lengkap' ? b.whitelist_edc && b.whitelist_pdt : !b[`whitelist_${wl}`])) && cari.every((c) => b.cari.includes(c)));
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
        tabel.tHead.innerHTML = `<tr><th scope="col">${kata('No')}</th><th scope="col">${kata('Aksi')}</th>${kunci.map((k) => `<th scope="col"${S.urut === k ? ` aria-sort="${S.turun ? 'descending' : 'ascending'}"` : ''}><button type="button" data-urut="${k}">${aman(D.kolom[k])}${ikon('bawah')}</button></th>`).join('')}</tr>`;
        tabel.tBodies[0].innerHTML = tampak.map((b, i) => `<tr><td>${mulai + i + 1}</td><td><span class="rak-aksi">${aksi(b)}</span></td>${kunci.map((k) => `<td data-c="${k}">${KOLOM[k].html(b)}</td>`).join('')}</tr>`).join('')
            || `<tr><td class="kosong" colspan="${kunci.length + 2}"><span>${kata(D.baris.length ? 'Tidak ada yang cocok dengan pencarian.' : 'Data AP belum tersedia. Klik Tambah atau Import untuk mengisinya.')}</span></td></tr>`;
        id('tk-info').textContent = kata('Menampilkan :a - :b dari :n data', { a: tampak.length ? mulai + 1 : 0, b: mulai + tampak.length, n: daftar.length }) + (daftar.length < D.baris.length ? ` ${kata('(disaring dari :n data)', { n: D.baris.length })}` : '');
        id('tk-hal').innerHTML = `<button type="button" data-hal="${S.hal - 1}"${S.hal ? '' : ' disabled'}>${kata('Sebelumnya')}</button>${nomor(jumlah)}<button type="button" data-hal="${S.hal + 1}"${S.hal < jumlah - 1 ? '' : ' disabled'}>${kata('Selanjutnya')}</button>`;
        id('tk-kabar').textContent = '';
        tabel.parentElement.scrollTop = 0;
        batasiTinggi();
    };
    const dariAwal = () => { S.hal = 0; gambar(); };

    // ====== CEKLIS WHITELIST ======
    document.addEventListener('change', async (e) => {
        const c = e.target;
        const k = c.dataset?.kolom;
        if (!k) {
            return;
        }
        const b = satu(c.dataset.id);
        const pasang = (nilai) => { b[k] = nilai; c.checked = nilai; c.nextElementSibling.textContent = KOLOM[k].nilai(b); };
        pasang(c.checked);
        c.disabled = true;
        try {
            const r = await fetch(`${D.alamat}/${b.id}/whitelist`, {
                method: 'POST', body: JSON.stringify({ kolom: k, nilai: b[k] }),
                headers: { 'X-HTTP-Method-Override': 'PATCH', Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('#tk-impor [name=_token]').value },
            });
            if (!r.ok) {
                throw new Error();
            }
            id('tk-kabar').textContent = kata(':a :b tersimpan.', { a: D.kolom[k], b: b.kode_toko });
        } catch {
            pasang(!b[k]);
            id('tk-kabar').textContent = kata('Gagal menyimpan, coba lagi.');
        }
        c.disabled = false;
    });

    // ====== LIHAT DAN HAPUS ======
    const lihat = (b) => {
        id('judul-lihat').textContent = `${b.kode_toko} ${b.nama_toko}`;
        id('tk-detail').innerHTML = `<dl class="rak-detail">${kunci.map((k) => `<div${k === 'keterangan' ? ' class="penuh"' : ''}><dt>${aman(D.kolom[k])}</dt><dd>${k.startsWith('whitelist') ? aman(KOLOM[k].nilai(b)) : KOLOM[k].html(b)}</dd></div>`).join('')}</dl>`;
        id('tk-lihat').showModal();
    };
    const hapus = (b) => {
        const d = id('tk-tanya');
        d.querySelector('p').textContent = kata('":x" yang dihapus tidak dapat dikembalikan.', { x: `${b.kode_toko} - ${b.sn_ap}` });
        d.querySelector('form').action = `${D.alamat}/${b.id}`;
        d.showModal();
    };

    // ====== IMPOR ======
    const impor = id('tk-impor').querySelector('form');
    const galat = impor.querySelector('.rak-galat');
    const salah = (pesan) => { galat.textContent = pesan; galat.hidden = !pesan; };
    let sibuk = false;
    impor.addEventListener('submit', async (e) => {
        e.preventDefault();
        const berkas = impor.elements.file.files[0];
        salah(!berkas ? kata('Pilih file Excel terlebih dahulu.') : (berkas.size > 5 * 1024 * 1024 ? kata('Ukuran file maksimal 5 MB.') : ''));
        if (!galat.hidden || sibuk) {
            return;
        }
        const tombol = impor.querySelector('.rak-biru');
        sibuk = tombol.disabled = true;
        tombol.textContent = kata('Memproses...');
        try {
            const r = await fetch(impor.action, { method: 'POST', body: new FormData(impor), headers: { Accept: 'application/json' } });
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
    const ekspor = async (cara) => {
        const daftar = cocok();
        const E = window.Ekspor;
        const isi = (sel) => [[kata('No'), ...kunci.map((k) => D.kolom[k])], ...daftar.map((b, i) => [String(i + 1), ...kunci.map((k) => sel(b, k))])];
        const polos = (b, k) => teks(b, k) || '-';
        if (!daftar.length) {
            id('tk-kabar').textContent = kata('Tidak ada data yang bisa diexport.');
        } else if (cara === 'xlsx') { // tanggal tetap 2026-12-31 dan isi kosong tetap kosong, supaya bisa diimport lagi
            E.unduh(`${D.judul}.xlsx`, E.xlsx(isi((b, k) => KOLOM[k].nilai(b))));
        } else if (cara === 'pdf') {
            E.cetak(D.judul, isi((b, k) => (KOLOM[k].pdf ? { html: KOLOM[k].pdf(b) } : polos(b, k))), 'A3');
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
            impor.reset();
            salah('');
            id(x.buka).showModal();
        } else if (x.aksi) {
            ({ lihat, hapus })[x.aksi](satu(x.id));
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
            [...SARING, 'cari'].forEach((k) => { id(`tk-${k}`).value = ''; });
            S.urut = '';
            dariAwal();
        }
    });
    id('tk-cari').addEventListener('input', dariAwal);
    ['per', ...SARING].forEach((k) => id(`tk-${k}`).addEventListener('change', dariAwal));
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
