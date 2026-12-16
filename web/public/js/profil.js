// Halaman Account Settings.
(() => {
    const id = (nama) => document.getElementById(nama);

    // Dua isian kata sandi baru harus sama sebelum dikirim.
    const baru = id('sandi-password');
    const ulang = id('sandi-password_confirmation');
    const cekUlang = () => ulang.setCustomValidity(ulang.value && ulang.value !== baru.value ? ulang.dataset.beda : '');
    [baru, ulang].forEach((i) => i.addEventListener('input', cekUlang));
    document.querySelector('[href="#ganti-sandi"]').addEventListener('click', () => {
        id('sandi-current_password').focus({ preventScroll: true });
    });

    const dialog = id('dialog-hapus');
    id('buka-hapus').addEventListener('click', () => dialog.showModal());
    id('batal-hapus').addEventListener('click', () => dialog.close());
    if ('buka' in dialog.dataset) {
        dialog.showModal();
    } else {
        // Setelah gagal disimpan, langsung ke isian pertama yang salah.
        document.querySelector('.profil [aria-invalid]')?.focus();
    }
})();
