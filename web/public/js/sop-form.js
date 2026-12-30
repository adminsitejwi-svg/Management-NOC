// Form SOP: teksnya disimpan sekaligus, lalu gambarnya diunggah satu per satu.
(() => {
    const ATUR = JSON.parse(document.getElementById('data-sop').textContent);
    const id = (n) => document.getElementById(n);
    const [form, daftar, contoh, galat] = [id('sop-form'), id('sop-langkah'), id('sop-baris'), id('sop-galat')];
    const kata = (k, ganti = {}) => Object.entries(ganti).reduce((s, [n, v]) => s.replace(`:${n}`, () => v), ATUR.kata[k]);
    const keadaan = new WeakMap(); // <li> => { id, gambar: alamat tersimpan, berkas: File baru, hapus }
    let berubah = false;
    let menyimpan = null;

    const baris = () => [...daftar.children];
    const isian = (li, n) => li.querySelector(`[data-isian="${n}"]`);

    const nomori = () => baris().forEach((li, i, semua) => {
        li.querySelector('.sop-baris-kepala b').textContent = kata('Langkah SOP :n', { n: i + 1 });
        li.querySelector('[data-geser="-1"]').disabled = i === 0;
        li.querySelector('[data-geser="1"]').disabled = i === semua.length - 1;
    });

    const gambari = (li) => {
        const k = keadaan.get(li);
        const img = li.querySelector('img');
        if (img.src.startsWith('blob:')) URL.revokeObjectURL(img.src);
        const alamat = k.berkas ? URL.createObjectURL(k.berkas) : k.hapus ? null : k.gambar;
        img.hidden = !alamat;
        if (alamat) img.src = alamat; else img.removeAttribute('src');
        li.querySelector('[data-copot]').hidden = !alamat;
        li.querySelector('.sop-pilih label span').textContent = kata(alamat ? 'Ganti gambar SOP' : 'Tambah gambar SOP');
    };

    const tambah = (l = {}) => {
        const li = contoh.content.firstElementChild.cloneNode(true);
        keadaan.set(li, { id: l.id ?? null, gambar: l.gambar ?? null, berkas: null, hapus: false });
        isian(li, 'judul').value = l.judul ?? '';
        isian(li, 'isi').value = l.isi ?? '';
        daftar.append(li);
        gambari(li);
        return li;
    };

    const tampilGalat = (teks) => {
        galat.textContent = teks;
        galat.hidden = !teks;
        if (teks) galat.scrollIntoView({ block: 'center' });
    };

    // ====== SERVER ======
    async function minta(url, pilihan) {
        let r;
        try {
            r = await fetch(url, { ...pilihan, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': ATUR.token, ...pilihan.headers } });
        } catch {
            throw new Error(kata('Server tidak bisa dihubungi. Coba lagi.'));
        }
        if (r.redirected || r.status === 401 || r.status === 419) throw new Error(kata('Sesi login habis. Muat ulang halaman ini untuk login lagi.'));
        if (r.status === 404) throw new Error(kata('Data ini sudah dihapus.'));
        if (r.status === 413) throw new Error(kata('Gambar maksimal 5 MB.'));
        const j = await r.json().catch(() => null);
        if (!r.ok || !j) throw new Error(Object.values(j?.errors ?? {})[0]?.[0] ?? kata('Permintaan ditolak.'));
        return j;
    }

    const kosong = (li) => {
        const k = keadaan.get(li);
        return !isian(li, 'judul').value.trim() && !isian(li, 'isi').value.trim() && !k.berkas && (k.hapus || !k.gambar);
    };

    /** @returns alamat halaman kartunya */
    async function kirim(selesai, judul) {
        const isi = baris().filter((li) => !kosong(li));
        // Isian yang diketik selama menyimpan dihitung sebagai perubahan baru.
        berubah = false;
        const hasil = await minta(ATUR.simpan, {
            method: ATUR.baru ? 'POST' : 'PUT',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                judul, buku: id('sop-buku').value, bab: id('sop-bab')?.value, keterangan: id('sop-keterangan').value, selesai,
                langkah: isi.map((li) => ({ id: keadaan.get(li).id, judul: isian(li, 'judul').value, isi: isian(li, 'isi').value, hapus_gambar: keadaan.get(li).hapus })),
            }),
        });
        // Mulai sekarang dokumennya sudah ada: percobaan berikutnya memperbarui, bukan membuat yang kedua.
        ATUR.baru = false;
        ATUR.simpan = hasil.simpan;
        ATUR.selesai = selesai;
        history.replaceState(null, '', hasil.edit);
        isi.forEach((li, i) => {
            const k = keadaan.get(li);
            k.id = hasil.langkah[i];
            if (k.hapus) Object.assign(k, { hapus: false, gambar: null });
        });
        const antre = isi.filter((li) => keadaan.get(li).berkas);
        for (const [i, li] of antre.entries()) {
            tombol[selesai ? 1 : 0].lastChild.textContent = ` ${kata('Mengunggah gambar :a dari :b...', { a: i + 1, b: antre.length })}`;
            const k = keadaan.get(li);
            const berkas = new FormData();
            berkas.append('gambar', k.berkas);
            try {
                k.gambar = (await minta(`${hasil.simpan}/langkah/${k.id}/gambar`, { method: 'POST', body: berkas })).url;
            } catch (e) {
                throw new Error(`${kata('Teksnya sudah tersimpan, tetapi gambar langkah :n gagal:', { n: baris().indexOf(li) + 1 })} ${e.message}`);
            }
            k.berkas = null;
        }
        return hasil.lihat;
    }

    const tombol = [...form.querySelectorAll('[data-simpan]')];
    const teksTombol = tombol.map((t) => t.lastChild.textContent);
    function simpan(selesai, judul = id('sop-judul').value.trim()) {
        if (menyimpan) return menyimpan;
        tampilGalat('');
        form.inert = true;
        tombol[selesai ? 1 : 0].lastChild.textContent = ` ${kata('Menyimpan...')}`;
        menyimpan = kirim(selesai, judul).catch((e) => {
            berubah = true;
            tampilGalat(e.message);
            return null;
        }).finally(() => {
            menyimpan = null;
            form.inert = false;
            tombol.forEach((t, i) => { t.lastChild.textContent = teksTombol[i]; });
        });
        return menyimpan;
    }

    tombol.forEach((t) => t.addEventListener('click', async () => {
        const selesai = t.dataset.simpan === 'selesai';
        if (selesai && !id('sop-judul').value.trim()) {
            tampilGalat(kata('Judul SOP wajib diisi.'));
            id('sop-judul').focus();
            return;
        }
        if (selesai && baris().every(kosong)) {
            tampilGalat(kata('Isi minimal satu langkah.'));
            return;
        }
        const lihat = await simpan(selesai);
        if (lihat) location.assign(lihat);
    }));

    // ====== ISIAN ======
    const saranBab = () => {
        if (!id('sop-bab')) return; // Modul Pembelajaran tidak memakai sub judul
        const b = ATUR.rak.find((x) => x.judul === id('sop-buku').value.trim().toLowerCase());
        id('sop-daftar-bab').replaceChildren(...(b?.bab ?? []).map((v) => new Option('', v)));
    };
    id('sop-buku').addEventListener('input', saranBab);
    saranBab();
    form.addEventListener('submit', (e) => e.preventDefault()); // Enter di judul tidak mengirim apa pun
    form.addEventListener('input', (e) => { if (e.target.type !== 'file') berubah = true; });
    id('sop-tambah').addEventListener('click', () => {
        const li = tambah();
        nomori();
        isian(li, 'judul').focus();
    });
    daftar.addEventListener('click', (e) => {
        const t = e.target.closest('button');
        if (!t) return;
        const li = t.closest('li');
        if (t.dataset.geser) {
            if (t.dataset.geser === '1') li.nextElementSibling.after(li); else li.previousElementSibling.before(li);
            nomori();
            (t.disabled ? li.querySelector('[data-geser]:not(:disabled)') : t)?.focus();
        } else if ('buang' in t.dataset) {
            const dekat = li.nextElementSibling ?? li.previousElementSibling;
            li.remove();
            nomori();
            (dekat ? isian(dekat, 'judul') : id('sop-tambah')).focus();
        } else {
            Object.assign(keadaan.get(li), { berkas: null, hapus: true });
            gambari(li);
            li.querySelector('input[type="file"]').focus();
        }
        berubah = true;
    });
    daftar.addEventListener('change', (e) => {
        if (e.target.type !== 'file') return;
        const f = e.target.files[0];
        e.target.value = ''; // berkas yang sama bisa dipilih lagi
        if (!f) return;
        const salah = !/\.(jpe?g|png|webp)$/i.test(f.name) ? 'Gambar harus JPG, PNG, atau WEBP.' : f.size > 5 * 1024 * 1024 ? 'Gambar maksimal 5 MB.' : null;
        tampilGalat(salah ? kata(salah) : '');
        if (salah) return;
        const li = e.target.closest('li');
        Object.assign(keadaan.get(li), { berkas: f, hapus: false });
        gambari(li);
        berubah = true;
    });

    addEventListener('beforeunload', (e) => { if (berubah || menyimpan) e.preventDefault(); });
    // Keluar otomatis karena diam: tulisannya disimpan dulu dengan status terakhirnya. Kalau gagal, tetap di halaman ini.
    if (window.KeluarOtomatis) {
        KeluarOtomatis.sebelum = async () => {
            if (menyimpan) await menyimpan;
            return !berubah || (await simpan(ATUR.selesai, id('sop-judul').value.trim() || ATUR.judul)) !== null;
        };
    }

    (ATUR.langkah.length ? ATUR.langkah : [{}]).forEach(tambah);
    nomori();
})();
