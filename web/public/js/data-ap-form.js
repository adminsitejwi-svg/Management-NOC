// Form Data AP: dropdown kode dan nama toko mengikuti toko yang dipilih, IP yang ditempel dipisah dari portnya, foto diperiksa sebelum dikirim.
(() => {
    const id = (nama) => document.getElementById(nama);
    const D = JSON.parse(id('data-form').textContent);
    const [toko, ip, port] = ['toko', 'ip', 'port'].map((k) => id(`f-${k}`));

    // ====== TOKO: dropdown kode dan nama berisi toko yang dipilih saja, nilainya sama-sama kode tokonya ======
    const MANUAL = '__manual__';
    const pasangan = ['kode_toko', 'nama_toko'].map((k) => ({ pilih: id(`f-${k}`), teks: id(`f-${k}`).nextElementSibling }));
    const banding = new Intl.Collator('id', { numeric: true, sensitivity: 'base' });
    const daftar = () => Object.entries(D.toko[toko.value] ?? {}); // [kode, nama]
    const isiDaftar = () => pasangan.forEach(({ pilih }, urut) => {
        const semua = daftar();
        const kembar = (n) => semua.filter((x) => x[1] === n).length > 1; // nama yang sama dibedakan dengan kodenya
        const opsi = semua.sort((a, b) => banding.compare(a[urut], b[urut])).map(([k, n]) => new Option(urut ? (kembar(n) ? `${n} (${k})` : n) : k, k));
        pilih.replaceChildren(new Option(pilih.dataset.pilih, ''), ...opsi, new Option(D.kata.manual, MANUAL));
    });
    const pasang = (nilai, isi = ['', '']) => {
        const manual = nilai === MANUAL;
        const baris = manual ? isi : daftar().find(([k]) => k === nilai) ?? ['', ''];
        pasangan.forEach(({ pilih, teks }, urut) => {
            pilih.value = nilai;
            pilih.required = !manual;
            teks.hidden = !manual;
            teks.required = manual;
            teks.value = baris[urut];
        });
        const n = daftar().length;
        id('kabar-toko').textContent = D.kata[n ? (manual ? 'isi' : 'pilih') : 'kosong'].replace(':n', n).replace(':a', toko.value);
    };
    const awalToko = () => { isiDaftar(); pasang(daftar().length ? '' : MANUAL); };
    pasangan.forEach(({ pilih, teks }) => pilih.addEventListener('change', () => {
        pasang(pilih.value);
        if (pilih.value === MANUAL) {
            teks.focus();
        }
    }));
    toko.addEventListener('change', awalToko);

    // Data lama atau isian yang ditolak server: dipilihkan kalau tokonya ada di daftar, selain itu tetap sebagai isian manual.
    const lama = pasangan.map(({ teks }) => teks.value);
    awalToko();
    if (lama[0] || lama[1]) {
        const kode = lama[0].trim().toUpperCase();
        pasang(D.toko[toko.value]?.[kode] === undefined ? MANUAL : kode, lama);
    }

    // ====== IP REMOTE ======
    const alamat = () => {
        const m = ip.value.trim().match(/^(?:https?:\/\/)?([\d.]+)(?::(\d+))?(?:\/.*)?$/i);
        if (m && m[1] !== ip.value) {
            ip.value = m[1];
            port.value = m[2] ?? port.value;
        }
        const penuh = /^\d+(\.\d+){3}$/.test(ip.value) ? `${ip.value}${port.value ? `:${port.value}` : ''}` : '';
        const a = id('ap-coba');
        a.hidden = !penuh;
        a.href = `http://${penuh}`;
        a.textContent = D.kata.buka.replace(':a', penuh);
    };
    [ip, port].forEach((el) => el.addEventListener('change', alamat));
    ip.addEventListener('paste', () => setTimeout(alamat, 0));
    alamat();

    // ====== FOTO ======
    document.querySelectorAll('#tk-form [type=file]').forEach((f) => f.addEventListener('change', () => {
        const b = f.files[0];
        f.setCustomValidity(!b ? '' : (!/\.(jpe?g|png)$/i.test(b.name) ? f.dataset.format : (b.size > 5 * 1024 * 1024 ? f.dataset.besar : '')));
        f.reportValidity();
    }));

    let terkirim = false;
    id('tk-form').addEventListener('submit', (e) => {
        if (terkirim) { // klik ganda tidak menyimpan dua kali
            e.preventDefault();
        }
        terkirim = true;
    });
    window.addEventListener('pageshow', () => { terkirim = false; });
})();
