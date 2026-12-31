// NetMon: cari kartu, pop up tambah / edit, dan pop up hapus.
(() => {
    const id = (nama) => document.getElementById(nama);
    const kartu = [...document.querySelectorAll('.nm-kartu')];
    const jumlah = id('jumlah-netmon');
    const semua = jumlah.textContent;

    id('cari-netmon').addEventListener('input', (e) => {
        const cari = e.target.value.trim().toLowerCase();
        kartu.forEach((k) => { k.hidden = !k.dataset.cari.includes(cari); });
        const ada = kartu.filter((k) => !k.hidden).length;
        if (id('nihil-netmon')) {
            id('nihil-netmon').hidden = ada > 0;
        }
        jumlah.textContent = cari ? jumlah.dataset.saring.replace(':a', ada).replace(':n', kartu.length) : semua;
    });

    // ====== TAMBAH / EDIT ======
    const dialog = id('dialog-netmon');
    const form = dialog.querySelector('form');
    const isian = form.elements;
    const buka = (alamat, isi, edit) => {
        form.reset();
        form.action = alamat;
        isian._method.value = edit ? 'put' : 'post';
        isian.id.value = edit ? alamat.split('/').pop() : '';
        ['judul', 'link', 'keterangan'].forEach((k) => { isian[k].value = isi[k] ?? ''; });
        isian.link.setCustomValidity('');
        id('judul-netmon').textContent = id('judul-netmon').dataset[edit ? 'edit' : 'baru'];
        dialog.showModal();
        isian.judul.focus();
    };
    document.querySelectorAll('[data-form]').forEach((t) => t.addEventListener('click', () => buka(t.dataset.form, JSON.parse(t.dataset.isi ?? '{}'), 'isi' in t.dataset)));
    isian.link.addEventListener('input', () => {
        const link = isian.link.value.trim();
        isian.link.setCustomValidity(/^[a-z][a-z0-9+.-]*:\/\//i.test(link) && !/^https?:\/\//i.test(link) ? isian.link.dataset.salah : '');
    });

    // Ditolak server: pop up dibuka lagi dengan isian sebelumnya.
    if (dialog.dataset.lama) {
        const lama = JSON.parse(dialog.dataset.lama);
        buka(lama.alamat, lama, lama.edit);
    }

    // ====== HAPUS ======
    const hapus = id('dialog-hapus');
    document.querySelectorAll('[data-hapus]').forEach((t) => t.addEventListener('click', () => {
        hapus.querySelector('form').action = t.dataset.hapus;
        hapus.querySelector('p').textContent = t.dataset.teks;
        hapus.showModal();
    }));

    [dialog, hapus].forEach((d) => {
        let luar = false; // menarik pilihan teks dari isian sampai ke luar kotak tidak menutup pop up
        d.addEventListener('pointerdown', (e) => { luar = e.target === d; });
        d.addEventListener('click', (e) => {
            if ((e.target === d && luar) || e.target.closest('[data-tutup]')) {
                d.close();
            }
        });
    });
})();
