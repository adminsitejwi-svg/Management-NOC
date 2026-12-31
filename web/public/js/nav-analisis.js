// Dropdown Network Monitoring di navbar menu Traffic Analytics: tertutup lagi saat klik di luar, Esc, atau fokus pindah keluar.
(() => {
    const pilih = document.getElementById('nav-trafik');
    if (!pilih) {
        return;
    }
    const tutup = () => pilih.removeAttribute('open');
    document.addEventListener('click', (e) => {
        if (!pilih.contains(e.target)) {
            tutup();
        }
    });
    pilih.addEventListener('focusout', (e) => {
        if (e.relatedTarget && !pilih.contains(e.relatedTarget)) {
            tutup();
        }
    });
    pilih.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && pilih.open) {
            tutup();
            pilih.querySelector('summary').focus();
        }
    });
})();
