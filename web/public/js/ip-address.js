// Data IP Address: satu halaman untuk semua tingkat. Tingkat yang dibuka tersimpan di alamat (?perusahaan= / ?judul= / ?sub= / ?subnet=).
(() => {
    const id = (nama) => document.getElementById(nama);
    const D = JSON.parse(id('data-ip').textContent);
    const kata = (k, isi = {}) => (D.kata[k] ?? k).replace(/:([a-z]+)/g, (semua, n) => isi[n] ?? semua);
    const aman = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const ikon = (nama) => document.querySelector(`template[data-ikon="${nama}"]`).innerHTML;
    const angka = (n) => (typeof n === 'number' ? n.toLocaleString(document.documentElement.lang || 'id') : String(n ?? '-'));

    // ====== DATA ======
    const peta = (daftar) => new Map(daftar.map((x) => [x.id, x]));
    const P = { judul: peta(D.judul), sub: peta(D.sub), subnet: peta(D.subnet), host: peta(D.host) };
    const isiSubnet = new Map(D.subnet.map((n) => [n.id, []]));
    D.host.forEach((h) => isiSubnet.get(h.subnet_id)?.push(h));
    const anakSub = (judul, induk) => D.sub.filter((s) => s.judul_id === judul && s.parent_id === induk);
    const turunan = (s) => [s, ...anakSub(s.judul_id, s.id).flatMap(turunan)];
    const jalur = (s) => (s ? [...jalur(P.sub.get(s.parent_id)), s.sub_judul] : []);
    const berjenjang = (judul, induk = null, dalam = 0) => anakSub(judul, induk).flatMap((s) => [[s, dalam], ...berjenjang(judul, s.id, dalam + 1)]);
    const lokasi = (n) => [P.judul.get(n.judul_id)?.judul, ...jalur(P.sub.get(n.subjudul_id))].filter(Boolean);
    const milik = (n) => P.judul.get(n.judul_id)?.perusahaan ?? '';

    const kePad = (ip) => (/^\d{1,3}(\.\d{1,3}){3}$/.test(ip) && ip.split('.').every((x) => Number(x) < 256) ? ip.split('.').reduce((a, x) => a * 256 + Number(x), 0) : null);
    const keIp = (n) => [24, 16, 8, 0].map((g) => Math.floor(n / 2 ** g) % 256).join('.');
    D.subnet.forEach((n) => { n.a = n.awal ? kePad(n.awal) : null; n.b = n.akhir ? kePad(n.akhir) : null; });
    // Network dan broadcast tidak bisa dipakai perangkat, jadi tidak ikut dihitung.
    const bisaDipakai = (n) => (n.a === null ? null : n.jumlah >= 4 ? n.jumlah - 2 : n.jumlah);
    const khusus = (n, ip) => (n.a !== null && n.jumlah >= 4 ? { [n.a]: 'network', [n.b]: 'broadcast' }[ip] : undefined);
    const pakai = (n) => {
        const [ada, semua] = [isiSubnet.get(n.id).length, bisaDipakai(n)];
        const persen = semua ? ada / semua * 100 : 0;
        return { ada, semua, persen, warna: persen >= 90 ? 'merah' : persen >= 70 ? 'kuning' : 'hijau' };
    };
    const batang = (n) => {
        const p = pakai(n);
        return `<span class="ip-batang is-${p.warna}"><span>${p.semua === null ? kata(':n hostname', { n: angka(p.ada) }) : `<b>${angka(p.ada)}</b> / ${angka(p.semua)}`}</span>${p.semua === null ? '' : `<i style="--terisi: ${p.ada ? Math.max(p.persen, 2) : 0}%"></i>`}</span>`;
    };

    // ====== TINGKAT YANG DIBUKA ======
    let T = { jenis: 'semua' };
    let blok = 0; // awal 256 alamat yang tampil di peta IP
    const hal = { subnet: 0, host: 0, temuan: 0 };
    const baca = () => {
        const q = new URLSearchParams(location.search);
        for (const jenis of ['subnet', 'sub', 'judul']) {
            const x = P[jenis].get(Number(q.get(jenis)));
            if (x) {
                return { jenis, x };
            }
        }
        return D.perusahaan.includes(q.get('perusahaan')) ? { jenis: 'perusahaan', x: q.get('perusahaan') } : { jenis: 'semua' };
    };
    const tuju = (jenis, kunci) => (jenis === 'semua' ? D.alamat : `${D.alamat}?${jenis}=${encodeURIComponent(kunci)}`);
    const buka = (jenis, kunci) => {
        history.pushState(null, '', tuju(jenis, kunci));
        id('ip-cari').value = '';
        muat();
        scrollTo(0, 0);
        id('ip-jejak').querySelector('[aria-current]').focus({ preventScroll: true });
    };
    const muat = () => {
        T = baca();
        Object.keys(hal).forEach((k) => { hal[k] = 0; });
        if (T.jenis === 'subnet') {
            const pertama = isiSubnet.get(T.x.id)[0];
            blok = T.x.a === null ? 0 : Math.min(T.x.b, Math.max(T.x.a, pertama ? kePad(pertama.ip_address) : T.x.a));
        }
        gambar();
    };

    const jejak = () => {
        const x = T.x;
        const judul = { judul: x, sub: P.judul.get(x?.judul_id), subnet: P.judul.get(x?.judul_id) }[T.jenis];
        const daftar = [['semua', '', kata('Semua')]];
        const pt = T.jenis === 'perusahaan' ? x : judul?.perusahaan;
        if (pt) {
            daftar.push(['perusahaan', pt, pt]);
        }
        if (judul) {
            daftar.push(['judul', judul.id, judul.judul]);
        }
        const leluhur = [];
        for (let s = T.jenis === 'sub' ? x : T.jenis === 'subnet' ? P.sub.get(x.subjudul_id) : null; s; s = P.sub.get(s.parent_id)) {
            leluhur.unshift(['sub', s.id, s.sub_judul]);
        }
        daftar.push(...leluhur);
        if (T.jenis === 'subnet') {
            daftar.push(['subnet', x.id, x.subnet]);
        }
        id('ip-jejak').innerHTML = `<ol>${daftar.map(([jenis, kunci, nama], i) => `<li>${i ? ikon('kanan') : ''}${i === daftar.length - 1
            ? `<b aria-current="page" tabindex="-1">${aman(nama)}</b>` : `<button type="button" data-buka="${jenis}" data-kunci="${aman(kunci)}">${aman(nama)}</button>`}</li>`).join('')}</ol>`;
    };

    // ====== KOTAK PERUSAHAAN / JUDUL / SUB JUDUL ======
    const subnetDi = (jenis, x) => {
        if (jenis === 'perusahaan') {
            return D.subnet.filter((n) => milik(n) === x);
        }
        if (jenis === 'judul') {
            return D.subnet.filter((n) => n.judul_id === x.id);
        }
        if (jenis === 'sub') {
            const semua = new Set(turunan(x).map((s) => s.id));
            return D.subnet.filter((n) => semua.has(n.subjudul_id));
        }
        return D.subnet;
    };
    const kotakDi = () => ({
        semua: () => D.perusahaan.map((p) => ({ jenis: 'perusahaan', x: p, kunci: p, nama: p, anak: kata(':n judul', { n: D.judul.filter((j) => j.perusahaan === p).length }) })),
        perusahaan: () => D.judul.filter((j) => j.perusahaan === T.x).map((j) => ({ jenis: 'judul', x: j, kunci: j.id, nama: j.judul, anak: kata(':n sub judul', { n: D.sub.filter((s) => s.judul_id === j.id).length }) })),
        judul: () => anakSub(T.x.id, null).map(kotakSub),
        sub: () => anakSub(T.x.judul_id, T.x.id).map(kotakSub),
    })[T.jenis]();
    const kotakSub = (s) => ({ jenis: 'sub', x: s, kunci: s.id, nama: s.sub_judul, anak: kata(':n sub judul', { n: anakSub(s.judul_id, s.id).length }) });
    const tombolAksi = (jenis, x, nama) => `<span class="ip-aksi"><button type="button" data-aksi="ubah" data-jenis="${jenis}" data-id="${x.id}" title="${kata('Ubah')}" aria-label="${kata('Ubah')} ${aman(nama)}">${ikon('sunting')}</button><button type="button" data-aksi="hapus" data-jenis="${jenis}" data-id="${x.id}" title="${kata('Hapus')}" aria-label="${kata('Hapus')} ${aman(nama)}">${ikon('sampah')}</button></span>`;

    const gambarTingkat = () => {
        const cari = id('ip-cari').value.trim().toLowerCase();
        const kotak = kotakDi().filter((k) => k.nama.toLowerCase().includes(cari));
        id('ip-kotak').innerHTML = kotak.map((k) => {
            const isi = subnetDi(k.jenis, k.x);
            return `<li class="ip-kotak-satu" style="--w: var(--ip-w${k.jenis === 'perusahaan' ? D.perusahaan.indexOf(k.x) % 4 : k.jenis === 'judul' ? 0 : 1})">
                <button type="button" class="ip-kotak-buka" data-buka="${k.jenis}" data-kunci="${aman(k.kunci)}"><span>${ikon(k.jenis === 'perusahaan' ? 'gedung' : 'folder')}</span><b>${aman(k.nama)}</b>
                <small>${k.anak} &middot; ${kata(':n subnet', { n: angka(isi.length) })} &middot; ${kata(':n hostname', { n: angka(isi.reduce((a, n) => a + isiSubnet.get(n.id).length, 0)) })}</small></button>
                ${k.jenis === 'perusahaan' ? '' : tombolAksi(k.jenis, k.x, k.nama)}</li>`;
        }).join('');
        if (T.jenis === 'perusahaan' && !kotak.length && !cari) {
            id('ip-kotak').innerHTML = `<li class="ip-kosong">${kata('Belum ada judul di sini.')}</li>`;
        }
        id('ip-kotak').hidden = !id('ip-kotak').children.length;
        gambarSubnet();

        // Pencarian juga menembus ke IP dan hostname di dalam subnet.
        const temuan = cari ? hostCocok(new Set(subnetDi(T.jenis, T.x).map((n) => n.id)), cari) : [];
        id('ip-temuan').hidden = !temuan.length;
        tabel('temuan', temuan, [
            ['IP Address', (h) => `<button type="button" class="ip-taut ip-mono" data-aksi="lihat" data-id="${h.id}">${aman(h.ip_address)}</button>`],
            ['Hostname', (h) => aman(h.hostname || '-')],
            [kata('Keterangan'), (h) => `<span class="ip-ket">${aman(h.deskripsi || '-')}</span>`],
            ['Subnet', (h) => `<button type="button" class="ip-taut ip-mono" data-buka="subnet" data-kunci="${h.subnet_id}">${aman(P.subnet.get(h.subnet_id).subnet)}</button>`],
        ], 25, '');
    };
    const hostCocok = (subnet, cari) => D.host.filter((h) => subnet.has(h.subnet_id) && `${h.ip_address}\n${h.hostname}\n${h.deskripsi ?? ''}`.toLowerCase().includes(cari));
    const subnetCocok = () => {
        const cari = id('ip-cari').value.trim().toLowerCase();
        const ip = kePad(cari); // mengetik satu IP juga menemukan subnet yang memuatnya
        return subnetDi(T.jenis, T.x).filter((n) => [n.subnet, n.deskripsi ?? '', milik(n), ...lokasi(n)].join('\n').toLowerCase().includes(cari) || (ip !== null && n.a !== null && ip >= n.a && ip <= n.b));
    };
    const gambarSubnet = () => {
        const daftar = subnetCocok();
        id('ip-ringkas').textContent = `${kata(':n subnet', { n: angka(daftar.length) })} · ${kata(':n hostname', { n: angka(daftar.reduce((a, n) => a + isiSubnet.get(n.id).length, 0)) })}`;
        tabel('subnet', daftar, [
            ['Subnet', (n) => `<button type="button" class="ip-taut ip-mono" data-buka="subnet" data-kunci="${n.id}">${aman(n.subnet)}</button><small class="ip-ket">${aman(n.deskripsi || kata('Tanpa keterangan'))}</small>`],
            [kata('Range IP'), (n) => `<span class="ip-mono">${n.awal ? `${n.awal} - ${n.akhir}` : '-'}</span>`],
            [kata('Lokasi'), (n) => `${aman(lokasi(n).join(' › ') || '-')}${T.jenis === 'semua' ? `<small>${aman(milik(n))}</small>` : ''}`],
            [kata('Pemakaian'), batang],
            [kata('Aksi'), (n) => tombolAksi('subnet', n, n.subnet)],
        ], 25, id('ip-cari').value.trim() ? 'Tidak ada yang cocok dengan pencarian.' : 'Belum ada subnet di sini.');
    };

    // ====== TABEL + HALAMAN ======
    const tabel = (nama, baris, kolom, per, kosong) => {
        const jumlah = Math.max(1, Math.ceil(baris.length / per));
        hal[nama] = Math.min(hal[nama], jumlah - 1);
        const mulai = hal[nama] * per;
        const tampak = baris.slice(mulai, mulai + per);
        id(`tabel-${nama}`).innerHTML = tampak.length
            ? `<thead><tr>${kolom.map(([judul]) => `<th scope="col">${judul}</th>`).join('')}</tr></thead><tbody>${tampak.map((b) => `<tr>${kolom.map(([, isi]) => `<td>${isi(b)}</td>`).join('')}</tr>`).join('')}</tbody>`
            : `<tbody><tr><td class="kosong">${kata(kosong)}</td></tr></tbody>`;
        id(`kaki-${nama}`).innerHTML = baris.length <= per ? '' : `<span>${kata('Menampilkan :a - :b dari :n data', { a: mulai + 1, b: mulai + tampak.length, n: angka(baris.length) })}</span>
            <nav aria-label="${nama}"><button type="button" data-hal="${nama}" data-ke="-1"${hal[nama] ? '' : ' disabled'}>${kata('Sebelumnya')}</button><span>${hal[nama] + 1} / ${jumlah}</span><button type="button" data-hal="${nama}" data-ke="1"${hal[nama] < jumlah - 1 ? '' : ' disabled'}>${kata('Selanjutnya')}</button></nav>`;
    };

    // ====== SATU SUBNET ======
    const gambarInfo = () => {
        const n = T.x;
        const p = pakai(n);
        const fakta = [
            [kata('Range IP'), n.awal ? `<span class="ip-mono">${n.awal}<br>${n.akhir}</span>` : '-'], [kata('Jumlah IP'), angka(n.jumlah)],
            [kata('Terdaftar'), angka(p.ada)], [kata('Kosong'), p.semua === null ? '-' : angka(p.semua - p.ada)],
        ];
        id('ip-info').innerHTML = `<div class="ip-info-atas"><h2 class="ip-mono">${aman(n.subnet)}</h2>${tombolAksi('subnet', n, n.subnet)}</div>
            <p>${aman(n.deskripsi || kata('Tanpa keterangan'))}</p>
            ${p.semua === null ? '' : `<div class="ip-ukur is-${p.warna}"><strong>${p.persen > 0 && p.persen < 1 ? '&lt; 1' : Math.floor(p.persen)}%</strong><span>${kata(':a dari :n IP terpakai', { a: angka(p.ada), n: angka(p.semua) })}</span><i style="--terisi: ${p.ada ? Math.max(p.persen, 1) : 0}%"></i></div>`}
            <dl>${fakta.map(([a, b]) => `<div><dt>${a}</dt><dd>${b}</dd></div>`).join('')}</dl>`;
    };
    const gambarPeta = () => {
        const n = T.x;
        if (n.a === null) {
            id('ip-peta').innerHTML = `<p class="ip-kosong">${kata('Peta IP hanya tersedia untuk IPv4. Hostname tetap bisa dicatat di tabel bawah.')}</p>`;
            return;
        }
        const ada = new Map(isiSubnet.get(n.id).map((h) => [kePad(h.ip_address), h]));
        const awal = Math.floor(n.a / 256) * 256;
        const akhir = Math.floor(n.b / 256) * 256;
        const kini = Math.floor(blok / 256) * 256;
        const berisi = [...new Set([...ada.keys(), kini].map((x) => Math.floor(x / 256) * 256))].sort((x, y) => x - y);
        const sel = [];
        for (let x = Math.max(n.a, kini); x <= Math.min(n.b, kini + 255); x++) {
            const [h, k, ip] = [ada.get(x), khusus(n, x), keIp(x)];
            const teks = h ? `${ip} - ${h.hostname || h.deskripsi}` : k ? `${ip} (${k})` : kata(':ip kosong, klik untuk mengisi', { ip });
            sel.push(`<button type="button" tabindex="-1" title="${aman(teks)}" aria-label="${aman(teks)}" ${h ? `class="is-isi" data-aksi="lihat" data-id="${h.id}"` : k ? 'class="is-khusus" disabled' : `data-ip="${ip}"`}>${x % 256}</button>`);
        }
        id('ip-peta').innerHTML = `<div class="ip-peta-atas"><h2>${keIp(kini).replace(/\.0$/, '.*')}</h2>
            ${akhir > awal ? `<div class="ip-blok"><button type="button" data-blok="${kini - 256}" title="${kata('Blok sebelumnya')}" aria-label="${kata('Blok sebelumnya')}"${kini > awal ? '' : ' disabled'}>${ikon('panah-kiri')}</button>
                <select aria-label="${kata('Blok alamat')}">${berisi.map((b) => `<option value="${b}"${b === kini ? ' selected' : ''}>${keIp(b)}/24</option>`).join('')}</select>
                <button type="button" class="is-balik" data-blok="${kini + 256}" title="${kata('Blok berikutnya')}" aria-label="${kata('Blok berikutnya')}"${kini < akhir ? '' : ' disabled'}>${ikon('panah-kiri')}</button></div>` : ''}
            <p class="ip-legenda"><span class="is-isi">${kata('Terdaftar')}</span><span>${kata('Kosong')}</span>${n.jumlah >= 4 ? `<span class="is-khusus">${kata('Network')} / ${kata('Broadcast')}</span>` : ''}</p></div>
            <div class="ip-sel">${sel.join('')}</div>`;
    };
    const hostTampil = () => {
        const cari = id('ip-cari').value.trim().toLowerCase();
        return cari ? hostCocok(new Set([T.x.id]), cari) : isiSubnet.get(T.x.id);
    };
    const gambarHost = () => {
        const daftar = hostTampil();
        id('ip-ringkas-host').textContent = kata(':n hostname', { n: angka(daftar.length) });
        tabel('host', daftar, [
            ['IP Address', (h) => `<button type="button" class="ip-taut ip-mono" data-aksi="lihat" data-id="${h.id}">${aman(h.ip_address)}</button>`],
            ['Hostname', (h) => aman(h.hostname || '-')],
            [kata('Keterangan'), (h) => `<span class="ip-ket">${aman(h.deskripsi || '-')}</span>`],
            [kata('Aksi'), (h) => tombolAksi('host', h, h.hostname || h.ip_address)],
        ], 50, id('ip-cari').value.trim() ? 'Tidak ada yang cocok dengan pencarian.' : 'Belum ada hostname di subnet ini.');
    };

    const gambarIsi = () => {
        if (T.jenis === 'subnet') {
            gambarHost();
        } else {
            gambarTingkat();
        }
    };
    const gambar = () => {
        const satu = T.jenis === 'subnet';
        id('ip-tingkat').hidden = satu;
        id('ip-subnet').hidden = !satu;
        jejak();
        if (satu) {
            gambarInfo();
            gambarPeta();
        }
        gambarIsi();
    };

    // ====== FORM ======
    const pilihan = (daftar, kosong) => `<option value="">${kata(kosong)}</option>${daftar}`;
    const kelompok = (daftar, grup, teks) => {
        const isi = Map.groupBy ? Map.groupBy(daftar, grup) : daftar.reduce((m, x) => m.set(grup(x), [...(m.get(grup(x)) ?? []), x]), new Map());
        return [...isi].map(([g, xs]) => `<optgroup label="${aman(g)}">${xs.map((x) => `<option value="${x.id}">${aman(teks(x))}</option>`).join('')}</optgroup>`).join('');
    };
    const isiJudul = (s) => { s.innerHTML = pilihan(D.perusahaan.map((p) => kelompok(D.judul.filter((j) => j.perusahaan === p), () => p, (j) => j.judul)).join(''), '-- Pilih Judul --'); };
    const isiSub = (s, judul, kosong, kecuali = []) => {
        s.innerHTML = pilihan(berjenjang(judul).filter(([x]) => !kecuali.includes(x.id)).map(([x, dalam]) => `<option value="${x.id}">${dalam ? `${'\u00a0'.repeat(dalam * 4)}└ ` : ''}${aman(x.sub_judul)}</option>`).join(''), judul ? kosong : '-- Pilih Judul dulu --');
    };
    const isiPilihSubnet = (s) => { s.innerHTML = pilihan(kelompok(D.subnet, (n) => [milik(n), lokasi(n)[0]].filter(Boolean).join(' › '), (n) => n.subnet + (n.deskripsi ? ` - ${n.deskripsi.split('\n')[0]}` : '')), '-- Pilih Subnet --'); };
    const form = (jenis) => id(`form-${jenis}`).querySelector('form');
    const kolomForm = { judul: ['perusahaan', 'judul'], sub: ['judul_id', 'parent_id', 'sub_judul'], subnet: ['judul_id', 'subjudul_id', 'subnet', 'deskripsi'], host: ['subnet_id', 'ip_address', 'hostname', 'deskripsi'] };
    const bergantung = (jenis) => { // pilihan yang mengikuti Judul
        const f = form(jenis).elements;
        const judul = Number(f.judul_id.value);
        if (jenis === 'sub') {
            isiSub(f.parent_id, judul, '-- Langsung di bawah Judul --', f.id.value ? turunan(P.sub.get(Number(f.id.value))).map((s) => s.id) : []);
        } else {
            isiSub(f.subjudul_id, judul, '-- Tanpa Sub Judul --');
        }
    };
    const cekIp = () => {
        const f = form('host').elements;
        const n = P.subnet.get(Number(f.subnet_id.value));
        const info = id('h-cek');
        const ip = f.ip_address.value.trim();
        form('host').querySelector('[data-range]').textContent = n?.awal ? `${n.awal} - ${n.akhir} (${angka(n.jumlah)} IP)` : '';
        let salah = '';
        if (n && n.a !== null && ip) {
            const v = kePad(ip);
            const dobel = isiSubnet.get(n.id).find((h) => h.ip_address === ip && h.id !== Number(f.id.value));
            if (v === null) {
                salah = kata('Format IPv4 tidak valid.');
            } else if (v < n.a || v > n.b) {
                salah = kata('IP di luar subnet :x.', { x: n.subnet });
            } else if (khusus(n, v)) {
                salah = kata('Alamat :x tidak bisa dipakai.', { x: khusus(n, v) });
            } else if (dobel) {
                salah = kata('IP sudah dipakai :x.', { x: dobel.hostname || dobel.deskripsi });
            }
        }
        f.ip_address.setCustomValidity(salah);
        info.textContent = salah || (n && n.a !== null && ip ? kata('IP tersedia di subnet ini.') : '');
        info.className = salah ? 'is-salah' : 'is-benar';
    };
    const bukaForm = (jenis, isi = {}, pesan = '') => {
        const f = form(jenis);
        const e = f.elements;
        const lama = P[jenis].get(Number(isi.id));
        f.reset();
        f.action = `${D.alamat}/${jenis}${lama ? `/${lama.id}` : ''}`;
        e._method.value = lama ? 'put' : 'post';
        e.id.value = lama?.id ?? '';
        if (e.judul_id) {
            isiJudul(e.judul_id);
        }
        if (e.subnet_id) {
            isiPilihSubnet(e.subnet_id);
        }
        kolomForm[jenis].forEach((k) => {
            e[k].value = isi[k] ?? '';
            if (k === 'judul_id') {
                bergantung(jenis);
            }
        });
        if (jenis === 'host') {
            e.hostname.required = !(lama && !lama.hostname); // hasil impor boleh tetap tanpa hostname
            cekIp();
        }
        const p = f.querySelector('[data-pesan]');
        p.textContent = pesan;
        p.hidden = !pesan;
        const h = id(`judul-form-${jenis}`);
        h.textContent = h.dataset[lama ? 'edit' : 'baru'];
        id(`form-${jenis}`).showModal();
        (kolomForm[jenis].map((k) => e[k]).find((x) => x.required && !x.value) ?? e[kolomForm[jenis].at(-1)]).focus();
    };
    // Form Tambah langsung terisi sesuai tingkat yang sedang dibuka.
    const awalan = () => {
        const x = T.x;
        return {
            semua: () => ({}),
            perusahaan: () => ({ perusahaan: x }),
            judul: () => ({ perusahaan: x.perusahaan, judul_id: x.id }),
            sub: () => ({ perusahaan: P.judul.get(x.judul_id)?.perusahaan, judul_id: x.judul_id, parent_id: x.id, subjudul_id: x.id }),
            subnet: () => ({ perusahaan: milik(x), judul_id: x.judul_id, parent_id: x.subjudul_id, subjudul_id: x.subjudul_id, subnet_id: x.id }),
        }[T.jenis]();
    };
    ['sub', 'subnet'].forEach((j) => form(j).elements.judul_id.addEventListener('change', () => bergantung(j)));
    form('host').elements.subnet_id.addEventListener('change', cekIp);
    form('host').elements.ip_address.addEventListener('input', cekIp);

    // ====== DETAIL DAN HAPUS ======
    const lihat = (h) => {
        const n = P.subnet.get(h.subnet_id);
        const d = id('dialog-host');
        d.querySelector('dl').innerHTML = [['IP Address', h.ip_address], ['Hostname', h.hostname], [kata('Keterangan'), h.deskripsi, true], ['Subnet', n.subnet], [kata('Perusahaan'), milik(n)], [`${kata('Judul')} / ${kata('Sub Judul')}`, lokasi(n).join(' › '), true]]
            .map(([judul, isi, penuh]) => `<div${penuh ? ' class="penuh"' : ''}><dt>${judul}</dt><dd>${aman(isi || '-')}</dd></div>`).join('');
        d.querySelectorAll('[data-aksi]').forEach((t) => { t.dataset.id = h.id; });
        d.showModal();
    };
    const sebutan = { judul: ['Judul', 'judul'], sub: ['Sub Judul', 'sub_judul'], subnet: ['Subnet', 'subnet'], host: ['Hostname', 'hostname'] };
    const hapus = (jenis, x) => {
        const d = id('dialog-hapus');
        d.querySelector('form').action = `${D.alamat}/${jenis}/${x.id}`;
        d.querySelector('h2').textContent = kata('Hapus :x?', { x: kata(sebutan[jenis][0]) });
        d.querySelector('p').textContent = kata('":x" akan dihapus dan tidak dapat dikembalikan.', { x: jenis === 'host' ? `${x.hostname} (${x.ip_address})`.trim() : x[sebutan[jenis][1]] });
        d.showModal();
    };

    // ====== EKSPOR: baris yang sedang tersaring ======
    const ekspor = (cara, nama) => {
        const [judul, isi] = nama === 'subnet'
            ? [kata('Data Subnet IP Address'), [[kata('No'), kata('Keterangan'), 'Subnet', kata('Range IP'), kata('Judul'), kata('Sub Judul'), kata('Perusahaan'), 'Hostname'],
                ...subnetCocok().map((n, i) => [i + 1, n.deskripsi || '-', n.subnet, n.awal ? `${n.awal} - ${n.akhir}` : '-', P.judul.get(n.judul_id)?.judul ?? '-', jalur(P.sub.get(n.subjudul_id)).join(' › ') || '-', milik(n), isiSubnet.get(n.id).length].map(String))]]
            : [`${kata('Data Hostname')} ${T.x.subnet}`, [['IP Address', 'Hostname', kata('Keterangan')], ...hostTampil().map((h) => [h.ip_address, h.hostname || '-', h.deskripsi || '-'])]];
        const E = window.Ekspor;
        if (isi.length === 1) {
            id(nama === 'subnet' ? 'ip-ringkas' : 'ip-ringkas-host').textContent = kata('Tidak ada data yang bisa diexport.');
        } else if (cara === 'pdf') {
            E.cetak(judul, isi);
        } else {
            E.unduh(`${judul.replace(/[/:]/g, '-')}.${cara}`, E[cara](isi));
        }
    };

    // ====== IMPOR: file dicek dulu, baru disimpan ======
    const impor = id('dialog-impor').querySelector('form');
    const tombolImpor = id('tombol-impor');
    let siap = false; // pratinjau cocok dengan isian form
    let ke = 0; // balasan untuk isian lama diabaikan
    let menyimpan = false;
    const ulangImpor = (pesan = '') => {
        siap = false;
        ke++;
        tombolImpor.disabled = false;
        tombolImpor.textContent = kata('Cek File');
        id('hasil-impor').innerHTML = pesan ? `<p class="ip-pesan is-gagal">${aman(pesan)}</p>` : '';
    };
    const statusImpor = { baru: 'Baru', ubah: 'Diperbarui', lewati: 'Dilewati', tolak: 'Ditolak' };
    const hasilImpor = (d) => {
        id('hasil-impor').innerHTML = `<p class="ip-status">${Object.entries(statusImpor).map(([k, v]) => `<span class="is-${k}">${kata(v)}: ${angka(d.jumlah[k])}</span>`).join('')}</p>
            ${d.subnet_file ? `<p class="ip-pesan is-awas">${aman(kata('File ini berasal dari subnet :a, sedangkan tujuan import :b. Pastikan subnet sudah benar.', { a: d.subnet_file, b: d.subnet }))}</p>` : ''}
            <div class="rak-gulir ip-pratinjau" tabindex="0"><table class="ip-tabel"><thead><tr>${['Baris', 'IP Address', 'Hostname', 'Keterangan', 'Status'].map((k) => `<th scope="col">${kata(k)}</th>`).join('')}</tr></thead><tbody>
            ${d.baris.map((b) => `<tr><td>${b.no}</td><td class="ip-mono">${aman(b.ip || '-')}</td><td>${aman(b.hostname || '-')}</td><td>${aman(b.deskripsi || '-')}</td><td><span class="ip-status"><span class="is-${b.status}">${kata(statusImpor[b.status])}</span></span>${b.alasan ? `<small>${aman(b.alasan)}</small>` : ''}</td></tr>`).join('')}</tbody></table></div>
            ${d.total > d.baris.length ? `<p class="ip-sisa">${kata('Menampilkan :a dari :n baris.', { a: d.baris.length, n: angka(d.total) })}</p>` : ''}`;
        const n = d.jumlah.baru + d.jumlah.ubah;
        siap = n > 0;
        tombolImpor.disabled = !n;
        tombolImpor.textContent = n ? kata('Import :n Hostname', { n: angka(n) }) : kata('Tidak ada yang bisa diimport');
    };
    impor.addEventListener('change', () => ulangImpor());
    impor.addEventListener('submit', async (e) => {
        e.preventDefault();
        const simpan = siap;
        const nomor = ++ke;
        const isi = new FormData(impor);
        isi.append('aksi', simpan ? 'simpan' : 'cek');
        menyimpan = simpan;
        tombolImpor.disabled = true;
        tombolImpor.textContent = kata(simpan ? 'Mengimport...' : 'Membaca file...');
        if (simpan) {
            [...impor.elements].forEach((x) => { x.disabled = true; });
        }
        let [ok, d] = [false, {}];
        try {
            const balas = await fetch(impor.action, { method: 'POST', body: isi, headers: { Accept: 'application/json' } });
            d = await balas.json();
            ok = balas.ok;
        } catch { /* pesannya di bawah */ }
        if (ok && simpan) {
            location.href = d.alamat;
            return;
        }
        menyimpan = false;
        if (simpan) {
            [...impor.elements].forEach((x) => { x.disabled = false; });
        }
        if (nomor !== ke) {
            return;
        }
        if (ok) {
            hasilImpor(d);
        } else {
            ulangImpor(Object.values(d.errors ?? {})[0]?.[0] ?? kata('Import gagal, koneksi bermasalah atau sesi login habis. Coba lagi.'));
        }
    });
    id('ip-buka-impor').addEventListener('click', () => {
        impor.reset();
        isiPilihSubnet(impor.elements.subnet_id);
        impor.elements.subnet_id.value = T.x.id;
        ulangImpor();
        id('dialog-impor').showModal();
    });

    // ====== TOMBOL ======
    document.addEventListener('click', (e) => {
        document.querySelectorAll('.ip .ekspor[open]').forEach((x) => x.contains(e.target) || x.removeAttribute('open'));
        const t = e.target.closest('button');
        const x = t?.dataset;
        if (!x) {
            return;
        }
        if (t.closest('.ekspor')) {
            t.closest('.ekspor').removeAttribute('open');
        }
        if (x.buka) {
            buka(x.buka, x.kunci);
        } else if (x.tambah) {
            bukaForm(x.tambah, awalan());
        } else if (x.ip) {
            bukaForm('host', { subnet_id: T.x.id, ip_address: x.ip });
        } else if (x.aksi) {
            t.closest('dialog')?.close();
            const jenis = x.jenis ?? 'host';
            const data = P[jenis].get(Number(x.id));
            ({ lihat: () => lihat(data), ubah: () => bukaForm(jenis, data), hapus: () => hapus(jenis, data) })[x.aksi]();
        } else if (x.ekspor) {
            ekspor(x.ekspor, x.tabel);
        } else if (x.hal) {
            hal[x.hal] += Number(x.ke);
            gambarIsi();
        } else if (x.blok) {
            blok = Number(x.blok);
            gambarPeta();
        }
    });
    id('ip-peta').addEventListener('change', (e) => {
        blok = Number(e.target.value);
        gambarPeta();
    });
    id('ip-cari').addEventListener('input', () => {
        Object.keys(hal).forEach((k) => { hal[k] = 0; });
        gambarIsi();
    });
    addEventListener('popstate', () => {
        id('ip-cari').value = '';
        muat();
    });
    document.querySelectorAll('.ip-form, #dialog-host, #dialog-hapus').forEach((d) => {
        let luar = false; // menarik pilihan teks sampai ke luar kotak tidak menutup pop up
        d.addEventListener('pointerdown', (e) => { luar = e.target === d; });
        d.addEventListener('click', (e) => {
            if (!menyimpan && ((e.target === d && luar) || e.target.closest('[data-tutup]'))) {
                d.close();
            }
        });
        d.addEventListener('cancel', (e) => menyimpan && e.preventDefault());
    });

    muat();
    // Ditolak server: pop up dibuka lagi dengan isian sebelumnya.
    if (D.lama && kolomForm[D.lama.jenis]) {
        bukaForm(D.lama.jenis, D.lama, D.pesan);
    }
})();
