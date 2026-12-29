// Wiki JWI dan Link GDOC: skrip dan gayanya mengenali mode gelap dari kelas "dark" di <html>.
(() => {
    const pasang = () => document.documentElement.classList.toggle('dark', Tema.gelap);
    addEventListener('temaganti', pasang);
    pasang();
    // Unduhan tidak berpindah halaman, jadi tidak perlu layar "Memuat halaman".
    addEventListener('click', (event) => {
        event.target.closest?.('.wk a[href*="/wiki/lampiran/"], .wk a[href*="/wiki/ekspor/"]')?.setAttribute('data-tanpa-memuat', '');
    }, true);
})();
