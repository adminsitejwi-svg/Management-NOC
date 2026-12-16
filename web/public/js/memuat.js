// Layar "Memuat halaman" dengan latar buram. Tampil:
// - selama 5 detik saat halaman di-reload;
// - saat pindah halaman lewat tautan;
// - sejak form dikirim (tambah, ubah, hapus, login, ...) sampai halaman berikutnya siap.
// Tautan atau form yang tidak perlu layar ini: beri atribut data-tanpa-memuat.
// Dipasang di <head> tanpa defer, supaya muncul sebelum isi halaman sempat terlihat.
(() => {
    const LAMA_RELOAD = 5000;
    const LAMA_KIRIM = 1000;
    const LAMA_PINDAH = 500;
    const BATAS = 20000;
    const KUNCI = 'memuat';

    const KATA = document.documentElement.lang === 'en'
        ? { muat: 'Loading page...', simpan: 'Saving data...', hapus: 'Deleting data...' }
        : { muat: 'Memuat halaman...', simpan: 'Menyimpan data...', hapus: 'Menghapus data...' };

    let layar = null;

    const tampil = (kata = 'muat') => {
        layar = document.createElement('div');
        layar.className = 'memuat';
        layar.innerHTML = `<div class="memuat-isi" role="status">${KATA[kata]}</div>`;
        // Di luar <body>, karena <body> dikunci selama memuat.
        document.documentElement.append(layar);
        // Lapisan teratas, supaya kotak dialog dan panel yang sedang terbuka ikut tertutup.
        layar.popover = 'manual';
        layar.showPopover();
    };

    const tutup = () => {
        if (!layar) {
            return;
        }
        const lama = layar;
        layar = null;
        document.body.inert = false;
        (document.querySelector('dialog[open] [aria-invalid]') ?? document.querySelector('[aria-invalid], [autofocus]'))?.focus();
        lama.classList.add('memuat-selesai');
        setTimeout(() => lama.remove(), 400);
    };

    // Penanda dari halaman sebelumnya; hanya dipakai sekali.
    let pindah = null;
    try {
        pindah = sessionStorage.getItem(KUNCI);
        sessionStorage.removeItem(KUNCI);
    } catch { /* penyimpanan diblokir: layar cukup tampil di halaman asal */ }

    const reload = performance.getEntriesByType('navigation')[0]?.type === 'reload';

    if (reload || pindah) {
        tampil();

        // Cegah isi di belakang layar diklik atau diketik lewat keyboard.
        document.addEventListener('DOMContentLoaded', () => {
            document.body.inert = layar !== null;
            // Dialog yang dibuka skrip halaman jangan sampai menutupi layar ini.
            if (layar && document.querySelector('dialog[open]')) {
                layar.hidePopover();
                layar.showPopover();
            }
        });

        const jeda = new Promise((lanjut) => setTimeout(lanjut, reload ? LAMA_RELOAD : pindah === 'kirim' ? LAMA_KIRIM : LAMA_PINDAH));
        const termuat = new Promise((lanjut) => addEventListener('load', lanjut, { once: true }));
        Promise.all([jeda, termuat]).then(tutup);
    }

    const mulai = (jenis, kata) => {
        try { sessionStorage.setItem(KUNCI, jenis); } catch { /* lihat di atas */ }
        tampil(kata);
        document.body.inert = true;
        // Perpindahan yang dibatalkan atau macet tidak boleh mengunci halaman selamanya.
        setTimeout(tutup, BATAS);
    };

    // Didengar di window, jadi sudah diketahui kalau skrip lain membatalkan klik atau kirimannya.
    addEventListener('submit', (event) => {
        const form = event.target;
        if (event.defaultPrevented || layar || form.target || form.method === 'dialog' || 'tanpaMemuat' in form.dataset) {
            return;
        }
        const metode = form.querySelector('[name="_method"]')?.value.toLowerCase();
        mulai('kirim', metode === 'delete' ? 'hapus' : form.method === 'post' && form.closest('#isi') ? 'simpan' : 'muat');
    });

    addEventListener('click', (event) => {
        const tautan = event.target.closest?.('a[href]');
        if (!tautan || event.defaultPrevented || layar || event.button || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey
            || (tautan.target && tautan.target !== '_self') || tautan.hasAttribute('download') || 'tanpaMemuat' in tautan.dataset
            || tautan.origin !== location.origin) {
            return;
        }
        // Tautan ke bagian lain di halaman yang sama tidak memuat apa pun.
        if (tautan.hash && tautan.pathname === location.pathname && tautan.search === location.search) {
            return;
        }
        mulai('pindah', 'muat');
    });

    // Kembali lewat tombol Back: halaman dari memori browser masih tertutup layar.
    addEventListener('pageshow', (event) => {
        if (event.persisted && layar) {
            try { sessionStorage.removeItem(KUNCI); } catch { /* lihat di atas */ }
            tutup();
        }
    });
})();
