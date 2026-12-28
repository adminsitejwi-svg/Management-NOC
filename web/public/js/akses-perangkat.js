/* Akses Perangkat, dari halaman yang sama di portal dev.jwi.id: isi langsung di sel, pindah dengan panah / Enter / Tab, tempel dari Excel, Ctrl+S simpan */
(() => {
    const AKSES = JSON.parse(document.getElementById('data-akses').textContent);
    const kata = (k, isi = {}) => Object.entries(isi).reduce((t, [n, v]) => t.replace(':' + n, () => v), AKSES.kata[k] ?? k);
    const SHEET = { router: kata('Akses Router'), cloud: kata('Akses Cloud'), switch: kata('Akses Switch') };
    const NAMA = { ip: kata('IP'), username: kata('Username'), password: kata('Password'), port: kata('Port'), port_telnet: 'Telnet', keterangan: kata('Keterangan') };
    const LEBAR = { ip: 190, username: 190, password: 210, port: 100, port_telnet: 100, keterangan: 280 };
    const LEBAR_BUATAN = 180;
    // Kolom buatan pengguna: kuncinya k<id>, selalu di kanan Keterangan.
    Object.values(AKSES.tambahan).forEach(t => Object.assign(NAMA, t));
    const buatan = k => /^k\d+$/.test(k) && !(k in LEBAR);
    const lebarKolom = k => LEBAR[k] ?? LEBAR_BUATAN;
    const MIN_BARIS = 25;
    const KOSONG_AKHIR = 5; // selalu ada baris kosong di bawah data

    const $ = id => document.getElementById(id);
    const tabel = $('ap-tabel'), info = $('ap-info'), cari = $('ap-cari');
    const lihat = { router: false, cloud: false, switch: false };
    const buku = {};
    // sheet yang dibuka: dari alamat (#cloud), lalu yang terakhir dipakai, lalu sheet pertama yang ada isinya
    const INGAT = 'akses-perangkat.sheet';
    let terakhir = null;
    try { terakhir = localStorage.getItem(INGAT); } catch (e) { }
    let aktif = [location.hash.slice(1), terakhir].find(s => Object.hasOwn(SHEET, s))
        || Object.keys(SHEET).find(s => AKSES.data[s].length) || 'router';
    let sibuk = false;

    // ====== DATA ======
    // asli = isi di database, v = isi di layar. password undefined = belum diambil dari server
    const kolom = () => AKSES.kolom[aktif];
    const kosong = b => !b.id && !Object.values(b.v).some(Boolean);
    const terkunci = b => !!b.id && !b.edit; // data tersimpan baru bisa diubah setelah tombol Edit ditekan
    const barisBaru = () => ({ id: 0, ada: false, edit: false, asli: {}, v: {}, salah: {} });
    Object.keys(SHEET).forEach(s => {
        buku[s] = AKSES.data[s].map(d => {
            const b = barisBaru();
            b.id = d.id;
            b.ada = d.ada;
            AKSES.kolom[s].forEach(k => { if (k !== 'password') b.asli[k] = b.v[k] = d[k]; });
            return b;
        });
        lengkapi(s);
    });

    function berubah(b, k) {
        const v = b.v[k] ?? '';
        if (k === 'password' && b.ada && b.asli.password === undefined) return v !== '';
        return v !== (b.asli[k] ?? '');
    }
    const barisUbah = s => buku[s].filter(b => AKSES.kolom[s].some(k => berubah(b, k)));

    function lengkapi(s) {
        const list = buku[s];
        let n = 0;
        while (n < list.length && kosong(list[list.length - 1 - n])) n++;
        while (n < KOSONG_AKHIR || list.length < MIN_BARIS) { list.push(barisBaru()); n++; }
    }

    // ====== TAMPILAN ======
    const el = (tag, cls, teks) => {
        const e = document.createElement(tag);
        if (cls) e.className = cls;
        if (teks !== undefined) e.textContent = teks;
        return e;
    };

    function kepala() {
        const col = el('colgroup');
        [46, ...kolom().map(lebarKolom), 62, 62].forEach((w, i) => {
            const c = el('col');
            c.style.width = w + 'px';
            if (kolom()[i - 1] === 'keterangan') c.style.width = 'auto'; // Keterangan mengisi sisa lebar
            col.append(c);
        });
        const h = el('thead');
        const huruf = el('tr', 'ap-huruf'), j1 = el('tr', 'ap-judul'), j2 = el('tr', 'ap-judul');
        huruf.append(el('th', 'ap-no'));
        const pojok = el('th', 'ap-no');
        pojok.rowSpan = 2;
        j1.append(pojok);
        kolom().forEach((k, i) => {
            huruf.append(el('th', '', String.fromCharCode(65 + i)));
            // judul gabungan: User & Pass, dan Port (SSH / Telnet) di Akses Switch
            const ssh = k === 'port' && aktif === 'switch';
            const grup = k === 'username' ? kata('User & Pass') : (ssh ? kata('Port') : '');
            const anak = grup || k === 'password' || k === 'port_telnet';
            if (grup) {
                const g = el('th', '', grup);
                g.colSpan = 2;
                j1.append(g);
            } else if (!anak) {
                const t = el('th', '', NAMA[k]);
                t.rowSpan = 2;
                if (buatan(k)) t.append(aksiKolom(k));
                j1.append(t);
            }
            if (anak) j2.append(el('th', '', ssh ? 'SSH' : NAMA[k]));
        });
        [kata('Edit'), kata('Hapus')].forEach(t => {
            huruf.append(el('th'));
            const a = el('th', '', t);
            a.rowSpan = 2;
            j1.append(a);
        });
        h.append(huruf, j1, j2);
        return [col, h];
    }

    function aksiKolom(k) {
        const w = el('span', 'ap-kolom-aksi');
        [['ubah', 'Ubah nama kolom', ubahKolom], ['sampah', 'Hapus kolom', hapusKolom]].forEach(([ikon, teks, aksi]) => {
            const t = el('button');
            t.type = 'button';
            t.title = kata(teks);
            t.setAttribute('aria-label', kata(teks) + ': ' + NAMA[k]);
            t.append(gambarIkon(ikon));
            t.addEventListener('click', () => aksi(k));
            w.append(t);
        });
        return w;
    }

    function hias(td, b, k) {
        td.classList.toggle('is-ubah', berubah(b, k));
        td.classList.toggle('is-salah', !!b.salah[k]);
        td.title = b.salah[k] || '';
    }

    function barisEl(b, no) {
        const tr = el('tr', b.edit ? 'is-edit' : '');
        tr.data = b;
        tr.append(el('th', 'ap-no', no));
        kolom().forEach(k => {
            const td = el('td'), i = el('input');
            i.type = 'text';
            i.dataset.k = k;
            i.value = b.v[k] ?? '';
            i.autocomplete = 'off';
            i.spellcheck = false;
            i.readOnly = terkunci(b);
            i.setAttribute('aria-label', kata(':nama baris :no', { nama: k === 'port' && aktif === 'switch' ? kata('Port SSH') : k === 'port_telnet' ? kata('Port Telnet') : NAMA[k], no }));
            if (k === 'port' || k === 'port_telnet') i.inputMode = 'numeric';
            if (k === 'password' && b.ada && b.asli.password === undefined) i.placeholder = b.gagalBuka ? kata('Tidak bisa dibuka') : '••••••••';
            td.append(i);
            hias(td, b, k);
            tr.append(td);
        });
        const edit = el('td', 'ap-aksi'), hapus = el('td', 'ap-aksi');
        if (b.id) edit.append(b.edit ? tombol('ap-batal', 'silang', kata('Batal edit'), no) : tombol('ap-edit', 'ubah', kata('Edit'), no));
        if (!kosong(b)) hapus.append(tombolHapus(no));
        tr.append(edit, hapus);
        return tr;
    }

    const gambarIkon = nama => $('ikon-' + nama).content.cloneNode(true);
    function tombol(cls, ikon, nama, no) {
        const t = el('button', cls);
        t.type = 'button';
        t.title = nama;
        t.setAttribute('aria-label', kata(':nama baris :no', { nama, no }));
        t.append(gambarIkon(ikon));
        return t;
    }
    const tombolHapus = no => tombol('ap-hapus', 'sampah', kata('Hapus'), no);

    function gambar() {
        const dicari = cari.value.trim().toLowerCase();
        const badan = el('tbody');
        buku[aktif].forEach((b, i) => {
            if (dicari && !kolom().some(k => k !== 'password' && (b.v[k] ?? '').toLowerCase().includes(dicari))) return;
            badan.append(barisEl(b, i + 1));
        });
        if (dicari && !badan.children.length) {
            const tr = el('tr'), td = el('td', '', kata('Tidak ada data yang cocok.'));
            td.colSpan = kolom().length + 3;
            td.style.padding = '0 12px';
            tr.append(td);
            badan.append(tr);
        }
        const lebar = 46 + 124 + kolom().reduce((j, k) => j + lebarKolom(k), 0);
        tabel.style.minWidth = lebar + 'px';
        tabel.classList.toggle('is-lihat', lihat[aktif]);
        tabel.replaceChildren(...kepala(), badan);
        $('ap-lihat').setAttribute('aria-pressed', lihat[aktif]);
        $('ap-lihat').querySelector('span').textContent = kata(lihat[aktif] ? 'Sembunyikan Password' : 'Tampilkan Password');
        status();
    }

    function status(salah) {
        const n = barisUbah(aktif).length;
        $('ap-simpan').disabled = sibuk || !(n || buku[aktif].some(b => b.edit));
        info.classList.toggle('is-salah', !!salah);
        info.textContent = salah || (n ? kata(':n baris belum disimpan', { n }) : kata(':n data', { n: buku[aktif].filter(b => b.id).length }));
        [...$('ap-tab').children].forEach(t => {
            t.setAttribute('aria-selected', t.dataset.s === aktif);
            const isi = buku[t.dataset.s].filter(b => b.id).length;
            t.textContent = SHEET[t.dataset.s] + (isi ? ' (' + isi + ')' : '') + (barisUbah(t.dataset.s).length ? ' *' : '');
        });
    }

    Object.keys(SHEET).forEach(s => {
        const t = el('button', '', SHEET[s]);
        t.type = 'button';
        t.setAttribute('role', 'tab');
        t.dataset.s = s;
        t.addEventListener('click', () => {
            aktif = s;
            cari.value = '';
            history.replaceState(null, '', '#' + s);
            try { localStorage.setItem(INGAT, s); } catch (e) { }
            gambar();
        });
        $('ap-tab').append(t);
    });
    cari.addEventListener('input', gambar);

    // ====== ISI SEL ======
    function isiSel(b, k, teks) {
        b.v[k] = teks;
        delete b.salah[k];
    }

    tabel.addEventListener('input', e => {
        const tr = e.target.closest('tr'), b = tr.data;
        isiSel(b, e.target.dataset.k, e.target.value);
        hias(e.target.parentElement, b, e.target.dataset.k);
        if (!kosong(b) && !tr.querySelector('.ap-hapus')) tr.lastChild.append(tombolHapus(tr.firstChild.textContent));
        const lama = buku[aktif].length;
        lengkapi(aktif);
        if (!cari.value.trim()) for (let i = lama; i < buku[aktif].length; i++) tabel.tBodies[0].append(barisEl(buku[aktif][i], i + 1));
        status();
    });

    tabel.addEventListener('focusin', e => {
        if (e.target.tagName !== 'INPUT') return;
        tabel.querySelectorAll('.is-pilih').forEach(x => x.classList.remove('is-pilih'));
        const tr = e.target.closest('tr'), x = e.target.parentElement.cellIndex;
        const huruf = tabel.tHead.rows[0].cells[x];
        huruf.classList.add('is-pilih');
        tr.firstChild.classList.add('is-pilih');
        $('ap-sel').textContent = huruf.textContent + tr.firstChild.textContent;
        const salah = tr.data.salah[e.target.dataset.k];
        status(salah);
        if (!salah && terkunci(tr.data)) info.textContent = kata('Klik Edit untuk mengubah baris ini');
    });

    function fokus(tr, x) {
        const i = tr && tr.cells[x] && tr.cells[x].querySelector('input');
        if (!i) return;
        i.focus();
        i.select();
    }

    tabel.addEventListener('keydown', e => {
        const i = e.target;
        if (i.tagName !== 'INPUT' || e.isComposing) return;
        const tr = i.closest('tr'), x = i.parentElement.cellIndex;
        const semua = i.selectionStart === 0 && i.selectionEnd === i.value.length;
        const awal = semua || (i.selectionStart === 0 && i.selectionEnd === 0);
        const akhir = semua || (i.selectionStart === i.value.length);
        const ke = (r, c) => { e.preventDefault(); fokus(r, c); };
        if (e.key === 'ArrowDown' || (e.key === 'Enter' && !e.shiftKey)) ke(tr.nextElementSibling, x);
        else if (e.key === 'ArrowUp' || e.key === 'Enter') ke(tr.previousElementSibling, x);
        else if (e.key === 'ArrowLeft' && !e.shiftKey && awal) ke(tr, x - 1);
        else if (e.key === 'ArrowRight' && !e.shiftKey && akhir) ke(tr, x + 1);
        else if (e.key === 'Escape' && !i.readOnly) {
            i.value = tr.data.asli[i.dataset.k] ?? '';
            i.dispatchEvent(new Event('input', { bubbles: true }));
        }
    });

    // tempel banyak sel dari Excel / Google Sheets, mulai dari sel yang dipilih
    tabel.addEventListener('paste', e => {
        if (e.target.tagName !== 'INPUT') return;
        const teks = e.clipboardData.getData('text/plain').replace(/\r\n?/g, '\n').replace(/\n$/, '');
        if (!/[\t\n]/.test(teks)) return;
        e.preventDefault();
        const mulai = buku[aktif].indexOf(e.target.closest('tr').data);
        const x = kolom().indexOf(e.target.dataset.k);
        const isian = teks.split('\n');
        const kunci = buku[aktif].findIndex((b, i) => i >= mulai && i < mulai + isian.length && terkunci(b));
        if (kunci !== -1) return void gagal(kata('Data Masih Terkunci'), kata('Baris :no sudah tersimpan. Klik Edit di baris itu dulu, atau tempel di baris kosong.', { no: kunci + 1 }));
        isian.forEach((baris, i) => {
            while (buku[aktif].length <= mulai + i) buku[aktif].push(barisBaru());
            baris.split('\t').forEach((isi, j) => {
                const k = kolom()[x + j];
                if (k) isiSel(buku[aktif][mulai + i], k, k === 'password' ? isi : isi.trim());
            });
        });
        lengkapi(aktif);
        cari.value = '';
        gambar();
        fokus(tabel.tBodies[0].rows[mulai], x + 1);
    });

    // ====== SERVER ======
    async function kirim(aksi, isi) {
        try {
            const r = await fetch(AKSES.alamat[aksi], {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': AKSES.token },
                body: JSON.stringify(isi),
            });
            if (r.redirected || r.status === 401 || r.status === 419) return { ok: false, pesan: kata('Sesi login habis. Muat ulang halaman ini untuk login lagi.') };
            const j = await r.json();
            return j.ok === undefined ? { ok: false, pesan: kata('Permintaan ditolak.') } : j;
        } catch (e) {
            return { ok: false, pesan: kata('Server tidak bisa dihubungi. Coba lagi.') };
        }
    }

    // ====== PESAN & DIALOG ======
    // Kotaknya sama dengan kerangka/pesan.blade.php, dibuat di sini karena halaman tidak dimuat ulang.
    function berhasil(teks) {
        $('pesan-atas')?.remove();
        const wadah = el('div', 'pesan-atas'), k = el('div', 'pesan-kotak pesan-sukses'), p = el('p'), x = el('button');
        wadah.id = 'pesan-atas';
        wadah.popover = 'manual';
        k.setAttribute('role', 'status');
        p.append(el('strong', '', kata('Berhasil')), teks);
        x.type = 'button';
        x.setAttribute('aria-label', kata('Tutup pesan'));
        x.append(gambarIkon('silang'));
        const garis = el('i');
        const tutup = () => {
            k.classList.add('pesan-tutup');
            setTimeout(() => wadah.remove(), 300);
        };
        garis.addEventListener('animationend', tutup);
        x.addEventListener('click', tutup);
        k.append(gambarIkon('centang'), p, x, garis);
        wadah.append(k);
        document.body.append(wadah);
        wadah.showPopover();
    }

    const dialog = $('ap-dialog');
    function tanya(judul, isi, hapus) {
        dialog.querySelector('h2').textContent = judul;
        dialog.querySelector('.ap-dialog-isi').replaceChildren(...isi);
        dialog.querySelector('[data-tutup]').hidden = hapus;
        dialog.querySelectorAll('[data-batal], [data-ya]').forEach(t => { t.hidden = !hapus; });
        dialog.returnValue = '';
        if (!dialog.open) dialog.showModal();
        return new Promise(r => dialog.addEventListener('close', () => r(dialog.returnValue === 'ya'), { once: true }));
    }
    function gagal(judul, pesan) {
        if (!Array.isArray(pesan)) return tanya(judul, [el('p', '', pesan)], false);
        const ul = el('ul');
        pesan.forEach(p => ul.append(el('li', '', p)));
        return tanya(judul, [ul], false);
    }

    async function simpan(s = aktif) {
        const ubah = barisUbah(s);
        if (sibuk) return;
        if (!ubah.length) { // baris dibuka dengan Edit tetapi tidak ada yang diubah
            if (buku[s].some(b => b.edit)) {
                buku[s].forEach(b => { b.edit = false; });
                gambar();
            }
            return;
        }
        sibuk = true;
        status();
        // salinan isi saat dikirim: ketikan selama menunggu tetap dianggap belum disimpan
        const paket = ubah.map(b => {
            const p = { id: b.id };
            AKSES.kolom[s].forEach(k => { if (berubah(b, k)) p[k] = k === 'password' ? b.v[k] : (b.v[k] ?? '').trim(); });
            return p;
        });
        const r = await kirim('simpan', { jenis: s, baris: paket });
        sibuk = false;
        if (!r.ok) {
            ubah.forEach(b => { b.salah = {}; });
            (r.salah || []).forEach(x => { ubah[x.i].salah[x.kolom] = x.pesan; });
            if (s === aktif) {
                if (r.salah) cari.value = '';
                gambar();
                if (r.salah) fokus(tabel.tBodies[0].rows[buku[s].indexOf(ubah[r.salah[0].i])], AKSES.kolom[s].indexOf(r.salah[0].kolom) + 1);
            }
            const daftar = (r.salah || []).map(x => kata('Baris :no: :pesan', { no: buku[s].indexOf(ubah[x.i]) + 1, pesan: x.pesan }));
            if (daftar.length > 8) daftar.splice(8, daftar.length, kata('dan :n kesalahan lain (sel merah).', { n: daftar.length - 8 }));
            return void gagal(kata('Data Belum Bisa Disimpan'), daftar.length ? daftar : r.pesan);
        }
        ubah.forEach((b, i) => {
            b.id = r.id[i];
            b.salah = {};
            Object.entries(paket[i]).forEach(([k, v]) => {
                if (k === 'id') return;
                const tetap = (b.v[k] ?? '') === v || (k !== 'password' && (b.v[k] ?? '').trim() === v);
                if (k === 'password') {
                    b.ada = v !== '';
                    b.gagalBuka = false;
                    b.asli.password = lihat[s] || !b.ada ? v : undefined;
                    if (tetap) b.v.password = b.asli.password;
                } else {
                    b.asli[k] = v;
                    if (tetap) b.v[k] = v;
                }
            });
        });
        // dikunci lagi, kecuali yang diketik lagi selama menunggu server
        const belum = barisUbah(s);
        buku[s].forEach(b => { b.edit = !!b.id && belum.includes(b); });
        lengkapi(s);
        gambar();
        berhasil(r.pesan);
    }
    $('ap-simpan').addEventListener('click', () => simpan());
    document.addEventListener('keydown', e => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
            e.preventDefault();
            simpan();
        }
    });

    $('ap-lihat').addEventListener('click', async () => {
        const s = aktif;
        if (!lihat[s] && buku[s].some(b => b.ada && b.asli.password === undefined)) {
            const r = await kirim('password', { jenis: s });
            if (!r.ok) return void gagal(kata('Tidak Bisa Diproses'), r.pesan);
            buku[s].forEach(b => {
                if (!b.id || !(b.id in r.password)) return;
                const p = r.password[b.id];
                b.gagalBuka = p === null;
                if (p === null) return;
                const diketik = berubah(b, 'password');
                b.asli.password = p;
                if (!diketik) b.v.password = p;
            });
        } else if (lihat[s]) {
            // disembunyikan lagi: password yang tidak diubah dibuang dari halaman
            buku[s].forEach(b => {
                if (b.ada && b.asli.password !== undefined && !berubah(b, 'password')) b.v.password = b.asli.password = undefined;
            });
        }
        lihat[s] = !lihat[s];
        gambar();
    });

    tabel.addEventListener('click', async e => {
        const t = e.target.closest('.ap-aksi button');
        if (!t) return;
        const s = aktif, tr = t.closest('tr'), b = tr.data;
        if (!t.classList.contains('ap-hapus')) {
            b.edit = t.classList.contains('ap-edit');
            if (!b.edit) { // batal: isi dikembalikan seperti di database
                b.v = { ...b.asli };
                b.salah = {};
            }
            const baru = barisEl(b, tr.firstChild.textContent);
            tr.replaceWith(baru);
            status();
            if (b.edit) fokus(baru, 1);
            else baru.querySelector('.ap-edit').focus();
            return;
        }
        if (b.id) {
            const nama = b.asli.ip || b.asli.username;
            if (!await tanya(kata('Hapus Data :nama?', { nama: SHEET[s] }), [el('p', '', kata('":nama" akan dihapus dan tidak dapat dikembalikan.', { nama }))], true)) return;
            const r = await kirim('hapus', { id: b.id });
            if (!r.ok) return void gagal(kata('Tidak Bisa Diproses'), r.pesan);
            berhasil(r.pesan);
        }
        buku[s].splice(buku[s].indexOf(b), 1);
        lengkapi(s);
        gambar();
    });

    // ====== TAMBAH BARIS & KOLOM ======
    $('ap-baris-baru').addEventListener('click', () => {
        buku[aktif].push(barisBaru());
        cari.value = '';
        gambar();
        fokus(tabel.tBodies[0].lastChild, 1);
    });

    const dialogKolom = $('ap-kolom'), formKolom = dialogKolom.querySelector('form'), salahKolom = $('ap-kolom-salah');
    let kolomDiubah = null; // null = kolom baru
    function bukaKolom(k) {
        kolomDiubah = k;
        dialogKolom.querySelector('h2').textContent = kata(k ? 'Ubah nama kolom' : 'Tambah Kolom');
        formKolom.nama.value = k ? NAMA[k] : '';
        salahKolom.textContent = '';
        dialogKolom.showModal();
        formKolom.nama.select();
    }
    const ubahKolom = k => bukaKolom(k);
    $('ap-kolom-baru').addEventListener('click', () => bukaKolom(null));
    dialogKolom.querySelector('[data-batal]').addEventListener('click', () => dialogKolom.close());
    formKolom.addEventListener('submit', async e => {
        e.preventDefault();
        const s = aktif, tombolSimpan = formKolom.querySelector('.tombol-utama');
        if (tombolSimpan.disabled) return;
        tombolSimpan.disabled = true;
        const r = await kirim('kolom', { jenis: s, id: kolomDiubah ? Number(kolomDiubah.slice(1)) : 0, nama: formKolom.nama.value });
        tombolSimpan.disabled = false;
        if (!r.ok) {
            salahKolom.textContent = r.pesan;
            formKolom.nama.focus();
            return;
        }
        NAMA[r.kunci] = r.nama;
        if (!AKSES.kolom[s].includes(r.kunci)) AKSES.kolom[s].push(r.kunci);
        dialogKolom.close();
        gambar();
        tabel.tHead.rows[0].cells[kolom().indexOf(r.kunci) + 1]?.scrollIntoView({ block: 'nearest', inline: 'center' });
        berhasil(r.pesan);
    });

    async function hapusKolom(k) {
        const s = aktif;
        if (!await tanya(kata('Hapus Kolom :nama?', { nama: NAMA[k] }), [el('p', '', kata('Kolom ":nama" beserta isinya di semua baris akan dihapus dan tidak dapat dikembalikan.', { nama: NAMA[k] }))], true)) return;
        const r = await kirim('kolomHapus', { id: Number(k.slice(1)) });
        if (!r.ok) return void gagal(kata('Tidak Bisa Diproses'), r.pesan);
        AKSES.kolom[s] = AKSES.kolom[s].filter(x => x !== k);
        buku[s].forEach(b => [b.v, b.asli, b.salah].forEach(o => { delete o[k]; }));
        gambar();
        berhasil(r.pesan);
    }

    let keluar = false;
    const adaUbahan = () => Object.keys(SHEET).filter(s => barisUbah(s).length);
    window.addEventListener('beforeunload', e => {
        if (!keluar && adaUbahan().length) e.preventDefault();
    });
    // Keluar otomatis (js/keluar-otomatis.js): yang sudah diketik dicoba disimpan dulu. Halaman tetap ditutup
    // walau gagal, supaya password tidak tertinggal di layar.
    if (window.KeluarOtomatis) {
        KeluarOtomatis.sebelum = async () => {
            for (const s of adaUbahan()) await simpan(s);
            keluar = true;
        };
    }
    gambar();
})();
