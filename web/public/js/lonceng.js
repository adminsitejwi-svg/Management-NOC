// Lonceng notifikasi alert di navbar: jumlah yang belum dibaca + 8 notifikasi terbaru. Hanya dimuat untuk akun yang boleh membuka halaman Alert.
(() => {
    const panel = document.getElementById('panel-lonceng');
    const { data, baca, alert, token } = panel.dataset;
    const kata = JSON.parse(panel.dataset.kata);
    const [jumlah, info, tombol, daftar] = ['jumlah-lonceng', 'info-lonceng', 'baca-lonceng', 'isi-lonceng'].map((i) => document.getElementById(i));
    const aman = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
    const ikon = (jenis) => document.getElementById(jenis === 'pulih' ? 'ikon-kabar-pulih' : 'ikon-kabar-alert').innerHTML;
    const kosong = (teks) => { daftar.innerHTML = `<p class="kosong">${aman(teks)}</p>`; };
    const kepala = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    const JEDA = ['127.0.0.1', 'localhost'].includes(location.hostname) ? 15000 : 60000; // lewat internet: permintaan dihemat
    let terbaru = 0;
    let nomor = 0;

    const muat = async () => {
        const n = ++nomor;
        try {
            const r = await fetch(data, { cache: 'no-store', headers: kepala });
            if (!r.ok) {
                throw new Error(r.status);
            }
            const isi = await r.json();
            if (n !== nomor) {
                return; // sudah ada permintaan yang lebih baru
            }
            jumlah.textContent = isi.belum > 99 ? '99+' : isi.belum;
            jumlah.hidden = isi.belum < 1;
            info.textContent = kata.belum.replace(':n', isi.belum);
            tombol.disabled = isi.belum < 1;
            terbaru = isi.daftar[0]?.id ?? 0;
            if (!isi.daftar.length) {
                kosong(kata.kosong);
                return;
            }
            daftar.innerHTML = isi.daftar.map((k) => `<a class="kabar${k.baru ? ' belum-dibaca' : ''}" href="${aman(alert)}">
                <span class="kabar-ikon is-${aman(k.jenis)}">${ikon(k.jenis)}</span>
                <span><strong>${aman(k.judul)}</strong><span>${aman(k.device || 'Unknown device')}</span><small>${k.jenis === 'pulih' ? 'RECOVERY' : 'ALERT'} · ${aman(k.waktu)}</small></span></a>`).join('');
        } catch {
            if (n === nomor && panel.matches(':popover-open')) {
                kosong(kata.gagal);
            }
        }
    };

    tombol.addEventListener('click', async () => {
        tombol.disabled = true;
        try {
            const r = await fetch(baca, { method: 'POST', headers: { ...kepala, 'X-CSRF-TOKEN': token }, body: new URLSearchParams({ sampai: terbaru }) });
            if (!r.ok) {
                throw new Error(r.status);
            }
            await muat();
        } catch {
            tombol.disabled = false;
            info.textContent = kata.gagalBaca;
        }
    });

    panel.addEventListener('toggle', (event) => event.newState === 'open' && muat());
    document.addEventListener('visibilitychange', () => document.hidden || muat());
    setInterval(() => document.hidden || muat(), JEDA);
    muat();
})();
