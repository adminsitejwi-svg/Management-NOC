// Form Survey Report dan Installation Report (logo, pilihan "Dll", tabel sisi internal/klien, foto).
(() => {
    const id = (nama) => document.getElementById(nama);

    // ====== FORM ======
    if (id('form-survei')) {
        const logo = () => {
            const alamat = id('perusahaan').selectedOptions[0].dataset.logo;
            id('logo').hidden = !alamat;
            if (alamat) {
                id('logo').src = alamat;
            }
        };
        id('perusahaan').addEventListener('change', logo);
        logo();

        document.querySelectorAll('.survei-pilihan').forEach((f) => {
            const lain = id(f.dataset.lain);
            const atur = () => {
                lain.hidden = f.querySelector(':checked')?.value !== 'Dll';
                lain.required = !lain.hidden;
            };
            f.addEventListener('change', () => {
                atur();
                if (!lain.hidden) {
                    lain.focus();
                }
            });
            atur();
        });

        const rek = id('rek');
        id('rek-tambah')?.addEventListener('click', () => {
            rek.append(id('rek-baru').content.cloneNode(true));
            rek.lastElementChild.querySelector('textarea').focus();
        });
        rek?.addEventListener('click', (e) => {
            const li = e.target.closest('[data-buang]')?.closest('li');
            if (!li) {
                return;
            }
            // Baris terakhir cukup dikosongkan.
            if (rek.children.length === 1) {
                li.querySelectorAll('textarea').forEach((t) => { t.value = ''; });
            } else {
                const berikut = li.nextElementSibling ?? li.previousElementSibling;
                li.remove();
                berikut.querySelector('textarea').focus();
            }
        });

        // Foto baru dikumpulkan di sini supaya bisa dipilih beberapa kali dan dibatalkan satu per satu.
        const masuk = id('lampiran');
        const kata = JSON.parse(masuk.dataset.kata);
        const maks = Number(masuk.dataset.maks);
        const MB = 1024 * 1024;
        let foto = []; // [{ berkas, el }]
        const pasang = () => {
            const isi = new DataTransfer();
            foto.forEach((f) => isi.items.add(f.berkas));
            masuk.files = isi.files;
        };
        const buat = (berkas) => {
            const el = document.createElement('div');
            const [gambar, ket, kaki, nama, batal] = ['img', 'input', 'p', 'span', 'button'].map((t) => document.createElement(t));
            gambar.src = URL.createObjectURL(berkas);
            gambar.alt = '';
            Object.assign(ket, { name: 'ket_baru[]', maxLength: 255, placeholder: kata.ket });
            ket.setAttribute('aria-label', `${kata.ket} ${berkas.name}`);
            nama.textContent = berkas.name;
            batal.type = 'button';
            batal.textContent = kata.batal;
            batal.addEventListener('click', () => {
                foto = foto.filter((f) => f.el !== el);
                URL.revokeObjectURL(gambar.src);
                el.remove();
                pasang();
            });
            kaki.append(nama, batal);
            el.append(gambar, ket, kaki);
            return el;
        };
        const tambah = (daftar) => {
            const ditolak = [];
            [...daftar].forEach((b) => {
                const lama = document.querySelectorAll('[name="hapus_foto[]"]:not(:checked)').length;
                const alasan = !['image/jpeg', 'image/png', 'image/webp'].includes(b.type) ? kata.jenis
                    : b.size > 5 * MB ? kata.besar
                        : lama + foto.length >= maks ? kata.banyak
                            : foto.reduce((n, f) => n + f.berkas.size, b.size) > 36 * MB ? kata.total : '';
                if (alasan) {
                    ditolak.push(`${b.name} (${alasan})`);
                    return;
                }
                const el = buat(b);
                foto.push({ berkas: b, el });
                id('foto-baru').append(el);
            });
            pasang();
            id('foto-galat').textContent = ditolak.length ? `${kata.ditolak} ${ditolak.join(', ')}` : '';
        };
        masuk.addEventListener('change', () => tambah(masuk.files));
        const seret = id('seret');
        ['dragenter', 'dragover', 'dragleave', 'drop'].forEach((jenis) => seret.addEventListener(jenis, (e) => {
            e.preventDefault();
            seret.classList.toggle('is-atas', jenis === 'dragenter' || jenis === 'dragover');
        }));
        seret.addEventListener('drop', (e) => tambah(e.dataTransfer.files));
    }
})();
