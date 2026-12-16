// Dipakai semua halaman Network Monitoring: status berkala, tabel device, ekspor, dan dialog hapus.
window.Pantau = (() => {
    const id = (nama) => document.getElementById(nama);
    const data = JSON.parse(id('data-pantau').textContent);
    const kata = (k, isi = {}) => Object.entries(isi).reduce((t, [a, b]) => t.replace(`:${a}`, () => b), data.kata[k] ?? k);
    const bahasa = document.documentElement.lang === 'en' ? 'en-US' : 'id-ID';
    const aman = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const ikon = (nama) => id(`ikon-${nama}`).innerHTML;
    const alamatDevice = (nomor, akhir = '') => data.alamat.device.replace(/0$/, nomor + akhir);

    // Lewat internet (ngrok) jumlah permintaan dibatasi, jadi lebih jarang daripada di komputer ini.
    const lokal = ['127.0.0.1', 'localhost'].includes(location.hostname);

    const ambil = async (alamat, pilihan = {}) => {
        const r = await fetch(alamat, {
            ...pilihan,
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('#dialog-hapus-device [name=_token]').value },
        });
        const isi = await r.json();
        if (!r.ok) {
            throw Object.assign(new Error(isi.message ?? r.status), { isi });
        }
        return isi;
    };

    const info = (judul, teks) => {
        id('judul-info').textContent = judul;
        id('teks-info').textContent = teks;
        id('dialog-info').showModal();
    };

    const LENCANA = { Up: 'baik', Down: 'bahaya', Unknown: 'waspada' };
    const lencana = (status) => `<span class="lencana${LENCANA[status] ? ` lencana-${LENCANA[status]}` : ''}">${aman(status)}</span>`;
    const IKON_GRUP = { Backbone: 'jaringan', Firewall: 'perisai', OLT: 'server', Router: 'bola', Server: 'database', Switch: 'server' };
    const ikonGrup = (grup) => ikon(IKON_GRUP[grup] ?? 'layar');

    document.querySelectorAll('[data-tutup]').forEach((t) => t.addEventListener('click', () => t.closest('dialog').close()));

    // ===== Navbar di dalam halaman: yang aktif selalu terlihat di layar kecil =====
    document.querySelectorAll('.nav-halaman').forEach((nav) => {
        const aktif = nav.querySelector('[aria-current]');
        if (aktif) {
            nav.scrollLeft = aktif.offsetLeft - (nav.clientWidth - aktif.offsetWidth) / 2;
        }
    });

    // ===== Status berkala =====
    const device = new Map((data.device ?? []).map((d) => [d.id, d]));
    const pendengar = [];
    const perbarui = (daftar) => {
        daftar.forEach((d) => device.has(d.id) && Object.assign(device.get(d.id), d));
        pendengar.forEach((f) => f(daftar));
    };
    const jam = () => new Date().toLocaleTimeString(bahasa);
    let sibuk = false;
    const cek = async () => {
        if (sibuk || document.hidden) {
            return;
        }
        sibuk = true;
        try {
            perbarui((await ambil(data.alamat.status)).device);
            document.querySelectorAll('[data-dicek]').forEach((e) => { e.textContent = `${kata('Terakhir dicek')} ${jam()}.`; });
        } catch { /* dicoba lagi di putaran berikutnya */ } finally {
            sibuk = false;
        }
    };
    const mulaiCek = () => {
        cek();
        setInterval(cek, lokal ? 15000 : 60000);
        document.addEventListener('visibilitychange', cek);
    };

    // ===== Aksi satu device =====
    const tombolDevice = (d) => `<span class="aksi-baris">
        <a class="tombol" href="${alamatDevice(d.id)}" title="${kata('Detail')}" aria-label="${kata('Detail')} ${aman(d.hostname)}">${ikon('mata')}</a>
        ${d.bisaPoll ? `<button type="button" class="tombol" data-poll="${d.id}" title="${kata('Baca sekarang')}" aria-label="${kata('Baca sekarang')} ${aman(d.hostname)}">${ikon('segar')}</button>` : ''}
        <a class="tombol" href="${alamatDevice(d.id, '/ubah')}" title="${kata('Ubah')}" aria-label="${kata('Ubah')} ${aman(d.hostname)}">${ikon('ubah')}</a>
        <button type="button" class="tombol tombol-bahaya" data-hapus-device="${d.id}" data-nama="${aman(`${d.hostname} (${d.ip})`)}" title="${kata('Hapus')}" aria-label="${kata('Hapus')} ${aman(d.hostname)}">${ikon('sampah')}</button>
    </span>`;

    let membaca = null;
    document.addEventListener('click', async (event) => {
        const hapus = event.target.closest('[data-hapus-device]');
        if (hapus) {
            const dialog = id('dialog-hapus-device');
            dialog.querySelector('form').action = alamatDevice(hapus.dataset.hapusDevice);
            dialog.querySelector('strong').textContent = hapus.dataset.nama;
            dialog.showModal();
        }
        const poll = event.target.closest('[data-poll]');
        if (poll && !membaca) {
            membaca = poll.dataset.poll;
            poll.classList.add('berputar');
            poll.disabled = true;
            try {
                const r = await ambil(alamatDevice(membaca, '/poll'), { method: 'POST' });
                if (r.device) {
                    perbarui([r.device]);
                }
                info(kata(r.ok ? 'Terhubung' : 'Tidak terhubung'), r.pesan);
                if (r.device && 'muatUlang' in poll.dataset) {
                    id('dialog-info').addEventListener('close', () => location.reload(), { once: true });
                }
            } catch {
                info(kata('Gagal'), kata('Permintaan gagal, coba lagi.'));
            }
            membaca = null;
            poll.classList.remove('berputar');
            poll.disabled = false;
        }
        document.querySelectorAll('.ekspor[open]').forEach((e) => e.contains(event.target) || e.removeAttribute('open'));
    });

    // ===== Tabel device =====
    const KOLOM = {
        hostname: ['Hostname', (d) => d.hostname, (d) => `<a class="nama" href="${alamatDevice(d.id)}">${aman(d.hostname)}</a>`],
        jalur: ['Judul / Sub Judul', (d) => d.jalur],
        ip: ['IP Address', (d) => d.ip],
        vendor: ['Vendor', (d) => d.vendor],
        model: ['Model', (d) => d.model],
        grup: ['Device Group', (d) => d.grup],
        status: ['Status', (d) => d.status, (d) => `${lencana(d.status)}<small class="waktu-poll" title="${aman(d.galat)}">${aman(d.poll ?? kata('Belum pernah di-poll'))}</small>`],
        ms: ['Response', (d) => (d.ms === null ? '' : `${d.ms} ms`), null, (d) => d.ms ?? -1],
        uptime: ['Uptime', (d) => d.uptime],
        deskripsi: ['Description', (d) => d.deskripsi],
    };
    const pembanding = new Intl.Collator(bahasa, { numeric: true, sensitivity: 'base' });

    /** kolom = nama di KOLOM; saring(d) = syarat tambahan; kataDi(d) = teks yang dicari. */
    const tabel = ({ kolom, saring = () => true, klik = null }) => {
        const t = id('tabel-device');
        const s = { hal: 0, urut: null, arah: 1, status: '' };
        let dipakai = kolom;

        const cocok = () => {
            const cari = id('cari').value.toLowerCase().split(/\s+/).filter(Boolean);
            const hasil = [...device.values()].filter((d) => saring(d)
                && (s.status === '' || (s.status === 'lain' ? !['Up', 'Down'].includes(d.status) : d.status === s.status))
                && cari.every((c) => [d.hostname, d.ip, d.vendor, d.model, d.grup, d.lokasi, d.deskripsi, d.tempat].join(' ').toLowerCase().includes(c)));
            if (s.urut) {
                const nilai = KOLOM[s.urut][3] ?? KOLOM[s.urut][1];
                hasil.sort((a, b) => {
                    const [x, y] = [nilai(a) ?? '', nilai(b) ?? ''];
                    return s.arah * (typeof x === 'number' ? x - y : pembanding.compare(x, y));
                });
            }
            return hasil;
        };

        const gambar = () => {
            const daftar = cocok();
            const per = Number(id('jumlah').value);
            s.hal = Math.min(s.hal, Math.max(0, Math.ceil(daftar.length / per) - 1));
            const mulai = s.hal * per;
            const tampak = daftar.slice(mulai, mulai + per);

            t.tHead.rows[0].innerHTML = `<th scope="col">No</th><th scope="col">${kata('Aksi')}</th>` + dipakai.map((k) =>
                `<th scope="col"${s.urut === k ? ` aria-sort="${s.arah > 0 ? 'ascending' : 'descending'}"` : ''}><button type="button" data-urut="${k}">${kata(KOLOM[k][0])} ${ikon('bawah')}</button></th>`).join('');
            t.tBodies[0].innerHTML = tampak.map((d, i) => `<tr><td>${mulai + i + 1}</td><td>${tombolDevice(d)}</td>${dipakai.map((k) =>
                `<td>${KOLOM[k][2]?.(d) ?? `<span class="potong" title="${aman(KOLOM[k][1](d))}">${aman(KOLOM[k][1](d) || '-')}</span>`}</td>`).join('')}</tr>`).join('')
                || `<tr><td class="kosong" colspan="${dipakai.length + 2}">${kata(device.size ? 'Tidak ada device yang cocok.' : 'Belum ada device.')}</td></tr>`;

            id('info-tabel').textContent = kata('Menampilkan :a - :b dari :n device', { a: daftar.length ? mulai + 1 : 0, b: mulai + tampak.length, n: daftar.length });
            const [lalu, lanjut] = document.querySelectorAll('[data-halaman]');
            lalu.disabled = s.hal === 0;
            lanjut.disabled = mulai + per >= daftar.length;
        };

        t.addEventListener('click', (event) => {
            const urut = event.target.closest('[data-urut]')?.dataset.urut;
            if (urut) {
                s.arah = s.urut === urut ? -s.arah : 1;
                s.urut = urut;
                s.hal = 0;
                gambar();
                t.querySelector(`[data-urut="${urut}"]`).focus();
                return;
            }
            const nama = event.target.closest('a.nama');
            if (nama && klik) {
                event.preventDefault();
                klik(Number(nama.closest('tr').querySelector('[data-hapus-device]').dataset.hapusDevice));
            }
        });
        id('jumlah').addEventListener('change', () => { s.hal = 0; gambar(); });
        document.querySelectorAll('[data-halaman]').forEach((b) => b.addEventListener('click', () => {
            s.hal += Number(b.dataset.halaman);
            gambar();
        }));
        // Pembaruan status tidak boleh menggeser tombol yang sedang dipakai.
        pendengar.push(() => t.contains(document.activeElement) && document.activeElement !== t ? perbaruiSel() : gambar());
        const perbaruiSel = () => t.querySelectorAll('tbody tr').forEach((tr) => {
            const d = device.get(Number(tr.querySelector('[data-hapus-device]')?.dataset.hapusDevice));
            dipakai.forEach((k, i) => {
                if (d && ['status', 'ms', 'uptime'].includes(k)) {
                    tr.cells[i + 2].innerHTML = KOLOM[k][2]?.(d) ?? aman(KOLOM[k][1](d) || '-');
                }
            });
        });

        return {
            gambar,
            cocok,
            keadaan: s,
            kolom: (baru) => { dipakai = baru; },
            dariAwal: () => { s.hal = 0; gambar(); },
        };
    };

    // Kartu angka; ditekan = saring tabel menurut status.
    const ringkasan = (pilih) => {
        const kartu = [...document.querySelectorAll('[data-saring]')];
        const hitung = () => {
            const n = (s) => [...device.values()].filter((d) => d.status === s).length;
            const isi = { '': device.size, Up: n('Up'), Down: n('Down'), lain: device.size - n('Up') - n('Down') };
            kartu.forEach((k) => { k.querySelector('[data-angka]').textContent = isi[k.dataset.saring].toLocaleString(bahasa); });
        };
        kartu.forEach((k) => k.addEventListener('click', () => {
            kartu.forEach((x) => x.setAttribute('aria-pressed', x === k));
            pilih(k.dataset.saring);
        }));
        pendengar.push(hitung);
        hitung();
    };

    // ===== Ekspor =====
    const unduh = (nama, isi) => {
        const a = Object.assign(document.createElement('a'), { href: URL.createObjectURL(isi), download: nama });
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href), 10000);
    };

    // .xlsx = berkas XML di dalam ZIP; ditulis tanpa kompresi supaya tidak perlu pustaka tambahan.
    const xlsx = (baris) => {
        const teks = new TextEncoder();
        const crcTabel = Uint32Array.from({ length: 256 }, (_, n) => { for (let k = 0; k < 8; k++) { n = n & 1 ? 0xedb88320 ^ (n >>> 1) : n >>> 1; } return n; });
        const crc = (b) => { let c = ~0; for (const x of b) { c = crcTabel[(c ^ x) & 255] ^ (c >>> 8); } return ~c >>> 0; };
        const xml = (s) => String(s ?? '').replace(/[\u0000-\u0008\u000b\u000c\u000e-\u001f]/g, '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' })[c]);
        const kepala = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
        const lebar = baris[0].map((_, i) => Math.min(60, Math.max(...baris.map((b) => String(b[i] ?? '').length)) + 3));
        const berkas = {
            '[Content_Types].xml': `${kepala}<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>`,
            '_rels/.rels': `${kepala}<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>`,
            'xl/workbook.xml': `${kepala}<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Data" sheetId="1" r:id="rId1"/></sheets></workbook>`,
            'xl/_rels/workbook.xml.rels': `${kepala}<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>`,
            'xl/styles.xml': `${kepala}<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>`,
            'xl/worksheets/sheet1.xml': `${kepala}<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>${lebar.map((w, i) => `<col min="${i + 1}" max="${i + 1}" width="${w}" customWidth="1"/>`).join('')}</cols><sheetData>${baris.map((b, i) => `<row>${b.map((s) => `<c t="inlineStr"${i ? '' : ' s="1"'}><is><t xml:space="preserve">${xml(s)}</t></is></c>`).join('')}</row>`).join('')}</sheetData></worksheet>`,
        };
        const bagian = [];
        const daftar = [];
        let letak = 0;
        Object.entries(berkas).forEach(([nama, isi]) => {
            const [n, b] = [teks.encode(nama), teks.encode(isi)];
            const umum = [20, 0x800, 0, 0, 0x21, crc(b), b.length, b.length, n.length, 0];
            const tulis = (tanda, nilai, ukuran) => {
                const v = new DataView(new ArrayBuffer(4 + ukuran.reduce((x, y) => x + y)));
                v.setUint32(0, tanda, true);
                let p = 4;
                nilai.forEach((x, i) => { v[ukuran[i] === 2 ? 'setUint16' : 'setUint32'](p, x, true); p += ukuran[i]; });
                return new Uint8Array(v.buffer);
            };
            const lokalKepala = tulis(0x04034b50, umum, [2, 2, 2, 2, 2, 4, 4, 4, 2, 2]);
            daftar.push(tulis(0x02014b50, [20, ...umum, 0, 0, 0, 0, letak], [2, 2, 2, 2, 2, 2, 4, 4, 4, 2, 2, 2, 2, 2, 4, 4]), n);
            bagian.push(lokalKepala, n, b);
            letak += lokalKepala.length + n.length + b.length;
        });
        const akhir = new DataView(new ArrayBuffer(22));
        akhir.setUint32(0, 0x06054b50, true);
        akhir.setUint16(8, Object.keys(berkas).length, true);
        akhir.setUint16(10, Object.keys(berkas).length, true);
        akhir.setUint32(12, daftar.reduce((x, y) => x + y.length, 0), true);
        akhir.setUint32(16, letak, true);
        return new Blob([...bagian, ...daftar, akhir.buffer], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    };

    const cetak = (judul, baris) => {
        const bingkai = Object.assign(document.createElement('iframe'), { className: 'tersembunyi', title: judul });
        document.body.append(bingkai);
        const w = bingkai.contentWindow;
        w.document.title = judul;
        w.document.head.insertAdjacentHTML('beforeend', '<style>@page{size:A4 landscape;margin:10mm}body{font:9px sans-serif;color:#000}h1{font-size:15px}table{width:100%;border-collapse:collapse}th,td{padding:4px;border:1px solid #999;text-align:left;overflow-wrap:anywhere}th{background:#eee}thead{display:table-header-group}tr{break-inside:avoid}</style>');
        w.document.body.innerHTML = `<h1>${aman(judul)}</h1><table><thead><tr>${baris[0].map((s) => `<th>${aman(s)}</th>`).join('')}</tr></thead><tbody>${baris.slice(1).map((b) => `<tr>${b.map((s) => `<td>${aman(s)}</td>`).join('')}</tr>`).join('')}</tbody></table>`;
        w.addEventListener('afterprint', () => bingkai.remove());
        w.focus();
        w.print();
    };

    // baris() = semua baris termasuk judul kolomnya; judul() = judul & nama berkas.
    const eksporBaris = (baris, judul) => document.querySelectorAll('[data-ekspor]').forEach((b) => b.addEventListener('click', () => {
        b.closest('details').removeAttribute('open');
        const isi = baris();
        if (isi.length < 2) {
            return info(kata('Gagal'), kata('Tidak ada data yang bisa diekspor.'));
        }
        const nama = judul();
        const berkas = nama.replace(/[^\w -]+/g, '-');
        if (b.dataset.ekspor === 'pdf') {
            return cetak(nama, isi);
        }
        if (b.dataset.ekspor === 'xlsx') {
            return unduh(`${berkas}.xlsx`, xlsx(isi));
        }
        // Awalan ' mencegah Excel menjalankan isi sel sebagai rumus.
        const sel = (s) => `"${String(s).replace(/^(?=[=+@-]\D)/, "'").replace(/"/g, '""')}"`;
        return unduh(`${berkas}.csv`, new Blob([`﻿${isi.map((x) => x.map(sel).join(';')).join('\r\n')}`], { type: 'text/csv' }));
    }));
    const ekspor = (daftar, kolom, judul) => eksporBaris(() => [['No', ...kolom.map((k) => kata(KOLOM[k][0]))], ...daftar().map((d, i) => [i + 1, ...kolom.map((k) => KOLOM[k][1](d) ?? '')])], judul);

    // ===== Judul + sub judul: dua pilihan yang saling terkait =====
    // kotak = wadah berisi [data-judul] dan [data-subjudul]; nilai = input yang dikirim (id sub judul, atau id judulnya).
    const pilihJudul = (kotak, nilai) => {
        const [judul, sub] = [kotak.querySelector('[data-judul]'), kotak.querySelector('[data-subjudul]')];
        let daftar = [];
        let lewati = 0;
        let kosong = {};
        const akar = (x) => x.leluhur[0] ?? x.id;
        const catat = () => { nilai.value = sub.value || judul.value; };
        const isiSub = (terpilih) => {
            const induk = daftar.find((x) => x.id === Number(judul.value));
            // Tidak bisa dipindah ke dirinya sendiri atau ke sub judul di bawahnya.
            const isi = induk ? daftar.filter((x) => x !== induk && akar(x) === induk.id && !(lewati && (x.id === lewati || x.leluhur.includes(lewati)))) : [];
            sub.replaceChildren(new Option(induk ? kosong.sub : kata('Pilih Judul dulu'), ''), ...isi.map((x) => new Option(`${'   '.repeat(x.leluhur.length - 1)}${x.leluhur.length > 1 ? '└ ' : ''}${x.nama}`, x.id)));
            sub.value = isi.some((x) => x.id === terpilih) ? terpilih : '';
            sub.disabled = !induk;
            catat();
        };
        judul.addEventListener('change', () => isiSub(0));
        sub.addEventListener('change', catat);
        return (isi, terpilih, pilihan = {}) => {
            daftar = isi;
            lewati = pilihan.lewati ?? 0;
            kosong = { judul: pilihan.judul ?? kata('Pilih Judul'), sub: pilihan.sub ?? kata('Tanpa Sub Judul') };
            const t = daftar.find((x) => x.id === terpilih);
            judul.replaceChildren(new Option(kosong.judul, ''), ...daftar.filter((x) => !x.leluhur.length).map((x) => new Option(x.nama, x.id)));
            judul.value = t ? akar(t) : '';
            isiSub(t ? t.id : 0);
        };
    };

    // ===== Halaman detail: baris riwayat =====
    if (id('riwayat-jumlah')) {
        const saring = () => [...id('tabel-riwayat').tBodies[0].rows].forEach((b, i) => { b.hidden = i >= Number(id('riwayat-jumlah').value); });
        id('riwayat-jumlah').addEventListener('change', saring);
        saring();
    }

    return { id, data, kata, bahasa, aman, ikon, ikonGrup, lencana, alamatDevice, ambil, info, device, pendengar, mulaiCek, cek, tabel, ringkasan, ekspor, eksporBaris, tombolDevice, pilihJudul, lokal };
})();
