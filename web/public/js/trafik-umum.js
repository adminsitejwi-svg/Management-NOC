// Dipakai bersama halaman Traffic Monitoring dan NMS Management: format angka, lencana status, dan permintaan data.
// D = isi halaman: kata, ikon (status => nama ikon), token.
window.Trafik = (D) => {
    const id = (nama) => document.getElementById(nama);
    const kata = (k, isi = {}) => (D.kata[k] ?? k).replace(/:([a-z])(?![a-z])/g, (semua, n) => isi[n] ?? semua);
    const aman = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const ikon = (nama) => id(`ikon-${nama}`).innerHTML;

    // Angka selalu gaya Indonesia, sama dengan grafiknya.
    const [dua, bulat, maks1] = [[2, 2], [0, 0], [0, 1]].map(([a, b]) => new Intl.NumberFormat('id-ID', { minimumFractionDigits: a, maximumFractionDigits: b }));
    const WARNA = { Up: 'hijau', Down: 'merah', Disabled: 'kuning', 'Not Present': 'ungu', Unknown: 'biru', 'Monitoring Off': 'kuning', 'SNMP Off': 'kuning', 'v3 Pending': 'ungu' };

    return {
        id,
        kata,
        aman,
        ikon,
        lokal: ['127.0.0.1', 'localhost'].includes(location.hostname),
        halus: () => (matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth'),
        simpanan: (tempat, kunci, isi) => {
            try {
                return isi === undefined ? window[tempat].getItem(kunci) : window[tempat].setItem(kunci, isi);
            } catch {
                return null; // penyimpanan diblokir: pilihan tidak diingat
            }
        },
        ambil: async (alamat, pilihan = {}) => {
            const r = await fetch(alamat, { ...pilihan, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': D.token } });
            if (!r.ok) {
                throw new Error(r.status);
            }
            return r.json();
        },
        bps: (v) => {
            if (v === null || v === undefined) {
                return '-';
            }
            const [s, b] = [['Gbps', 1e9], ['Mbps', 1e6], ['Kbps', 1e3]].find(([, x]) => v >= x) ?? [];
            return s ? `${dua.format(v / b)} ${s}` : `${bulat.format(v)} bps`;
        },
        kecepatan: (m) => (m <= 0 ? '-' : m >= 1000 ? `${maks1.format(m / 1000)} Gbps` : `${m} Mbps`),
        waktu: (w) => (w ? w.replace(/^(\d+)-(\d+)-(\d+)/, '$3-$2-$1') : '-'),
        lencana: (s) => `<span class="rak-lencana ${WARNA[s]}">${ikon(D.ikon[s])}${s}</span>`,
        info: (judul, teks) => {
            id('judul-info').textContent = judul;
            id('teks-info').textContent = teks;
            if (!id('dialog-info').open) {
                id('dialog-info').showModal();
            }
        },
        /** Pilihan ikut di alamat halaman dan di sub menu Analisis Trafik di sidebar, jadi halaman sebelahnya membuka interface yang sama. */
        tulisAlamat: (device, interface_) => {
            const u = new URL(location.href);
            u.searchParams.set('device', device);
            if (interface_) {
                u.searchParams.set('interface', interface_);
            } else {
                u.searchParams.delete('interface');
            }
            history.replaceState(null, '', u);
            document.querySelectorAll('#sidebar .menu-anak:has(a[aria-current]) a').forEach((a) => { a.search = u.search; });
        },
    };
};
