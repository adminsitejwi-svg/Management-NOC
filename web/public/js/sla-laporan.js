// Form Laporan SLA: tombol "Hitung dari tiket" mengisi angkanya dari Gangguan & Tiket.
(() => {
    const tombol = document.getElementById('hitung');
    const info = document.getElementById('hasil-hitung');
    const isian = document.getElementById('form-sla').elements;
    const KUNCI = ['contract_id', 'periode_mulai', 'periode_akhir'];

    tombol.addEventListener('click', async () => {
        if (KUNCI.some((k) => !isian[k].reportValidity())) {
            return;
        }
        tombol.disabled = true;
        try {
            const r = await fetch(`${tombol.dataset.alamat}?${new URLSearchParams(KUNCI.map((k) => [k, isian[k].value]))}`, { headers: { Accept: 'application/json' } });
            const d = await r.json();
            if (r.ok) {
                Object.entries(d).forEach(([k, v]) => { isian[k].value = v ?? ''; });
                info.textContent = tombol.dataset.selesai.replace(':n', d.total_ticket);
            } else {
                info.textContent = d.message ?? tombol.dataset.gagal;
            }
        } catch {
            info.textContent = tombol.dataset.gagal;
        }
        tombol.disabled = false;
    });
})();
