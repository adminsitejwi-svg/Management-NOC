// Halaman Tambah akun: dua isian kata sandi harus sama.
(() => {
    const id = (nama) => document.getElementById(nama);
    const sandi = id('password');
    const ulang = id('password_confirmation');
    const cek = () => ulang.setCustomValidity(ulang.value && ulang.value !== sandi.value ? ulang.dataset.beda : '');
    [sandi, ulang].forEach((i) => i.addEventListener('input', cek));

    document.querySelector('.pengguna-tambah [aria-invalid]')?.focus();
})();
