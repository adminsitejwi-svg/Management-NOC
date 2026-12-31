// Downtime All Customer: durasi otomatis di form, dan pilihan bulan atau minggu di daftar (tabelnya js/sla.js).
(() => {
    const id = (nama) => document.getElementById(nama);

    // ====== FORM ======
    document.querySelectorAll('.dt-waktu').forEach((kotak) => {
        const [mulai, selesai] = kotak.querySelectorAll('[type="datetime-local"]');
        const [jam, menit] = kotak.querySelectorAll('[data-durasi]');
        const hitung = () => {
            // Dibaca sebagai UTC supaya zona waktu browser tidak ikut menghitung.
            const m = mulai.value && selesai.value ? (Date.parse(`${selesai.value}Z`) - Date.parse(`${mulai.value}Z`)) / 60000 : NaN;
            jam.value = m >= 0 ? Math.floor(m / 60) : '-';
            menit.value = m >= 0 ? m % 60 : '-';
            selesai.setCustomValidity(m < 0 ? kotak.dataset.salah : '');
        };
        kotak.addEventListener('input', hitung);
        hitung();
    });

    // ====== DAFTAR ======
    id('periode')?.addEventListener('change', (e) => e.target.form.requestSubmit());

    // Export PDF analitik mengikuti saringan jenis layanan dan pencarian di tabel.
    id('export-analitik')?.addEventListener('click', (e) => {
        const u = new URL(e.currentTarget.href);
        Object.entries({ jenis: document.querySelector('[data-saring]')?.value, cari: id('cari')?.value.trim() }).forEach(([k, v]) => (v ? u.searchParams.set(k, v) : u.searchParams.delete(k)));
        e.currentTarget.href = u;
    });
})();
