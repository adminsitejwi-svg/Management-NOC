// Form Data Toko: dropdown isi manual, dokumen link / file, dan titik koordinat di peta (Leaflet).
(() => {
    const id = (nama) => document.getElementById(nama);
    const form = id('tk-form');

    // ====== DROPDOWN DENGAN ISI MANUAL: isian teks sesudahnya yang dikirim ======
    form.querySelectorAll('[data-pilih]').forEach((s) => {
        const teks = s.nextElementSibling;
        const atur = () => { teks.hidden = s.value !== '__manual__'; teks.required = !teks.hidden; };
        const awal = s.closest('[data-nilai]').dataset.nilai;
        s.value = [...s.options].some((o) => o.value === awal) ? awal : '__manual__';
        teks.value = awal;
        atur();
        s.addEventListener('change', () => {
            atur();
            teks.value = teks.hidden ? s.value : '';
            if (!teks.hidden) {
                teks.focus();
            }
        });
    });

    // ====== DOKUMEN ======
    const cekBerkas = (f) => {
        const b = f.closest('.tk-dok').dataset.mode === 'file' ? f.files[0] : null;
        const pesan = !b ? '' : (!/\.(jpe?g|png|docx?|pdf)$/i.test(b.name) ? form.dataset.format : (b.size > 5 * 1024 * 1024 ? form.dataset.besar : ''));
        f.setCustomValidity(pesan.replace(':a', f.dataset.nama));
        return !pesan;
    };
    form.addEventListener('change', (e) => {
        const d = e.target.closest('.tk-dok');
        if (e.target.type === 'radio') {
            d.dataset.mode = e.target.value;
            cekBerkas(d.querySelector('[type=file]'));
        } else if (e.target.type === 'file' && !cekBerkas(e.target)) {
            e.target.reportValidity();
        }
    });

    // ====== TITIK KOORDINAT ======
    const L = window.L;
    const input = id('f-titik');
    const wadah = id('tk-peta');
    const kata = JSON.parse(wadah.dataset.kata);
    const kabar = (teks, salah = false) => { id('kabar-titik').textContent = teks; id('kabar-titik').classList.toggle('is-salah', salah); };
    const jalan = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' });
    const satelit = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', { maxZoom: 19, attribution: '&copy; Esri' });
    const peta = L.map(wadah, { layers: [jalan] }).setView([-2.5, 118], 4);
    L.control.layers({ [kata.jalan]: jalan, [kata.satelit]: satelit }).addTo(peta);
    let pin = null;

    const pasang = (lat, lng, pusatkan = false) => {
        input.value = `${Number(lat).toFixed(7)}, ${Number(lng).toFixed(7)}`;
        input.setCustomValidity('');
        if (!pin) {
            pin = L.marker([lat, lng], {
                draggable: true, alt: kata.pin,
                icon: L.divIcon({ className: '', iconSize: [30, 40], iconAnchor: [15, 40], html: '<svg width="30" height="40" viewBox="0 0 30 40" aria-hidden="true"><path d="M15 0C7.27 0 1 6.27 1 14c0 10.5 14 26 14 26S29 24.5 29 14C29 6.27 22.73 0 15 0z" fill="#ef4444" stroke="#fff" stroke-width="1.5"/><circle cx="15" cy="14" r="5.5" fill="#fff"/></svg>' }),
            }).addTo(peta);
            pin.on('dragend', () => { const p = pin.getLatLng(); pasang(p.lat, p.lng); });
        }
        pin.setLatLng([lat, lng]);
        if (pusatkan) {
            peta.setView([lat, lng], 18);
        }
        kabar(kata.pasang);
    };
    // Aturannya sama dengan TitikLokasi::dariAngka di server.
    const baca = () => {
        const m = input.value.trim().match(/^(-?\d{1,2}\.\d{3,})(?:\s*,\s*|\s+)(\d{2,3}\.\d{3,})$/);
        const [lat, lng] = m ? [Number(m[1]), Number(m[2])] : [NaN, NaN];
        if (lat >= -11.5 && lat <= 6.5 && lng >= 94 && lng <= 142) {
            pasang(lat, lng, true);
            return;
        }
        pin?.remove();
        pin = null;
        const pesan = input.value.trim() ? kata.salah : '';
        input.setCustomValidity(pesan);
        kabar(pesan, true);
    };
    input.addEventListener('change', baca);
    input.addEventListener('paste', () => setTimeout(baca, 0));
    input.addEventListener('input', () => input.setCustomValidity(''));
    input.addEventListener('keydown', (e) => { // Enter di sini memasang titik, bukan menyimpan form
        if (e.key === 'Enter') {
            e.preventDefault();
            baca();
        }
    });
    peta.on('click', (e) => pasang(e.latlng.lat, e.latlng.lng));
    id('tk-lokasi').addEventListener('click', () => {
        if (!navigator.geolocation || !window.isSecureContext) {
            kabar(kata.https, true);
            return;
        }
        kabar(kata.cari);
        navigator.geolocation.getCurrentPosition((p) => {
            pasang(p.coords.latitude, p.coords.longitude, true);
            kabar(kata.akurat.replace(':n', Math.round(p.coords.accuracy)));
        }, () => kabar(kata.gagal, true), { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
    });
    if (input.value) {
        baca();
    }

    let terkirim = false;
    form.addEventListener('submit', (e) => {
        if (terkirim) { // klik ganda tidak menyimpan dua kali
            e.preventDefault();
        }
        terkirim = true;
    });
    window.addEventListener('pageshow', () => { terkirim = false; });
})();
