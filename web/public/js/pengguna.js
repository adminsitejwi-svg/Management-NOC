// Tabel pengguna: cari, urutkan, dan bagi per halaman di browser.
(() => {
    const id = (nama) => document.getElementById(nama);
    const tabel = id('tabel-pengguna');
    const badan = tabel.tBodies[0];
    const baris = [...badan.rows];
    const pindah = [...document.querySelectorAll('.tabel-kaki [data-halaman]')];
    const bahasa = new Intl.Collator(document.documentElement.lang, { numeric: true, sensitivity: 'base' });

    let halaman = 0;
    let kolom = 1;
    let arah = 1;

    // Kolom No dan Aksi tidak ikut dicari.
    const isi = new Map(baris.map((b) => [b, [...b.cells].slice(1, 5).map((c) => c.textContent.trim().toLowerCase())]));
    const nilai = (b) => b.cells[kolom].dataset.nilai ?? isi.get(b)[kolom - 1];

    const gambar = () => {
        const kata = id('cari').value.trim().toLowerCase();
        const cocok = baris
            .filter((b) => isi.get(b).some((t) => t.includes(kata)))
            .sort((a, b) => arah * bahasa.compare(nilai(a), nilai(b)));
        const ukuran = Number(id('jumlah').value) || Math.max(cocok.length, 1);
        halaman = Math.min(halaman, Math.max(0, Math.ceil(cocok.length / ukuran) - 1));
        const mulai = halaman * ukuran;
        const tampak = cocok.slice(mulai, mulai + ukuran);

        tampak.forEach((b, i) => { b.cells[0].textContent = mulai + i + 1; });
        badan.replaceChildren(...tampak);
        id('kosong').hidden = cocok.length > 0;

        const info = id('info');
        const awal = cocok.length ? mulai + 1 : 0;
        info.textContent = info.dataset.teks.replace(':a', awal).replace(':b', mulai + tampak.length).replace(':n', cocok.length)
            + (cocok.length < baris.length ? ` ${info.dataset.saring.replace(':n', baris.length)}` : '');
        pindah[0].disabled = halaman === 0;
        pindah[1].disabled = mulai + ukuran >= cocok.length;

        tabel.querySelectorAll('[data-urut]').forEach((t) => {
            const th = t.closest('th');
            if (Number(t.dataset.urut) === kolom) {
                th.setAttribute('aria-sort', arah > 0 ? 'ascending' : 'descending');
            } else {
                th.removeAttribute('aria-sort');
            }
        });
    };

    const dariAwal = () => {
        halaman = 0;
        gambar();
    };

    id('cari').addEventListener('input', dariAwal);
    id('jumlah').addEventListener('change', dariAwal);
    tabel.querySelectorAll('[data-urut]').forEach((t) => t.addEventListener('click', () => {
        const dipilih = Number(t.dataset.urut);
        arah = dipilih === kolom ? -arah : 1;
        kolom = dipilih;
        dariAwal();
    }));
    pindah.forEach((t) => t.addEventListener('click', () => {
        halaman += Number(t.dataset.halaman);
        gambar();
    }));
    id('atur-ulang').addEventListener('click', () => {
        id('cari').value = '';
        id('jumlah').selectedIndex = 0;
        kolom = 1;
        arah = 1;
        dariAwal();
    });

    // Hanya ada untuk Administrator.
    const dialog = id('dialog-hapus');
    if (dialog) {
        badan.addEventListener('click', (event) => {
            const tombol = event.target.closest('[data-hapus]');
            if (tombol) {
                dialog.querySelector('form').action = tombol.dataset.hapus;
                id('nama-hapus').textContent = tombol.dataset.nama;
                dialog.showModal();
            }
        });
        id('batal-hapus').addEventListener('click', () => dialog.close());
    }

    gambar();
})();
