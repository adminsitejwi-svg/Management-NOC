// To-Do List, mengikuti tasksboard.com. Setiap perubahan dikirim ke server, lalu halaman digambar ulang dari jawabannya.
(() => {
    const ATUR = JSON.parse(document.getElementById('data-papan').textContent);
    const akar = document.getElementById('tb');
    let isi = ATUR.isi;

    // ====== PEMBANTU ======
    const kata = (k, ganti = {}) => Object.entries(ganti).reduce((s, [n, v]) => s.replace(`:${n}`, () => v), ATUR.kata[k] ?? k);
    const ikon = (nama) => document.getElementById(`ikon-${nama}`).content.firstElementChild.cloneNode(true);
    /** h('button.kelas', { onclick, title }, anak...) */
    const h = (tag, atribut = {}, ...anak) => {
        const [nama, ...kelas] = tag.split('.');
        const e = document.createElement(nama);
        if (nama === 'button') e.type = 'button';
        e.className = kelas.join(' ');
        Object.entries(atribut).forEach(([k, v]) => {
            if (v === undefined || v === null || v === false) return;
            if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
            else if (k in e && (typeof v !== 'string' || k === 'value')) e[k] = v;
            else e.setAttribute(k, v === true ? '' : v);
        });
        e.append(...anak.flat().filter((a) => a !== null && a !== undefined && a !== false));
        return e;
    };
    const tombolIkon = (nama, judul, klik, lain = {}) => h(`button.tb-bulat${nama === 'titik' ? '.tb-titik' : ''}`, { title: judul, 'aria-label': judul, onclick: klik, ...lain }, ikon(nama));
    const simpanan = {
        baca: (k, bawaan) => { try { return JSON.parse(localStorage.getItem(`papan.${isi.saya}.${k}`)) ?? bawaan; } catch { return bawaan; } },
        tulis: (k, v) => { try { localStorage.setItem(`papan.${isi.saya}.${k}`, JSON.stringify(v)); } catch { /* penyimpanan browser penuh atau dimatikan */ } },
    };

    // Tanggal selalu teks YYYY-MM-DD menurut jam komputer pengguna.
    const teksTanggal = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const jadiTanggal = (s) => new Date(`${s}T00:00:00`);
    const geser = (s, hari) => { const d = jadiTanggal(s); d.setDate(d.getDate() + hari); return teksTanggal(d); };
    const kini = () => teksTanggal(new Date());
    const tulis = (s, pilihan) => jadiTanggal(s).toLocaleDateString(ATUR.bahasa, pilihan);
    const namaTanggal = (s) => {
        if (s === kini()) return kata('Today');
        if (s === geser(kini(), 1)) return kata('Tomorrow');
        return tulis(s, { weekday: 'short', day: 'numeric', month: 'short', ...(s.slice(0, 4) === kini().slice(0, 4) ? {} : { year: 'numeric' }) });
    };
    const waktu = (s) => new Date(s).toLocaleString(ATUR.bahasa, { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
    const warnaLabel = (s) => ATUR.warna[[...s.toLowerCase()].reduce((n, c) => (n * 31 + c.codePointAt(0)) % 9973, 7) % ATUR.warna.length];

    // ====== KEADAAN ======
    const awal = simpanan.baca('awal', null);
    const papanUtama = () => isi.papan[0];
    const lihat = { id: isi.papan.some((p) => p.id === awal) ? awal : papanUtama().id };
    const saring = { tanggal: '', prioritas: '', label: '' };
    const buka = { edit: null, tambah: null, daftarBaru: false, selesai: new Set(), pilih: null, tata: null };
    let bulan = kini().slice(0, 7);
    let sibuk = 0;
    const papan = () => isi.papan.find((p) => p.id === lihat.id) ?? papanUtama();
    /** Papan atau daftar sendiri. Milik akun lain hanya bisa dilihat; server juga menolaknya. */
    const punyaku = (p) => p.pemilik === isi.saya;
    const daftarPapan = (id) => isi.daftar.filter((d) => d.papan === id);
    const cariTugas = (id) => isi.tugas.find((t) => t.id === id);
    const cariDaftar = (id) => isi.daftar.find((d) => d.id === id);
    const tugasku = (t) => punyaku(cariDaftar(t.daftar));
    const pembuat = (t) => isi.nama[cariDaftar(t.daftar).pemilik] ?? '-';
    const daftarku = () => isi.daftar.filter(punyaku);
    const anak = (id) => isi.tugas.filter((t) => t.induk === id);
    const semuaLabel = () => [...new Map(isi.tugas.flatMap((t) => t.label).map((l) => [l.toLowerCase(), l])).values()].sort((a, b) => a.localeCompare(b));
    const PRIORITAS = [[3, 'High', 'merah'], [2, 'Medium', 'jingga'], [1, 'Low', 'biru'], [0, 'No priority', null]];
    const ULANGI = [['harian', 'Every day'], ['mingguan', 'Every week'], ['bulanan', 'Every month'], ['tahunan', 'Every year'], [null, 'Does not repeat']];
    const tata = () => buka.tata ?? simpanan.baca(`tata.${lihat.id}`, 'kanban');

    // ====== SERVER ======
    async function minta(url, pilihan = {}) {
        sibuk += 1;
        try {
            const r = await fetch(url, { ...pilihan, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': ATUR.token, ...pilihan.headers } });
            if (r.redirected || r.status === 401 || r.status === 419) throw new Error(kata('Sesi login habis. Muat ulang halaman ini untuk login lagi.'));
            if (r.status === 404) throw new Error(kata('Data ini sudah dihapus.'));
            const j = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(Object.values(j.errors ?? {})[0]?.[0] ?? (r.status === 422 && j.message ? j.message : kata('Permintaan ditolak.')));
            return j;
        } catch (e) {
            pesan(e instanceof TypeError ? kata('Server tidak bisa dihubungi. Coba lagi.') : e.message, true);
            return null;
        } finally {
            sibuk -= 1;
        }
    }
    // Berurutan, supaya jawaban lama tidak menimpa yang baru.
    let antre = Promise.resolve();
    function aksi(nama, data = {}) {
        const jalan = antre.then(async () => {
            const j = await minta(ATUR.alamat.aksi, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ aksi: nama, ...data }) });
            if (j) isi = j.isi;
            gambar();
            return j;
        });
        antre = jalan.catch(() => null);
        return jalan;
    }
    const segarkan = () => (antre = antre.then(async () => {
        const j = await minta(ATUR.alamat.data);
        if (j) { isi = j.isi; gambar(); }
    }));
    // ====== PESAN ======
    function pesan(teks, gagal = false, tindakan = null) {
        document.getElementById('pesan-atas')?.remove();
        const tutup = () => wadah.remove();
        const garis = h('i', { onanimationend: tutup });
        const wadah = h('div.pesan-atas', { id: 'pesan-atas', popover: 'manual' }, h(`div.pesan-kotak.pesan-${gagal ? 'gagal' : 'sukses'}`, { role: gagal ? 'alert' : 'status' },
            ikon(gagal ? 'segitiga' : 'centang'), h('p', {}, h('strong', {}, kata(gagal ? 'Gagal' : 'Berhasil')), teks),
            tindakan && h('button', { style: 'width:auto;padding:0 10px;font-weight:700', onclick: () => { tutup(); tindakan[1](); } }, tindakan[0]),
            h('button', { 'aria-label': kata('Tutup pesan'), onclick: tutup }, ikon('silang')), garis));
        document.body.append(wadah);
        wadah.showPopover();
    }

    // ====== MENU & PANEL ======
    const panel = [];
    function tutupPanel(sisakan = 0) {
        while (panel.length > sisakan) {
            const p = panel.pop();
            p.kotak.remove();
            if (p.jangkar.isConnected) {
                p.jangkar.setAttribute('aria-expanded', 'false');
                if (p.fokus) p.jangkar.focus();
            }
        }
    }
    function bukaPanel(jangkar, isiPanel, { tingkat = 0, label = '', kelas = '' } = {}) {
        const sama = panel[tingkat]?.jangkar === jangkar;
        tutupPanel(tingkat);
        if (sama) return null;
        const kotak = h(`div.tb-panel.tb-warna${kelas}`, { role: kelas ? 'dialog' : 'menu', 'aria-label': label || jangkar.title || jangkar.textContent }, isiPanel);
        const r = jangkar.getBoundingClientRect();
        document.body.append(kotak);
        const [l, t] = [kotak.offsetWidth, kotak.offsetHeight];
        const kiri = tingkat ? (r.right + l > innerWidth - 8 ? r.left - l : r.right) : Math.min(r.left, innerWidth - l - 8);
        kotak.style.left = `${Math.max(8, kiri)}px`;
        kotak.style.top = `${Math.max(8, Math.min(tingkat ? r.top - 6 : r.bottom + 4, innerHeight - t - 8))}px`;
        jangkar.setAttribute('aria-expanded', 'true');
        panel.push({ kotak, jangkar, fokus: false });
        kotak.querySelector('input:not([type="date"]), .tb-butir:not(:disabled)')?.focus({ preventScroll: true });
        return kotak;
    }
    /** Butir menu: [ikon, teks, klik | [butir...] | () => simpul, { mati, catatan, kanan, centang }] atau null untuk garis. */
    function butir(daftar, tingkat = 0) {
        return daftar.filter((b) => b !== false).map((b) => {
            if (b === null) return h('hr');
            const [gambarnya, teks, klik, lain = {}] = b;
            const sub = Array.isArray(klik) || lain.panel;
            const t = h('button.tb-butir', {
                role: 'menuitem', disabled: Boolean(lain.mati), 'aria-haspopup': sub ? 'menu' : null,
                onclick: () => {
                    if (sub && t.getAttribute('aria-expanded') === 'true') return;
                    if (sub) return void bukaPanel(t, lain.panel ? klik() : butir(klik, tingkat + 1), { tingkat: tingkat + 1, label: teks });
                    tutupPanel();
                    klik();
                },
                onpointerenter: (e) => {
                    if (e.pointerType !== 'mouse') return;
                    if (sub && t.getAttribute('aria-expanded') !== 'true') t.click();
                    else if (!sub) tutupPanel(tingkat + 1);
                },
            }, gambarnya && ikon(gambarnya), h('span', {}, teks, lain.catatan && h('small', {}, lain.catatan)), lain.kanan && h('em', {}, lain.kanan), lain.centang && ikon('centang'), sub && ikon('kanan'));
            return t;
        });
    }
    const menu = (jangkar, daftar) => bukaPanel(jangkar, butir(daftar));
    document.addEventListener('pointerdown', (e) => {
        if (panel.length && !panel.some((p) => p.kotak.contains(e.target) || p.jangkar.contains(e.target))) tutupPanel();
    }, true);
    document.addEventListener('keydown', (e) => {
        if (!panel.length) return;
        const p = panel.at(-1);
        if (e.key === 'Escape') {
            e.preventDefault();
            e.stopImmediatePropagation();
            p.fokus = true;
            tutupPanel(panel.length - 1);
        } else if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && !e.target.matches('input, select, textarea')) {
            const b = [...p.kotak.querySelectorAll('.tb-butir:not(:disabled)')];
            e.preventDefault();
            b[(b.indexOf(document.activeElement) + (e.key === 'ArrowDown' ? 1 : -1) + b.length) % b.length]?.focus();
        }
    }, true);
    addEventListener('resize', () => tutupPanel());

    const palet = (sekarang, pilih) => h('div.tb-palet', {}, [null, ...ATUR.warna].map((w) => h('button', {
        'data-warna-tb': w, title: w ?? kata('Default'), 'aria-label': w ?? kata('Default'), 'aria-pressed': String(w === sekarang), onclick: () => { tutupPanel(); pilih(w); },
    }, w === sekarang ? ikon('centang') : (w ? '' : ikon('silang')))));

    // ====== DIALOG ======
    function dialog(judul, isiDialog, kaki = []) {
        const d = h('dialog.tb-dialog.tb-warna', { 'aria-label': judul, onclose: () => d.remove(), onclick: (e) => { if (e.target === d) d.close(); } }, h('h2', {}, judul), isiDialog,
            h('div.tb-kaki', {}, h('button.tb-tombol', { onclick: () => d.close() }, kata(kaki.length ? 'Cancel' : 'Close')), kaki));
        document.body.append(d);
        d.showModal();
        return d;
    }
    const tanya = (judul, teks, tombol, ya) => {
        const d = dialog(judul, h('p', {}, teks), [h('button.tb-tombol.is-bahaya', { onclick: () => { d.close(); ya(); } }, tombol)]);
    };
    function tanyaNama(judul, nilai, simpan) {
        const input = h('input', { name: 'nama', value: nilai, required: true, maxLength: 100, autocomplete: 'off', 'aria-label': judul });
        const form = h('form.tb-formulir', { id: 'tb-nama', 'data-tanpa-memuat': '', onsubmit: (e) => { e.preventDefault(); if (!input.value.trim()) return; d.close(); simpan(input.value.trim()); } }, input);
        const d = dialog(judul, form, [h('button.tb-tombol.is-utama', { onclick: () => form.requestSubmit() }, kata('Save'))]);
        input.select();
    }
    async function tampilRiwayat(judul, nama, data) {
        const j = await aksi(nama, data);
        if (j) dialog(judul, j.riwayat.length ? h('ul', {}, j.riwayat.map((r) => h('li', {}, h('span', {}, `${r.oleh} ${r.kegiatan} "${r.rincian ?? ''}"`, h('small', {}, waktu(r.waktu)))))) : h('p', {}, kata('Nothing here yet.')));
    }
    async function tampilTerhapus(d) {
        const j = await aksi('daftar.terhapus', { daftar_id: d.id });
        if (!j) return;
        const kotak = dialog(kata('Show deleted tasks'), j.tugas.length ? h('ul', {}, j.tugas.map((t) => h('li', {}, h('span', {}, t.judul, h('small', {}, waktu(t.waktu))),
            h('button.tb-tombol', { onclick: async (e) => { const b = e.currentTarget; if (await aksi('tugas.pulih', { ids: [t.id] })) b.closest('li').remove(); } }, kata('Restore'))))) : h('p', {}, kata('Nothing here yet.')));
        return kotak;
    }
    function tampilSelesai(p) {
        const id = new Set(daftarPapan(p.id).map((d) => d.id));
        const t = isi.tugas.filter((x) => id.has(x.daftar) && x.selesai).sort((a, b) => b.selesai.localeCompare(a.selesai));
        dialog(kata('Completed tasks'), t.length ? h('ul', {}, t.map((x) => h('li', {}, h('span', {}, x.judul, h('small', {}, `${pembuat(x)} · ${cariDaftar(x.daftar).nama} · ${waktu(x.selesai)}`)),
            tugasku(x) && h('button.tb-tombol', { onclick: async (e) => { const b = e.currentTarget; if (await aksi('tugas.selesai', { ids: [x.id], selesai: false })) b.closest('li').remove(); } }, kata('Mark incomplete'))))) : h('p', {}, kata('Nothing here yet.')));
    }

    // ====== CETAK, CSV, IMPOR ======
    const barisDaftar = (d) => susun(d).flatMap((t) => [t, ...anak(t.id)]).concat(isi.tugas.filter((t) => t.daftar === d.id && !t.induk && t.selesai).flatMap((t) => [t, ...anak(t.id)]));
    function unduhCsv(d) {
        // Sel yang diawali = + - @ diberi petik supaya tidak dijalankan sebagai rumus oleh Excel.
        const sel = (s) => `"${String(s ?? '').replace(/^[=+\-@\t\r]/, "'$&").replace(/"/g, '""')}"`;
        const baris = [['Title', 'Details', 'Due date', 'List', 'Deadline', 'Priority', 'Labels', 'Status', 'Created by', 'Created', 'Completed'], ...barisDaftar(d).map((t) => [t.judul, t.detail, t.tanggal, d.nama, t.tenggat, t.prioritas ? PRIORITAS.find((p) => p[0] === t.prioritas)[1] : '', t.label.join(', '), t.selesai ? 'Completed' : 'Open', pembuat(t), waktu(t.dibuat), t.selesai ? waktu(t.selesai) : ''])];
        const a = h('a', { href: URL.createObjectURL(new Blob([`\ufeff${baris.map((b) => b.map(sel).join(',')).join('\r\n')}`], { type: 'text/csv' })), download: `${d.nama.replace(/[\\/:*?"<>|]/g, '-')}.csv` });
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 10000);
    }
    function cetak(judul, daftar) {
        const b = h('iframe.tersembunyi', { title: judul });
        document.body.append(b);
        const dok = b.contentDocument;
        dok.title = judul;
        dok.head.append(h('style', {}, 'body{font:12px sans-serif;color:#000}h1{font-size:20px}h2{margin:18px 0 6px;font-size:15px}ul{margin:0;padding:0;list-style:none}li{padding:3px 0;break-inside:avoid}li.a{padding-left:22px}small{display:block;padding-left:18px;color:#555;white-space:pre-line}'));
        dok.body.append(h('h1', {}, judul), ...daftar.flatMap((d) => [daftar.length > 1 || d.nama !== judul ? h('h2', {}, d.nama) : '', h('ul', {}, barisDaftar(d).map((t) => h(t.induk ? 'li.a' : 'li', {}, `${t.selesai ? '☑' : '☐'} ${t.judul}${t.tanggal ? ` — ${namaTanggal(t.tanggal)}` : ''}`, t.detail && h('small', {}, t.detail), h('small', {}, `${kata('Created')}: ${waktu(t.dibuat)}${t.selesai ? ` · ${kata('Completed')}: ${waktu(t.selesai)}` : ''}`))))]));
        b.contentWindow.addEventListener('afterprint', () => b.remove());
        b.contentWindow.print();
    }
    function uraiCsv(teks) {
        const s = teks.replace(/^\ufeff/, '');
        const kepala = s.split(/\r?\n/, 1)[0];
        const pisah = (kepala.match(/;/g) ?? []).length > (kepala.match(/,/g) ?? []).length ? ';' : ',';
        const hasil = [];
        let [baris, sel, petik] = [[], '', false];
        for (let i = 0; i < s.length; i++) {
            const c = s[i];
            if (petik) {
                if (c === '"' && s[i + 1] === '"') { sel += '"'; i++; } else if (c === '"') petik = false; else sel += c;
            } else if (c === '"') petik = true;
            else if (c === pisah) { baris.push(sel); sel = ''; } else if (c === '\n') { hasil.push([...baris, sel]); [baris, sel] = [[], '']; } else if (c !== '\r') sel += c;
        }
        if (sel || baris.length) hasil.push([...baris, sel]);
        return hasil.filter((b) => b.some((x) => x.trim()));
    }
    function impor(p) {
        const salah = h('p', { role: 'alert' });
        const berkas = h('input', { type: 'file', accept: '.csv,text/csv', 'aria-label': kata('Choose a CSV file'), onchange: async () => {
            const f = berkas.files[0];
            if (!f) return;
            const [kepala = [], ...baris] = uraiCsv(await f.text());
            const letak = (...nama) => kepala.findIndex((k) => nama.includes(k.trim().toLowerCase()));
            const [judul, detail, tanggal, daftar] = [letak('title', 'judul'), letak('details', 'detail', 'notes'), letak('due date', 'tanggal', 'due'), letak('list', 'daftar')];
            berkas.value = '';
            if (judul < 0 || !baris.length) { salah.textContent = kata('The CSV file needs a "Title" column.'); return; }
            const kirim = baris.map((b) => ({ judul: (b[judul] ?? '').trim(), detail: b[detail] || null, tanggal: (b[tanggal] ?? '').trim() || null, daftar: (b[daftar] ?? '').trim() || null }));
            const rusak = kirim.findIndex((b) => !b.judul || (b.tanggal && !/^\d{4}-\d{2}-\d{2}$/.test(b.tanggal)));
            if (rusak >= 0) { salah.textContent = kata('Row :n: the title is empty or the date is not YYYY-MM-DD.', { n: rusak + 2 }); return; }
            d.close();
            const j = await aksi('papan.impor', { papan_id: p.id, baris: kirim });
            if (j) pesan(kata(':n tasks imported.', { n: j.jumlah }));
        } });
        const d = dialog(kata('Import tasks'), [h('p', {}, kata('CSV file with the columns Title, Details, Due date (YYYY-MM-DD), List. Only Title is required.')), h('div', { style: 'margin-top:14px' }, berkas), salah]);
    }

    // ====== SARING & URUTKAN ======
    const cocokTanggal = (t, s) => !s || (s === 'tanpa' ? !t.tanggal : Boolean(t.tanggal) && (s === 'lewat' ? t.tanggal < kini() : s === 'kini' ? t.tanggal === kini() : t.tanggal >= kini() && t.tanggal <= geser(kini(), 7)));
    const cocokSaring = (t) => cocokTanggal(t, saring.tanggal) && (saring.prioritas === '' || t.prioritas === Number(saring.prioritas)) && (!saring.label || t.label.includes(saring.label));
    const tersaring = () => Object.values(saring).some((v) => v !== '');
    const URUT = {
        tanggal: (a, b) => (a.tanggal ?? '9999').localeCompare(b.tanggal ?? '9999') || (a.jam ?? '99').localeCompare(b.jam ?? '99'),
        abjad: (a, b) => a.judul.localeCompare(b.judul, undefined, { numeric: true, sensitivity: 'base' }),
        diperbarui: (a, b) => b.diperbarui.localeCompare(a.diperbarui),
        prioritas: (a, b) => b.prioritas - a.prioritas,
    };
    /** Tugas utama yang belum selesai di satu daftar, sesuai urutannya. Induk ikut tampil bila sub tugasnya cocok saringan. */
    const susun = (d, lolos = () => true) => {
        const t = isi.tugas.filter((x) => x.daftar === d.id && !x.induk && !x.selesai && (lolos(x) || anak(x.id).some((a) => !a.selesai && lolos(a))));
        return URUT[d.sortir] ? t.sort(URUT[d.sortir]) : t;
    };

    // ====== UBAH TUGAS ======
    const ubah = (t, data) => aksi('tugas.ubah', { id: t.id, ...data });
    const selesaikan = (t) => {
        if (!t.selesai && !t.induk) buka.selesai.add(t.daftar); // waktu selesainya langsung terlihat
        return aksi('tugas.selesai', { ids: [t.id], selesai: !t.selesai });
    };
    async function hapus(ids) {
        if (ids.includes(buka.edit?.id)) buka.edit = null;
        if (await aksi('tugas.hapus', { ids })) pesan(kata('Task deleted.'), false, [kata('Undo'), () => aksi('tugas.pulih', { ids })]);
    }
    /** Menutup isian tugas dan menyimpan yang berubah. */
    function tutupEdit() {
        const e = buka.edit;
        if (!e) return Promise.resolve(true);
        buka.edit = null;
        const t = cariTugas(e.id);
        const [judul, detail] = [e.judul.trim(), e.detail.trim()];
        const data = {};
        if (t && judul && judul !== t.judul) data.judul = judul;
        if (t && detail !== t.detail.trim()) data.detail = detail;
        if (!Object.keys(data).length) { gambar(); return Promise.resolve(true); }
        return ubah(t, data).then((j) => {
            if (!j && !buka.edit && cariTugas(e.id)) { buka.edit = e; gambar(); } // ketikan tidak hilang bila gagal disimpan
            return Boolean(j);
        });
    }
    function bukaEdit(t, kolom = 'judul') {
        if (buka.edit?.id === t.id) return;
        if (!tugasku(t)) return void lihatTugas(t);
        tutupEdit();
        buka.tambah = null;
        buka.edit = { id: t.id, judul: t.judul, detail: t.detail };
        gambar();
        akar.querySelector(`.tb-edit [name="${kolom}"]`)?.focus();
    }

    function kalenderKecil(terpilih, pilih) {
        const kotak = h('div.tb-kecil');
        let b = (terpilih ?? kini()).slice(0, 7);
        const isiKotak = () => {
            const satu = `${b}-01`;
            const mundur = (jadiTanggal(satu).getDay() + 6) % 7;
            const pindah = (n) => { const d = jadiTanggal(satu); d.setMonth(d.getMonth() + n); b = teksTanggal(d).slice(0, 7); isiKotak(); };
            const hari = Array.from({ length: 42 }, (_, i) => geser(satu, i - mundur));
            kotak.replaceChildren(h('header', {}, tombolIkon('kiri', kata('Previous'), () => pindah(-1)), h('strong', {}, tulis(satu, { month: 'long', year: 'numeric' })), tombolIkon('kanan', kata('Next'), () => pindah(1))),
                ...hari.slice(0, 7).map((s) => h('b', {}, tulis(s, { weekday: 'short' }))),
                ...hari.map((s) => h(`button${s.startsWith(b) ? '' : '.is-luar'}${s === kini() ? '.is-kini' : ''}`, { 'aria-pressed': String(s === terpilih), 'aria-label': tulis(s, { day: 'numeric', month: 'long', year: 'numeric' }), onclick: () => pilih(s) }, String(Number(s.slice(8))))));
        };
        isiKotak();
        return kotak;
    }
    function panelTanggal(jangkar, t, tingkat = 0) {
        const akhirPekan = () => { const hari = jadiTanggal(kini()).getDay(); return geser(kini(), hari === 6 ? 7 : 6 - hari); };
        const sebulan = () => { const d = jadiTanggal(kini()); const hari = d.getDate(); d.setMonth(d.getMonth() + 1); if (d.getDate() !== hari) d.setDate(0); return teksTanggal(d); };
        const pilih = (tanggal) => { tutupPanel(); ubah(t, { tanggal }); };
        const cepat = [['Today', kini()], ['Tomorrow', geser(kini(), 1)], ['This weekend', akhirPekan()], ['Next week', geser(kini(), 7)], ['In a month', sebulan()]]
            .map(([nama, s]) => ['kalender', kata(nama), () => pilih(s), { kanan: tulis(s, { weekday: 'short', day: 'numeric', month: 'short' }), centang: t.tanggal === s }]);
        const isian = (nama, jenis, kunci, mati) => h('label', {}, kata(nama), h('input', { type: jenis, value: t[kunci] ?? '', disabled: Boolean(mati), title: mati ? kata('Choose a due date first.') : null, onchange: (e) => { if (e.target.validity.valid) ubah(cariTugas(t.id), { [kunci]: e.target.value || null }); } }));
        bukaPanel(jangkar, [...butir([...cepat, ['silang', kata('No date'), () => pilih(null), { centang: !t.tanggal }], null], tingkat),
            kalenderKecil(t.tanggal, pilih), h('div.tb-formulir', {}, isian('Set time', 'time', 'jam', !t.tanggal), isian('Set deadline', 'date', 'tenggat'))], { tingkat, label: kata('Due date'), kelas: '.is-form' });
    }
    function panelLabel(jangkar, t) {
        const input = h('input', { maxLength: 30, placeholder: kata('Label name'), 'aria-label': kata('Label name'), autocomplete: 'off' });
        const ganti = (l) => { const kini = cariTugas(t.id).label; tutupPanel(); ubah(t, { label: kini.includes(l) ? kini.filter((x) => x !== l) : [...kini, l] }); };
        bukaPanel(jangkar, [h('form.tb-formulir', { 'data-tanpa-memuat': '', onsubmit: (e) => {
            e.preventDefault();
            const nama = input.value.trim();
            const ada = semuaLabel().find((l) => l.toLowerCase() === nama.toLowerCase()) ?? nama;
            if (nama && !t.label.includes(ada)) ganti(ada);
        } }, input), ...butir(semuaLabel().map((l) => ['label', l, () => ganti(l), { centang: t.label.includes(l) }]))], { label: kata('Labels'), kelas: '.is-form' });
    }
    function lampirkan(t) {
        const f = h('input', { type: 'file', accept: '.pdf,.png,.jpg,.jpeg,.docx,.xlsx,.csv,.txt', onchange: () => {
            const berkas = f.files[0];
            if (!berkas) return;
            if (berkas.size > 10 * 1024 * 1024) return void pesan(kata('Berkas maksimal 10 MB.'), true);
            const data = new FormData();
            data.append('berkas', berkas);
            antre = antre.then(async () => {
                const j = await minta(`${ATUR.alamat.lampiran}/${t.id}`, { method: 'POST', body: data });
                if (j) { isi = j.isi; gambar(); }
            });
        } });
        f.click();
    }
    const menuPrioritas = (t) => PRIORITAS.map(([n, nama]) => ['bendera', kata(nama), () => ubah(t, { prioritas: n }), { centang: t.prioritas === n }]);
    const menuPetugas = (t) => [['silang', kata('Nobody'), () => ubah(t, { petugas_id: null }), { centang: !t.petugas }],
        ...[[isi.saya, isi.nama[isi.saya]], ...Object.entries(isi.akun)].map(([id, nama]) => ['orang', nama, () => ubah(t, { petugas_id: Number(id) }), { centang: t.petugas === Number(id) }])];
    const menuTugas = (t) => (tugasku(t) ? [
        ['ubah', kata('Edit'), () => bukaEdit(t)],
        !t.induk && !t.selesai && ['cabang', kata('Add a subtask'), () => tambahAnak(t)],
        ['salin', kata('Duplicate task'), () => aksi('tugas.salin', { id: t.id })],
        ['orang', kata('Assign to'), menuPetugas(t)],
        ['riwayat', kata('History'), () => tampilRiwayat(kata('History'), 'tugas.riwayat', { id: t.id })],
        ['sampah', kata('Delete'), () => hapus([t.id])],
    ] : [
        ['baris', kata('Details'), () => lihatTugas(t)],
        ['riwayat', kata('History'), () => tampilRiwayat(kata('History'), 'tugas.riwayat', { id: t.id })],
    ]);
    async function tambahAnak(t) {
        await tutupEdit();
        if (!akar.querySelector(`[data-daftar="${t.daftar}"]`)) {
            pergi(cariDaftar(t.daftar).papan);
            if (tata() === 'kalender') buka.tata = 'kanban';
        }
        buka.tambah = { daftar: t.daftar, induk: t.id, teks: '' };
        gambar();
        akar.querySelector('.tb-tambah input')?.focus();
    }

    // ====== GAMBAR TUGAS ======
    function chip(t, edit = false) {
        const lewat = (s) => !t.selesai && s < kini();
        const buang = (data) => edit && h('button', { title: kata('Remove'), 'aria-label': kata('Remove'), onclick: () => ubah(cariTugas(t.id), data) }, ikon('silang'));
        const buat = (kelas, gambarnya, teks, lain = {}, data = null) => h(`span.tb-chip${kelas}`, lain, gambarnya && ikon(gambarnya), h('span', {}, teks), data && buang(data));
        const p = PRIORITAS.find((x) => x[0] === t.prioritas);
        return h('div.tb-chip-semua', {},
            t.tanggal && buat(lewat(t.tanggal) ? '.is-lewat' : t.tanggal === kini() ? '.is-kini' : '', 'kalender', namaTanggal(t.tanggal) + (t.jam ? `, ${t.jam}` : ''), {}, { tanggal: null }),
            t.tenggat && buat(lewat(t.tenggat) ? '.is-lewat' : '', 'target', `${kata('Deadline')} ${namaTanggal(t.tenggat)}`, {}, { tenggat: null }),
            t.ulangi && buat('', 'ulangi', kata(ULANGI.find((u) => u[0] === t.ulangi)[1]), {}, { ulangi: null }),
            t.prioritas > 0 && buat('', 'bendera', kata(p[1]), { 'data-warna-tb': p[2] }, { prioritas: 0 }),
            t.label.map((l) => buat('', null, l, { 'data-warna-tb': warnaLabel(l) }, { label: t.label.filter((x) => x !== l) })),
            t.petugas && buat('', 'orang', isi.nama[t.petugas] ?? '-', {}, { petugas_id: null }),
            t.lampiran.map((l) => h('span.tb-chip', {}, ikon('klip'), h('a', { href: l.url, download: l.nama, title: l.nama, style: 'overflow:hidden;text-overflow:ellipsis;white-space:nowrap' }, l.nama),
                edit && h('button', { title: kata('Remove'), 'aria-label': kata('Remove'), onclick: () => aksi('lampiran.hapus', { id: l.id }) }, ikon('silang')))));
    }
    /** Dicatat server secara otomatis saat tugas dibuat dan diselesaikan. */
    const catatanWaktu = (t) => h('div.tb-waktu', {}, h('span', {}, `${kata('Created')}: ${waktu(t.dibuat)}`), t.selesai && h('span.is-selesai', {}, `${kata('Completed')}: ${waktu(t.selesai)}`));
    /** Tugas akun lain: isinya lengkap, tanpa tombol ubah. */
    const lihatTugas = (t) => dialog(t.judul, [t.detail && h('p', { style: 'white-space:pre-line;overflow-wrap:anywhere' }, t.detail), chip(t), catatanWaktu(t), h('p', { style: 'margin-top:12px' }, kata('View only. Only :nama can change this task.', { nama: pembuat(t) }))]);
    const tinggi = (a) => { a.style.height = 'auto'; a.style.height = `${a.scrollHeight}px`; };
    function isianEdit(t) {
        const e = buka.edit;
        const kolom = (nama, judul, maks) => h('textarea', { name: nama, rows: 1, placeholder: judul, 'aria-label': judul, maxLength: maks, value: e[nama], oninput: (ev) => { e[nama] = ev.target.value; tinggi(ev.target); }, onkeydown: (ev) => {
            if (ev.key === 'Escape' || (ev.key === 'Enter' && !ev.shiftKey && nama === 'judul')) { ev.preventDefault(); tutupEdit(); }
        } });
        const alat = (gambarnya, judul, klik) => tombolIkon(gambarnya, kata(judul), (ev) => klik(ev.currentTarget, cariTugas(t.id)));
        return h('div.tb-isi.tb-edit', {}, kolom('judul', kata('Title'), 500), kolom('detail', kata('Details'), 5000), chip(t, true), catatanWaktu(t), h('div.tb-alat', {},
            alat('kalender', 'Due date', panelTanggal), alat('label', 'Add label', panelLabel),
            alat('ulangi', 'Repeat', (j, x) => (x.tanggal ? menu(j, ULANGI.map(([n, nama]) => ['ulangi', kata(nama), () => ubah(x, { ulangi: n }), { centang: x.ulangi === n }])) : pesan(kata('Choose a due date first.'), true))),
            alat('bendera', 'Set priority', (j, x) => menu(j, menuPrioritas(x))), alat('klip', 'Attach file', (j, x) => lampirkan(x)),
            alat('orang', 'Assign to', (j, x) => menu(j, menuPetugas(x))), !t.induk && !t.selesai && alat('cabang', 'Add a subtask', (j, x) => tambahAnak(x))));
    }
    function gambarTugas(t, { seret = false } = {}) {
        const edit = buka.edit?.id === t.id;
        const boleh = tugasku(t);
        const memilih = buka.pilih && buka.pilih.daftar === t.daftar;
        const terpilih = memilih && buka.pilih.ids.has(t.id);
        const klik = () => {
            if (!memilih) return bukaEdit(t);
            buka.pilih.ids[terpilih ? 'delete' : 'add'](t.id);
            gambar();
        };
        return h(`div.tb-tugas${t.induk ? '.is-anak' : ''}${t.selesai ? '.is-selesai' : ''}${edit ? '.is-edit' : ''}${terpilih ? '.is-pilih' : ''}`, { 'data-tugas': String(t.id), draggable: String(boleh && seret && !edit && !memilih) },
            memilih ? h('button.tb-cek', { role: 'checkbox', 'aria-checked': String(terpilih), 'aria-label': t.judul, onclick: klik }, ikon(terpilih ? 'centang-bulat' : 'bulat'))
                : !boleh ? h('span.tb-cek.is-lihat', { role: 'img', title: kata(t.selesai ? 'Completed' : 'View only'), 'aria-label': kata(t.selesai ? 'Completed' : 'View only') }, ikon(t.selesai ? 'centang' : 'bulat'))
                : h('button.tb-cek', { title: kata(t.selesai ? 'Mark incomplete' : 'Mark complete'), 'aria-label': `${kata(t.selesai ? 'Mark incomplete' : 'Mark complete')}: ${t.judul}`, onclick: () => selesaikan(t) }, ikon(t.selesai ? 'centang' : 'bulat')),
            edit ? isianEdit(t) : h('div.tb-isi', { onclick: (e) => { if (!e.target.closest('a, button')) klik(); } }, h('button.tb-judul', { onclick: klik }, t.judul), t.detail && h('div.tb-detail', {}, t.detail), chip(t), catatanWaktu(t)),
            tombolIkon('titik', kata('Menu'), (e) => menu(e.currentTarget, menuTugas(t))));
    }
    /** Baris "Add a task"; data = isian tambahan, misalnya tanggal. */
    function barisTambah(d, { induk = null, kunci = `${d.id}`, data = {} } = {}) {
        if (!punyaku(d)) return null;
        const b = buka.tambah;
        if (!b || b.daftar !== d.id || (b.induk ?? null) !== induk || (b.kunci ?? `${d.id}`) !== kunci) {
            return induk ? null : h('button.tb-tambah', { onclick: async () => { await tutupEdit(); buka.tambah = { daftar: d.id, kunci, teks: '' }; gambar(); akar.querySelector('.tb-tambah input')?.focus(); } }, ikon('tambah'), kata('Add a task'));
        }
        const input = h('input', { value: b.teks, maxLength: 500, placeholder: kata('Title'), 'aria-label': kata(induk ? 'Add a subtask' : 'Add a task'), autocomplete: 'off', oninput: () => { b.teks = input.value; },
            onkeydown: (e) => { if (e.key === 'Escape') { e.preventDefault(); buka.tambah = null; gambar(); } },
            onblur: () => setTimeout(() => { if (buka.tambah === b && !akar.contains(document.activeElement?.closest('.tb-tambah')) && document.hasFocus()) { kirim(); buka.tambah = null; gambar(); } }, 150) });
        const kirim = () => {
            const judul = b.teks.trim();
            b.teks = input.value = '';
            if (judul) aksi('tugas.tambah', { daftar_id: d.id, induk_id: induk, judul, ...data }).then((j) => { if (!j) { buka.tambah = { ...b, teks: judul }; gambar(); } });
        };
        return h(`form.tb-tambah${induk ? '.is-anak' : ''}`, { style: induk ? 'padding-left:44px' : null, 'data-tanpa-memuat': '', onsubmit: (e) => { e.preventDefault(); kirim(); } }, ikon(induk ? 'cabang' : 'tambah'), input);
    }

    // ====== GAMBAR DAFTAR ======
    const menuDaftar = (d) => {
        const atur = punyaku(d);
        return [
            atur && ['urut', kata('Sort by'), [['manual', 'Custom order', 'urut'], ['tanggal', 'Due date', 'kalender'], ['abjad', 'Alphabetical', 'daftar'], ['diperbarui', 'Last updated', 'riwayat'], ['prioritas', 'Priority', 'bendera']]
                .map(([n, nama, g]) => [g, kata(nama), () => aksi('daftar.ubah', { daftar_id: d.id, sortir: n }), { centang: d.sortir === n }])],
            atur && ['ubah', kata('Rename list'), () => tanyaNama(kata('Rename list'), d.nama, (nama) => aksi('daftar.ubah', { daftar_id: d.id, nama }))],
            atur && ['kuas', kata('Set color'), () => palet(d.warna, (warna) => aksi('daftar.ubah', { daftar_id: d.id, warna })), { panel: true }],
            atur && ['salin', kata('Duplicate list'), () => aksi('daftar.salin', { daftar_id: d.id })],
            atur && null,
            ['cetak', kata('Print list'), () => cetak(d.nama, [d])],
            ['unduh', kata('Download CSV'), () => unduhCsv(d)],
            atur && ['riwayat', kata('Show deleted tasks'), () => tampilTerhapus(d)],
            atur && null,
            atur && ['daftar', kata('Select tasks'), async () => { await tutupEdit(); buka.pilih = { daftar: d.id, ids: new Set() }; gambar(); }],
            atur && ['centang-bulat', kata('Delete all completed tasks'), () => tanya(kata('Delete all completed tasks in ":nama"?', { nama: d.nama }), kata('Deleted tasks can be restored from the list menu.'), kata('Delete'), () => aksi('daftar.bersihkan', { daftar_id: d.id })), { mati: !isi.tugas.some((t) => t.daftar === d.id && t.selesai) }],
            atur && ['sampah', kata('Delete list'), () => tanya(kata('Delete list ":nama"?', { nama: d.nama }), kata('All tasks and files in it will be deleted and cannot be restored.'), kata('Delete'), () => aksi('daftar.hapus', { daftar_id: d.id })),
                { mati: d.utama, catatan: d.utama ? kata('The default list cannot be deleted. To empty it, use "Select tasks" and delete them all at once.') : null }],
        ];
    };
    function gambarDaftar(d) {
        const lolos = tersaring() ? cocokSaring : () => true;
        const tugas = susun(d, lolos);
        const selesai = tersaring() ? [] : isi.tugas.filter((t) => t.daftar === d.id && !t.induk && t.selesai).sort((a, b) => b.selesai.localeCompare(a.selesai));
        const terbuka = buka.selesai.has(d.id);
        const seret = punyaku(d) && d.sortir === 'manual' && !tersaring();
        const hitung = isi.tugas.filter((t) => t.daftar === d.id && !t.selesai && lolos(t)).length;
        return h('section.tb-daftar', { 'data-daftar': String(d.id), 'data-warna-tb': d.warna, 'aria-label': d.nama },
            h('header', { draggable: String(punyaku(d)) }, h('h3', {}, d.nama, !punyaku(d) && h('small', {}, d.nama.includes(isi.nama[d.pemilik]) ? kata('View only') : `${isi.nama[d.pemilik] ?? '-'} · ${kata('View only')}`)), simpanan.baca('hitung', false) && h('span.tb-hitung', {}, String(hitung)),
                tombolIkon('titik', kata('Menu'), (e) => menu(e.currentTarget, menuDaftar(d)))),
            barisTambah(d),
            h('div.tb-tugas-semua', {}, tugas.flatMap((t) => [gambarTugas(t, { seret: punyaku(d) }), ...anak(t.id).filter((a) => a.selesai || lolos(a) || lolos(t)).map((a) => gambarTugas(a, { seret })), barisTambah(d, { induk: t.id })]),
                selesai.length > 0 && h('div.tb-selesai', {}, h('button', { 'aria-expanded': String(terbuka), onclick: () => { buka.selesai[terbuka ? 'delete' : 'add'](d.id); gambar(); } }, ikon('kanan'), `${kata('Completed')} (${selesai.length})`),
                    terbuka && selesai.flatMap((t) => [gambarTugas(t), ...anak(t.id).map((a) => gambarTugas(a))]))));
    }
    function daftarBaru(p) {
        if (!buka.daftarBaru) return h('div.tb-daftar-baru', {}, h('button', { onclick: () => { buka.daftarBaru = true; gambar(); akar.querySelector('.tb-daftar-baru input').focus(); } }, `+ ${kata('Add new list')}`));
        const input = h('input', { maxLength: 100, placeholder: kata('New list'), 'aria-label': kata('New list'), autocomplete: 'off', onkeydown: (e) => { if (e.key === 'Escape') { buka.daftarBaru = false; gambar(); } },
            onblur: () => setTimeout(() => { if (buka.daftarBaru && !input.value.trim() && !input.closest('form')?.contains(document.activeElement)) { buka.daftarBaru = false; gambar(); } }, 150) });
        return h('div.tb-daftar-baru', {}, h('form', { 'data-tanpa-memuat': '', onsubmit: (e) => { e.preventDefault(); const nama = input.value.trim(); if (nama) { buka.daftarBaru = false; aksi('daftar.tambah', { papan_id: p.id, nama }); } } }, input, h('button.tb-bulat', { type: 'submit', title: kata('Add'), 'aria-label': kata('Add') }, ikon('tambah'))));
    }

    // ====== KEPALA PAPAN ======
    const pilihan = (nilai, daftar, ganti, nama) => h('select', { 'aria-label': nama, onchange: (e) => ganti(e.target.value) }, daftar.map(([v, t]) => h('option', { value: String(v), selected: String(v) === String(nilai) }, t)));
    function panelTampilan(jangkar) {
        const ganti = (k) => (v) => { saring[k] = v; gambar(); };
        bukaPanel(jangkar, h('div.tb-formulir', {},
            h('strong', {}, kata('Layout')), h('div.tb-tata', {}, [['list', 'List', 'baris'], ['kanban', 'Kanban', 'kanban'], ['kalender', 'Calendar', 'kalender']].map(([n, nama, g]) => h('button', { 'aria-pressed': String(tata() === n), onclick: () => { simpanan.tulis(`tata.${lihat.id}`, n); buka.tata = null; tutupPanel(); gambar(); } }, ikon(g), kata(nama)))),
            h('label', {}, kata('Task count'), h('input', { type: 'checkbox', checked: simpanan.baca('hitung', false), onchange: (e) => { simpanan.tulis('hitung', e.target.checked); gambar(); } })),
            h('hr'), h('strong', {}, kata('Filter')),
                h('label', {}, kata('Due date'), pilihan(saring.tanggal, [['', kata('All')], ['lewat', kata('Overdue')], ['kini', kata('Today')], ['minggu', kata('Next week')], ['tanpa', kata('No date')]], ganti('tanggal'))),
                h('label', {}, kata('Priority'), pilihan(saring.prioritas, [['', kata('All')], ...PRIORITAS.map(([n, t]) => [n, kata(t)])], ganti('prioritas'))),
                h('label', {}, kata('Labels'), pilihan(saring.label, [['', kata('All')], ...semuaLabel().map((l) => [l, l])], ganti('label')))), { label: kata('Display'), kelas: '.is-form' });
    }
    const namaPapan = (p) => (punyaku(p) ? p.nama : `${p.nama} (${isi.nama[p.pemilik] ?? '-'})`);
    const papanBaru = () => tanyaNama(kata('Add board'), '', async (nama) => { const j = await aksi('papan.tambah', { nama }); if (j) pergi(j.baru); });
    const menuPapan = (p) => [
        ['papan', kata('Boards'), [...isi.papan.map((x) => ['papan', namaPapan(x), () => pergi(x.id), { centang: x.id === p.id }]), null, ['tambah', kata('Add board'), papanBaru]]],
        null,
        punyaku(p) && ['ubah', kata('Rename board'), () => tanyaNama(kata('Rename board'), p.nama, (nama) => aksi('papan.ubah', { papan_id: p.id, nama }))],
        punyaku(p) && ['kuas', kata('Change background'), () => palet(p.latar, (latar) => aksi('papan.ubah', { papan_id: p.id, latar })), { panel: true }],
        ['rumah', kata('Open this board on start'), () => simpanan.tulis('awal', p.id), { centang: simpanan.baca('awal', papanUtama().id) === p.id }],
        null,
        punyaku(p) && ['unggah', kata('Import tasks'), () => impor(p)],
        ['riwayat', kata('Board activity'), () => tampilRiwayat(kata('Board activity'), 'papan.riwayat', { papan_id: p.id })],
        ['centang-bulat', kata('Completed tasks'), () => tampilSelesai(p)],
        ['cetak', kata('Print board'), () => cetak(p.nama, daftarPapan(p.id))],
        punyaku(p) && null,
        punyaku(p) && ['sampah', kata('Delete board'), () => tanya(kata('Delete board ":nama"?', { nama: p.nama }), kata('All tasks and files in it will be deleted and cannot be restored.'), kata('Delete'), () => aksi('papan.hapus', { papan_id: p.id })), { mati: p.utama }],
    ];
    const kepala = (judul, tengah = [], kanan = []) => h('div.tb-kepala', {}, h('span.ikon-bulat', {}, ikon('daftar')), h('h2', {}, judul), tengah, h('div.tb-kanan', {}, kanan, tombolIkon({ list: 'baris', kanban: 'kanban', kalender: 'kalender' }[tata()], kata('Display'), (e) => panelTampilan(e.currentTarget))));

    // ====== TAMPILAN LAIN ======
    const daftarBawaan = () => daftarPapan(lihat.id).find(punyaku) ?? daftarku()[0];
    function kalender() {
        const p = papan();
        const id = new Set(daftarPapan(p.id).map((d) => d.id));
        const tugas = isi.tugas.filter((t) => id.has(t.daftar) && t.tanggal && cocokSaring(t)).sort(URUT.tanggal);
        const satu = `${bulan}-01`;
        const awalMinggu = geser(satu, -((jadiTanggal(satu).getDay() + 6) % 7));
        const jumlah = Math.ceil(((jadiTanggal(satu).getDay() + 6) % 7 + new Date(bulan.slice(0, 4), bulan.slice(5), 0).getDate()) / 7) * 7;
        const pindah = (n) => { const d = jadiTanggal(satu); d.setMonth(d.getMonth() + n); bulan = teksTanggal(d).slice(0, 7); gambar(); };
        const hari = Array.from({ length: jumlah }, (_, i) => geser(awalMinggu, i));
        return [kepala(p.nama, tombolPapan(p), [h('button.tb-tombol', { onclick: () => { bulan = kini().slice(0, 7); gambar(); } }, kata('Today')), tombolIkon('kiri', kata('Previous'), () => pindah(-1)), h('strong', {}, tulis(satu, { month: 'long', year: 'numeric' })), tombolIkon('kanan', kata('Next'), () => pindah(1))]),
            h('div.tb-kalender', { style: 'grid-template-rows:auto' }, hari.slice(0, 7).map((s) => h('b', {}, tulis(s, { weekday: 'short' }))), hari.map((s) => h(`div.tb-hari${s.startsWith(bulan) ? '' : '.is-luar'}${s === kini() ? '.is-kini' : ''}`, { 'data-hari': s },
                h('button', { disabled: !punyaku(p), title: `${kata('Add a task')}: ${tulis(s, { day: 'numeric', month: 'long' })}`, onclick: () => tugasBaru(s) }, String(Number(s.slice(8)))),
                tugas.filter((t) => t.tanggal === s).map((t) => h(`button.tb-acara${t.selesai ? '.is-selesai' : ''}`, { 'data-tugas': String(t.id), draggable: String(tugasku(t)), title: `${t.judul} (${pembuat(t)})`, onclick: () => jendelaTugas(t) }, `${t.jam ? `${t.jam} ` : ''}${t.judul}${tugasku(t) ? '' : ` · ${pembuat(t)}`}`)))))];
    }
    /** Dari kalender: tugas dibuka di daftarnya. */
    function jendelaTugas(t) {
        if (!tugasku(t)) return void lihatTugas(t);
        buka.tata = 'kanban'; // hanya sampai pindah halaman
        if (t.selesai) buka.selesai.add(t.daftar);
        bukaEdit(t);
        akar.querySelector('.is-edit')?.scrollIntoView({ block: 'center', inline: 'center' });
    }
    const tombolPapan = (p) => tombolIkon('titik', kata('Menu'), (e) => menu(e.currentTarget, menuPapan(p)));

    function tugasBaru(tanggal = null) {
        const daftar = daftarku();
        const input = h('input', { maxLength: 500, required: true, placeholder: kata('Title'), 'aria-label': kata('Title'), autocomplete: 'off' });
        const pilih = h('select', { 'aria-label': kata('List') }, daftar.map((d) => h('option', { value: String(d.id), selected: d === daftarBawaan() }, d.nama)));
        const form = h('form.tb-ketik', { 'data-tanpa-memuat': '', onsubmit: (e) => { e.preventDefault(); const judul = input.value.trim(); if (!judul) return; d.close(); aksi('tugas.tambah', { daftar_id: Number(pilih.value), judul, tanggal }); } }, input, pilih);
        const d = dialog(tanggal ? `${kata('New task')} · ${namaTanggal(tanggal)}` : kata('New task'), form, [h('button.tb-tombol.is-utama', { onclick: () => form.requestSubmit() }, kata('Add'))]);
        input.focus();
    }

    // ====== GAMBAR SEMUA ======
    function pergi(id) {
        tutupEdit();
        lihat.id = id;
        Object.assign(buka, { tambah: null, daftarBaru: false, pilih: null, tata: null });
        gambar();
    }
    function gambarIsi() {
        const p = papan();
        lihat.id = p.id;
        if (tata() === 'kalender') return kalender();
        return [kepala(p.nama, tombolPapan(p)), h(`div.tb-papan${tata() === 'list' ? '.is-list' : ''}`, {}, daftarPapan(p.id).map(gambarDaftar), punyaku(p) && daftarBaru(p))];
    }
    function barisPilihan() {
        const p = buka.pilih;
        if (!p) return null;
        const jalan = async (f) => { const ids = [...p.ids]; buka.pilih = null; await f(ids); gambar(); };
        const t = (teks, klik) => h('button.tb-tombol', { disabled: !p.ids.size, onclick: klik }, teks);
        return h('div.tb-pilihan', { role: 'toolbar' }, h('strong', {}, kata(':n selected', { n: p.ids.size })),
            h('button.tb-tombol', { onclick: () => { isi.tugas.filter((x) => x.daftar === p.daftar && !x.selesai).forEach((x) => p.ids.add(x.id)); gambar(); } }, kata('All')),
            t(kata('Complete'), () => jalan((ids) => aksi('tugas.selesai', { ids, selesai: true }))),
            t(kata('Move to'), (e) => menu(e.currentTarget, daftarku().filter((d) => d.id !== p.daftar).map((d) => ['daftar', d.nama, () => jalan((ids) => aksi('tugas.pindah', { ids, daftar_id: d.id }))]))),
            t(kata('Delete'), () => jalan(hapus)), tombolIkon('silang', kata('Cancel'), () => { buka.pilih = null; gambar(); }));
    }

    const utama = h('div.tb-utama');
    akar.append(utama);

    function gambar() {
        if (menyeret) return; // digambar setelah seretan selesai
        const f = document.activeElement;
        const fokus = utama.contains(f) && f.matches('input, textarea') ? { nama: f.name, tambah: Boolean(f.closest('.tb-tambah')), daftar: Boolean(f.closest('.tb-daftar-baru')), nilai: f.value, a: f.selectionStart, b: f.selectionEnd } : null;
        const gulir = new Map([...utama.querySelectorAll('.tb-papan, .tb-kalender, [data-daftar] .tb-tugas-semua')].map((e) => [e.closest('[data-daftar]')?.dataset.daftar ?? 'papan', [e.scrollLeft, e.scrollTop]]));
        if (buka.edit && !cariTugas(buka.edit.id)) buka.edit = null;
        if (buka.pilih && !cariDaftar(buka.pilih.daftar)) buka.pilih = null;
        if (!isi.papan.some((p) => p.id === lihat.id)) lihat.id = papanUtama().id;
        if (saring.label && !semuaLabel().includes(saring.label)) saring.label = '';
        const latar = papan().latar;
        if (latar) utama.dataset.warnaTb = latar; else delete utama.dataset.warnaTb;
        const baru = gambarIsi().flat();
        const pilihBaris = barisPilihan();
        if (pilihBaris) baru.splice(1, 0, pilihBaris);
        utama.replaceChildren(...baru);
        utama.querySelectorAll('textarea').forEach(tinggi);
        utama.querySelectorAll('.tb-papan, .tb-kalender, [data-daftar] .tb-tugas-semua').forEach((e) => { const g = gulir.get(e.closest('[data-daftar]')?.dataset.daftar ?? 'papan'); if (g) [e.scrollLeft, e.scrollTop] = g; });
        if (fokus) {
            const e = utama.querySelector(fokus.tambah ? '.tb-tambah input' : fokus.daftar ? '.tb-daftar-baru input' : `.tb-edit [name="${fokus.nama}"]`);
            if (e) { if (fokus.daftar) e.value = fokus.nilai; e.focus({ preventScroll: true }); e.setSelectionRange(fokus.a, fokus.b); }
        }
    }

    // ====== SERET ======
    let menyeret = null;
    const batalkan = (j) => { if (!j) segarkan(); }; // tampilan sudah telanjur dipindah, tetapi server menolak
    const bersihTanda = () => akar.querySelectorAll('.is-atas, .is-bawah, .is-tuju').forEach((e) => e.classList.remove('is-atas', 'is-bawah', 'is-tuju'));
    akar.addEventListener('dragstart', (e) => {
        const [t, d] = [e.target.closest('[data-tugas]'), e.target.closest('[data-daftar] > header')];
        if (!t && !d) return;
        tutupPanel();
        menyeret = t ? { tugas: Number(t.dataset.tugas), simpul: t } : { daftar: Number(d.parentElement.dataset.daftar), simpul: d.parentElement };
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', '');
        setTimeout(() => menyeret?.simpul.classList.add('is-seret'));
    });
    akar.addEventListener('dragover', (e) => {
        if (!menyeret) return;
        bersihTanda();
        menyeret.tuju = null;
        const daftar = e.target.closest('[data-daftar]');
        const hari = e.target.closest('[data-hari]');
        if (menyeret.tugas && hari) {
            menyeret.tuju = { hari: hari.dataset.hari };
            (hari.querySelector('.tb-tugas-semua') ?? hari).classList.add('is-tuju');
        } else if (daftar && !punyaku(cariDaftar(Number(daftar.dataset.daftar)))) return;
        else if (menyeret.tugas && daftar) {
            const t = cariTugas(menyeret.tugas);
            const d = cariDaftar(Number(daftar.dataset.daftar));
            const sasaran = e.target.closest('.tb-tugas:not(.is-selesai)');
            const s = sasaran && cariTugas(Number(sasaran.dataset.tugas));
            menyeret.tuju = { daftar: d.id, induk: null, dekat: null };
            // Urutan otomatis: cukup dipindah ke daftarnya.
            if (s && s.id !== t.id && s.induk !== t.id && d.sortir === 'manual' && !tersaring()) {
                const kotak = sasaran.getBoundingClientRect();
                const bawah = e.clientY > kotak.top + kotak.height / 2;
                sasaran.classList.add(bawah ? 'is-bawah' : 'is-atas');
                // Tugas yang punya sub tugas tidak bisa menjadi sub tugas.
                menyeret.tuju = { daftar: d.id, induk: anak(t.id).length ? null : s.induk, dekat: anak(t.id).length && s.induk ? s.induk : s.id, bawah };
            } else if (!s) daftar.querySelector('.tb-tugas-semua').classList.add('is-tuju');
        } else if (menyeret.daftar && daftar) {
            daftar.classList.add('is-tuju');
            menyeret.tuju = { depan: Number(daftar.dataset.daftar) };
        } else return;
        e.preventDefault();
    });
    akar.addEventListener('drop', (e) => {
        const [m, tuju] = [menyeret, menyeret?.tuju];
        menyeret = null;
        bersihTanda();
        if (!tuju) return;
        e.preventDefault();
        if (m.daftar) {
            if (tuju.depan === m.daftar) return void gambar();
            const semula = daftarPapan(lihat.id).filter(punyaku).map((d) => d.id);
            const ids = semula.filter((i) => i !== m.daftar);
            // Digeser ke kanan = ditaruh sesudah sasaran, supaya bisa sampai di ujung.
            ids.splice(ids.indexOf(tuju.depan) + (semula.indexOf(m.daftar) < semula.indexOf(tuju.depan) ? 1 : 0), 0, m.daftar);
            isi.daftar.sort((a, b) => (ids.includes(a.id) && ids.includes(b.id) ? ids.indexOf(a.id) - ids.indexOf(b.id) : 0));
            gambar();
            return void aksi('daftar.urut', { papan_id: lihat.id, ids }).then(batalkan);
        }
        const t = cariTugas(m.tugas);
        if (!t) return void gambar();
        if (tuju.hari !== undefined) {
            if ((t.tanggal ?? '') !== tuju.hari) { t.tanggal = tuju.hari || null; aksi('tugas.ubah', { id: t.id, tanggal: t.tanggal }).then(batalkan); }
            return void gambar();
        }
        const data = { ids: [t.id], daftar_id: tuju.daftar, induk_id: tuju.induk };
        if (tuju.dekat) {
            const saudara = isi.tugas.filter((x) => x.daftar === tuju.daftar && x.induk === tuju.induk && !x.selesai && x.id !== t.id).map((x) => x.id);
            saudara.splice(saudara.indexOf(tuju.dekat) + (tuju.bawah ? 1 : 0), 0, t.id);
            data.urutan = saudara;
            const urut = saudara.map(cariTugas);
            isi.tugas = isi.tugas.map((x) => (saudara.includes(x.id) ? urut.shift() : x));
        } else if (t.daftar === tuju.daftar) return void gambar();
        anak(t.id).forEach((a) => { a.daftar = tuju.daftar; });
        Object.assign(t, { daftar: tuju.daftar, induk: tuju.induk });
        gambar();
        aksi('tugas.pindah', data).then(batalkan);
    });
    akar.addEventListener('dragend', () => {
        document.querySelectorAll('.is-seret').forEach((e) => e.classList.remove('is-seret'));
        menyeret = null;
        bersihTanda();
        gambar();
    });

    // ====== SIMPAN OTOMATIS & PEMBARUAN ======
    document.addEventListener('pointerdown', (e) => {
        if (!buka.edit || e.target.closest('.is-edit, .tb-panel, dialog, .pesan-atas')) return;
        // Ditunda sampai klik selesai, supaya tombol yang sedang ditekan tidak hilang karena digambar ulang.
        const e0 = buka.edit;
        addEventListener('click', () => setTimeout(() => { if (buka.edit === e0) tutupEdit(); }), { once: true, capture: true });
    });
    // Tugas akun lain muncul sendiri. Permintaan JSON ini bukan aktivitas, jadi keluar otomatis tetap berjalan.
    const senggang = () => !document.hidden && !sibuk && !menyeret && !panel.length && !buka.edit && !buka.tambah && !buka.daftarBaru && !buka.pilih && !document.querySelector('dialog[open]');
    async function intip() {
        if (!senggang()) return;
        const lama = isi;
        const j = await fetch(ATUR.alamat.data, { headers: { Accept: 'application/json' } }).then((r) => (r.ok && !r.redirected ? r.json() : null)).catch(() => null);
        if (j && isi === lama && senggang() && JSON.stringify(j.isi) !== JSON.stringify(isi)) { isi = j.isi; gambar(); }
    }
    setInterval(intip, 20000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) intip(); else if (buka.edit) tutupEdit(); });
    addEventListener('beforeunload', (e) => { if (sibuk) e.preventDefault(); });
    if (window.KeluarOtomatis) KeluarOtomatis.sebelum = async () => { await tutupEdit(); };

    gambar();
})();
