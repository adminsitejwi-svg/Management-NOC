// Pohon Judul > Sub Judul > isi, dengan kartu judul dan dialognya. Dipakai halaman PT di Device Monitoring.
// jenis = nama isinya di alamat; label(d) = [nama, keterangan]; tampil() = menggambar panel kanan sesuai pilihan.
window.PohonJudul = ({ jenis, akar, ikonIsi, label, teks, tampil }) => {
    const { id, data, kata, aman, ikon, device, pilihJudul } = Pantau;
    const judul = new Map(data.judul.map((j) => [j.id, j]));
    const pohon = id('pohon');

    // pilihan.jenis: 'pt' (akar) | 'judul' | jenis isinya
    const pilihan = { jenis: 'pt', id: 0 };
    const judulAktif = () => (pilihan.jenis === jenis ? device.get(pilihan.id).judul : pilihan.id);
    const anakDari = (induk) => [...judul.values()].filter((j) => (j.parent_id ?? 0) === induk);
    // Judul sama dengan pilihan atau berada di bawahnya; pilihan 0 = semuanya.
    const termasuk = (j, dipilih) => dipilih === 0 || j === dipilih || Boolean(judul.get(j)?.leluhur.includes(dipilih));
    const isiJudul = (j) => [...device.values()].filter((d) => termasuk(d.judul, j));

    // Ikon akar, judul, dan sub judul: gambar piksel 15 x 15, sama dengan Device Monitoring di dev.jwi.id.
    const IKON_JUDUL = '<svg class="ikon-judul" viewBox="0 0 15 15" aria-hidden="true">'
        + '<path fill="none" stroke="currentColor" d="M.5 5V.5h10V3"/>'
        + '<path fill="#fff" d="M4 4h11v6H4z"/><path fill="none" stroke="currentColor" d="M4.5 8V4.5h10v5H13"/>'
        + '<path fill="#e58fb0" d="M6 6h5v2H6z"/><path fill="#b5b5b5" d="M12 6h1v2h-1z"/>'
        + '<path fill="#fff" stroke="currentColor" d="M.5 9.5h10v5H.5z"/>'
        + '<path fill="#b0607f" d="M2 11h3v2H2z"/><path fill="#8f8f8f" d="M7 11h2v2H7z"/></svg>';
    const cabang = (induk) => {
        const isi = anakDari(induk).map((j) => grup('judul', j.id, j.nama, cabang(j.id)))
            .concat([...device.values()].filter((d) => d.judul === induk).map((d) =>
                `<li><button type="button" class="pohon-item" data-jenis="${jenis}" data-id="${d.id}" title="${aman(label(d).join(' - '))}">${ikonIsi}<span>${aman(label(d)[0])}<small>${aman(label(d)[1])}</small></span></button></li>`));
        return isi.length ? `<ul>${isi.join('')}</ul>` : '';
    };
    const grup = (macam, nomor, nama, isi) => `<li class="pohon-grup"><div>
        <button type="button" class="pohon-buka" aria-expanded="false" aria-label="${aman(kata('Buka atau tutup isi :nama', { nama }))}"${isi ? '' : ' disabled'}></button>
        <button type="button" class="pohon-item" data-jenis="${macam}" data-id="${nomor}" title="${aman(nama)}">${IKON_JUDUL}<span>${aman(nama)}</span><em></em></button></div>${isi}</li>`;
    pohon.innerHTML = `<ul>${grup('pt', 0, akar, cabang(0))}</ul>`;

    const buka = (li, ya) => {
        li.classList.toggle('terbuka', ya);
        li.querySelector('.pohon-buka').setAttribute('aria-expanded', ya);
    };
    // Isi judul membuka dan menutup perlahan. Diklik lagi di tengah jalan: lanjut dari tinggi saat itu, tidak melompat.
    const gerak = new WeakMap();
    const bukaHalus = (li, ya) => {
        const isi = li.querySelector(':scope > ul');
        const dari = isi.offsetHeight;
        gerak.get(isi)?.cancel();
        buka(li, ya);
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }
        isi.classList.add('bergerak');
        const penuh = isi.scrollHeight;
        const a = isi.animate([
            { height: `${dari}px`, opacity: penuh ? dari / penuh : 0 },
            { height: `${ya ? penuh : 0}px`, opacity: ya ? 1 : 0 },
        ], { duration: 260, easing: 'cubic-bezier(.22, 1, .36, 1)' });
        gerak.set(isi, a);
        a.onfinish = () => { gerak.delete(isi); isi.classList.remove('bergerak'); };
    };
    const hitung = () => pohon.querySelectorAll('.pohon-item').forEach((e) => {
        const nomor = Number(e.dataset.id);
        if (e.dataset.jenis === jenis) {
            e.dataset.status = device.get(nomor).status ?? '';
            return;
        }
        const isi = isiJudul(nomor);
        const em = e.querySelector('em');
        const down = isi.filter((d) => d.status === 'Down').length;
        em.textContent = isi.length;
        em.classList.toggle('ada-down', down > 0);
        em.title = kata(teks.jumlah, { n: isi.length }) + (down ? `, ${down} Down` : '');
    });

    pohon.addEventListener('click', (event) => {
        const panah = event.target.closest('.pohon-buka');
        if (panah) {
            const li = panah.closest('li');
            bukaHalus(li, !li.classList.contains('terbuka'));
            return;
        }
        const item = event.target.closest('.pohon-item');
        if (item) {
            pilih(item.dataset.jenis, Number(item.dataset.id));
            // Di HP isinya berada di bawah pohon.
            if (matchMedia('(max-width: 1099px)').matches && item.dataset.jenis === jenis) {
                id('judul-pilihan').scrollIntoView({ block: 'center' });
            }
        }
    });

    id('cari-pohon').addEventListener('input', (event) => {
        const cari = event.target.value.trim().toLowerCase();
        pohon.querySelectorAll('li').forEach((li) => { li.hidden = false; });
        if (!cari) {
            return;
        }
        const ada = (li) => li.querySelector('.pohon-item').textContent.toLowerCase().includes(cari);
        pohon.querySelectorAll('li:not(.pohon-grup)').forEach((li) => { li.hidden = !ada(li); });
        // Dari yang terdalam ke atas; judul yang cocok menampilkan seluruh isinya.
        [...pohon.querySelectorAll('.pohon-grup')].reverse().forEach((li) => {
            if (ada(li)) {
                li.querySelectorAll('li').forEach((x) => { x.hidden = false; });
            }
            const isi = [...li.querySelectorAll(':scope > ul > li')].some((x) => !x.hidden);
            li.hidden = !ada(li) && !isi;
            if (isi) {
                buka(li, true);
            }
        });
    });

    let dimulai = false; // saat halaman dibuka pohonnya langsung terbuka, tanpa gerakan
    function pilih(macam, nomor) {
        if ((macam === 'judul' && !judul.has(nomor)) || (macam === jenis && !device.has(nomor))) {
            macam = 'pt';
            nomor = 0;
        }
        Object.assign(pilihan, { jenis: macam, id: nomor });
        id('cari').value = '';

        pohon.querySelector('[aria-current]')?.removeAttribute('aria-current');
        const item = pohon.querySelector(`[data-jenis="${macam}"][data-id="${nomor}"]`);
        item.setAttribute('aria-current', 'true');
        // Yang di dalam langsung terbuka, cukup yang terluar yang bergerak.
        const tertutup = [];
        for (let li = item.closest('.pohon-grup'); li; li = li.parentElement.closest('.pohon-grup')) {
            if (!li.classList.contains('terbuka') && li.querySelector(':scope > ul')) {
                tertutup.push(li);
            }
        }
        const luar = tertutup.pop();
        tertutup.forEach((li) => buka(li, true));
        if (luar) {
            (dimulai ? bukaHalus : buka)(luar, true);
        }

        // Ikut di alamat supaya tetap sama saat halaman dimuat ulang.
        const u = new URL(location.href);
        u.searchParams.delete('judul');
        u.searchParams.delete(jenis);
        if (nomor) {
            u.searchParams.set(macam, nomor);
        }
        history.replaceState(history.state, '', u);
        tampil();
    }

    function kartuJudul(nomor) {
        const isi = anakDari(nomor);
        const tombol = (aksi, gambar, teks, n, kelas = '') => `<button type="button" class="tombol ${kelas}" data-aksi="${aksi}" data-id="${n}" title="${kata(teks)}" aria-label="${kata(teks)}: ${aman(judul.get(n)?.nama)}">${ikon(gambar)}</button>`;
        if (isi.length) {
            return `<h3>${kata(nomor ? 'Daftar Sub Judul' : 'Daftar Judul')}</h3><ul class="kartu-judul">${isi.map((j) => {
                const sub = anakDari(j.id).length;
                const n = isiJudul(j.id).length;
                return `<li><button type="button" class="kartu-nama" data-aksi="buka" data-id="${j.id}">${IKON_JUDUL}<strong>${aman(j.nama)}</strong>
                    ${sub ? `<span class="lencana">${kata(':n sub judul', { n: sub })}</span>` : ''}${n ? `<span class="lencana lencana-biru">${kata(teks.jumlah, { n })}</span>` : ''}</button>
                    <span class="aksi-baris">${tombol('device-baru', 'tambah', teks.tambah, j.id)}${tombol('sub-baru', 'folder-tambah', 'Tambah Sub Judul', j.id)}${tombol('judul-ubah', 'ubah', 'Ubah', j.id)}${tombol('judul-hapus', 'sampah', 'Hapus', j.id, 'tombol-bahaya')}</span></li>`;
            }).join('')}</ul>`;
        }
        return nomor
            ? `<div class="pantau-kosong"><p>${kata(teks.kosong)}</p><button type="button" class="tombol tombol-utama" data-aksi="device-baru" data-id="${nomor}">${ikon('tambah')} ${kata(teks.tambah)}</button> <button type="button" class="tombol" data-aksi="sub-baru" data-id="${nomor}">${ikon('folder-tambah')} ${kata('Tambah Sub Judul')}</button></div>`
            : `<div class="pantau-kosong"><p>${kata(teks.tanpaJudul)}</p><button type="button" class="tombol tombol-utama" data-aksi="judul-baru">${ikon('folder-tambah')} ${kata('Tambah Judul')}</button></div>`;
    }

    // ===== Dialog judul dan pilih isi =====
    const dialogJudul = id('dialog-judul');
    const isiInduk = pilihJudul(dialogJudul, dialogJudul.querySelector('[name=parent_id]'));
    const daftarJudul = () => [...judul.values()];

    // nomor diisi = ubah; sub = di bawah judul lain.
    const formJudul = ({ induk = 0, nomor = 0, sub = induk > 0 }) => {
        const j = judul.get(nomor);
        const form = dialogJudul.querySelector('form');
        form.action = `${data.alamat.pt}/judul${j ? `/${nomor}` : ''}`;
        form.elements._method.value = j ? 'put' : 'post';
        form.elements.nama.value = j?.nama ?? '';
        id('nama-dialog-judul').textContent = kata(`${j ? 'Ubah' : 'Tambah'} ${sub ? 'Sub Judul' : 'Judul'}`);
        dialogJudul.querySelector('[data-label]').textContent = kata(sub ? 'Sub Judul' : 'Judul');
        dialogJudul.querySelectorAll('[data-sub]').forEach((e) => { e.hidden = !sub; });
        dialogJudul.querySelector('[data-judul]').required = sub;
        isiInduk(daftarJudul(), induk, { sub: kata('Langsung di bawah Judul'), lewati: nomor });
        dialogJudul.showModal();
        (sub && !induk ? dialogJudul.querySelector('[data-judul]') : form.elements.nama).focus();
    };

    const dialogPilih = id('dialog-pilih');
    const isiTujuan = pilihJudul(dialogPilih, dialogPilih.querySelector('[name=judul_id]'));
    const saringPilih = () => {
        const cari = dialogPilih.querySelector('[data-cari]').value.trim().toLowerCase();
        dialogPilih.querySelectorAll('.pilih-device label').forEach((l) => { l.hidden = !l.textContent.toLowerCase().includes(cari); });
    };
    dialogPilih.querySelector('[data-cari]').addEventListener('input', saringPilih);
    dialogPilih.querySelector('[data-cari]').addEventListener('keydown', (event) => event.key === 'Enter' && event.preventDefault());
    const sahkan = () => {
        const kotak = [...dialogPilih.querySelectorAll('[type=checkbox]')];
        kotak[0]?.setCustomValidity(kotak.some((k) => k.checked) ? '' : kata(teks.pilih));
    };
    dialogPilih.addEventListener('change', sahkan);

    document.addEventListener('click', (event) => {
        const tombol = event.target.closest('[data-aksi]');
        if (!tombol) {
            return;
        }
        const aksi = tombol.dataset.aksi;
        const nomor = Number(tombol.dataset.id ?? 0);
        if (aksi === 'buka') {
            pilih('judul', nomor);
        } else if (aksi === 'judul-baru' || (!judul.size && aksi !== 'buka')) {
            // Isi dan sub judul selalu berada di dalam judul, jadi judulnya dibuat dulu.
            formJudul({});
        } else if (aksi === 'sub-baru') {
            formJudul({ induk: nomor || judulAktif(), sub: true });
        } else if (aksi === 'judul-ubah') {
            const induk = judul.get(nomor).parent_id ?? 0;
            formJudul({ nomor, induk });
        } else if (aksi === 'judul-hapus') {
            const dialog = id('dialog-hapus-judul');
            dialog.querySelector('form').action = `${data.alamat.pt}/judul/${nomor}`;
            dialog.querySelector('strong').textContent = judul.get(nomor).jalur;
            dialog.showModal();
        } else if (aksi === 'device-baru') {
            const n = nomor || judulAktif();
            location.href = `${data.alamat.tambah}${n ? `${data.alamat.tambah.includes('?') ? '&' : '?'}judul=${n}` : ''}`;
        } else if (aksi === 'pilih-device') {
            isiTujuan(daftarJudul(), judulAktif());
            dialogPilih.querySelectorAll('[type=checkbox]').forEach((k) => { k.checked = false; });
            dialogPilih.querySelector('[data-cari]').value = '';
            saringPilih();
            sahkan();
            dialogPilih.showModal();
        }
    });

    /** Buka pilihan yang tertulis di alamat. Dipanggil setelah panel kanan siap. */
    const mulai = () => {
        hitung();
        const q = new URLSearchParams(location.search);
        pilih(q.get(jenis) ? jenis : q.get('judul') ? 'judul' : 'pt', Number(q.get(jenis) ?? q.get('judul') ?? 0));
        dimulai = true;
    };

    return { judul, pilihan, judulAktif, anakDari, termasuk, isiJudul, kartuJudul, pilih, hitung, mulai };
};
