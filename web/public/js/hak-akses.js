// Halaman Hak Akses: tab, dialog atur role, dialog atur akun, dan centang halaman.
(() => {
    const id = (nama) => document.getElementById(nama);
    const data = JSON.parse(id('data-akses').textContent);
    const roles = data.roles;
    const atur = (nama) => data.kata.atur.replace(':nama', () => nama);

    // Tab. Pilihannya ada di alamat (#role / #akun) supaya tetap sama setelah menyimpan.
    const tab = [id('tab-role'), id('tab-akun')];
    const pilihTab = (dipilih) => tab.forEach((t) => {
        t.setAttribute('aria-selected', t === dipilih);
        t.tabIndex = t === dipilih ? 0 : -1;
        id(t.getAttribute('aria-controls')).hidden = t !== dipilih;
    });
    tab.forEach((t, i) => {
        t.addEventListener('click', () => {
            pilihTab(t);
            history.replaceState(history.state, '', t === tab[1] ? '#akun' : '#role');
        });
        t.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                tab[1 - i].click();
                tab[1 - i].focus();
            }
        });
    });
    const dariAlamat = () => pilihTab(location.hash === '#akun' ? tab[1] : tab[0]);
    addEventListener('hashchange', dariAlamat);
    dariAlamat();

    // Centang halaman.
    const hitung = (wadah) => wadah.querySelectorAll('fieldset').forEach((bagian) => {
        const kotak = [...bagian.querySelectorAll('[name="halaman[]"]')];
        const n = kotak.filter((k) => k.checked).length;
        const semua = bagian.querySelector('[data-semua]');
        semua.checked = n === kotak.length;
        semua.indeterminate = n > 0 && n < kotak.length;
        bagian.querySelector('small').textContent = `${n}/${kotak.length}`;
    });
    const centang = (wadah, daftar, aktif = true) => {
        wadah.querySelectorAll('[name="halaman[]"]').forEach((k) => { k.checked = daftar.includes(k.value); });
        wadah.querySelectorAll('fieldset').forEach((f) => { f.disabled = !aktif; });
        hitung(wadah);
    };
    document.querySelectorAll('.pilih-halaman').forEach((wadah) => wadah.addEventListener('change', (event) => {
        if (event.target.matches('[data-semua]')) {
            event.target.closest('fieldset').querySelectorAll('[name="halaman[]"]').forEach((k) => { k.checked = event.target.checked; });
        }
        hitung(wadah);
    }));

    // Dialog ditutup lewat tombolnya atau klik di luar kotaknya.
    const tampilkan = (dialog) => {
        dialog.showModal();
        dialog.querySelector('.dialog-isi')?.scrollTo(0, 0);
    };
    document.querySelectorAll('[data-tutup]').forEach((t) => t.addEventListener('click', () => t.closest('dialog').close()));
    document.querySelectorAll('.dialog-akses').forEach((d) => d.addEventListener('pointerdown', (event) => {
        if (event.target === d) {
            const k = d.getBoundingClientRect();
            if (event.clientX < k.left || event.clientX > k.right || event.clientY < k.top || event.clientY > k.bottom) {
                d.close();
            }
        }
    }));

    // Role: tanpa id = role baru.
    const dialogRole = id('dialog-role');
    const bukaRole = (nomor, isi = roles[nomor] ?? { nama: '', keterangan: '', halaman: [] }) => {
        const form = dialogRole.querySelector('form');
        const admin = Boolean(roles[nomor]?.admin);
        const galat = dialogRole.querySelector('.galat');
        form.action = `${data.alamat}/role${nomor ? `/${nomor}` : ''}`;
        form.elements._method.value = nomor ? 'put' : 'post';
        form.elements.id_role.value = nomor ?? '';
        form.elements.nama.value = isi.nama ?? '';
        form.elements.keterangan.value = isi.keterangan ?? '';
        id('judul-role').textContent = nomor ? atur(roles[nomor].label) : data.kata.tambah;
        galat.textContent = isi.galat ?? '';
        galat.hidden = !isi.galat;
        dialogRole.querySelector('[data-info-admin]').hidden = !admin;
        dialogRole.querySelector('.pilih-halaman').hidden = admin;
        centang(dialogRole, isi.halaman, !admin);
        tampilkan(dialogRole);
    };
    id('tambah-role').addEventListener('click', () => bukaRole(null));
    document.querySelectorAll('[data-role]').forEach((t) => t.addEventListener('click', () => bukaRole(t.dataset.role)));

    const dialogHapus = id('dialog-hapus-role');
    document.querySelectorAll('[data-hapus]').forEach((t) => t.addEventListener('click', () => {
        dialogHapus.querySelector('form').action = `${data.alamat}/role/${t.dataset.hapus}`;
        dialogHapus.querySelector('strong').textContent = roles[t.dataset.hapus].label;
        dialogHapus.showModal();
    }));

    // Akun: mengikuti role, kecuali akses khusus dinyalakan.
    const dialogAkun = id('dialog-akun');
    const { role_id: pilihRole, khusus } = dialogAkun.querySelector('form').elements;
    let pilihanKhusus = null;
    const gambarAkun = () => {
        const role = roles[pilihRole.value];
        dialogAkun.querySelector('[data-info-admin]').hidden = !role.admin;
        dialogAkun.querySelector('.khusus').hidden = role.admin;
        dialogAkun.querySelector('.pilih-halaman').hidden = role.admin;
        centang(dialogAkun, khusus.checked ? pilihanKhusus ?? role.halaman : role.halaman, khusus.checked && !role.admin);
    };
    const ingat = () => {
        pilihanKhusus = [...dialogAkun.querySelectorAll('[name="halaman[]"]:checked')].map((k) => k.value);
    };
    dialogAkun.querySelector('.pilih-halaman').addEventListener('change', ingat);
    pilihRole.addEventListener('change', gambarAkun);
    khusus.addEventListener('change', gambarAkun);
    document.querySelectorAll('[data-akun]').forEach((t) => t.addEventListener('click', () => {
        const akun = data.akun[t.dataset.akun];
        dialogAkun.querySelector('form').action = `${data.alamat}/akun/${t.dataset.akun}`;
        id('judul-akun').textContent = atur(akun.nama);
        pilihRole.value = akun.role;
        khusus.checked = akun.halaman !== null;
        pilihanKhusus = akun.halaman;
        gambarAkun();
        tampilkan(dialogAkun);
    }));

    if (data.ulang) {
        bukaRole(roles[data.ulang.id] ? data.ulang.id : null, data.ulang);
    }
})();
