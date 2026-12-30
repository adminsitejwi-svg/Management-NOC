// Daftar SOP dan halaman kartunya: tata letak, pencarian, menggeser langkah, dan pertanyaan sebelum menghapus.
(() => {
    const id = (n) => document.getElementById(n);
    const dialog = id('sop-tanya');
    dialog.querySelector('[data-batal]').addEventListener('click', () => dialog.close());
    document.addEventListener('click', (e) => {
        const t = e.target.closest('[data-sop-hapus]');
        if (!t) return;
        dialog.querySelector('form').action = t.dataset.sopHapus;
        dialog.querySelector('strong').textContent = t.dataset.nama;
        dialog.showModal();
    });

    // ====== HALAMAN BUKU: bagian yang sedang dibaca ditandai di daftar isi ======
    const baca = id('sop-baca');
    if (baca) {
        const tautan = new Map([...baca.querySelectorAll('.sop-isi-buku a')].map((a) => [a.hash.slice(1), a]));
        const bagian = [...tautan.keys()].map(id);
        let tunda = 0;
        const tandai = () => {
            tunda = 0;
            const diUjung = innerHeight + scrollY >= document.documentElement.scrollHeight - 2;
            const kini = diUjung && scrollY > 0 ? bagian.at(-1) : bagian.findLast((x) => x.getBoundingClientRect().top < 160) ?? bagian[0];
            tautan.forEach((a, n) => { if (n === kini.id) a.setAttribute('aria-current', 'true'); else a.removeAttribute('aria-current'); });
        };
        addEventListener('scroll', () => { tunda ||= requestAnimationFrame(tandai); }, { passive: true });
        tandai();
        return;
    }

    // ====== PANEL ======
    let panel = null;
    const tutupPanel = (fokus = false) => {
        if (!panel) return;
        const { kotak, jangkar } = panel;
        panel = null;
        kotak.hidden = true;
        jangkar.setAttribute('aria-expanded', 'false');
        if (fokus) jangkar.focus();
    };
    const bukaPanel = (jangkar, kotak) => {
        const sama = panel?.jangkar === jangkar;
        tutupPanel();
        if (sama) return;
        panel = { jangkar, kotak };
        kotak.hidden = false;
        const r = jangkar.getBoundingClientRect();
        kotak.style.left = `${Math.max(8, Math.min(r.left, innerWidth - kotak.offsetWidth - 8))}px`;
        kotak.style.top = `${Math.max(8, Math.min(r.bottom + 4, innerHeight - kotak.offsetHeight - 8))}px`;
        jangkar.setAttribute('aria-expanded', 'true');
        kotak.querySelector('[aria-pressed="true"], .tb-butir')?.focus({ preventScroll: true });
    };
    document.addEventListener('pointerdown', (e) => { if (panel && !panel.kotak.contains(e.target) && !panel.jangkar.contains(e.target)) tutupPanel(); }, true);
    document.addEventListener('keydown', (e) => {
        if (!panel) return;
        const butir = [...panel.kotak.querySelectorAll('.tb-butir:not([hidden])')];
        if (e.key === 'Escape') tutupPanel(true);
        else if (butir.length && ['ArrowDown', 'ArrowUp'].includes(e.key)) {
            e.preventDefault();
            butir[(butir.indexOf(document.activeElement) + (e.key === 'ArrowDown' ? 1 : -1) + butir.length) % butir.length].focus();
        }
    });
    addEventListener('resize', () => tutupPanel());
    // ====== TATA LETAK ======
    const isi = id('sop-isi');
    const langkah = id('sop-kartu-langkah'); // halaman satu SOP
    const tombol = id('sop-tampilan');
    if (!tombol) return; // belum ada isinya
    const KUNCI = (langkah ?? isi).dataset.kunci;
    const pilihan = [...document.querySelectorAll('[data-pilih]')];
    const BAWAAN = pilihan[0].dataset.pilih;
    let tata = BAWAAN;
    const pasang = () => {
        if (langkah) langkah.dataset.susunan = tata;
        document.querySelectorAll('[data-tata]').forEach((e) => { e.hidden = !e.dataset.tata.split(' ').includes(tata); });
        isi?.querySelector('.tb-papan').classList.toggle('is-list', tata === 'list');
        pilihan.forEach((p) => p.setAttribute('aria-pressed', String(p.dataset.pilih === tata)));
        tombol.querySelectorAll('[data-ikon]').forEach((i) => i.toggleAttribute('hidden', i.dataset.ikon !== tata));
    };
    tombol.addEventListener('click', () => bukaPanel(tombol, id('sop-panel-tata')));
    pilihan.forEach((p) => p.addEventListener('click', () => {
        tata = p.dataset.pilih;
        try { localStorage.setItem(KUNCI, tata); } catch { /* penyimpanan browser dimatikan: berlaku sampai pindah halaman */ }
        tutupPanel(true);
        pasang();
    }));

    try { tata = localStorage.getItem(KUNCI) ?? tata; } catch { /* lihat di atas */ }
    if (!pilihan.some((p) => p.dataset.pilih === tata)) tata = BAWAAN;
    pasang();
    if (langkah) {
        if (tata !== 'kartu' && location.hash) document.getElementById(location.hash.slice(1))?.scrollIntoView({ block: 'nearest' });
        return;
    }

    const cari = id('sop-cari');

    // ====== PENCARIAN ======
    const saring = () => {
        const kata = cari.value.toLowerCase().split(/\s+/).filter(Boolean);
        isi.querySelectorAll('[data-cari]').forEach((k) => { k.hidden = !kata.every((s) => k.dataset.cari.includes(s)); });
        const tampil = new Set([...isi.querySelectorAll('.sop-kartu:not([hidden])')].map((k) => k.dataset.id));
        isi.querySelectorAll('.sop-buku').forEach((b) => { b.hidden = !b.dataset.sop.split(' ').some((n) => tampil.has(n)); });
        id('sop-tak-cocok').hidden = Boolean(isi.querySelector('.sop-kartu:not([hidden])'));
        kalender();
    };
    cari.addEventListener('input', saring);

    // ====== KALENDER ======
    const teks = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
    const tulis = (d, pilihan) => d.toLocaleDateString(isi.dataset.bahasa, pilihan);
    const kini = new Date();
    let bulan = new Date(kini.getFullYear(), kini.getMonth(), 1);
    const buat = (tag, kelas, isian, lain = {}) => Object.assign(document.createElement(tag), { className: kelas, textContent: isian, ...lain });
    function kalender() {
        const mundur = (bulan.getDay() + 6) % 7;
        const [t, b] = [bulan.getFullYear(), bulan.getMonth()];
        const jumlah = Math.ceil((mundur + new Date(t, b + 1, 0).getDate()) / 7) * 7;
        const hari = Array.from({ length: jumlah }, (_, i) => new Date(t, b, 1 + i - mundur));
        const kartu = [...isi.querySelectorAll('.sop-kartu:not([hidden])')];
        const kotak = id('sop-kalender');
        kotak.style.gridTemplateRows = 'auto';
        kotak.replaceChildren(...hari.slice(0, 7).map((d) => buat('b', '', tulis(d, { weekday: 'short' }))), ...hari.map((d) => {
            const h = buat('div', `tb-hari${d.getMonth() === b ? '' : ' is-luar'}${teks(d) === teks(new Date()) ? ' is-kini' : ''}`, '');
            h.append(buat('span', 'sop-tanggal', String(d.getDate())), ...kartu.filter((k) => k.dataset.tanggal === teks(d)).map((k) => {
                const a = k.querySelector('h2 a');
                return buat('a', 'tb-acara', a.textContent, { href: a.href, title: a.textContent });
            }));
            return h;
        }));
        document.querySelector('[data-tata="kalender"] strong').textContent = tulis(bulan, { month: 'long', year: 'numeric' });
    }
    document.querySelectorAll('[data-bulan]').forEach((t) => t.addEventListener('click', () => {
        const n = Number(t.dataset.bulan);
        const d = new Date();
        bulan = n ? new Date(bulan.getFullYear(), bulan.getMonth() + n, 1) : new Date(d.getFullYear(), d.getMonth(), 1);
        kalender();
    }));

    // ====== MENU TITIK TIGA ======
    isi.addEventListener('click', (e) => {
        const t = e.target.closest('[data-menu]');
        if (!t) return;
        const kotak = id('sop-panel-menu');
        kotak.querySelectorAll('[data-buka]').forEach((a) => { a.hidden = !t.dataset[a.dataset.buka]; a.href = t.dataset[a.dataset.buka] ?? ''; });
        const hapus = kotak.querySelector('[data-sop-hapus]');
        hapus.hidden = !t.dataset.hapus;
        Object.assign(hapus.dataset, { sopHapus: t.dataset.hapus ?? '', nama: t.dataset.nama });
        bukaPanel(t, kotak);
    });
    id('sop-panel-menu').addEventListener('click', () => tutupPanel());

    // ====== TAMBAH & GESER LANGKAH ======
    const pesan = (salah) => {
        id('pesan-atas')?.remove();
        const wadah = buat('div', 'pesan-atas', '', { id: 'pesan-atas', popover: 'manual' });
        const kotak = buat('div', 'pesan-kotak pesan-gagal', '');
        kotak.setAttribute('role', 'alert');
        kotak.append(buat('p', '', salah), buat('i', '', '', { onanimationend: () => wadah.remove() }));
        wadah.append(kotak);
        document.body.append(wadah);
        wadah.showPopover();
    };
    async function minta(url, data) {
        let r;
        try {
            r = await fetch(url, { method: data ? 'POST' : 'GET', headers: { Accept: data ? 'application/json' : 'text/html', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': isi.dataset.token }, body: data && JSON.stringify(data) });
        } catch {
            throw new Error(isi.dataset.putus);
        }
        if (r.redirected || r.status === 401 || r.status === 419) throw new Error(isi.dataset.sesi);
        if (!r.ok) throw new Error(r.status === 422 ? (await r.json()).message : isi.dataset.gagal);
        return r;
    }
    /** Mengirim perubahan, lalu mengambil lagi isi halaman tanpa memuat ulang. Berurutan, supaya jawaban lama tidak menimpa yang baru. */
    let antre = Promise.resolve();
    const kirim = (url, data) => (antre = antre.then(async () => {
        let berhasil = true;
        try {
            await minta(url, data);
        } catch (e) {
            berhasil = false;
            pesan(e.message);
        }
        try {
            const baru = new DOMParser().parseFromString(await (await minta(location.href)).text(), 'text/html').getElementById('sop-isi');
            const letak = () => [...isi.querySelectorAll('.tb-papan, .tb-tugas-semua')];
            const gulir = letak().map((x) => [x.scrollLeft, x.scrollTop]);
            const ketikan = new Map([...isi.querySelectorAll('[data-tambah]')].map((f) => [f.dataset.tambah, f.elements.judul.value]));
            const fokus = document.activeElement.closest?.('[data-tambah]')?.dataset.tambah;
            tutupPanel();
            isi.replaceChildren(...baru.childNodes);
            pasang();
            saring();
            isi.querySelectorAll('[data-tambah]').forEach((f) => {
                f.elements.judul.value = ketikan.get(f.dataset.tambah) ?? '';
                if (f.dataset.tambah === fokus) f.elements.judul.focus({ preventScroll: true });
            });
            letak().forEach((x, i) => { [x.scrollLeft, x.scrollTop] = gulir[i] ?? [0, 0]; });
        } catch (e) {
            if (berhasil) pesan(e.message);
        }
        return berhasil;
    }));

    isi.addEventListener('submit', async (e) => {
        const f = e.target.closest('[data-tambah]');
        if (!f) return;
        e.preventDefault();
        const judul = f.elements.judul.value.trim();
        if (!judul) return;
        const url = f.dataset.tambah;
        f.elements.judul.value = '';
        if (!await kirim(url, { judul })) {
            const kini = isi.querySelector(`[data-tambah="${url}"]`)?.elements.judul;
            if (kini && !kini.value) kini.value = judul; // ketikan tidak hilang bila gagal disimpan
        }
    });

    let seret = null;
    const bersih = () => isi.querySelectorAll('.is-atas, .is-bawah, .is-tuju').forEach((x) => x.classList.remove('is-atas', 'is-bawah', 'is-tuju'));
    isi.addEventListener('dragstart', (e) => {
        const li = e.target.closest?.('[data-langkah][draggable="true"]');
        if (!li) return;
        tutupPanel();
        seret = { li, tuju: null };
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', '');
        setTimeout(() => li.classList.add('is-seret'));
    });
    isi.addEventListener('dragover', (e) => {
        if (!seret) return;
        bersih();
        seret.tuju = null;
        const kolom = e.target.closest('[data-boleh]');
        if (!kolom) return;
        const dekat = e.target.closest('[data-langkah]');
        const daftar = kolom.querySelector('.tb-tugas-semua');
        if (dekat && dekat !== seret.li) {
            const r = dekat.getBoundingClientRect();
            const bawah = e.clientY > r.top + r.height / 2;
            dekat.classList.add(bawah ? 'is-bawah' : 'is-atas');
            seret.tuju = { daftar, sebelum: bawah ? dekat.nextElementSibling : dekat };
        } else if (!dekat) {
            daftar.classList.add('is-tuju');
            seret.tuju = { daftar, sebelum: null };
        }
        e.preventDefault();
    });
    isi.addEventListener('drop', (e) => {
        const s = seret;
        seret = null;
        bersih();
        if (!s?.tuju) return;
        e.preventDefault();
        const { li, tuju: { daftar, sebelum } } = s;
        if (sebelum === li || (li.parentElement === daftar && li.nextElementSibling === sebelum)) return;
        daftar.insertBefore(li, sebelum); // langsung terlihat; nomornya menyusul dari server
        kirim(daftar.dataset.urut, { langkah: Number(li.dataset.langkah), urutan: [...daftar.children].map((x) => Number(x.dataset.langkah)) });
    });
    isi.addEventListener('dragend', () => {
        isi.querySelectorAll('.is-seret').forEach((x) => x.classList.remove('is-seret'));
        seret = null;
        bersih();
    });

    saring(); // browser bisa mengisi lagi kata cari setelah tombol Kembali
})();
