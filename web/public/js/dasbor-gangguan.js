// Dashboard: tabel Gangguan pelanggan (saring segmen & bulan, cari, halaman) dan grafik Penyebab gangguan
// yang mengikuti segmen & bulan terpilih. Fiturnya sama dengan kartu RFO di dev.jwi.id/dashboard-manager.
(() => {
    const kotak = document.getElementById('dg');
    const sebab = document.getElementById('dg-sebab');
    const { kata } = JSON.parse(document.getElementById('data-dasbor-gangguan').textContent);
    const k = (teks, isi = {}) => Object.entries(isi).reduce((t, [n, v]) => t.replace(`:${n}`, v), kata[teks] ?? teks);
    const angka = (n, opsi) => n.toLocaleString(document.documentElement.lang, opsi);
    const pencari = (wadah) => (nama) => wadah.querySelector(`[data-dg="${nama}"]`);

    // ---------- Penyebab gangguan ----------
    const gambarSebab = (() => {
        const PER_HALAMAN = 6;
        // Empat warna pertama mengikuti warna utama tema (.tingkat-0..3); diulang bila penyebabnya lebih banyak.
        const WARNA = ['', '', '', '', '#8b7bea', '#4fb3bf', '#5fbf8f', '#e0a84e', '#d97b8f', '#94a3b8'];
        const el = pencari(sebab);
        const svg = sebab.querySelector('.donat svg');
        const daftar = sebab.querySelector('.daftar-kelompok');
        let baris = [];
        let halaman = 0;

        const tampil = () => {
            const dari = halaman * PER_HALAMAN;
            const sampai = Math.min(dari + PER_HALAMAN, baris.length);
            // Tinggi dikunci supaya kartu tidak naik-turun di halaman terakhir.
            daftar.style.minHeight = halaman ? `${daftar.offsetHeight}px` : '';
            baris.forEach((li, i) => { li.hidden = i < dari || i >= sampai; });
            el('info').textContent = baris.length ? k(':a-:b dari :n penyebab', { a: dari + 1, b: sampai, n: baris.length }) : '';
            el('sebelum').disabled = halaman === 0;
            el('berikut').disabled = sampai >= baris.length;
        };

        const warnai = (benda, i) => {
            const n = i % WARNA.length;
            if (WARNA[n]) {
                benda.style.setProperty('--tingkat', WARNA[n]);
            }
            benda.setAttribute('class', `tingkat-${n}`);
        };

        const lingkaran = (atribut) => {
            const c = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
            Object.entries({ cx: 100, cy: 100, r: 92, ...atribut }).forEach(([nama, nilai]) => c.setAttribute(nama, nilai));
            svg.append(c);
            return c;
        };

        const pindah = (arah) => () => { halaman += arah; tampil(); };
        el('sebelum').addEventListener('click', pindah(-1));
        el('berikut').addEventListener('click', pindah(1));
        addEventListener('resize', () => { daftar.style.minHeight = ''; });

        // penyebab: satu isi per gangguan; ket: keterangan di bawah judul
        return (penyebab, ket) => {
            const hitung = new Map();
            penyebab.forEach((nama) => {
                const kunci = nama.toLowerCase(); // beda huruf besar/kecil = penyebab yang sama
                const h = hitung.get(kunci) ?? { nama, jumlah: 0 };
                h.jumlah += 1;
                hitung.set(kunci, h);
            });
            const urut = [...hitung.values()].sort((a, b) => b.jumlah - a.jumlah);

            svg.replaceChildren();
            lingkaran({ class: 'donat-dasar' });
            let mulai = 0;
            baris = urut.map(({ nama, jumlah }, i) => {
                const persen = (jumlah / penyebab.length) * 100;
                const celah = urut.length > 1 ? Math.min(1, persen / 3) : 0;
                const potongan = lingkaran({ pathLength: 100, 'stroke-dasharray': `${persen - celah} 100`, 'stroke-dashoffset': -mulai });
                warnai(potongan, i);
                potongan.dataset.tip = `${nama}: ${k(':n kali', { n: angka(jumlah) })}`;
                mulai += persen;

                const li = document.createElement('li');
                li.innerHTML = '<i></i><span></span><strong></strong><span class="lencana"></span>';
                warnai(li.children[0], i);
                li.children[1].textContent = nama;
                li.children[2].textContent = `${angka(persen, { minimumFractionDigits: 1, maximumFractionDigits: 1 })}%`;
                li.children[3].textContent = k(':n kali', { n: angka(jumlah) });
                return li;
            });
            daftar.replaceChildren(...baris);
            el('total').textContent = angka(penyebab.length);
            el('ket').textContent = ket;
            el('kosong').hidden = baris.length > 0;
            halaman = 0;
            tampil();
        };
    })();

    // ---------- Tabel ----------
    const el = pencari(kotak);
    const [segmen, bulan, batas, cari] = ['segmen', 'bulan', 'batas', 'cari'].map(el);
    const baris = [...kotak.querySelectorAll('tbody tr')].map((tr) => ({ tr, teks: tr.textContent.replace(/\s+/g, ' ').toLowerCase() }));
    let halaman = 0;
    let semua = false;

    const terpilih = ({ tr }) => (!segmen.value || tr.dataset.segmen === segmen.value) && (!bulan.value || tr.dataset.bulan === bulan.value);

    const tampil = () => {
        const perHalaman = Number(batas.value);
        const teks = cari.value.trim().replace(/\s+/g, ' ').toLowerCase();
        const cocok = baris.filter((b) => terpilih(b) && b.teks.includes(teks));
        const akhir = Math.max(Math.ceil(cocok.length / perHalaman) - 1, 0);
        halaman = semua ? 0 : Math.min(halaman, akhir);
        const dari = halaman * perHalaman;
        const sampai = semua ? cocok.length : Math.min(dari + perHalaman, cocok.length);

        baris.forEach((b) => { b.tr.hidden = true; });
        cocok.slice(dari, sampai).forEach((b) => { b.tr.hidden = false; });
        el('kosong').hidden = cocok.length > 0;
        el('info').textContent = cocok.length ? k('Menampilkan :a-:b dari :n gangguan', { a: dari + 1, b: sampai, n: cocok.length }) : '';
        el('semua').hidden = cocok.length <= perHalaman;
        el('semua').textContent = k(semua ? 'Tampilkan per halaman' : 'Tampilkan semua');
        el('sebelum').disabled = semua || halaman === 0;
        el('berikut').disabled = semua || halaman >= akhir;
    };

    // Tabel dan grafik penyebab mengikuti segmen & bulan yang dipilih.
    const gantiPilihan = () => {
        halaman = 0;
        tampil();
        gambarSebab(
            baris.filter(terpilih).map(({ tr }) => tr.dataset.sebab),
            [bulan, ...(segmen.value ? [segmen] : [])].map((s) => s.selectedOptions[0].text).join(' · '),
        );
    };

    segmen.addEventListener('change', gantiPilihan);
    bulan.addEventListener('change', gantiPilihan);
    cari.addEventListener('input', () => { halaman = 0; tampil(); });
    batas.addEventListener('change', () => { semua = false; halaman = 0; tampil(); });
    el('semua').addEventListener('click', () => { semua = !semua; halaman = 0; tampil(); });
    el('sebelum').addEventListener('click', () => { halaman -= 1; tampil(); });
    el('berikut').addEventListener('click', () => { halaman += 1; tampil(); });
    gantiPilihan();
})();
