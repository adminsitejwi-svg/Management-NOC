// Editor draw.io (Embed Mode JSON postMessage): muat lokal dulu, cadangan embed.diagrams.net.
(() => {
    const dataEl = document.getElementById('data');
    if (!dataEl) return;

    const data = JSON.parse(dataEl.textContent || '{}');
    const kata = data.kata || {};
    const t = (kunci, ganti = {}) => {
        let teks = kata[kunci] || kunci;
        Object.entries(ganti).forEach(([k, v]) => {
            teks = teks.replace(':' + k, v);
        });
        return teks;
    };

    const ikon = (nama) => {
        const tpl = document.getElementById('ikon-' + nama);
        return tpl ? tpl.content.cloneNode(true) : document.createTextNode('');
    };

    const LIBS = 'general;network;cisco19;citrix;rack;signs;arrows2;mockups';
    const PARAM = 'embed=1&proto=json&spin=1&libraries=1&saveAndExit=1&lang=' + encodeURIComponent(data.bahasa || 'id') + '&libs=' + encodeURIComponent(LIBS);
    const LOKAL_URL = new URL(data.drawio, location.href);
    const SUMBER = [
        { nama: t('server aplikasi'), url: LOKAL_URL.href + '?' + PARAM + '&stealth=1', origin: LOKAL_URL.origin },
        { nama: 'diagrams.net (online)', url: 'https://embed.diagrams.net/?' + PARAM, origin: 'https://embed.diagrams.net' },
    ];
    const BATAS_MUAT = 20000;

    const frame = document.getElementById('drawio');
    const loadingEl = document.getElementById('memuat');
    const statusEl = document.getElementById('status');
    const sumberEl = document.getElementById('sumber');
    const unduhEl = document.getElementById('unduh');
    const dialogKeluar = document.getElementById('dialog-keluar');
    const dialogGagal = document.getElementById('dialog-gagal');

    let sumberKe = 0;
    let timerMuat = null;
    let xmlTerakhir = data.xml || '';
    let dirty = false;
    let keluarSetelahSimpan = false;
    let menyimpan = false;
    let siap = false;

    const kirim = (msg) => {
        if (!frame.contentWindow) return;
        frame.contentWindow.postMessage(JSON.stringify(msg), SUMBER[sumberKe].origin);
    };

    const tampilMemuat = (teks) => {
        loadingEl.hidden = false;
        const putar = document.createElement('span');
        putar.className = 'putar';
        putar.appendChild(ikon('putar'));
        loadingEl.replaceChildren(putar, document.createTextNode(teks));
    };

    const gagalMuat = () => {
        frame.removeAttribute('src');
        loadingEl.hidden = false;

        const ic = document.createElement('span');
        ic.className = 'ikon-galat';
        ic.appendChild(ikon('colok-putus'));

        const h2 = document.createElement('h2');
        h2.textContent = t('Editor draw.io tidak bisa dimuat');

        const p = document.createElement('p');
        p.textContent = t('Editor tidak termuat dari server aplikasi maupun dari diagrams.net. Cek koneksi internet / jaringan, lalu coba lagi. Diagram yang sudah tersimpan tetap aman dan gambarnya tetap bisa diunduh dari halaman Data Topologi.');

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'coba-lagi';
        btn.appendChild(ikon('segar'));
        btn.appendChild(document.createTextNode(' ' + t('Coba Lagi')));
        btn.addEventListener('click', () => muatSumber(0));

        loadingEl.replaceChildren(ic, h2, p, btn);
        sumberEl.textContent = '';
    };

    const muatSumber = (n) => {
        clearTimeout(timerMuat);
        siap = false;
        sumberKe = n;
        tampilMemuat(t('Memuat editor draw.io dari :sumber...', { sumber: SUMBER[n].nama }));
        frame.src = SUMBER[n].url;
        timerMuat = setTimeout(() => {
            if (siap) return;
            if (sumberKe + 1 < SUMBER.length) muatSumber(sumberKe + 1);
            else gagalMuat();
        }, BATAS_MUAT);
    };

    const setStatus = (teks, kelas, namaIkon) => {
        statusEl.className = 'status' + (kelas ? ' ' + kelas : '');
        const ic = document.createElement('span');
        if (namaIkon === 'putar') ic.className = 'putar';
        ic.appendChild(ikon(namaIkon));
        const span = document.createElement('span');
        span.className = 'status-teks';
        span.textContent = teks;
        statusEl.replaceChildren(ic, span);
    };

    const tampilGagalSimpan = (pesan) => {
        if (!dialogGagal) return;
        const p = dialogGagal.querySelector('p');
        if (p) p.textContent = pesan;
        dialogGagal.showModal();
    };

    const unggah = async (dataUrl, xml) => {
        menyimpan = true;
        setStatus(t('Menyimpan...'), '', 'putar');
        try {
            const blob = await (await fetch(dataUrl)).blob();
            const body = new FormData();
            body.append('_token', data.token || '');
            body.append('xml', xml);
            body.append('gambar', blob, 'topologi.png');

            const res = await fetch(data.simpan, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': data.token || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body,
            });

            if (res.status === 401 || res.status === 419 || (res.redirected && res.url.includes('/login'))) {
                throw new Error(t('Sesi login sudah habis. Jangan tutup halaman ini: login lagi di tab baru, lalu klik Simpan sekali lagi.'));
            }

            const json = await res.json().catch(() => ({}));
            if (res.ok && json.status === 'ok') {
                xmlTerakhir = xml;
                dirty = false;
                const teks = t('Tersimpan') + ' ' + (json.waktu || '');
                setStatus(teks, 'tersimpan', 'awan-centang');
                if (unduhEl) unduhEl.hidden = false;
                kirim({ action: 'status', message: teks, modified: false });
                if (keluarSetelahSimpan) window.location.href = data.daftar;
            } else {
                throw new Error(json.message || t('Gagal menyimpan topologi, coba lagi.'));
            }
        } catch (err) {
            setStatus(t('Gagal menyimpan'), 'kotor', 'segitiga');
            tampilGagalSimpan(err.message || t('Gagal menyimpan topologi, coba lagi.'));
        } finally {
            menyimpan = false;
            keluarSetelahSimpan = false;
        }
    };

    const mintaSimpan = (xml) => {
        if (menyimpan || !siap) return;
        const msg = {
            action: 'export',
            format: 'xmlpng',
            spinKey: 'saving',
            scale: 1,
            border: 10,
            background: '#ffffff',
        };
        if (xml) msg.xml = xml;
        kirim(msg);
    };

    const keluar = () => {
        if (!dirty) {
            window.location.href = data.daftar;
            return;
        }
        if (dialogKeluar) {
            dialogKeluar.returnValue = '';
            dialogKeluar.showModal();
        }
    };

    if (dialogKeluar) {
        dialogKeluar.addEventListener('close', () => {
            if (dialogKeluar.returnValue === 'keluar') {
                dirty = false;
                window.location.href = data.daftar;
            }
        });
        dialogKeluar.addEventListener('click', (e) => {
            if (e.target === dialogKeluar) dialogKeluar.close('');
        });
    }

    if (dialogGagal) {
        dialogGagal.addEventListener('click', (e) => {
            if (e.target === dialogGagal) dialogGagal.close();
        });
    }

    window.addEventListener('message', (e) => {
        if (e.origin !== SUMBER[sumberKe].origin || e.source !== frame.contentWindow || typeof e.data !== 'string') return;
        let msg;
        try {
            msg = JSON.parse(e.data);
        } catch {
            return;
        }

        switch (msg.event) {
            case 'init':
                siap = true;
                clearTimeout(timerMuat);
                loadingEl.hidden = true;
                sumberEl.textContent = 'Editor: ' + SUMBER[sumberKe].nama;
                kirim({ action: 'load', autosave: 1, xml: xmlTerakhir || '', title: data.nama || '' });
                break;
            case 'autosave':
                xmlTerakhir = msg.xml;
                window.KeluarOtomatis?.aktif();
                if (!dirty) {
                    dirty = true;
                    setStatus(t('Belum disimpan'), 'kotor', 'ubah');
                }
                break;
            case 'save':
                keluarSetelahSimpan = !!msg.exit;
                xmlTerakhir = msg.xml;
                mintaSimpan(msg.xml);
                break;
            case 'export':
                if (msg.format === 'xmlpng' && msg.data) unggah(msg.data, msg.xml || xmlTerakhir);
                break;
            case 'exit':
                keluar();
                break;
        }
    });

    document.getElementById('simpan')?.addEventListener('click', () => mintaSimpan(xmlTerakhir));
    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
            e.preventDefault();
            mintaSimpan(xmlTerakhir);
        }
    });
    document.getElementById('kembali')?.addEventListener('click', (e) => {
        e.preventDefault();
        keluar();
    });
    window.addEventListener('beforeunload', (e) => {
        if (dirty) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    // Keluar otomatis (js/keluar-otomatis.js): kegiatan di dalam editor ikut dihitung, dan diagram disimpan dulu.
    const otomatis = window.KeluarOtomatis;
    if (otomatis) {
        frame.addEventListener('load', () => {
            try { otomatis.pantau(frame.contentWindow); } catch { /* diagrams.net: dihitung dari pesan autosave */ }
        });
        otomatis.sebelum = async () => {
            if (dirty && !menyimpan) mintaSimpan(xmlTerakhir);
            for (let i = 0; i < 100 && dirty && !dialogGagal?.open; i++) await new Promise((r) => setTimeout(r, 200));
            return !dirty; // gagal disimpan: halaman dibiarkan terbuka supaya diagramnya tidak hilang
        };
    }

    muatSumber(0);
})();
