// Tab History tiap sensor: pilihan rentang, laporan, dan Export PDF. Mengikuti History Monitoring di NMS dev.jwi.id.
(() => {
    const { data: ISI, kata, lokal, ambil, info } = Pantau;
    const id = (nama) => document.getElementById(nama);
    const panel = id('sdHistory');
    const PER_DETIK = ['5m', '10m'];
    let mode = panel.querySelector('[data-mode][aria-pressed="true"]').dataset.mode;
    let periode = panel.querySelector('[data-periode][aria-pressed="true"]').dataset.periode;
    let nomor = 0; // permintaan terbaru; yang lebih lama diabaikan

    // null = tanggal custom belum lengkap / tidak valid. diam = tanggal yang belum lengkap tidak diperingatkan (masih diisi).
    const pilihan = (diam) => {
        if (mode === 'periode') {
            return { periode };
        }
        const [mulai, akhir] = [id('hs-mulai').value, id('hs-akhir').value];
        if (!mulai || !akhir || mulai > akhir) {
            if (!diam || (mulai && akhir)) {
                info(kata('Tanggal belum valid'), kata('Isi tanggal mulai dan akhir. Tanggal mulai tidak boleh setelah tanggal akhir.'));
            }
            return null;
        }
        return { mulai, akhir };
    };

    const alamat = (dasar, p) => `${dasar}?${new URLSearchParams(p)}`;
    const jeda = (ms) => new Promise((r) => setTimeout(r, ms));
    const infoDetik = (teks, galat = false) => {
        id('hs-detik').hidden = !teks;
        id('hs-detik').classList.toggle('is-galat', galat);
        id('hs-detik').lastElementChild.textContent = teks;
    };

    const catatAlamat = (p) => {
        const u = new URL(location.href);
        ['periode', 'mulai', 'akhir'].forEach((k) => (p[k] ? u.searchParams.set(k, p[k]) : u.searchParams.delete(k)));
        history.replaceState(history.state, '', u);
    };

    // 5 / 10 menit: perangkat dibaca tiap detik dan laporan diperbarui terus sampai pilihan atau tab diganti.
    // Lewat internet server membaca selama 9 detik lalu mengirim sekaligus, supaya kuota ngrok tidak cepat habis.
    const muat = async (diam) => {
        const p = pilihan(diam);
        if (!p) {
            return;
        }
        catatAlamat(p);
        const ke = ++nomor;
        const perDetik = PER_DETIK.includes(p.periode);
        id('hs-laporan').classList.add('is-muat');
        infoDetik(perDetik ? kata('Mengambil data per detik...') : '');

        for (let pertama = true, tabel = 0; ke === nomor;) {
            if (!pertama && document.hidden) {
                await jeda(1000);
                continue;
            }
            const mulai = Date.now();
            try {
                const r = await ambil(alamat(ISI.history.alamat, perDetik && !pertama && !lokal ? { ...p, lama: 9 } : p));
                if (ke !== nomor) {
                    return;
                }
                id('hs-rentang').textContent = `${kata('Rentang')}: ${r.rentang}${perDetik ? ` (${kata('per detik')})` : ''}. `;
                const penuh = pertama || mulai - tabel >= 5000; // tabel cukup tiap 5 detik, grafik tiap detik
                if (penuh) {
                    tabel = mulai;
                }
                LaporanSensor.isi(r.laporan, !penuh);
                if (perDetik) {
                    infoDetik(r.pesan || kata(lokal ? 'Diperbarui tiap detik selama halaman ini terbuka.' : 'Diperbarui tiap 10 detik selama halaman ini terbuka.'), Boolean(r.pesan));
                }
                pertama = false;
            } catch {
                if (ke !== nomor) {
                    return;
                }
                if (pertama) {
                    LaporanSensor.kosong(kata('Data history gagal dimuat.')); // laporan pilihan sebelumnya tidak dibiarkan tampil
                }
                if (perDetik) {
                    infoDetik(kata('Data gagal diambil, dicoba lagi...'), true);
                    await jeda(4000);
                }
            }
            id('hs-laporan').classList.remove('is-muat');
            if (!perDetik) {
                return;
            }
            await jeda(Math.max(200, 1000 - (Date.now() - mulai)));
        }
    };

    const tekan = (tombol) => tombol.parentElement.querySelectorAll('button').forEach((t) => t.setAttribute('aria-pressed', t === tombol));
    panel.addEventListener('click', (e) => {
        const t = e.target.closest('[data-mode], [data-periode]');
        if (!t) {
            return;
        }
        tekan(t);
        if (t.dataset.mode) {
            mode = t.dataset.mode;
            panel.querySelectorAll('[data-untuk]').forEach((x) => { x.hidden = x.dataset.untuk !== mode; });
        } else {
            periode = t.dataset.periode;
        }
        muat(true);
    });
    ['hs-mulai', 'hs-akhir'].forEach((x) => id(x).addEventListener('change', () => muat(true)));

    // ===== Export PDF: pilih perusahaan / logo dulu =====
    const dialog = id('dialog-ekspor');
    const pilih = id('pilih-perusahaan');
    const KUNCI = 'history.perusahaan'; // pilihan terakhir diingat di browser ini
    const logo = () => {
        const berkas = pilih.selectedOptions[0]?.dataset.logo;
        const kotak = dialog.querySelector('.hs-logo');
        kotak.hidden = !berkas;
        if (berkas) {
            kotak.firstElementChild.src = berkas;
        }
    };
    id('hs-ekspor').addEventListener('click', () => {
        if (!pilihan()) {
            return;
        }
        if (!pilih.value) {
            try { pilih.value = localStorage.getItem(KUNCI) ?? ''; } catch { /* penyimpanan dimatikan */ }
            pilih.value ||= ISI.history.perusahaan;
        }
        logo();
        dialog.showModal();
    });
    pilih.addEventListener('change', logo);
    dialog.querySelector('form').addEventListener('submit', (e) => {
        e.preventDefault();
        const p = pilihan();
        if (!p) {
            return;
        }
        try { localStorage.setItem(KUNCI, pilih.value); } catch { /* penyimpanan dimatikan */ }
        dialog.close();
        window.open(alamat(ISI.history.cetak, { ...p, perusahaan: pilih.value }), '_blank', 'noopener');
    });

    // ===== Tab =====
    document.addEventListener('tab-sensor', (e) => {
        if (e.detail === 'history') {
            muat(true);
        } else {
            nomor++; // hentikan pembacaan per detik
        }
    });
    if (!panel.hidden) {
        muat(true);
    }
})();
