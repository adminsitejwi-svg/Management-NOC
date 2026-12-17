// Halaman Data Topologi: cari kartu dan kelola dialog buat / ubah info / hapus.
(() => {
    const cari = document.getElementById('cari-topologi');
    const jumlah = document.getElementById('jumlah-topologi');
    const nihil = document.getElementById('nihil-topologi');
    const kartu = [...document.querySelectorAll('.topo-kartu')];

    if (cari && jumlah) {
        const saring = () => {
            const q = cari.value.trim().toLowerCase();
            let ada = 0;
            kartu.forEach((el) => {
                const cocok = !q || (el.dataset.cari || '').includes(q);
                el.hidden = !cocok;
                if (cocok) ada++;
            });
            if (nihil) nihil.hidden = ada > 0 || kartu.length === 0;
            const pola = q ? jumlah.dataset.saring : jumlah.dataset.semua;
            jumlah.textContent = pola.replace(':a', String(ada)).replace(':n', String(kartu.length));
        };
        cari.addEventListener('input', saring);
    }

    const dialog = document.getElementById('dialog-topologi');
    const form = dialog?.querySelector('form');
    const judul = document.getElementById('judul-form-topologi');
    const simpan = document.getElementById('simpan-topologi');
    const petunjuk = dialog?.querySelector('.topo-petunjuk');

    const bukaForm = (edit, data = {}) => {
        if (!dialog || !form) return;
        form.reset();
        form.action = edit ? data.ubah : form.dataset.buat;
        form.elements._method.value = edit ? 'put' : 'post';
        judul.textContent = edit ? judul.dataset.lama : judul.dataset.baru;
        simpan.textContent = edit ? simpan.dataset.lama : simpan.dataset.baru;
        if (petunjuk) petunjuk.hidden = edit;
        form.elements.nama.value = data.nama || '';
        form.elements.keterangan.value = data.keterangan || '';
        dialog.showModal();
        setTimeout(() => form.elements.nama.focus(), 40);
    };

    document.querySelectorAll('button[data-buat]').forEach((tombol) => {
        tombol.addEventListener('click', () => bukaForm(false));
    });

    document.querySelectorAll('button[data-ubah]').forEach((tombol) => {
        tombol.addEventListener('click', () => bukaForm(true, tombol.dataset));
    });

    const dialogImport = document.getElementById('dialog-import-topologi');
    const formImport = dialogImport?.querySelector('form');
    const areaUnggah = dialogImport?.querySelector('[data-unggah-area]');
    const inputBerkas = formImport?.elements.gambar;
    const kosongUnggah = dialogImport?.querySelector('[data-unggah-kosong]');
    const pratinjauUnggah = dialogImport?.querySelector('[data-unggah-pratinjau]');
    const imgPratinjau = pratinjauUnggah?.querySelector('img');
    const infoUnggah = dialogImport?.querySelector('[data-unggah-info]');
    const galatUnggah = dialogImport?.querySelector('[data-unggah-galat]');
    let urlPratinjau = null;

    const resetPratinjau = (pesanGalat = '') => {
        if (urlPratinjau) {
            URL.revokeObjectURL(urlPratinjau);
            urlPratinjau = null;
        }
        if (imgPratinjau) imgPratinjau.removeAttribute('src');
        if (infoUnggah) infoUnggah.textContent = '';
        if (pratinjauUnggah) pratinjauUnggah.hidden = true;
        if (kosongUnggah) kosongUnggah.hidden = false;
        if (galatUnggah) {
            galatUnggah.textContent = pesanGalat;
            galatUnggah.hidden = !pesanGalat;
        }
    };

    const pilihFoto = (berkas) => {
        if (!berkas) {
            resetPratinjau();
            return;
        }
        const jenisSah = ['image/jpeg', 'image/png'].includes(berkas.type) || /\.(jpe?g|png)$/i.test(berkas.name);
        if (!jenisSah) {
            if (inputBerkas) inputBerkas.value = '';
            resetPratinjau(galatUnggah?.dataset.format || '');
            return;
        }
        if (berkas.size > 20 * 1024 * 1024) {
            if (inputBerkas) inputBerkas.value = '';
            resetPratinjau(galatUnggah?.dataset.ukuran || '');
            return;
        }
        resetPratinjau();
        urlPratinjau = URL.createObjectURL(berkas);
        if (imgPratinjau) imgPratinjau.src = urlPratinjau;
        const mb = berkas.size >= 1024 * 1024
            ? `${(berkas.size / (1024 * 1024)).toFixed(2)} MB`
            : `${Math.max(1, Math.round(berkas.size / 1024))} KB`;
        if (infoUnggah) infoUnggah.textContent = `${berkas.name} (${mb})`;
        if (kosongUnggah) kosongUnggah.hidden = true;
        if (pratinjauUnggah) pratinjauUnggah.hidden = false;
        if (formImport && !formImport.elements.nama.value.trim()) {
            formImport.elements.nama.value = berkas.name.replace(/\.[^.]+$/, '').slice(0, 150);
        }
    };

    document.querySelectorAll('button[data-import]').forEach((tombol) => {
        tombol.addEventListener('click', () => {
            if (!dialogImport || !formImport) return;
            formImport.reset();
            resetPratinjau();
            dialogImport.showModal();
            setTimeout(() => formImport.elements.nama.focus(), 40);
        });
    });

    if (inputBerkas) {
        inputBerkas.addEventListener('change', () => pilihFoto(inputBerkas.files?.[0]));
    }
    if (areaUnggah) {
        ['dragenter', 'dragover'].forEach((ev) => areaUnggah.addEventListener(ev, (e) => {
            e.preventDefault();
            areaUnggah.classList.add('seret');
        }));
        ['dragleave', 'drop'].forEach((ev) => areaUnggah.addEventListener(ev, () => areaUnggah.classList.remove('seret')));
        areaUnggah.addEventListener('drop', (e) => {
            e.preventDefault();
            const berkas = e.dataTransfer?.files?.[0];
            if (!berkas || !inputBerkas) return;
            const dt = new DataTransfer();
            dt.items.add(berkas);
            inputBerkas.files = dt.files;
            pilihFoto(berkas);
        });
    }

    const dialogHapus = document.getElementById('dialog-hapus-topologi');
    const formHapus = dialogHapus?.querySelector('form');
    const namaHapus = dialogHapus?.querySelector('b');

    document.querySelectorAll('button[data-hapus]').forEach((tombol) => {
        tombol.addEventListener('click', () => {
            if (!dialogHapus || !formHapus) return;
            formHapus.action = tombol.dataset.hapus;
            if (namaHapus) namaHapus.textContent = tombol.dataset.nama || '';
            dialogHapus.showModal();
        });
    });

    [dialog, dialogImport, dialogHapus].forEach((d) => {
        if (!d) return;
        d.querySelectorAll('[data-tutup]').forEach((t) => t.addEventListener('click', () => d.close()));
        d.addEventListener('pointerdown', (e) => {
            if (e.target !== d) return;
            const k = d.getBoundingClientRect();
            if (e.clientX < k.left || e.clientX > k.right || e.clientY < k.top || e.clientY > k.bottom) {
                d.close();
            }
        });
    });
})();
