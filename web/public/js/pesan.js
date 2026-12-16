// Pesan berhasil/gagal di atas halaman; tertutup sendiri setelah garis waktunya habis.
(() => {
    const wadah = document.getElementById('pesan-atas');
    if (!wadah) {
        return;
    }

    const tutup = (kotak) => {
        kotak.classList.add('pesan-tutup');
        setTimeout(() => {
            kotak.remove();
            if (!wadah.children.length) {
                wadah.remove();
            }
        }, 300);
    };

    wadah.querySelectorAll('.pesan-kotak').forEach((kotak) => {
        // Pesan yang lebih panjang diberi waktu baca lebih lama.
        kotak.style.setProperty('--lama', `${Math.max(5, kotak.textContent.trim().length * .08)}s`);
        kotak.querySelector('i').addEventListener('animationend', () => tutup(kotak));
        kotak.querySelector('button').addEventListener('click', () => tutup(kotak));
    });

    // Menunggu layar "Memuat halaman" selesai, supaya waktunya tidak habis di baliknya.
    const tampil = () => {
        if (document.querySelector('.memuat:not(.memuat-selesai)')) {
            setTimeout(tampil, 100);
        } else {
            wadah.showPopover();
        }
    };
    tampil();
})();
