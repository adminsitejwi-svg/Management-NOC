// Kerangka halaman setelah login: tombol sidebar, pemberitahuan, dan pengaturan tampilan.
(() => {
    const akar = document.documentElement;
    const id = (nama) => document.getElementById(nama);

    // Tombol garis tiga: mulai 900px menutup seluruh sidebar, di bawahnya membuka laci.
    const tombolMenu = id('buka-menu');
    const lebar = matchMedia('(min-width: 900px)');
    const beriStatus = () => {
        const terbuka = lebar.matches ? !akar.classList.contains('sisi-tutup') : akar.classList.contains('menu-buka');
        tombolMenu.setAttribute('aria-expanded', String(terbuka));
    };
    const aturLaci = (buka) => {
        akar.classList.toggle('menu-buka', buka);
        id('halaman').inert = buka; // isi di belakang laci tidak bisa diklik atau difokus
        beriStatus();
    };
    const tutupLaci = () => {
        aturLaci(false);
        tombolMenu.focus();
    };
    tombolMenu.addEventListener('click', () => {
        if (!lebar.matches) {
            aturLaci(true);
            id('tutup-menu').focus();
            return;
        }
        const tutup = akar.classList.toggle('sisi-tutup');
        try { localStorage.setItem('sisi', tutup ? 'tutup' : 'buka'); } catch { /* tetap berlaku di halaman ini */ }
        beriStatus();
    });
    id('tutup-menu').addEventListener('click', tutupLaci);
    id('tirai').addEventListener('click', tutupLaci);
    lebar.addEventListener('change', () => aturLaci(false));
    beriStatus();
    // Menu yang sedang dibuka langsung terlihat walau ada di bawah; sub menu tidak tampil di sidebar ikon, jadi induknya.
    const gulirKeAktif = () => {
        const aktif = id('sidebar').querySelector('[aria-current]');
        (aktif?.offsetParent ? aktif : aktif?.closest('details'))?.scrollIntoView({ block: 'nearest' });
    };
    gulirKeAktif();

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && akar.classList.contains('menu-buka')) {
            tutupLaci();
        }
    });

    // Sidebar ikon: garis di tepi sidebar.
    const pegangan = id('pegangan');
    const ciut = () => lebar.matches && akar.classList.contains('ciut');
    const beriNama = () => {
        pegangan.querySelector('span').textContent = akar.classList.contains('ciut') ? pegangan.dataset.lebarkan : pegangan.dataset.ciutkan;
    };
    beriNama();
    addEventListener('sisiganti', beriNama);
    pegangan.addEventListener('click', () => {
        tutupLepas();
        const kecil = akar.classList.toggle('ciut');
        if (matchMedia('(min-width: 1200px)').matches) {
            try { localStorage.setItem('sisi-lebar', kecil ? 'ciut' : 'penuh'); } catch { /* tetap berlaku di halaman ini */ }
        }
        beriNama();
        gulirKeAktif();
    });

    // Sub menu di samping sidebar ikon: lewat kursor, klik, atau keyboard.
    const lepas = id('menu-lepas');
    let induk = null;
    let tunda;
    const tutupLepas = () => {
        lepas.hidden = true;
        induk?.classList.remove('terbuka');
        induk = null;
    };
    const bukaLepas = (summary) => {
        clearTimeout(tunda);
        if (induk === summary) {
            return;
        }
        tutupLepas();
        induk = summary;
        summary.classList.add('terbuka');
        lepas.replaceChildren(...[...summary.parentElement.querySelectorAll('.menu-anak a')].map((a) => a.cloneNode(true)));
        lepas.hidden = false;
        lepas.style.top = `${Math.max(8, Math.min(summary.getBoundingClientRect().top, innerHeight - lepas.offsetHeight - 8))}px`;
    };
    const tutupNanti = () => { tunda = setTimeout(tutupLepas, 180); };
    document.querySelectorAll('.sidebar summary').forEach((summary) => {
        summary.addEventListener('pointerenter', (event) => {
            if (ciut() && event.pointerType === 'mouse') {
                bukaLepas(summary);
            }
        });
        summary.addEventListener('pointerleave', (event) => {
            if (event.pointerType === 'mouse') {
                tutupNanti();
            }
        });
        summary.addEventListener('click', (event) => {
            if (ciut()) {
                event.preventDefault();
                bukaLepas(summary);
                if (event.detail === 0) { // dari keyboard
                    lepas.querySelector('a').focus();
                }
            }
        });
    });
    lepas.addEventListener('pointerenter', () => clearTimeout(tunda));
    lepas.addEventListener('pointerleave', (event) => {
        if (event.pointerType === 'mouse') {
            tutupNanti();
        }
    });
    lepas.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            induk?.focus();
            tutupLepas();
        }
    });
    document.addEventListener('pointerdown', (event) => {
        if (induk && !lepas.contains(event.target) && !induk.contains(event.target)) {
            tutupLepas();
        }
    });
    id('sidebar').querySelector('nav').addEventListener('scroll', tutupLepas, { passive: true });
    tombolMenu.addEventListener('click', tutupLepas);

    // Tema dan warna.
    const tema = document.querySelectorAll('[name="tema"]');
    const warna = document.querySelectorAll('[name="warna"]');
    const saklar = id('saklar-gelap');
    const samakan = () => {
        tema.forEach((r) => { r.checked = r.value === Tema.nama; });
        warna.forEach((r) => { r.checked = Tema.nama === 'kustom' ? r.dataset.hex === Tema.kustom.utama : r.value === Tema.warna; });
        saklar.checked = Tema.gelap;
        id('baris-kustom').hidden = !Tema.kustom;
    };
    tema.forEach((r) => r.addEventListener('change', () => Tema.atur(r.value)));
    warna.forEach((r) => r.addEventListener('change', () => {
        if (Tema.nama === 'kustom') {
            Tema.simpanKustom({ ...Tema.kustom, utama: r.dataset.hex });
        } else {
            Tema.aturWarna(r.value);
        }
    }));
    saklar.addEventListener('change', () => Tema.atur(saklar.checked ? 'gelap' : 'terang'));
    addEventListener('temaganti', samakan);
    samakan();

    // Pemberitahuan: status dibaca dan dihapus diingat di browser ini.
    const bacaDaftar = (kunci) => { try { return JSON.parse(localStorage.getItem(kunci)) ?? []; } catch { return []; } };
    const tulisDaftar = (kunci, isi) => { try { localStorage.setItem(kunci, JSON.stringify(isi)); } catch { /* tidak diingat */ } };
    const kabar = [...document.querySelectorAll('.kabar')];
    const segarkanKabar = () => {
        const dibaca = bacaDaftar('kabar-dibaca');
        const dihapus = bacaDaftar('kabar-dihapus');
        kabar.forEach((k) => {
            k.hidden = dihapus.includes(k.dataset.id);
            k.classList.toggle('belum-dibaca', !dibaca.includes(k.dataset.id));
        });
        const sisa = kabar.filter((k) => !k.hidden);
        document.querySelectorAll('.kabar-gulir section').forEach((bagian) => {
            bagian.querySelector('h2').hidden = !bagian.querySelector('.kabar:not([hidden])');
        });
        id('kabar-kosong').hidden = sisa.length > 0;
        id('kabar-lagi').hidden = !document.querySelector('.kabar-lama[hidden] .kabar:not([hidden])');
        id('titik-lonceng').hidden = !sisa.some((k) => k.classList.contains('belum-dibaca'));
    };
    const tandai = (kunci, k) => {
        tulisDaftar(kunci, [...new Set([...bacaDaftar(kunci), k.dataset.id])]);
        segarkanKabar();
    };
    kabar.forEach((k) => k.addEventListener('click', (event) => {
        const tombol = event.target.closest('[data-kabar]');
        if (tombol) {
            k.querySelector('[popover]:popover-open')?.hidePopover();
            tandai(tombol.dataset.kabar === 'hapus' ? 'kabar-dihapus' : 'kabar-dibaca', k);
        } else if (event.target.closest('a')) {
            tandai('kabar-dibaca', k);
        }
    }));
    id('kabar-lagi').addEventListener('click', () => {
        document.querySelectorAll('.kabar-lama').forEach((b) => { b.hidden = false; });
        segarkanKabar();
    });
    // Menu kecil dibuka di dekat tombolnya. Event "toggle" tidak menggelembung, jadi ditangkap di fase capture.
    document.addEventListener('toggle', (event) => {
        const menu = event.target;
        if (event.newState === 'open' && menu.classList?.contains('panel-kecil')) {
            const tombol = document.querySelector(`[popovertarget="${menu.id}"]`).getBoundingClientRect();
            menu.style.left = `${Math.max(8, tombol.right - menu.offsetWidth)}px`;
            menu.style.top = `${Math.min(tombol.bottom + 4, innerHeight - menu.offsetHeight - 8)}px`;
        }
    }, true);
    document.querySelector('.kabar-gulir').addEventListener('scroll', () => document.querySelector('.panel-kecil:popover-open')?.hidePopover(), { passive: true });
    segarkanKabar();
})();
