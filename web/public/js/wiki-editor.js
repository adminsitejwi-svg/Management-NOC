/* Wiki JWI: editor halaman (TinyMCE / Markdown), draft otomatis, galeri gambar, tautan wiki, draw.io */
(function () {
    'use strict';
    var W = window.WIKI, f = document.getElementById('wkEditor');
    if (!f) return;
    var id = function (x) { return document.getElementById(x); };
    var status = id('wkStatus'), md = id('wkMarkdown'), pratinjau = id('wkPratinjau');
    var mode = f.dataset.editor === 'markdown' ? 'markdown' : 'wysiwyg';
    var ed = null, berubah = false, versiUbah = 0, menyimpan = false, draftJalan = Promise.resolve();
    // mxfile di dalam PNG menandakan gambar buatan draw.io
    var GAMBAR = /\/Wiki\/gambar\/(\d+)$/i;

    function tandai() {
        versiUbah++;
        if (!berubah) { berubah = true; status.textContent = 'Ada perubahan yang belum disimpan'; }
    }
    function mdKeHtml(t) { return DOMPurify.sanitize(marked.parse(t, { gfm: true, breaks: false }), { ADD_ATTR: ['target'] }); }
    function html() { return mode === 'markdown' ? mdKeHtml(md.value) : (ed ? ed.getContent() : id('wkHtml').value); }
    var jeda;
    function lihat() { clearTimeout(jeda); jeda = setTimeout(function () { pratinjau.innerHTML = mdKeHtml(md.value); }, 200); }

    // ---- Unggah ----
    function unggah(blob, nama, jenis) {
        var d = new FormData();
        d.append('gambar', blob, nama || 'gambar.png');
        d.append('jenis', jenis || 'gambar');
        if (+f.id_nilai) d.append('halaman_id', f.id_nilai);
        return W.kirim('gambar/unggah', d);
    }
    f.id_nilai = f.querySelector('[name=id]').value; // f.id adalah atribut id milik form

    function sisip(teksHtml, teksMd) {
        if (mode === 'markdown') {
            md.setRangeText(teksMd, md.selectionStart, md.selectionEnd, 'end');
            md.focus(); lihat();
        } else {
            ed.insertContent(teksHtml);
            ed.focus();
        }
        tandai();
    }
    function aman(s) { var e = document.createElement('i'); e.textContent = s; return e.innerHTML.replace(/"/g, '&quot;'); }
    function sisipGambar(url, nama) {
        nama = nama.replace(/[\[\]]/g, '');
        sisip('<p><a href="' + aman(url) + '"><img src="' + aman(url) + '" alt="' + aman(nama) + '"></a></p>', '![' + nama + '](' + url + ')\n');
    }

    // ---- TinyMCE ----
    function mulaiTiny() {
        if (ed) return Promise.resolve();
        if (!window.tinymce) { status.textContent = 'Editor visual gagal dimuat (cek koneksi internet). Isi tampil sebagai HTML.'; return Promise.resolve(); }
        var gelap = document.documentElement.classList.contains('dark');
        return tinymce.init({
            target: id('wkHtml'), height: 640, menubar: false, branding: false, promotion: false, convert_urls: false, browser_spellcheck: true, contextmenu: false,
            skin: gelap ? 'oxide-dark' : 'oxide', content_css: gelap ? 'dark' : 'default',
            plugins: 'lists advlist table link autolink code codesample fullscreen searchreplace charmap anchor wordcount accordion image',
            toolbar: 'undo redo | blocks callout | bold italic underline strikethrough forecolor backcolor removeformat | alignleft aligncenter alignright | bullist numlist outdent indent | wkgambar wkdrawio wktautan link table codesample accordion hr | searchreplace code fullscreen',
            toolbar_mode: 'sliding', object_resizing: true, paste_data_images: true, automatic_uploads: true, link_default_target: '_blank', image_caption: false,
            block_formats: 'Paragraf=p;Judul Besar=h2;Judul Sedang=h3;Judul Kecil=h4;Judul Terkecil=h5;Kutipan=blockquote;Kode=pre',
            codesample_languages: ['bash', 'cisco:Cisco / Perangkat Jaringan', 'routeros:Mikrotik (RouterOS)', 'php', 'sql', 'json', 'yaml', 'python', 'javascript', 'xml:HTML / XML', 'css', 'ini', 'powershell', 'nginx', 'plaintext:Teks biasa']
                .map(function (x) { var p = x.split(':'); return { value: p[0], text: p[1] || p[0].toUpperCase() }; }),
            formats: ['info', 'success', 'warning', 'danger'].reduce(function (o, k) { o['callout' + k] = { block: 'p', classes: 'callout ' + k, exact: true }; return o; }, {}),
            content_style: 'body{font-family:Inter,Segoe UI,Arial,sans-serif;font-size:15px;line-height:1.6;max-width:900px;margin:14px auto;padding:0 14px}img{max-width:100%;height:auto}table{border-collapse:collapse}td,th{border:1px solid #8886;padding:6px 10px}.callout{border-left:3px solid #0288d1;background:#0288d11f;padding:10px 14px}.callout.success{border-color:#178a3a;background:#178a3a1f}.callout.warning{border-color:#d9730d;background:#d9730d1f}.callout.danger{border-color:#c62828;background:#c628281f}',
            images_upload_handler: function (b) { return unggah(b.blob(), b.filename(), 'gambar').then(function (r) { return r.url; }); },
            setup: function (e) {
                ed = e;
                e.ui.registry.addButton('wkgambar', { icon: 'image', tooltip: 'Gambar', onAction: bukaGaleri });
                e.ui.registry.addButton('wktautan', { icon: 'bookmark', tooltip: 'Tautan ke isi wiki', onAction: bukaTautan });
                e.ui.registry.addButton('wkdrawio', { icon: 'edit-image', tooltip: 'Diagram draw.io (pilih diagram untuk mengubahnya)', onAction: function () { bukaDrawio(); } });
                e.ui.registry.addMenuButton('callout', { text: 'Catatan', fetch: function (cb) {
                    cb([['info', 'Info'], ['success', 'Berhasil'], ['warning', 'Peringatan'], ['danger', 'Bahaya']].map(function (x) {
                        return { type: 'menuitem', text: x[1], onAction: function () { e.formatter.toggle('callout' + x[0]); tandai(); } };
                    }));
                } });
                e.on('input change undo redo SetContent', function (x) { if (!x.initial && e.initialized) tandai(); });
                e.on('dblclick', function (x) { if (x.target.nodeName === 'IMG' && GAMBAR.test(x.target.src)) { x.preventDefault(); bukaDrawio(x.target, true); } });
                e.on('keydown', simpanCepat);
            }
        }).then(function () { berubah = false; versiUbah = 0; });
    }

    // ---- Ganti editor ----
    var ganti = id('wkGantiEditor');
    function tampilMode() {
        f.editor.value = mode;
        id('wkWys').hidden = mode === 'markdown';
        id('wkMd').hidden = mode !== 'markdown';
        ganti.textContent = mode === 'markdown' ? 'Ganti ke WYSIWYG' : 'Ganti ke Markdown';
        if (mode === 'markdown') { lihat(); return Promise.resolve(); }
        return mulaiTiny();
    }
    ganti.addEventListener('click', function () {
        if (mode === 'markdown') {
            var h = mdKeHtml(md.value);
            mode = 'wysiwyg';
            tampilMode().then(function () { if (ed) ed.setContent(h); else id('wkHtml').value = h; tandai(); });
            return;
        }
        W.tanya('Isi diubah ke Markdown. Format yang tidak dikenal Markdown (warna teks, lebar kolom tabel, posisi gambar) bisa hilang.', false).then(function (ya) {
            if (!ya) return;
            var d = new FormData();
            d.append('html', html());
            W.kirim('konversi', d).then(function (r) { md.value = r.markdown; mode = 'markdown'; tampilMode(); tandai(); }).catch(function (e) { W.gagal(e.message); });
        });
    });

    // ---- Simpan & draft ----
    function data() {
        var d = new FormData(f);
        d.set('html', html());
        d.set('editor', mode);
        if (mode !== 'markdown') d.set('markdown', '');
        return d;
    }
    function simpanDraft() {
        if (!berubah || menyimpan) return;
        var v = versiUbah, d = data();
        d.delete('lampiran[]');
        draftJalan = W.kirim('draft', d).then(function (r) {
            f.draft_id.value = r.draft_id;
            id('wkFormBuang').draft_id.value = r.draft_id;
            if (v === versiUbah) berubah = false;
            if (!menyimpan) status.textContent = 'Draft disimpan pukul ' + r.waktu;
            if (r.peringatan) { id('wkPeringatan').hidden = false; id('wkPeringatan').querySelector('span').textContent = r.peringatan; }
        }).catch(function (e) { if (!menyimpan) status.textContent = 'Draft gagal disimpan: ' + e.message; });
    }
    setInterval(simpanDraft, 30000);
    f.addEventListener('submit', function (e) {
        e.preventDefault();
        if (menyimpan) return;
        menyimpan = true;
        var b = id('wkSimpan');
        b.disabled = true;
        status.textContent = 'Menyimpan...';
        // tunggu draft & upload gambar tempelan yang masih berjalan
        draftJalan.then(function () { return ed && mode !== 'markdown' ? ed.uploadImages() : null; })
            .then(function () { return W.kirim('simpanHalaman', data()); })
            .then(function (r) { berubah = false; location.href = r.url; })
            .catch(function (x) { menyimpan = false; b.disabled = false; status.textContent = 'Belum tersimpan'; W.gagal(x.message); });
    });
    f.addEventListener('input', tandai);
    md.addEventListener('input', lihat);
    function simpanCepat(e) { if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') { e.preventDefault(); f.requestSubmit(); } }
    document.addEventListener('keydown', simpanCepat);
    window.addEventListener('beforeunload', function (e) { if (berubah) e.preventDefault(); });
    var buang = id('wkBuangDraft');
    if (buang) buang.addEventListener('click', function () {
        W.tanya('Hapus draft ini? Perubahan yang belum disimpan ke halaman akan hilang.', true).then(function (ya) { if (ya) { berubah = false; id('wkFormBuang').submit(); } });
    });
    document.querySelectorAll('[data-template]').forEach(function (b) {
        b.addEventListener('click', function () { W.ambil('template/' + b.dataset.template).then(function (r) { sisip(r.html, r.markdown); }).catch(function (e) { W.gagal(e.message); }); });
    });

    // tempel / jatuhkan gambar di Markdown
    function berkasMd(e, dt) {
        var g = Array.prototype.filter.call((dt && dt.files) || [], function (x) { return /^image\//.test(x.type); });
        if (!g.length) return;
        e.preventDefault();
        g.forEach(function (x) { unggah(x, x.name).then(function (r) { sisipGambar(r.url, r.nama); }).catch(function (y) { W.gagal(y.message); }); });
    }
    md.addEventListener('paste', function (e) { berkasMd(e, e.clipboardData); });
    md.addEventListener('drop', function (e) { berkasMd(e, e.dataTransfer); });
    document.querySelector('.wk-mdbar').addEventListener('click', function (e) {
        var b = e.target.closest('[data-md]');
        if (b) ({ gambar: bukaGaleri, tautan: bukaTautan, drawio: function () { bukaDrawio(); } })[b.dataset.md]();
    });

    // ---- Dialog ----
    document.querySelectorAll('.wk-dialog [data-tutup]').forEach(function (b) { b.addEventListener('click', function () { b.closest('dialog').close(); }); });
    var gal = id('wkGaleri'), hal = 1, cariGal = id('wkGalCari');
    function muatGaleri(ulang) {
        if (ulang) hal = 1;
        W.ambil('gambar?hal=' + hal + '&cari=' + encodeURIComponent(cariGal.value)).then(function (r) {
            var isi = id('wkGalIsi');
            if (ulang) isi.replaceChildren();
            r.gambar.forEach(function (g) {
                var fig = W.el('figure'), b = W.el('button'), img = W.el('img'), cap = W.el('figcaption', '', g.nama);
                b.type = 'button'; img.src = g.url; img.alt = g.nama; img.loading = 'lazy'; b.append(img); fig.title = g.nama + ', oleh ' + g.oleh;
                b.addEventListener('click', function () { gal.close(); sisipGambar(g.url, g.nama); });
                fig.append(b, cap);
                if (g.hapus) {
                    var h = W.el('button', 'hapus'); h.type = 'button'; h.setAttribute('aria-label', 'Hapus gambar ' + g.nama); h.append(W.el('i', 'ti ti-trash'));
                    var yakin = false; // klik dua kali: SweetAlert tertutup oleh <dialog>
                    h.addEventListener('click', function () {
                        if (!yakin) { yakin = true; h.style.width = 'auto'; h.style.padding = '0 8px'; h.textContent = 'Hapus?'; return; }
                        W.kirim('gambar/hapus/' + g.id, new FormData()).then(function () { fig.remove(); }).catch(function (e) { cap.textContent = e.message; cap.style.whiteSpace = 'normal'; h.remove(); });
                    });
                    fig.append(h);
                }
                isi.append(fig);
            });
            if (!isi.children.length) isi.append(W.el('p', 'wk-kosong', 'Belum ada gambar.'));
            id('wkGalLanjut').hidden = !r.lanjut;
        });
    }
    function bukaGaleri() { gal.showModal(); muatGaleri(true); }
    id('wkGalLanjut').addEventListener('click', function () { hal++; muatGaleri(); });
    var jedaGal;
    cariGal.addEventListener('input', function () { clearTimeout(jedaGal); jedaGal = setTimeout(function () { muatGaleri(true); }, 300); });
    id('wkGalUpload').addEventListener('change', function () {
        var fs = Array.prototype.slice.call(this.files);
        this.value = '';
        Promise.all(fs.map(function (x) { return unggah(x, x.name); })).then(function (r) { gal.close(); r.forEach(function (g) { sisipGambar(g.url, g.nama); }); }).catch(function (e) { gal.close(); W.gagal(e.message); });
    });

    var taut = id('wkTautan'), cariT = id('wkTautCari'), isiT = id('wkTautIsi'), jedaT;
    function bukaTautan() { taut.showModal(); cariT.value = ''; isiT.replaceChildren(); cariT.focus(); }
    cariT.addEventListener('input', function () {
        clearTimeout(jedaT);
        jedaT = setTimeout(function () {
            if (cariT.value.trim().length < 2) return;
            W.ambil('cari/cepat?q=' + encodeURIComponent(cariT.value)).then(function (r) {
                isiT.replaceChildren.apply(isiT, r.hasil.length ? r.hasil.map(function (h) {
                    var a = W.barisHasil(h);
                    a.setAttribute('data-no-loader', '');
                    a.addEventListener('click', function (e) {
                        e.preventDefault(); taut.close();
                        var teks = (mode === 'markdown' ? md.value.slice(md.selectionStart, md.selectionEnd) : ed.selection.getContent({ format: 'text' })) || h.judul;
                        sisip('<a href="' + aman(h.url) + '">' + aman(teks) + '</a>', '[' + teks.replace(/[\[\]]/g, '') + '](' + h.url + ')');
                    });
                    return a;
                }) : [W.el('p', 'wk-kosong', 'Tidak ada yang cocok.')]);
            });
        }, 250);
    });

    // ---- draw.io (aplikasi lokal di public/drawio) ----
    var lapis = id('wkDrawio'), bingkai = lapis.querySelector('iframe'), sumber = null, sasaran = null;
    function dataUri(blob) { return new Promise(function (ok) { var r = new FileReader(); r.onload = function () { ok(r.result); }; r.readAsDataURL(blob); }); }
    function bukaDrawio(img, diam) {
        if (!img && mode !== 'markdown' && ed) { var n = ed.selection.getNode(); if (n.nodeName === 'IMG' && GAMBAR.test(n.src)) img = n; }
        if (!img) { tampilDrawio(null, null); return; }
        fetch(img.src, { credentials: 'same-origin' }).then(function (r) { return r.blob(); }).then(function (b) {
            return b.text().then(function (t) {
                if (t.indexOf('mxfile') < 0 && t.indexOf('mxGraphModel') < 0) { if (!diam) tampilDrawio(null, null); return; }
                return dataUri(b).then(function (u) { tampilDrawio(u, img); });
            });
        });
    }
    function tampilDrawio(uri, img) {
        sumber = uri; sasaran = img;
        if (ed && ed.plugins.fullscreen && ed.plugins.fullscreen.isFullscreen()) ed.execCommand('mceFullScreen');
        lapis.hidden = false;
        document.body.append(lapis); // di atas sidebar & header
        bingkai.src = W.drawio + '?embed=1&proto=json&spin=1&libraries=1&saveAndExit=1&noSaveBtn=1&lang=id&stealth=1&libs=general;network;cisco19;citrix;rack;signs;arrows2;mockups' + (document.documentElement.classList.contains('dark') ? '&dark=1' : '');
    }
    function tutupDrawio() { lapis.hidden = true; bingkai.removeAttribute('src'); }
    window.addEventListener('message', function (e) {
        if (lapis.hidden || e.source !== bingkai.contentWindow || e.origin !== location.origin) return;
        var m;
        try { m = JSON.parse(e.data); } catch (x) { return; }
        var balas = function (o) { bingkai.contentWindow.postMessage(JSON.stringify(o), location.origin); };
        if (m.event === 'init') balas(sumber ? { action: 'load', xmlpng: sumber, autosave: 0 } : { action: 'load', xml: '', autosave: 0 });
        else if (m.event === 'save') balas({ action: 'export', format: 'xmlpng', xml: m.xml, spin: 'Menyimpan diagram', scale: 1, border: 8 });
        else if (m.event === 'exit') tutupDrawio();
        else if (m.event === 'export') {
            var b = atob(m.data.split(',')[1]), a = new Uint8Array(b.length);
            for (var i = 0; i < b.length; i++) a[i] = b.charCodeAt(i);
            unggah(new Blob([a], { type: 'image/png' }), 'diagram.png', 'drawio').then(function (r) {
                tutupDrawio();
                if (sasaran) {
                    var t = sasaran.closest('a');
                    ed.dom.setAttribs(sasaran, { src: r.url, 'data-mce-src': r.url, width: null, height: null });
                    if (t && GAMBAR.test(t.href)) ed.dom.setAttribs(t, { href: r.url, 'data-mce-href': r.url });
                    ed.undoManager.add(); tandai();
                } else { sisipGambar(r.url, 'Diagram'); }
            }).catch(function (x) { tutupDrawio(); W.gagal(x.message); });
        }
    });

    tampilMode().then(function () { if (!f.judul.value) f.judul.focus(); });
})();
