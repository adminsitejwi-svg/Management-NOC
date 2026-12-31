// Tabel dengan saringan, cari, urut, ekspor, pop up lihat, dan hapus. Dipakai Manajemen Insiden, Perubahan, Jadwal Pemeliharaan, Pengiriman Perangkat, Downtime Retail, dan Data Pelanggan.
// D.aksi = tombol tiap baris (bawaan: lihat, ubah, hapus; buka = halaman sendiri, excel = unduh); D.berteks = tombolnya bertulisan seperti di Data Center & Interkoneksi.
// D.kolom[].grup = [judul bersama, judul pendek] untuk judul kolom bertingkat.
(() => {
    const id = (nama) => document.getElementById(nama);
    const D = JSON.parse(id('data-sla').textContent);
    const kata = (k, isi = {}) => (D.kata[k] ?? k).replace(/:([a-z])(?![a-z])/g, (semua, n) => isi[n] ?? semua);
    const aman = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const ikon = (nama) => id(`ikon-${nama}`).innerHTML.trim(); // baris baru di sekitarnya ikut tampil di pop up lihat
    const banding = new Intl.Collator(document.documentElement.lang === 'en' ? 'en-US' : 'id-ID', { numeric: true, sensitivity: 'base' });
    const saringan = [...document.querySelectorAll('[data-saring]')];
    const LEBAR = { area: 'catatan', relasi: 'lebar' };

    D.baris.forEach((b) => { b.cari = b.isi.map((s) => s.t).join(' ').toLowerCase(); });
    const S = { hal: 0, per: 10, urut: null, arah: 1 };
    // Sebutan satu baris di judul tombol dan pertanyaan hapus.
    const nama = (b) => (D.kolom[1].jenis === 'teks' || D.kolom[0].jenis !== 'teks' ? `${b.isi[0].t} - ${b.isi[1].t}` : b.isi[0].t);

    const isiSel = (s, jenis, b) => {
        if (jenis === 'berkas' && s.t !== '-') {
            return `<a class="sla-tautan" href="${D.alamat}/${b.id}/dokumen" target="_blank" rel="noopener">${ikon('klip')} ${aman(s.t)}</a>`;
        }
        if (s.a) { // s.b = berkas, dibuka di tab baru
            return `<a class="sla-tautan" href="${aman(s.a)}"${s.b ? ' target="_blank" rel="noopener"' : ''}>${s.b ? `${ikon('klip')} ` : ''}${aman(s.t)}</a>`;
        }
        return s.w ? `<span class="rak-lencana ${s.w}">${aman(s.t)}</span>` : aman(s.t);
    };

    const cocok = () => {
        const cari = id('cari').value.toLowerCase().split(/\s+/).filter(Boolean);
        const pilih = saringan.filter((s) => s.value);
        const hasil = D.baris.filter((b) => pilih.every((s) => (s.dataset.saring === 'bulan' ? b.bulan : b.isi[s.dataset.saring].t) === s.value) && cari.every((k) => b.cari.includes(k)));
        if (S.urut !== null) {
            // Yang kosong selalu di bawah.
            hasil.sort((x, y) => {
                const [a, b] = [x.isi[S.urut].u, y.isi[S.urut].u];
                if (a === '' || b === '') {
                    return (a === '') - (b === '');
                }
                return S.arah * (typeof a === 'number' && typeof b === 'number' ? a - b : banding.compare(a, b));
            });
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

    const aksi = (b) => {
        const atribut = (teks) => `title="${kata(teks)}" aria-label="${kata(teks)} ${aman(nama(b))}"`;
        const isi = (teks, gambarnya) => ikon(gambarnya) + (D.berteks ? ` ${{ Lihat: 'View', Edit: 'Edit', 'Export Excel': 'Export' }[teks] ?? kata(teks)}` : '');
        const tombol = (cara, teks, gambarnya) => `<button type="button" data-aksi="${cara}" data-id="${b.id}" ${atribut(teks)}>${isi(teks, gambarnya)}</button>`;
        const tautan = (cara, alamat, teks, gambarnya) => `<a data-aksi="${cara}" href="${D.alamat}/${b.id}${alamat}" ${atribut(teks)}>${isi(teks, gambarnya)}</a>`;
        const buat = {
            lihat: () => tombol('lihat', 'Lihat', 'mata'),
            buka: () => tautan('lihat', '', 'Lihat', 'mata'),
            ubah: () => tautan('ubah', '/ubah', 'Edit', 'sunting'),
            hapus: () => tombol('hapus', 'Hapus', 'sampah'),
            excel: () => tautan('excel', '/excel', 'Export Excel', 'unduh').replace('<a ', '<a download '),
        };
        return `<span class="rak-aksi${D.berteks ? ' is-teks' : ''}">${(D.aksi ?? ['lihat', 'ubah', 'hapus']).map((cara) => buat[cara]()).join('')}</span>`;
    };

    const gambar = () => {
        const t = id('gulir').firstElementChild;
        const baris = cocok();
        const per = S.per || Math.max(1, baris.length);
        const jumlahHal = Math.max(1, Math.ceil(baris.length / per));
        S.hal = Math.min(S.hal, jumlahHal - 1);
        const mulai = S.hal * per;
        const tampak = baris.slice(mulai, mulai + per);

        const dua = D.kolom.some((k) => k.grup) ? ' rowspan="2"' : '';
        const judulKolom = (k, n) => `<th scope="col"${k.grup ? '' : dua}${S.urut === n ? ` aria-sort="${S.arah > 0 ? 'ascending' : 'descending'}"` : ''}><button type="button" data-urut="${n}">${aman(k.grup?.[1] ?? k.judul)} ${ikon('bawah')}</button></th>`;
        const samping = (k, n) => k.grup && D.kolom[n - 1]?.grup?.[0] === k.grup[0]; // sudah tercakup judul bersama di kirinya
        t.tHead.innerHTML = `<tr><th scope="col"${dua}>${kata('No')}</th><th scope="col"${dua}>${kata('Aksi')}</th>${D.kolom.map((k, n) => {
            if (!k.grup) {
                return judulKolom(k, n);
            }
            return samping(k, n) ? '' : `<th scope="colgroup" class="grup" colspan="${D.kolom.filter((x) => x.grup?.[0] === k.grup[0]).length}">${aman(k.grup[0])}</th>`;
        }).join('')}</tr>${dua && `<tr>${D.kolom.map((k, n) => (k.grup ? judulKolom(k, n) : '')).join('')}</tr>`}`;
        t.tBodies[0].innerHTML = tampak.map((b, n) => `<tr><td>${mulai + n + 1}</td><td>${aksi(b)}</td>${b.isi.map((s, i) => {
            const kelas = i === 0 ? 'tebal' : LEBAR[D.kolom[i].jenis];
            return `<td${kelas ? ` class="${kelas}"` : ''}>${isiSel(s, D.kolom[i].jenis, b)}</td>`;
        }).join('')}</tr>`).join('')
            || `<tr><td class="kosong" colspan="${D.kolom.length + 2}">${aman(kata(D.baris.length ? 'Tidak ada data yang cocok' : 'kosong'))}</td></tr>`;

        if (id('jumlah-data')) {
            id('jumlah-data').textContent = kata(':n data', { n: baris.length });
        }
        id('info').textContent = kata('Menampilkan :a - :b dari :n data', { a: tampak.length ? mulai + 1 : 0, b: mulai + tampak.length, n: baris.length })
            + (baris.length < D.baris.length ? ` ${kata('(disaring dari :n data)', { n: D.baris.length })}` : '');
        // Halaman pertama, terakhir, dan sekitar yang sedang dibuka: 1 … 4 5 6 … 12
        const nomor = [...Array(jumlahHal).keys()].filter((i) => jumlahHal <= 7 || i === 0 || i === jumlahHal - 1 || Math.abs(i - S.hal) <= 1);
        id('nomor-halaman').innerHTML = `<button type="button" data-hal="${S.hal - 1}"${S.hal ? '' : ' disabled'}>${kata('Sebelumnya')}</button>`
            + nomor.map((i, n) => `${n && i - nomor[n - 1] > 1 ? '<span>…</span>' : ''}<button type="button" data-hal="${i}"${i === S.hal ? ' aria-current="page"' : ''}>${i + 1}</button>`).join('')
            + `<button type="button" data-hal="${S.hal + 1}"${S.hal < jumlahHal - 1 ? '' : ' disabled'}>${kata('Selanjutnya')}</button>`;
        batasiTinggi();
        id('gulir').scrollTop = 0;
    };
    const dariAwal = () => {
        S.hal = 0;
        gambar();
    };

    // ====== POP UP ======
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
    const lihat = (b) => {
        id('isi-lihat').innerHTML = [...b.isi.map((s, i) => [D.kolom[i].judul, isiSel(s, D.kolom[i].jenis, b), D.kolom[i].jenis === 'area']), ...(b.dibuat ? [[kata('Dibuat'), aman(b.dibuat)]] : []), ...(b.diperbarui ? [[kata('Diperbarui'), aman(b.diperbarui)]] : [])]
            .map(([judul, isi, penuh]) => `<div${penuh ? ' class="penuh"' : ''}><dt>${aman(judul)}</dt><dd>${isi}</dd></div>`).join('');
        id('dialog-lihat').showModal();
        id('dialog-lihat').scrollTop = 0;
    };

    // ====== EKSPOR: baris yang sedang tersaring, tanpa kolom Aksi ======
    const ekspor = async (cara) => {
        const baris = cocok().map((b, n) => [String(n + 1), ...b.isi.map((s) => s.t)]);
        if (!baris.length) {
            return tanya(kata('Data Kosong'), kata('Tidak ada data yang bisa diexport.'));
        }
        const isi = [[kata('No'), ...D.kolom.map((k) => k.judul)], ...baris];
        const E = window.Ekspor;
        if (cara === 'pdf') {
            return E.cetak(D.judul, isi);
        }
        if (cara !== 'salin') {
            return E.unduh(`${D.judul}.${cara}`, E[cara](isi));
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
        if (e.target === id('dialog-lihat')) { // klik di luar kotaknya
            const k = e.target.getBoundingClientRect();
            if (e.clientX < k.left || e.clientX > k.right || e.clientY < k.top || e.clientY > k.bottom) {
                e.target.close();
            }
        }
        const t = e.target.closest('button');
        const x = t?.dataset;
        if (!x) {
            return;
        }
        if ('tutup' in x) {
            t.closest('dialog').close();
        } else if (x.aksi) {
            const b = D.baris.find((i) => i.id === Number(x.id));
            if (x.aksi === 'lihat') {
                lihat(b);
            } else {
                tanya(kata('Hapus :x?', { x: D.sebutan ?? D.judul }), kata(':x akan dihapus dan tidak dapat dikembalikan.', { x: nama(b) }), `${D.alamat}/${b.id}`);
            }
        } else if (x.ekspor) {
            t.closest('details').removeAttribute('open');
            ekspor(x.ekspor);
        } else if (x.hal) {
            S.hal = Number(x.hal);
            gambar();
            id('nomor-halaman').querySelector('[aria-current]').focus({ preventScroll: true });
        } else if (x.urut) {
            S.arah = S.urut === Number(x.urut) ? -S.arah : 1;
            S.urut = Number(x.urut);
            dariAwal();
            id('gulir').querySelector(`[data-urut="${x.urut}"]`).focus({ preventScroll: true });
        }
    });
    id('cari').addEventListener('input', dariAwal);
    saringan.forEach((s) => s.addEventListener('change', dariAwal));
    id('per').addEventListener('change', (e) => {
        S.per = Number(e.target.value); // 0 = semua
        dariAwal();
    });
    id('reset').addEventListener('click', () => {
        [id('cari'), ...saringan].forEach((s) => { s.value = ''; });
        id('per').selectedIndex = 0;
        Object.assign(S, { per: 10, urut: null, arah: 1 });
        dariAwal();
    });
    addEventListener('resize', batasiTinggi);
    document.fonts?.ready.then(batasiTinggi);

    S.per = Number(id('per').value); // browser bisa mengembalikan pilihan terakhir
    gambar();
})();
