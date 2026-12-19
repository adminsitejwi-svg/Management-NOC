// Halaman Alert Center: saringan langsung diterapkan, tanya sebelum Resolve, dan isi halaman diperbarui tiap menit.
(() => {
    const halaman = document.getElementById('alert');
    const tanya = document.getElementById('dialog-tanya');
    let form = null;

    halaman.addEventListener('change', (event) => {
        if (event.target.matches('[data-kirim]')) {
            event.target.form.requestSubmit();
        }
    });

    halaman.addEventListener('submit', (event) => {
        if (event.target.dataset.tanya === undefined) {
            return;
        }
        event.preventDefault();
        form = event.target;
        tanya.querySelector('p').textContent = form.dataset.tanya;
        tanya.returnValue = '';
        tanya.showModal();
    });
    tanya.addEventListener('close', () => {
        if (tanya.returnValue === 'ya') {
            form.submit(); // tidak lewat event submit lagi
        }
    });

    // Yang sedang diketik di saringan tidak ikut diganti.
    const segarkan = async () => {
        if (document.hidden || tanya.open) {
            return;
        }
        try {
            // Accept JSON: bukan aktivitas pengguna, jadi logout otomatis tetap berjalan.
            const r = await fetch(location.href, { cache: 'no-store', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            if (!r.ok || r.redirected) {
                return;
            }
            const baru = new DOMParser().parseFromString(await r.text(), 'text/html');
            halaman.querySelectorAll('[data-segar]').forEach((bagian) => {
                const isi = baru.querySelector(`[data-segar="${bagian.dataset.segar}"]`);
                if (!isi || tanya.open || bagian.contains(document.activeElement)) {
                    return; // tombolnya sedang dipakai
                }
                const gulir = bagian.querySelector('.rak-gulir')?.scrollLeft ?? 0;
                bagian.innerHTML = isi.innerHTML;
                bagian.querySelector('.rak-gulir')?.scrollTo(gulir, 0);
            });
        } catch { /* dicoba lagi di putaran berikutnya */ }
    };
    setInterval(segarkan, 60000);
})();
