// Grafik, tabel, dan spanduk di dashboard.
(() => {
    const id = (nama) => document.getElementById(nama);
    const kata = JSON.parse(id('kata').textContent);
    const k = (teks) => kata[teks] ?? teks;
    const angka = (n) => n.toLocaleString(document.documentElement.lang, { maximumFractionDigits: 2 });
    const aman = (teks) => String(teks).replace(/[&<>"]/g, (h) => `&#${h.charCodeAt(0)};`);

    // ---------- Keterangan yang mengikuti kursor ----------
    const tip = document.createElement('div');
    tip.className = 'tip';
    tip.hidden = true;
    document.body.append(tip);

    const tampilTip = (html, x, y) => {
        tip.innerHTML = html;
        tip.hidden = false;
        tip.style.left = `${Math.max(8, Math.min(x + 14, innerWidth - tip.offsetWidth - 8))}px`;
        tip.style.top = `${y - tip.offsetHeight - 14 > 8 ? y - tip.offsetHeight - 14 : y + 18}px`;
    };
    document.addEventListener('pointermove', (event) => {
        const benda = event.target.closest?.('[data-tip]');
        if (benda) {
            tampilTip(aman(benda.dataset.tip), event.clientX, event.clientY);
        } else if (!event.target.closest?.('.grafik svg')) {
            tip.hidden = true;
        }
    });
    addEventListener('scroll', () => { tip.hidden = true; }, { capture: true, passive: true });

    // ---------- Grafik ----------
    const batasAtas = (terbesar) => {
        const pangkat = 10 ** Math.floor(Math.log10(terbesar || 1));
        return [1, 1.5, 2, 3, 4, 5, 8, 10].map((k) => k * pangkat).find((n) => n >= terbesar);
    };

    // Jam tanpa data memutus garis, bukan dianggap nol.
    const jalurGaris = (nilai, x, y) => nilai.map((n, i) => (n === null ? '' : `${i && nilai[i - 1] !== null ? 'L' : 'M'}${x(i)} ${y(n)}`)).join('');

    const gambar = (wadah) => {
        const jenis = wadah.dataset.grafik;
        const kotak = wadah.querySelector('.grafik');
        const semua = JSON.parse(wadah.dataset.isi);
        const data = wadah.dataset.pilih ? semua[id(wadah.dataset.pilih).value] : semua;
        const satuan = wadah.dataset.satuan;
        const seri = [['lalu', data.lalu], ['kini', data.kini]].filter(([, n]) => n);
        const ada = seri.flatMap(([, n]) => n).filter((n) => n !== null);
        const L = kotak.clientWidth;
        const T = kotak.clientHeight;

        if (!ada.length) {
            kotak.innerHTML = jenis.startsWith('mini') ? '' : `<p class="kosong">${k('Belum ada data.')}</p>`;
            return;
        }

        const besar = jenis === 'garis';
        const batang = jenis === 'batang';
        const tepi = besar ? { kiri: 44, kanan: 12, atas: 12, bawah: 28 } : batang ? { kiri: 4, kanan: 4, atas: 24, bawah: 46 } : { kiri: 3, kanan: 3, atas: 4, bawah: 4 };
        const banyak = data.label.length;
        const lebar = L - tepi.kiri - tepi.kanan;
        const tinggi = T - tepi.atas - tepi.bawah;
        // Uptime berkisar di dekat 100%, jadi skalanya mengikuti nilai terendah.
        const bawah = jenis === 'mini-garis' ? Math.max(0, Math.min(...ada) - 1) : 0;
        const atas = jenis === 'mini-garis' ? 100 : batasAtas(Math.max(...ada));
        const y = (n) => +(tepi.atas + tinggi - ((n - bawah) / (atas - bawah || 1)) * tinggi).toFixed(1);
        let x;
        let isi = '';

        if (jenis.includes('garis')) {
            x = (i) => +(tepi.kiri + (i / (banyak - 1)) * lebar).toFixed(1);
            if (besar) {
                const tiap = Math.ceil(banyak / Math.max(2, Math.floor(lebar / (data.label[0].length * 12 + 24))));
                data.label.forEach((label, i) => {
                    isi += `<path class="kisi" d="M${x(i)} ${tepi.atas}V${tepi.atas + tinggi}"/>`;
                    if ((banyak - 1 - i) % tiap === 0) {
                        isi += `<text x="${x(i)}" y="${T - 8}" text-anchor="${i === banyak - 1 ? 'end' : i ? 'middle' : 'start'}">${label}</text>`;
                    }
                });
                [0, 0.5, 1].forEach((b) => { isi += `<text x="${tepi.kiri - 10}" y="${y(atas * b) + 4}" text-anchor="end">${angka(atas * b)}</text>`; });
            }
            seri.forEach(([nama, nilai]) => {
                isi += `<path class="garis garis-${nama}" d="${jalurGaris(nilai, x, y)}"/>`;
                // Titik yang diapit jam tanpa data tidak punya garis, jadi digambar sendiri.
                nilai.forEach((n, i) => {
                    if (n !== null && (nilai[i - 1] ?? null) === null && (nilai[i + 1] ?? null) === null) {
                        isi += `<circle class="titik-${nama}" cx="${x(i)}" cy="${y(n)}" r="3"/>`;
                    }
                });
            });
            isi += `<g class="sorot" hidden><path class="sorot-garis" d="M0 ${tepi.atas}V${tepi.atas + tinggi}"/>${seri.map(([nama]) => `<circle class="titik-${nama}" r="4.5"/>`).join('')}</g>`;
        } else {
            const petak = lebar / banyak;
            const tebal = batang ? Math.min(28, petak * 0.6) : Math.max(1.5, petak / seri.length - 2);
            x = (i) => tepi.kiri + petak * (i + 0.5);
            seri.forEach(([nama, nilai], s) => nilai.forEach((n, i) => {
                if (n === null) {
                    return;
                }
                const kiri = batang ? x(i) - tebal / 2 : tepi.kiri + petak * i + s * (tebal + 1.5);
                const r = Math.min(batang ? 4 : 1, tebal / 2);
                const puncak = Math.min(y(n), tepi.atas + tinggi - r);
                isi += `<path class="batang-${nama}" d="M${kiri} ${tepi.atas + tinggi}V${puncak + r}q0 ${-r} ${r} ${-r}h${tebal - 2 * r}q${r} 0 ${r} ${r}V${tepi.atas + tinggi}Z"/>`;
                if (batang) {
                    const muat = Math.max(4, Math.floor(petak / 7));
                    const label = data.label[i].length > muat ? `${data.label[i].slice(0, muat - 1)}…` : data.label[i];
                    isi += `<text class="nilai-batang" x="${x(i)}" y="${puncak - 8}" text-anchor="middle">${angka(Math.round(n * 10) / 10)}</text><text x="${x(i)}" y="${T - 26}" text-anchor="middle">${aman(label)}</text>`;
                }
            }));
            if (batang) {
                isi += `<path class="kisi" d="M${tepi.kiri} ${tepi.atas + tinggi}H${L - tepi.kanan}"/>`;
            }
        }

        const terakhir = data.kini.filter((n) => n !== null).at(-1);
        const ringkas = `${wadah.dataset.nama}: ${k('terendah')} ${angka(Math.min(...ada))}${satuan}, ${k('tertinggi')} ${angka(Math.max(...ada))}${satuan}${terakhir === undefined || batang ? '' : `, ${k('terbaru')} ${angka(terakhir)}${satuan}`}`;
        kotak.innerHTML = `<svg width="${L}" height="${T}" role="img" aria-label="${aman(ringkas)}">${isi}</svg>`;

        const svg = kotak.firstChild;
        const sorot = svg.querySelector('.sorot');
        svg.addEventListener('pointermove', (event) => {
            const posisi = event.clientX - svg.getBoundingClientRect().left - tepi.kiri;
            const i = Math.max(0, Math.min(banyak - 1, jenis.includes('garis') ? Math.round(posisi / (lebar / (banyak - 1))) : Math.floor(posisi / (lebar / banyak))));
            const sebutan = { kini: seri.length > 1 ? k('Periode ini') : wadah.dataset.nama, lalu: k('Sebelumnya') };
            const baris = [...seri].reverse().map(([nama, nilai]) => `<span><i class="warna-${nama}"></i>${sebutan[nama]} <b>${nilai[i] === null ? k('tidak ada data') : angka(nilai[i]) + satuan}</b></span>`);
            tampilTip(`<strong>${aman(data.label[i])}</strong>${baris.join('')}`, event.clientX, event.clientY);
            if (sorot) {
                sorot.removeAttribute('hidden');
                sorot.querySelector('path').setAttribute('transform', `translate(${x(i)} 0)`);
                sorot.querySelectorAll('circle').forEach((c, s) => {
                    const n = seri[s][1][i];
                    c.setAttribute('cx', x(i));
                    c.setAttribute('cy', n === null ? -20 : y(n));
                });
            }
        });
        svg.addEventListener('pointerleave', () => {
            tip.hidden = true;
            sorot?.setAttribute('hidden', '');
        });
    };
    const gambarSemua = () => document.querySelectorAll('[data-grafik]').forEach(gambar);

    // ---------- Tabel ----------
    const PER_HALAMAN = 6;
    let halaman = 0;
    let tampilSemua = false;

    const aturTabel = () => {
        const baris = [...document.querySelectorAll('#tabel tbody tr')];
        if (!baris.length) {
            return;
        }
        const teks = id('saring').value.trim().toLowerCase();
        const cocok = baris.filter((b) => b.dataset.cari.includes(teks));
        const ukuran = tampilSemua ? Math.max(1, cocok.length) : PER_HALAMAN;
        halaman = Math.max(0, Math.min(halaman, Math.ceil(cocok.length / ukuran) - 1));
        const mulai = halaman * ukuran;
        const tampak = cocok.slice(mulai, mulai + ukuran);

        baris.forEach((b) => { b.hidden = !tampak.includes(b); });
        id('saring-kosong').hidden = cocok.length > 0;
        id('tabel-info').textContent = cocok.length ? `${k('Menampilkan')} ${mulai + 1}-${mulai + tampak.length} ${k('dari')} ${cocok.length} ${k('gangguan')}` : '';
        const tabel = id('tabel');
        tabel.querySelector('[data-halaman="-1"]').disabled = halaman === 0;
        tabel.querySelector('[data-halaman="1"]').disabled = mulai + ukuran >= cocok.length;
        const semua = tabel.querySelector('[data-semua]');
        semua.hidden = cocok.length <= PER_HALAMAN;
        semua.textContent = k(tampilSemua ? 'Tampilkan per halaman' : 'Tampilkan semua');
    };

    document.addEventListener('click', (event) => {
        const tombol = event.target.closest('[data-halaman], [data-semua]');
        if (!tombol) {
            return;
        }
        if (tombol.dataset.halaman) {
            halaman += Number(tombol.dataset.halaman);
        } else {
            tampilSemua = !tampilSemua;
            halaman = 0;
        }
        aturTabel();
    });
    id('saring')?.addEventListener('input', () => {
        halaman = 0;
        aturTabel();
    });

    // ---------- Aktivitas ----------
    const saringAktivitas = () => {
        const jenis = id('jenis-aktivitas')?.value;
        document.querySelectorAll('.aktivitas li').forEach((b) => { b.hidden = Boolean(jenis) && b.dataset.jenis !== jenis; });
    };
    id('jenis-aktivitas')?.addEventListener('change', saringAktivitas);
    id('periode')?.addEventListener('change', () => gambar(id('grafik-trafik')));

    // ---------- Spanduk ----------
    const spanduk = id('spanduk');
    if (spanduk) {
        const isi = spanduk.querySelector('.spanduk-isi');
        const titik = spanduk.querySelector('.spanduk-titik');
        const lembar = [...isi.children];
        let kini = 0;
        titik.innerHTML = '<i></i>'.repeat(lembar.length);
        const tunjuk = (i) => {
            kini = (i + lembar.length) % lembar.length;
            isi.style.transform = `translateX(${-100 * kini}%)`;
            lembar.forEach((l, n) => { l.inert = n !== kini; }); // yang tidak terlihat tidak bisa difokus
            [...titik.children].forEach((t, n) => t.classList.toggle('aktif', n === kini));
        };
        spanduk.querySelectorAll('[data-geser]').forEach((t) => t.addEventListener('click', () => tunjuk(kini + Number(t.dataset.geser))));
        let awalX = null;
        spanduk.addEventListener('pointerdown', (event) => { awalX = event.pointerType === 'touch' ? event.clientX : null; });
        spanduk.addEventListener('pointerup', (event) => {
            if (awalX !== null && Math.abs(event.clientX - awalX) > 50) {
                tunjuk(kini + (event.clientX < awalX ? 1 : -1));
            }
            awalX = null;
        });
        tunjuk(0);
    }

    if (document.querySelector('.dasbor')) {
        gambarSemua();
        aturTabel();
        saringAktivitas();
        // Digambar ulang saat lebar berubah, termasuk ketika sidebar ditutup.
        let jeda;
        new ResizeObserver(() => {
            clearTimeout(jeda);
            jeda = setTimeout(gambarSemua, 60);
        }).observe(document.querySelector('.dasbor'));
    }
})();
