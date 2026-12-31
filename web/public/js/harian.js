// Form Daily Report: tambah/hapus baris, hitung jam, salin nama dan tanggal ke bagian tanda tangan, dan pratinjau gambar.
(() => {
    const id = (n) => document.getElementById(n);
    const form = id('form-harian');
    let nomor = 1000; // nomor baris baru, selalu sesudah baris yang sudah ada

    const menit = (j) => Number(j.slice(0, 2)) * 60 + Number(j.slice(3, 5));
    // Selesai lebih awal dari mulai = lewat tengah malam, sama dengan DailyReport::jam().
    const lama = (m, s) => (m && s ? (((menit(s) - menit(m) + 1440) % 1440) / 60).toFixed(2) : '-');
    const hitung = () => {
        form.querySelectorAll('[data-salin]').forEach((i) => { i.value = id(i.dataset.salin).value; });
        id('total-jam').value = lama(id('shift_mulai').value, id('shift_selesai').value);
        form.querySelectorAll('.hr-jam').forEach((b) => {
            b.querySelector('[data-durasi]').value = lama(b.querySelector('[data-mulai]').value, b.querySelector('[data-selesai]').value);
        });
    };
    // Kegiatan minimal satu; lampiran boleh kosong.
    const batasi = () => {
        const k = id('kegiatan');
        k.querySelectorAll('[data-hapus]').forEach((b) => { b.disabled = k.children.length === 1; });
        form.querySelector('[data-tambah="kegiatan"]').disabled = k.children.length >= 50;
        form.querySelector('[data-tambah="lampiran"]').disabled = id('lampiran').children.length >= 10;
    };

    form.addEventListener('click', (e) => {
        const t = e.target.closest('button');
        if (t?.dataset.tambah) {
            const daftar = id(t.dataset.tambah);
            const wadah = document.createElement('template');
            wadah.innerHTML = id(`contoh-${t.dataset.tambah}`).innerHTML.replaceAll('NOMOR', nomor++);
            daftar.append(wadah.content);
            daftar.lastElementChild.querySelector('textarea').focus();
            batasi();
        } else if (t && 'hapus' in t.dataset) {
            const li = t.closest('li');
            const dekat = li.nextElementSibling ?? li.previousElementSibling;
            const daftar = li.parentElement;
            li.remove();
            batasi();
            (dekat?.querySelector('textarea') ?? form.querySelector(`[data-tambah="${daftar.id}"]`)).focus();
        }
    });
    form.addEventListener('input', hitung);
    form.addEventListener('change', (e) => {
        if (e.target.type !== 'file') return;
        const f = e.target.files[0];
        e.target.setCustomValidity(f && f.size > 5 * 1024 * 1024 ? form.dataset.gambar : '');
        if (e.target.name === 'tanda_tangan') return;
        const img = e.target.closest('li').querySelector('.hr-pratinjau');
        img.dataset.awal ??= img.getAttribute('src') ?? '';
        if (img.src.startsWith('blob:')) URL.revokeObjectURL(img.src);
        const alamat = f ? URL.createObjectURL(f) : img.dataset.awal;
        img.hidden = !alamat;
        if (alamat) img.src = alamat; else img.removeAttribute('src');
    });
    form.addEventListener('submit', (e) => {
        const ukuran = [...form.querySelectorAll('[type="file"]')].reduce((n, i) => n + (i.files[0]?.size ?? 0), 0);
        const g = id('hr-galat');
        g.hidden = ukuran <= 35 * 1024 * 1024;
        if (!g.hidden) {
            g.textContent = form.dataset.besar;
            e.preventDefault();
        }
    });

    hitung();
    batasi();
})();
