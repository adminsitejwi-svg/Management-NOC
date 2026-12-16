// Pembuat tema sendiri: warna langsung terlihat di halaman, baru diingat setelah disimpan.
(() => {
    const id = (nama) => document.getElementById(nama);
    const panel = id('pembuat');
    const otomatis = id('k-otomatis');
    const peringatan = panel.querySelector('.pembuat-peringatan');

    // Titik awal; warnanya sama dengan tema bawaan di css/app.css.
    const AWAL = {
        terang: ['#3385f0', '#ffffff', '#ffffff', '#ebf2f5', '#1b2124'],
        gelap: ['#589bf3', '#06080a', '#111417', '#1b2124', '#ebf2f5'],
        luxury: ['#a13a3a', '#ffffff', '#ffffff', '#f4eceb', '#2a1c1b'],
        retro: ['#4d6d92', '#fbf6e6', '#f6efd9', '#ece3c6', '#2d2a1f'],
        arctic: ['#05808c', '#f8fdfd', '#effafa', '#ddf0f1', '#10292c'],
        nature: ['#2c8033', '#fefcf4', '#fbf7e8', '#eeeed8', '#1f2a1c'],
        ember: ['#eeaa7c', '#1d1b24', '#25232e', '#322f3c', '#f6ede6'],
        dracula: ['#b07cf2', '#191a21', '#21222c', '#2d2f3d', '#f8f8f2'],
        midnight: ['#86a3f2', '#111626', '#181e31', '#232b43', '#e9eefc'],
    };
    const jadi = ([utama, latar, sisi, isi, tinta]) => ({ utama, latar, sisi, isi, tinta });
    let warna;

    const terbaca = () => Math.min(Tema.kontras(warna.tinta, warna.latar), Tema.kontras(warna.tinta, warna.isi)) >= 4.5;
    const perbaiki = () => {
        warna.tinta = Tema.tulisan(warna.latar);
        if (!terbaca()) {
            warna.isi = Tema.campur(warna.tinta, warna.latar, .08);
        }
    };
    const tampilkan = () => {
        panel.querySelectorAll('[data-bagian]').forEach((i) => { i.value = warna[i.dataset.bagian]; });
        panel.querySelectorAll('[data-hex]').forEach((i) => {
            if (i !== document.activeElement) {
                i.value = warna[i.dataset.hex];
            }
        });
        panel.querySelectorAll('[data-bagian="tinta"], [data-hex="tinta"]').forEach((i) => { i.disabled = otomatis.checked; });
        peringatan.hidden = terbaca();
        Tema.pratinjau(warna);
    };
    const ubah = (bagian, nilai) => {
        warna[bagian] = nilai.toLowerCase();
        if (otomatis.checked && !terbaca()) {
            perbaiki();
        }
        tampilkan();
    };

    // Tombol "Mulai dari" memakai nama dan bahasa yang sama dengan daftar tema.
    Object.entries(AWAL).forEach(([nama, isi]) => {
        const tombol = document.createElement('button');
        const contoh = document.createElement('i');
        tombol.type = 'button';
        contoh.style.background = `linear-gradient(135deg, ${isi[0]} 50%, ${isi[1]} 50%)`;
        tombol.append(contoh, document.querySelector(`[name="tema"][value="${nama}"]`).closest('label').querySelector('span').textContent);
        tombol.addEventListener('click', () => {
            warna = jadi(isi);
            tampilkan();
        });
        panel.querySelector('.pembuat-awal').append(tombol);
    });

    const samakanTombol = () => {
        const tulisan = id('buka-pembuat').querySelector('span');
        tulisan.textContent = Tema.kustom ? tulisan.dataset.ubah : tulisan.dataset.baru;
    };
    const tutup = () => {
        panel.hidePopover();
        samakanTombol();
        document.querySelector('[popovertarget="panel-tema"]').focus();
    };
    const batal = () => {
        Tema.pratinjau(null);
        tutup();
    };

    id('buka-pembuat').addEventListener('click', () => {
        const dipakai = Tema.nama === 'sistem' ? document.documentElement.dataset.gaya : Tema.nama;
        warna = Tema.kustom ? { ...Tema.kustom } : jadi(AWAL[dipakai]);
        otomatis.checked = Tema.kustom?.otomatis ?? true;
        id('k-hapus').hidden = !Tema.kustom;
        id('panel-tema').hidePopover();
        panel.showPopover();
        tampilkan();
        panel.querySelector('[data-batal]').focus();
    });
    panel.querySelectorAll('[data-bagian]').forEach((i) => i.addEventListener('input', () => ubah(i.dataset.bagian, i.value)));
    panel.querySelectorAll('[data-hex]').forEach((i) => {
        i.addEventListener('input', () => {
            const nilai = i.value.trim().replace(/^#?/, '#');
            if (/^#[0-9a-f]{6}$/i.test(nilai)) {
                ubah(i.dataset.hex, nilai);
            }
        });
        // Kode yang belum lengkap dikembalikan ke warna yang sedang dipakai.
        i.addEventListener('blur', () => { i.value = warna[i.dataset.hex]; });
    });
    otomatis.addEventListener('change', () => {
        if (otomatis.checked) {
            perbaiki();
        }
        tampilkan();
    });
    id('k-perbaiki').addEventListener('click', () => {
        perbaiki();
        tampilkan();
    });
    id('k-simpan').addEventListener('click', () => {
        Tema.simpanKustom({ ...warna, otomatis: otomatis.checked });
        tutup();
    });
    id('k-hapus').addEventListener('click', () => {
        Tema.hapusKustom();
        tutup();
    });
    panel.querySelectorAll('[data-batal]').forEach((t) => t.addEventListener('click', batal));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && panel.matches(':popover-open')) {
            batal();
        }
    });
    samakanTombol();
})();
