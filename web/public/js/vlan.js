// Data VLAN: kartu per lokasi / POP, saringan, ekspor, dan pop up tambah / ubah / lihat / hapus.
(() => {
    const id = (nama) => document.getElementById(nama);
    const D = JSON.parse(id('data-vlan').textContent);
    const kata = (k, isi = {}) => (D.kata[k] ?? k).replace(/:([a-z]+)/g, (semua, n) => isi[n] ?? semua);
    const aman = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const ikon = (nama) => document.querySelector(`template[data-ikon="${nama}"]`).innerHTML;
    const satu = (n) => D.vlan.find((v) => v.id === Number(n));
    const sama = (a, b) => String(a).trim().toLowerCase() === String(b).trim().toLowerCase();
    const unik = (daftar) => daftar.filter((x, i) => daftar.findIndex((y) => sama(x, y)) === i);
    const jenisWarna = (j) => { const i = D.jenis.findIndex((x) => sama(x, j)); return i < 0 ? 'lain' : i; };

    // ====== SARINGAN ======
    const lokasi = unik(D.vlan.map((v) => v.lokasi_pop));
    const S = { jenis: '', hal: 0 };
    id('vl-lokasi').innerHTML = `<option value="">${kata('Semua Lokasi / POP')}</option>${lokasi.map((l) => `<option>${aman(l)}</option>`).join('')}`;
    id('vl-daftar-lokasi').innerHTML = lokasi.map((l) => `<option value="${aman(l)}"></option>`).join('');
    D.vlan.forEach((v) => {
        v.cari = [v.vlan_id, v.nama_vlan, v.jenis_layanan, v.lokasi_pop, v.status, v.keterangan, ...v.perangkat.flatMap(Object.values)].join('\n').toLowerCase();
    });
    const tanpaJenis = () => {
        const [cari, l, s] = [id('vl-cari').value.trim().toLowerCase(), id('vl-lokasi').value, id('vl-status').value];
        return D.vlan.filter((v) => v.cari.includes(cari) && (!l || sama(v.lokasi_pop, l)) && (!s || v.status === s));
    };
    const cocok = () => tanpaJenis().filter((v) => !S.jenis || sama(v.jenis_layanan, S.jenis));

    // ====== KARTU ======
    const jalurPort = (p) => [p.vendor, p.interface_port].filter(Boolean).join(' · ');
    const status = (v) => `<span class="vl-status${v.status === 'Aktif' ? ' is-aktif' : ''}">${kata(v.status)}</span>`;
    const jenis = (v) => `<span class="vl-label" data-w="${jenisWarna(v.jenis_layanan)}">${aman(v.jenis_layanan)}</span>`;
    const kartu = (v) => `<li class="vl-kartu" data-w="${jenisWarna(v.jenis_layanan)}">
        <div class="vl-atas"><strong><small>VLAN</small>${v.vlan_id}</strong>${status(v)}</div>
        <h3>${aman(v.nama_vlan)}</h3>${jenis(v)}
        <ul>${v.perangkat.slice(0, 3).map((p) => `<li>${ikon('ruter')}<span><b>${aman(p.nama_perangkat)}</b>${jalurPort(p) ? `<small>${aman(jalurPort(p))}</small>` : ''}</span>${p.mode_port ? `<em>${aman(p.mode_port)}</em>` : ''}</li>`).join('')
            || `<li class="vl-tanpa">${kata('Belum ada mapping perangkat.')}</li>`}</ul>
        ${v.perangkat.length > 3 ? `<p class="vl-lagi">${kata('+:n perangkat lagi', { n: v.perangkat.length - 3 })}</p>` : ''}
        <div class="vl-aksi">${[['lihat', 'mata', 'Lihat'], ['ubah', 'sunting', 'Ubah'], ['hapus', 'sampah', 'Hapus']]
            .map(([aksi, i, teks]) => `<button type="button" data-aksi="${aksi}" data-id="${v.id}" aria-label="${kata(teks)} VLAN ${v.vlan_id} ${aman(v.lokasi_pop)}">${ikon(i)}<span>${kata(teks)}</span></button>`).join('')}</div>
    </li>`;

    const gambar = () => {
        const dasar = tanpaJenis();
        const daftarJenis = [...D.jenis, ...unik(D.vlan.map((v) => v.jenis_layanan)).filter((j) => jenisWarna(j) === 'lain')];
        id('vl-jenis').innerHTML = [['', kata('Semua'), dasar.length], ...daftarJenis.map((j) => [j, j, dasar.filter((v) => sama(v.jenis_layanan, j)).length])]
            .map(([nilai, nama, n]) => `<button type="button" data-jenis="${aman(nilai)}" data-w="${nilai ? jenisWarna(nilai) : 'semua'}" aria-pressed="${sama(S.jenis, nilai)}"><span>${aman(nama)}</span><b>${n}</b></button>`).join('');

        const daftar = cocok();
        const per = Number(id('vl-per').value) || daftar.length || 1;
        const jumlah = Math.max(1, Math.ceil(daftar.length / per));
        S.hal = Math.min(S.hal, jumlah - 1);
        const mulai = S.hal * per;
        const tampak = daftar.slice(mulai, mulai + per);
        const grup = [];
        tampak.forEach((v) => (grup.length && sama(grup.at(-1)[0].lokasi_pop, v.lokasi_pop) ? grup.at(-1).push(v) : grup.push([v])));
        id('vl-isi').innerHTML = grup.map((g) => {
            const semua = daftar.filter((v) => sama(v.lokasi_pop, g[0].lokasi_pop)); // jumlahnya tetap utuh walau terpotong halaman
            return `<section class="vl-lokasi"><h2>${ikon('gedung')}<span>${aman(g[0].lokasi_pop)}</span><small>${kata(':n VLAN', { n: semua.length })} &middot; ${kata(':n perangkat', { n: semua.reduce((a, v) => a + v.perangkat.length, 0) })}</small></h2><ul class="vl-kisi">${g.map(kartu).join('')}</ul></section>`;
        }).join('') || `<p class="vl-kosong">${kata(D.vlan.length ? 'Tidak ada yang cocok dengan pencarian.' : 'Belum ada data VLAN. Klik Tambah VLAN untuk mengisi yang pertama.')}</p>`;

        document.querySelector('.vl-kaki').hidden = !daftar.length;
        id('vl-info').textContent = kata('Menampilkan :a - :b dari :n data', { a: tampak.length ? mulai + 1 : 0, b: mulai + tampak.length, n: daftar.length });
        id('vl-hal').innerHTML = jumlah < 2 ? '' : `<button type="button" data-ke="-1"${S.hal ? '' : ' disabled'}>${kata('Sebelumnya')}</button><span>${S.hal + 1} / ${jumlah}</span><button type="button" data-ke="1"${S.hal < jumlah - 1 ? '' : ' disabled'}>${kata('Selanjutnya')}</button>`;
        id('vl-kabar').textContent = '';
    };
    const dariAwal = () => { S.hal = 0; gambar(); };

    // ====== FORM ======
    const dialog = id('form-vlan');
    const form = dialog.querySelector('form');
    const isian = form.elements;
    const wadah = id('vl-perangkat');
    // Dropdown dengan pilihan "isi manual": isian teks sesudahnya yang dikirim ke server.
    const aturPilihan = (s, fokus = false) => {
        const teks = s.nextElementSibling;
        const manual = s.value === '__manual__';
        teks.hidden = !manual;
        teks.required = manual;
        teks.value = manual ? '' : s.value;
        if (manual && fokus) {
            teks.focus();
        }
    };
    const isiPilihan = (s, nilai) => {
        const ada = [...s.options].find((o) => o.value === (nilai ?? ''));
        s.value = ada ? ada.value : '__manual__';
        aturPilihan(s);
        s.nextElementSibling.value = nilai ?? '';
    };
    const nomori = () => {
        [...wadah.children].forEach((b, i) => { b.querySelector('legend').textContent = kata('Perangkat :n', { n: i + 1 }); });
        id('vl-jumlah-perangkat').textContent = wadah.children.length;
    };
    let urutan = 0;
    const tambahPerangkat = (p = {}) => {
        const n = urutan++;
        wadah.insertAdjacentHTML('beforeend', id('vl-baris').innerHTML.replaceAll('#', n));
        const b = wadah.lastElementChild;
        const el = (k) => b.querySelector(`[name="perangkat[${n}][${k}]"]`);
        ['nama_perangkat', 'interface_port', 'keterangan'].forEach((k) => { el(k).value = p[k] ?? ''; });
        ['vendor', 'mode_port'].forEach((k) => isiPilihan(el(k).previousElementSibling, p[k]));
        nomori();
        return b;
    };
    const cekDobel = () => {
        const dobel = D.vlan.find((v) => v.vlan_id === Number(isian.vlan_id.value) && sama(v.lokasi_pop, isian.lokasi_pop.value) && v.id !== Number(isian.id.value));
        const pesan = dobel ? kata('VLAN :a sudah ada di :b.', { a: dobel.vlan_id, b: dobel.lokasi_pop }) : '';
        isian.vlan_id.setCustomValidity(pesan);
        id('v-cek').textContent = pesan;
    };
    const buka = (isi = {}, pesan = '') => {
        const lama = satu(isi.id);
        form.reset();
        form.action = lama ? `${D.alamat}/${lama.id}` : D.alamat;
        isian._method.value = lama ? 'put' : 'post';
        isian.id.value = lama?.id ?? '';
        ['vlan_id', 'nama_vlan', 'lokasi_pop', 'keterangan'].forEach((k) => { isian[k].value = isi[k] ?? ''; });
        isian.status.value = isi.status || 'Aktif';
        isiPilihan(id('v-jenis'), isi.jenis_layanan);
        wadah.replaceChildren();
        Object.values(isi.perangkat ?? {}).forEach((p) => tambahPerangkat(p));
        nomori();
        cekDobel();
        id('vl-pesan').textContent = pesan;
        id('vl-pesan').hidden = !pesan;
        id('judul-form-vlan').textContent = id('judul-form-vlan').dataset[lama ? 'edit' : 'baru'];
        dialog.showModal();
        dialog.scrollTop = 0;
        isian.vlan_id.focus();
    };
    form.addEventListener('change', (e) => 'pilih' in e.target.dataset && aturPilihan(e.target, true));
    [isian.vlan_id, isian.lokasi_pop].forEach((x) => x.addEventListener('input', cekDobel));

    // ====== LIHAT DAN HAPUS ======
    const lihat = (v) => {
        const d = id('lihat-vlan');
        id('judul-lihat').textContent = `VLAN ${v.vlan_id}`;
        id('isi-lihat').innerHTML = `<dl class="rak-detail">${[[kata('Nama VLAN'), aman(v.nama_vlan)], [kata('Jenis Layanan'), jenis(v)], [kata('Lokasi / POP'), aman(v.lokasi_pop)], [kata('Status'), status(v)], [kata('Dibuat'), aman(v.dibuat || '-')], [kata('Keterangan'), aman(v.keterangan || '-'), true]]
            .map(([a, b, penuh]) => `<div${penuh ? ' class="penuh"' : ''}><dt>${a}</dt><dd>${b}</dd></div>`).join('')}</dl>
            <h3>${kata('Mapping Perangkat')}</h3>${v.perangkat.length ? `<div class="rak-gulir" tabindex="0"><table><thead><tr>${[kata('No'), kata('Nama Perangkat'), 'Vendor', 'Interface / Port', 'Mode Port', kata('Keterangan')].map((k) => `<th scope="col">${k}</th>`).join('')}</tr></thead><tbody>${v.perangkat
                .map((p, i) => `<tr><td>${i + 1}</td><td><b>${aman(p.nama_perangkat)}</b></td>${['vendor', 'interface_port', 'mode_port', 'keterangan'].map((k) => `<td>${aman(p[k] || '-')}</td>`).join('')}</tr>`).join('')}</tbody></table></div>`
                : `<p class="vl-kosong">${kata('Belum ada mapping perangkat.')}</p>`}`;
        d.querySelectorAll('[data-aksi]').forEach((t) => { t.dataset.id = v.id; });
        d.showModal();
        d.scrollTop = 0;
    };
    const hapus = (v) => {
        const d = id('hapus-vlan');
        d.querySelector('form').action = `${D.alamat}/${v.id}`;
        d.querySelector('p').textContent = kata('":x" beserta mapping perangkatnya akan dihapus dan tidak dapat dikembalikan.', { x: `VLAN ${v.vlan_id} - ${v.nama_vlan}` });
        d.showModal();
    };

    // ====== EKSPOR: yang sedang tersaring ======
    const ekspor = async (cara) => {
        const isi = [[kata('No'), 'VLAN ID', kata('Nama VLAN'), kata('Jenis Layanan'), kata('Lokasi / POP'), kata('Status'), kata('Mapping Perangkat'), kata('Keterangan')],
            ...cocok().map((v, i) => [i + 1, v.vlan_id, v.nama_vlan, v.jenis_layanan, v.lokasi_pop, kata(v.status), v.perangkat.map((p) => [p.nama_perangkat, p.vendor, p.interface_port, p.mode_port].filter(Boolean).join(' · ')).join('\n') || '-', v.keterangan || '-'].map(String))];
        const E = window.Ekspor;
        const judul = kata('Data VLAN');
        if (isi.length === 1) {
            id('vl-kabar').textContent = kata('Tidak ada data yang bisa diexport.');
        } else if (cara === 'pdf') {
            E.cetak(judul, isi);
        } else if (cara !== 'salin') {
            E.unduh(`${judul}.${cara}`, E[cara](isi));
        } else {
            try {
                await navigator.clipboard.writeText(isi.map((b) => b.map((s) => s.replace(/\s+/g, ' ')).join('\t')).join('\n'));
                id('vl-kabar').textContent = kata(':n baris disalin.', { n: isi.length - 1 });
            } catch {
                id('vl-kabar').textContent = kata('Data gagal disalin.');
            }
        }
    };

    // ====== TOMBOL ======
    document.addEventListener('click', (e) => {
        document.querySelectorAll('.vl .ekspor[open]').forEach((x) => x.contains(e.target) || x.removeAttribute('open'));
        const t = e.target.closest('button');
        const x = t?.dataset;
        if (!x) {
            return;
        }
        if ('tambah' in x) {
            buka({ lokasi_pop: id('vl-lokasi').value, jenis_layanan: S.jenis });
        } else if ('tambahPerangkat' in x) {
            const b = tambahPerangkat();
            b.querySelector('input').focus();
            b.scrollIntoView({ block: 'nearest' });
        } else if ('buang' in x) {
            t.closest('.vl-baris').remove();
            nomori();
        } else if (x.aksi) {
            t.closest('dialog')?.close();
            ({ lihat, ubah: buka, hapus })[x.aksi](satu(x.id));
        } else if ('jenis' in x) {
            S.jenis = x.jenis;
            dariAwal();
            id('vl-jenis').querySelector('[aria-pressed="true"]').focus({ preventScroll: true });
        } else if (x.ekspor) {
            t.closest('details').removeAttribute('open');
            ekspor(x.ekspor);
        } else if (x.ke) {
            S.hal += Number(x.ke);
            gambar();
            id('vl-isi').scrollIntoView({ block: 'start' });
        } else if (t.id === 'vl-reset') {
            ['vl-cari', 'vl-lokasi', 'vl-status'].forEach((k) => { id(k).value = ''; });
            S.jenis = '';
            dariAwal();
        }
    });
    id('vl-cari').addEventListener('input', dariAwal);
    ['vl-lokasi', 'vl-status', 'vl-per'].forEach((k) => id(k).addEventListener('change', dariAwal));
    document.querySelectorAll('#form-vlan, #lihat-vlan, #hapus-vlan').forEach((d) => {
        let luar = false; // menarik pilihan teks sampai ke luar kotak tidak menutup pop up
        d.addEventListener('pointerdown', (e) => { luar = e.target === d; });
        d.addEventListener('click', (e) => {
            if ((e.target === d && luar) || e.target.closest('[data-tutup]')) {
                d.close();
            }
        });
    });

    gambar();
    if (D.lama) { // ditolak server: pop up dibuka lagi dengan isian sebelumnya
        buka(D.lama, D.pesan);
    }
})();
