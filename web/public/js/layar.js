// Screen / Network Wallboard: banyak grafik traffic dalam satu layar. Interface diambil per device, tidak pernah semuanya sekaligus.
(() => {
    const D = JSON.parse(document.getElementById('data-layar').textContent);
    const { id, kata, aman, ikon, lokal, simpanan, ambil, bps, info } = window.Trafik(D);
    const G = window.NmsGrafik;
    const KAPASITAS = { '1x1': 1, '2x2': 4, '2x3': 6, '3x3': 9, '4x4': 16 };
    const LEBAR = { '5m': 300, '10m': 600 }; // rentang yang diisi per detik: lebar jendela (detik)
    const [KUNCI, KUNCI_RENTANG, KUNCI_DEVICE] = ['layar.layout', 'layar.rentang', 'layar.device'];
    const [grid, layout, rentang] = ['grid', 'layout', 'rentang'].map(id);

    const perangkat = new Map(D.device.map(([n, nama, ip]) => [n, { nama, ip }]));
    const antarmuka = new Map(); // id -> { device, nama, alias, ifIndex, status }
    const perDevice = new Map(); // device -> [id interface]
    const grafik = new Map(); // id -> { chart, kartu }, urut sesuai tampilan
    let tertunda = []; // id dari layout tersimpan yang belum berhasil dimuat

    const maks = () => KAPASITAS[layout.value];
    const ids = () => [...grafik.keys()];
    const label = (i) => i.nama + (i.alias ? ` (${i.alias})` : '');
    const tulisStatus = (teks) => { id('diperbarui').textContent = teks; };

    const ambilInterface = async (pilihan) => {
        const isi = await ambil(`${D.alamat.interface}?${new URLSearchParams(pilihan)}`);
        return isi.map(([n, device, nama, alias, ifIndex, status]) => {
            antarmuka.set(n, { device, nama, alias, ifIndex, status });
            return n;
        });
    };

    // ====== PILIHAN DENGAN PENCARIAN ======
    const TAMPIL = 200; // baris yang digambar; ribuan sekaligus membuat browser tersendat
    /** o.isi() = [[nilai, teks]], o.tanda(nilai) = diberi centang, o.ganti(nilai) */
    const buatPilihan = (wadah, o) => {
        const [tombol, panel] = [wadah.querySelector('button'), wadah.querySelector('div')];
        const [input, daftar, sisa] = panel.children;
        let [nilai, fokus, cocok] = [null, 0, []];

        const tandai = (teks, q) => {
            const k = q ? teks.toLowerCase().indexOf(q) : -1;
            return k < 0 ? aman(teks) : `${aman(teks.slice(0, k))}<mark>${aman(teks.slice(k, k + q.length))}</mark>${aman(teks.slice(k + q.length))}`;
        };
        const sorot = (n) => {
            fokus = Math.max(0, Math.min(daftar.childElementCount - 1, n));
            [...daftar.children].forEach((x, k) => x.classList.toggle('is-fokus', k === fokus));
            const x = cocok.length ? daftar.children[fokus] : null;
            x?.scrollIntoView({ block: 'nearest' });
            input.setAttribute('aria-activedescendant', x?.id ?? '');
        };
        const saring = () => {
            const q = input.value.trim().toLowerCase();
            const semua = o.isi().filter(([, teks]) => teks.toLowerCase().includes(q));
            cocok = semua.slice(0, TAMPIL);
            daftar.innerHTML = cocok.map(([v, teks], k) => `<div role="option" id="${wadah.id}-${k}" aria-selected="${v === nilai}">${tandai(teks, q)}${o.tanda?.(v) ? ' ✓' : ''}</div>`).join('');
            sisa.hidden = semua.length > 0 && semua.length <= TAMPIL;
            sisa.textContent = semua.length ? kata(':n lainnya, ketik untuk mempersempit', { n: semua.length - TAMPIL }) : kata('Tidak ditemukan');
            sorot(q ? 0 : cocok.findIndex(([v]) => v === nilai));
        };
        const tutup = (fokusTombol) => {
            panel.hidden = true;
            tombol.setAttribute('aria-expanded', false);
            if (fokusTombol) {
                tombol.focus();
            }
        };
        const ambilBaris = (k) => {
            if (!cocok[k]) {
                return;
            }
            tutup(true);
            if (cocok[k][0] !== nilai) {
                atur(cocok[k][0]);
                o.ganti?.(nilai);
            }
        };
        const atur = (v) => {
            nilai = v;
            tombol.textContent = o.isi().find(([x]) => x === v)?.[1] ?? '';
            tombol.disabled = false;
        };

        tombol.addEventListener('click', () => {
            if (o.klik?.()) {
                return;
            }
            if (!panel.hidden) {
                tutup();
                return;
            }
            panel.hidden = false;
            tombol.setAttribute('aria-expanded', true);
            input.value = '';
            saring();
            input.focus();
        });
        input.addEventListener('input', saring);
        input.addEventListener('keydown', (e) => {
            const gerak = { ArrowDown: 1, ArrowUp: -1 }[e.key];
            if (gerak) {
                e.preventDefault();
                sorot(fokus + gerak);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                ambilBaris(fokus);
            } else if (e.key === 'Escape') {
                e.stopPropagation();
                tutup(true);
            }
        });
        daftar.addEventListener('click', (e) => ambilBaris([...daftar.children].indexOf(e.target.closest('[role="option"]'))));
        wadah.addEventListener('focusout', (e) => !wadah.contains(e.relatedTarget) && document.hasFocus() && tutup());
        panel.addEventListener('mousedown', (e) => e.target !== input && e.preventDefault()); // fokus tetap di kotak pencarian

        return {
            nilai: () => nilai,
            atur,
            /** Tidak ada yang bisa dipilih: teks keterangan di tombol. bisaKlik = tombol untuk mencoba lagi. */
            teks: (isi, bisaKlik = false) => {
                nilai = null;
                tombol.textContent = isi;
                tombol.disabled = !bisaKlik;
                tutup();
            },
        };
    };

    let gagalMuat = false;
    const pilihDevice = buatPilihan(id('pilih-device'), {
        isi: () => D.device.map(([n, nama, ip]) => [n, `${nama} (${ip})`]),
        ganti: (n) => {
            simpanan('localStorage', KUNCI_DEVICE, n);
            muatDevice();
        },
    });
    const pilihInterface = buatPilihan(id('pilih-interface'), {
        isi: () => (perDevice.get(pilihDevice.nilai()) ?? []).map((n) => [n, label(antarmuka.get(n))]),
        tanda: (n) => grafik.has(n),
        klik: () => gagalMuat && (muatDevice(), true),
    });

    /** Daftar interface device terpilih; sekali per device selama halaman terbuka. */
    async function muatDevice() {
        const d = pilihDevice.nilai();
        gagalMuat = false;
        if (!perDevice.has(d)) {
            pilihInterface.teks(kata('Memuat interface...'));
            try {
                perDevice.set(d, await ambilInterface({ device: d }));
            } catch {
                if (d === pilihDevice.nilai()) {
                    gagalMuat = true;
                    pilihInterface.teks(kata('Gagal dimuat, klik untuk mencoba lagi'), true);
                }
                return;
            }
        }
        if (d === pilihDevice.nilai()) {
            const [pertama] = perDevice.get(d);
            if (pertama) {
                pilihInterface.atur(pertama);
            } else {
                pilihInterface.teks(kata('Belum ada interface'));
            }
        }
    }

    // ====== KARTU GRAFIK ======
    const tampilKosong = () => {
        if (!grafik.size) {
            grid.innerHTML = `<p class="sw-kosong">${kata('Belum ada grafik. Pilih perangkat dan interface, lalu klik Add Graph.')}</p>`;
            tulisStatus(kata('Menunggu data...'));
        }
    };
    const tulisLencana = (kartu, s) => {
        const x = kartu.querySelector('.sw-st');
        x.textContent = s;
        x.className = `sw-st${{ Up: ' is-up', Down: ' is-down' }[s] ?? ''}`;
    };
    const isiKartu = (n, perDetik, judul, rx, tx, down, kosong) => {
        const g = grafik.get(n);
        if (!g) {
            return;
        }
        G.modeDetik(g.chart, perDetik);
        G.isi(g.chart, judul, [rx, tx], down);
        const p = g.kartu.querySelector('.sw-grafik p');
        p.hidden = [...rx, ...down].some((v) => v !== null);
        p.textContent = kosong;
    };
    const hapus = (n) => {
        const g = grafik.get(n);
        g.chart.destroy();
        g.kartu.remove();
        grafik.delete(n);
        tampilKosong();
    };
    const tambah = (n) => {
        const i = antarmuka.get(n);
        if (!i || grafik.has(n) || grafik.size >= maks()) {
            return;
        }
        const d = perangkat.get(i.device) ?? { nama: '-', ip: '-' };
        const kartu = document.createElement('section');
        kartu.className = 'sw-kartu';
        kartu.setAttribute('aria-label', `${d.nama} / ${label(i)}`);
        kartu.innerHTML = `<header><div><strong>${aman(`${d.nama} / ${label(i)}`)}</strong><small>${aman(d.ip)} · ifIndex ${i.ifIndex} · <span class="sw-st"></span></small></div>
            <button type="button" title="${kata('Hapus')}">${ikon('silang')} Remove</button></header>
            <div class="sw-grafik"><canvas role="img" aria-label="${aman(`${d.nama} / ${label(i)}`)}"></canvas><p>${kata('Memuat data...')}</p></div>`;
        tulisLencana(kartu, i.status);
        kartu.querySelector('button').addEventListener('click', () => hapus(n));
        grid.querySelector('.sw-kosong')?.remove();
        grid.append(kartu);
        grafik.set(n, {
            kartu,
            chart: G.buat(kartu.querySelector('canvas'), [], [
                { label: 'RX / Download', borderColor: G.WARNA.rx },
                { label: 'TX / Upload', borderColor: G.WARNA.tx },
            ], bps, { maks: 1000, satuan: 'bps', total: true }),
        });
    };

    // ====== 5 & 10 MENIT PER DETIK: satu permintaan untuk semua grafik ======
    const detik = (() => {
        const JENDELA = 600;
        const LAMA = lokal ? 0 : 9; // lewat internet: satu permintaan per 10 detik, supaya kuota ngrok tidak cepat habis
        const jam = (s) => new Date(s * 1000 + 7 * 3600 * 1000).toISOString().slice(11, 19); // selalu WIB
        const simpan = new Map(); // id -> { titik: Map(detik -> [rx, tx]), akhir }
        let [jalan, versi, timer, batal, gagal, terakhir] = [false, 0, null, null, 0, null];

        const jadwalkan = (ms) => {
            clearTimeout(timer);
            if (jalan) {
                timer = setTimeout(minta, ms);
            }
        };
        const gambar = () => {
            const ujung = Math.floor(terakhir.sekarang / 1000);
            const waktu = Array.from({ length: LEBAR[rentang.value] }, (_, k) => ujung - LEBAR[rentang.value] + 1 + k);
            const judul = waktu.map(jam);
            ids().forEach((n) => {
                const d = simpan.get(n);
                if (!d) {
                    return; // baru ditambahkan, ikut putaran berikutnya
                }
                d.titik.forEach((_, s) => s <= ujung - JENDELA && d.titik.delete(s));
                const [rx, tx] = [0, 1].map((k) => waktu.map((s) => d.titik.get(s)?.[k] ?? null));
                isiKartu(n, true, judul, rx, tx, rx.map((v) => (v === null ? null : 0)), terakhir.pesan[n] ?? kata('Menunggu sampel per detik...'));
            });
            tulisStatus(kata('Diperbarui: :t (tiap detik)', { t: jam(ujung) }));
        };
        async function minta() {
            if (!jalan || document.hidden) {
                return; // tab tidak terlihat: berhenti, dilanjutkan saat dibuka lagi
            }
            const minta_ = ids();
            if (!minta_.length) {
                jadwalkan(1000);
                return;
            }
            const [v, mulai, kontrol] = [versi, performance.now(), new AbortController()];
            batal = kontrol;
            // Grafik yang belum punya titik tidak menunggu 9 detik dulu.
            const lama = minta_.every((n) => simpan.has(n)) ? LAMA : 0;
            const habis = setTimeout(() => kontrol.abort(), 15000 + lama * 1000);
            try {
                const isi = new URLSearchParams({ ids: minta_, sejak: minta_.map((n) => simpan.get(n)?.akhir ?? 0), lama });
                const r = await fetch(`${D.alamat.detik}?${isi}`, { signal: kontrol.signal, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                if (!r.ok) {
                    throw new Error(r.status);
                }
                const x = await r.json();
                if (v !== versi) {
                    return;
                }
                gagal = 0;
                minta_.forEach((n) => {
                    const d = simpan.get(n) ?? { titik: new Map(), akhir: 0 };
                    (x.traffic[n] ?? []).forEach(([t, rx, tx]) => {
                        d.titik.set(Math.floor(t / 1000), [rx, tx]);
                        d.akhir = Math.max(d.akhir, t);
                    });
                    simpan.set(n, d);
                });
                simpan.forEach((_, n) => grafik.has(n) || simpan.delete(n));
                terakhir = x;
                gambar();
            } catch {
                if (v !== versi) {
                    return;
                }
                if (++gagal >= 2) {
                    tulisStatus(kata('Data per detik belum bisa diambil, mencoba lagi...'));
                }
            } finally {
                clearTimeout(habis);
                if (v === versi) {
                    batal = null;
                }
            }
            jadwalkan(gagal ? Math.min(10000, 1000 * (gagal + 1)) : Math.max(50, 1000 - (performance.now() - mulai)));
        }
        document.addEventListener('visibilitychange', () => jalan && !document.hidden && !batal && jadwalkan(0));

        return {
            nyala() {
                if (jalan) {
                    if (terakhir) {
                        gambar(); // 5 <-> 10 Menit: data yang sudah terkumpul dipakai lagi
                    }
                    return;
                }
                jalan = true;
                jadwalkan(0);
            },
            mati() {
                jalan = false;
                versi++;
                clearTimeout(timer);
                batal?.abort();
                [batal, gagal, terakhir] = [null, 0, null];
                simpan.clear();
            },
        };
    })();

    // ====== RENTANG DARI RIWAYAT & STATUS ======
    let nomor = 0;
    async function muat() {
        if (!grafik.size) {
            return;
        }
        const [n, perDetik] = [++nomor, Boolean(LEBAR[rentang.value])];
        try {
            const r = await ambil(`${D.alamat.data}?${new URLSearchParams({ ids: ids(), rentang: rentang.value })}`);
            if (n !== nomor) {
                return; // sudah ada permintaan yang lebih baru
            }
            grafik.forEach((g, k) => {
                const d = r.grafik[k];
                tulisLencana(g.kartu, d?.status ?? 'Unknown');
                if (!perDetik) {
                    isiKartu(k, false, d?.label ?? [], d?.rx ?? [], d?.tx ?? [], d?.down ?? [], kata('Belum ada data traffic pada rentang ini.'));
                }
            });
            if (!perDetik) {
                tulisStatus(kata('Diperbarui: :t', { t: r.jam }));
            }
        } catch {
            if (n === nomor && !perDetik) {
                tulisStatus(kata('Gagal memperbarui data'));
            }
        }
    }
    const aturRentang = () => {
        if (LEBAR[rentang.value]) {
            detik.nyala();
        } else {
            detik.mati();
        }
        muat();
    };
    const terapkanLayout = () => {
        const [baris, kolom] = layout.value.split('x');
        grid.style.setProperty('--sw-baris', baris);
        grid.style.setProperty('--sw-kolom', kolom);
    };

    /** Grafik dari layout tersimpan. Gagal (mis. server belum siap) = dicoba lagi, layout tersimpannya tidak hilang. */
    const muatTersimpan = async () => {
        if (!tertunda.length) {
            return;
        }
        const minta = tertunda;
        try {
            await ambilInterface({ ids: minta });
            if (tertunda !== minta) {
                return; // sudah di-reset
            }
            tertunda = [];
            minta.forEach(tambah);
            tampilKosong();
            muat();
        } catch {
            if (tertunda === minta) {
                tulisStatus(kata('Layout tersimpan belum bisa dimuat, mencoba lagi...'));
                setTimeout(muatTersimpan, 5000);
            }
        }
    };

    // ====== TOMBOL ======
    let tunda = null;
    id('tambah').addEventListener('click', () => {
        const n = pilihInterface.nilai();
        if (!n) {
            info(kata('Pilih interface'), kata('Pilih device lalu interface terlebih dahulu.'));
        } else if (grafik.has(n)) {
            info(kata('Sudah ada'), kata('Interface ini sudah ditampilkan.'));
        } else if (grafik.size >= maks()) {
            info(kata('Layout penuh'), kata('Layout ini maksimal :n grafik.', { n: maks() }));
        } else {
            tambah(n);
            clearTimeout(tunda);
            tunda = setTimeout(muat, 400); // beberapa grafik ditambah berurutan: cukup sekali ambil data
        }
    });
    id('simpan').addEventListener('click', () => {
        const isi = JSON.stringify({ layout: layout.value, rentang: rentang.value, ids: [...ids(), ...tertunda] });
        simpanan('localStorage', KUNCI, isi);
        if (simpanan('localStorage', KUNCI) === isi) {
            info(kata('Tersimpan'), kata('Layout Screen berhasil disimpan di browser ini.'));
        } else {
            info(kata('Gagal'), kata('Browser tidak mengizinkan penyimpanan layout.'));
        }
    });
    id('reset').addEventListener('click', () => {
        tertunda = [];
        ids().forEach(hapus);
        [KUNCI, KUNCI_RENTANG].forEach((k) => simpanan('localStorage', k, ''));
        [layout.value, rentang.value] = ['2x2', '1h'];
        terapkanLayout();
        aturRentang();
        tampilKosong();
    });
    layout.addEventListener('change', () => {
        terapkanLayout();
        ids().slice(maks()).forEach(hapus); // layout lebih kecil: kelebihannya dilepas dari belakang
    });
    rentang.addEventListener('change', () => {
        simpanan('localStorage', KUNCI_RENTANG, rentang.value);
        aturRentang();
    });

    // Fullscreen: hanya grafik, tingginya dibagi rata sesuai layout.
    const [halaman, penuh] = [id('layar'), id('penuh')];
    penuh.hidden = !halaman.requestFullscreen;
    penuh.addEventListener('click', () => {
        halaman.requestFullscreen().catch(() => info(kata('Gagal'), kata('Browser tidak dapat mengaktifkan fullscreen.')));
    });

    // ====== AWAL ======
    let tersimpan = null;
    try {
        tersimpan = JSON.parse(simpanan('localStorage', KUNCI) || 'null');
    } catch {
        // isi simpanan rusak: mulai dari kosong
    }
    if (KAPASITAS[tersimpan?.layout]) {
        layout.value = tersimpan.layout;
    }
    const ingat = simpanan('localStorage', KUNCI_RENTANG) || tersimpan?.rentang;
    if ([...rentang.options].some((o) => o.value === ingat)) {
        rentang.value = ingat;
    }
    if (Array.isArray(tersimpan?.ids)) {
        tertunda = tersimpan.ids.filter(Number.isInteger).slice(0, maks());
    }
    // Device dari halaman sebelumnya (navbar), lalu yang terakhir dipilih di sini.
    const calon = [new URLSearchParams(location.search).get('device'), simpanan('localStorage', KUNCI_DEVICE)].map(Number);
    pilihDevice.atur(calon.find((n) => perangkat.has(n)) ?? D.device[0][0]);
    terapkanLayout();
    tampilKosong();
    muatDevice();
    muatTersimpan();
    aturRentang();
    setInterval(muat, 60000); // tetap jalan di fullscreen layar NOC
})();
