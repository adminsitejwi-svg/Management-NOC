// Analisis Trafik di dashboard: sama dengan rentang "5 Menit" di Traffic Monitoring dan NMS Management, dibaca tiap detik.
(() => {
    const D = JSON.parse(document.getElementById('data-dasbor-trafik').textContent);
    const { id, kata, aman, lokal, simpanan, ambil, bps } = window.Trafik(D);
    const LEBAR = 300; // detik
    const KUNCI = 'dasbor.trafik';
    const banding = new Intl.Collator('id-ID', { numeric: true, sensitivity: 'base' });
    const pilihan = { sumber: id('dt-sumber'), device: id('dt-device'), vlan: id('dt-vlan') };
    // Sama dengan grafik di Traffic Monitoring dan NMS Management, termasuk keterangan RX / TX di bawahnya.
    const G = window.NmsGrafik;
    const grafik = G.buat(id('dt-grafik'), [], [
        { label: 'RX / Download', borderColor: G.WARNA.rx },
        { label: 'TX / Upload', borderColor: G.WARNA.tx },
    ], bps, { maks: 1000, satuan: 'bps', total: true });
    G.modeDetik(grafik, true);

    const ingat = () => simpanan('localStorage', KUNCI, JSON.stringify(Object.fromEntries(Object.entries(pilihan).map(([k, e]) => [k, e.value]))));
    const pesan = (teks) => {
        id('dt-pesan').textContent = teks;
        id('dt-pesan').hidden = !teks;
    };
    const gambar = (label, rx, tx) => G.isi(grafik, label, [rx, tx], rx.map((v) => (v === null ? null : 0))); // ada sampel = perangkat membalas
    const status = (teks) => {
        id('dt-status').textContent = teks;
        id('dt-status').hidden = !teks;
    };

    const detik = window.TrafikDetik({
        lokal,
        kata,
        url: (sejak, lama) => `${pilihan.sumber.selectedOptions[0].dataset.detik.replace('/0/', `/${pilihan.sumber.value === 'trafik.nms' ? pilihan.device.value : pilihan.vlan.value}/`)}?interface=${pilihan.vlan.value}&sejak=${sejak}${lama ? `&lama=${lama}` : ''}`,
        jendela: () => LEBAR,
        terima: ({ label, rx, tx }) => {
            gambar(label, rx, tx);
            pesan(rx.some((v) => v !== null) ? '' : kata('Belum ada riwayat traffic pada rentang ini.'));
        },
        gagal: () => detik.data() || pesan(kata('Data grafik gagal dimuat.')),
        status: (teks, galat) => status(galat ? teks : ''),
    });

    let nomor = 0;
    const muat = () => {
        id('dt-buka').href = `${pilihan.sumber.selectedOptions[0].dataset.alamat}?device=${pilihan.device.value}${pilihan.vlan.value ? `&interface=${pilihan.vlan.value}` : ''}`;
        detik.mati();
        status('');
        gambar([], [], []);
        if (!pilihan.vlan.value) {
            pesan(kata('Belum ada data interface.'));
            return;
        }
        pesan(kata('Mengambil data per detik...'));
        detik.mulai();
    };

    /** Isi pilihan VLAN dari device terpilih; VLAN di atas, interface lain di bawahnya. */
    const muatVlan = async (mau) => {
        const ini = ++nomor;
        detik.mati();
        status('');
        pilihan.vlan.disabled = true;
        pesan(kata('Memuat data...'));
        try {
            const { baris } = await ambil(D.alamat.data.replace(/\/0$/, `/${pilihan.device.value}`));
            if (ini !== nomor) {
                return;
            }
            const semua = baris.map(([n, nama, alias, , , , rx, tx]) => ({ id: String(n), nama: nama + (alias ? ` (${alias})` : ''), vlan: /vlan/i.test(nama), ramai: (rx ?? 0) + (tx ?? 0) }));
            const grup = [['VLAN', semua.filter((b) => b.vlan).sort((a, b) => banding.compare(a.nama, b.nama))], [kata('Interface lain'), semua.filter((b) => !b.vlan)]].filter(([, isi]) => isi.length);
            pilihan.vlan.innerHTML = grup.map(([judul, isi]) => `<optgroup label="${aman(judul)}">${isi.map((b) => `<option value="${b.id}">${aman(b.nama)}</option>`).join('')}</optgroup>`).join('')
                || `<option value="">${kata('Belum ada interface')}</option>`;
            // Pilihan terakhir; kalau tidak ada, VLAN yang paling ramai.
            const awal = semua.find((b) => b.id === mau) ?? grup[0]?.[1].reduce((a, b) => (b.ramai > a.ramai ? b : a));
            pilihan.vlan.value = awal?.id ?? '';
            pilihan.vlan.disabled = !semua.length;
            muat();
        } catch {
            if (ini === nomor) {
                gambar([], [], []);
                pesan(kata('Data grafik gagal dimuat.'));
            }
        }
    };

    let lama = {};
    try {
        lama = JSON.parse(simpanan('localStorage', KUNCI)) ?? {};
    } catch { /* isi simpanan rusak: mulai dari awal */ }
    ['sumber', 'device'].forEach((k) => {
        if ([...pilihan[k].options].some((o) => o.value === lama[k])) {
            pilihan[k].value = lama[k];
        }
    });
    pilihan.sumber.addEventListener('change', () => { ingat(); muat(); });
    pilihan.vlan.addEventListener('change', () => { ingat(); muat(); });
    pilihan.device.addEventListener('change', async () => { await muatVlan(); ingat(); });
    muatVlan(lama.vlan);
})();
