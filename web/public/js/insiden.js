// Manajemen Insiden: baris kronologi, serta pratinjau logo dan tanda tangan di form. Tabelnya dikerjakan sla.js.
(() => {
    const id = (nama) => document.getElementById(nama);

    const daftar = id('kronologi');
    if (daftar) {
        // Nama isian mengikuti urutan barisnya, tombol yang tidak berguna dimatikan.
        const susun = () => [...daftar.children].forEach((li, n, semua) => {
            li.querySelectorAll('[name]').forEach((x) => { x.name = x.name.replace(/^baris\[\w+\]/, `baris[${n}]`); });
            li.querySelector('[data-geser="-1"]').disabled = n === 0;
            li.querySelector('[data-geser="1"]').disabled = n === semua.length - 1;
            li.querySelector('[data-buang]').disabled = semua.length === 1;
        });
        susun();

        id('tambah-baris').addEventListener('click', () => {
            daftar.append(id('baris-baru').content.cloneNode(true));
            susun();
            daftar.lastElementChild.querySelector('input').focus();
        });
        daftar.addEventListener('click', (e) => {
            const t = e.target.closest('button');
            const li = t?.closest('li');
            if (!li) {
                return;
            }
            if ('buang' in t.dataset) {
                const berikut = li.nextElementSibling ?? li.previousElementSibling;
                li.remove();
                susun();
                berikut.querySelector('input').focus();
                return;
            }
            if (t.dataset.geser === '1') {
                li.nextElementSibling.after(li);
            } else {
                li.previousElementSibling.before(li);
            }
            susun();
            (t.disabled ? li.querySelector('[data-geser]:not(:disabled)') : t).focus();
        });

        // Logo di bawah pilihan perusahaan, dan pratinjau stempel dengan tanda tangan di atasnya.
        let berkasTtd = null;
        const pratinjau = () => {
            const alamat = id('perusahaan').selectedOptions[0].dataset.logo;
            const ttd = berkasTtd ?? (id('hapus-ttd')?.checked ? null : id('cap-ttd').dataset.simpan);
            const pasang = (gambar, sumber, tampil) => {
                gambar.hidden = !tampil;
                if (tampil) {
                    gambar.src = sumber;
                }
            };
            pasang(id('logo'), alamat, alamat);
            pasang(id('cap-logo'), alamat, alamat && id('stempel').checked);
            pasang(id('cap-ttd'), ttd, ttd);
            id('cap').hidden = id('cap-logo').hidden && id('cap-ttd').hidden;
        };
        [id('perusahaan'), id('stempel'), id('hapus-ttd')].forEach((x) => x?.addEventListener('change', pratinjau));
        id('tanda_tangan').addEventListener('change', (e) => {
            if (berkasTtd) {
                URL.revokeObjectURL(berkasTtd);
            }
            berkasTtd = e.target.files[0] ? URL.createObjectURL(e.target.files[0]) : null;
            pratinjau();
        });
        pratinjau();
    }
})();
