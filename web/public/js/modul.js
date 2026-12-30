// Membaca modul seperti buku: satu halaman sekali tampil, dibalik dengan tombol, panah keyboard, atau daftar isi.
(() => {
    const id = (n) => document.getElementById(n);
    const [baca, lembar, isi, daftar, penuh, hitung] = ['modul-baca', 'modul-lembar', 'modul-isi', 'modul-daftar', 'modul-penuh', 'modul-hitung'].map(id);
    const halaman = [...lembar.querySelectorAll('.modul-halaman')];
    const tautan = [...isi.querySelectorAll('a')];
    const balik = [...baca.querySelectorAll('[data-balik]')];
    let kini = 0;

    // ====== HALAMAN ======
    const tampil = (pindah) => {
        kini = Math.max(0, halaman.findIndex((h) => `#${h.id}` === location.hash));
        halaman.forEach((h, i) => { h.hidden = i !== kini; });
        tautan.forEach((a) => {
            if (a.hash !== `#${halaman[kini].id}`) { a.removeAttribute('aria-current'); return; }
            a.setAttribute('aria-current', 'true');
            // Hanya daftar isinya yang digulir, bukan halamannya.
            const [r, k] = [a.getBoundingClientRect(), isi.getBoundingClientRect()];
            if (r.top < k.top || r.bottom > k.bottom) isi.scrollTop += r.top - k.top - k.height / 2;
        });
        balik.forEach((t) => { t.disabled = !halaman[kini + Number(t.dataset.balik)]; });
        hitung.textContent = hitung.dataset.teks.replace(':a', kini + 1).replace(':b', halaman.length);
        if (!pindah) return;
        if (sempit.matches) bukaDaftar(false);
        lembar.scrollTop = 0;
        if (baca.getBoundingClientRect().top < 0) baca.scrollIntoView();
        halaman[kini].querySelector('h2').focus({ preventScroll: true });
    };
    const geser = (n) => { if (halaman[kini + n]) location.hash = halaman[kini + n].id; };
    balik.forEach((t) => t.addEventListener('click', () => geser(Number(t.dataset.balik))));
    addEventListener('hashchange', () => tampil(true));
    // Halaman yang sedang dibuka ditekan lagi: alamatnya tidak berubah, jadi hashchange tidak terjadi.
    baca.addEventListener('click', (e) => { if (e.target.closest('a[href^="#"]')?.hash === `#${halaman[kini].id}`) tampil(true); });
    document.addEventListener('keydown', (e) => {
        if (e.altKey || e.ctrlKey || e.metaKey || e.shiftKey || document.querySelector('dialog[open]') || e.target.closest('input, textarea, select, [contenteditable]')) return;
        if (e.key === 'ArrowRight') geser(1);
        else if (e.key === 'ArrowLeft') geser(-1);
        else if (e.key === 'Escape' && baca.classList.contains('is-penuh') && !document.fullscreenElement) aturPenuh(false);
    });

    // ====== DAFTAR ISI ======
    const sempit = matchMedia('(max-width: 1099px)');
    const bukaDaftar = (buka) => {
        isi.hidden = !buka;
        daftar.setAttribute('aria-expanded', String(buka));
    };
    daftar.addEventListener('click', () => bukaDaftar(isi.hidden));
    sempit.addEventListener('change', () => bukaDaftar(!sempit.matches));

    // ====== LAYAR PENUH; browser yang tidak mendukung (iPhone) cukup memenuhi jendelanya ======
    const label = penuh.querySelector('span');
    const teks = [label.textContent, label.dataset.lain];
    const aturPenuh = (ya) => {
        baca.classList.toggle('is-penuh', ya);
        document.documentElement.classList.toggle('modul-penuh', ya);
        penuh.setAttribute('aria-pressed', String(ya));
        label.textContent = teks[Number(ya)];
    };
    penuh.addEventListener('click', () => {
        if (document.fullscreenElement) document.exitFullscreen();
        else if (baca.classList.contains('is-penuh')) aturPenuh(false);
        else if (baca.requestFullscreen) baca.requestFullscreen().catch(() => aturPenuh(true));
        else aturPenuh(true);
    });
    document.addEventListener('fullscreenchange', () => aturPenuh(document.fullscreenElement === baca));

    baca.querySelector('.modul-balik').hidden = false;
    bukaDaftar(!sempit.matches);
    tampil(false);
})();
