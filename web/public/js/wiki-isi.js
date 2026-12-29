/* Wiki JWI: perilaku umum semua halaman wiki (resources/views/wiki). Editor ada di wiki-editor.js */
(function () {
    'use strict';
    var W = window.WIKI || {};
    var $ = function (s, r) { return (r || document).querySelector(s); };
    var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
    var IKON = { rak: 'ti-books', buku: 'ti-book-2', bab: 'ti-bookmarks', halaman: 'ti-file-text' };

    W.el = function (tag, kelas, teks) {
        var e = document.createElement(tag);
        if (kelas) e.className = kelas;
        if (teks != null) e.textContent = teks;
        return e;
    };
    W.kirim = function (jalur, data) {
        return fetch(W.url + '/' + jalur, { method: 'POST', body: data, headers: { 'X-CSRF-TOKEN': W.token, 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(W.baca);
    };
    W.ambil = function (jalur) {
        return fetch(W.url + '/' + jalur, { headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }).then(W.baca);
    };
    W.baca = function (r) {
        return r.text().then(function (t) {
            var j;
            try { j = JSON.parse(t); } catch (e) { throw new Error('Server tidak membalas dengan benar (kode ' + r.status + '). Sesi login mungkin habis.'); }
            if (r.status === 419) throw new Error('Sesi halaman sudah kedaluwarsa. Muat ulang halaman lalu coba lagi.');
            if (!r.ok || !j.ok) throw new Error(j.pesan || 'Permintaan gagal.');
            return j;
        });
    };
    W.gagal = function (pesan) {
        if (window.Swal) Swal.fire({ icon: 'warning', title: 'Data Belum Bisa Disimpan', text: pesan });
    };
    W.tanya = function (pesan, hapus) {
        return Swal.fire({ icon: 'warning', title: 'Apakah Anda yakin?', text: pesan, showCancelButton: true, confirmButtonText: hapus ? 'Ya, Hapus!' : 'Ya, Lanjutkan', cancelButtonText: 'Batal', confirmButtonColor: hapus ? '#d33' : '#206ea7' })
            .then(function (r) { return r.isConfirmed; });
    };
    /* Baris hasil cari (dipakai kotak cari dan pemilih tautan di editor) */
    W.barisHasil = function (h) {
        var a = W.el('a', 'wk-item ringkas t-' + h.tipe), s = W.el('span');
        a.href = h.url;
        a.append(W.el('i', 'ti ' + IKON[h.tipe]), s);
        s.append(W.el('b', '', h.judul));
        if (h.buku) s.append(W.el('small', '', h.buku));
        return a;
    };

    // ---- Konfirmasi ----
    document.addEventListener('submit', function (e) {
        var f = e.target, t = f.dataset && f.dataset.tanya;
        if (!t || f._yakin) return;
        e.preventDefault();
        W.tanya(t, /^(Hapus|Pindahkan .* Sampah)/.test(t)).then(function (ya) {
            if (!ya) return;
            f._yakin = true;
            f.requestSubmit();
        });
    });

    // ---- Dropdown ----
    function tutupDrop(kecuali) {
        $$('.wk-drop.buka').forEach(function (d) {
            if (d === kecuali) return;
            d.classList.remove('buka');
            $('[data-drop]', d).setAttribute('aria-expanded', 'false');
        });
    }
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-drop]');
        var d = b && b.closest('.wk-drop');
        tutupDrop(d);
        if (d) b.setAttribute('aria-expanded', String(d.classList.toggle('buka')));
        var s = $('.wk-saran');
        if (s && !e.target.closest('.wk-cari')) s.hidden = true;
    });

    // ---- Saran pencarian ----
    var kotak = $('[data-saran]');
    if (kotak) {
        var saran = $('.wk-saran'), jeda, urutan = 0;
        kotak.addEventListener('input', function () {
            clearTimeout(jeda);
            var q = kotak.value.trim(), n = ++urutan;
            if (q.length < 2) { saran.hidden = true; return; }
            jeda = setTimeout(function () {
                W.ambil('cari/cepat?q=' + encodeURIComponent(q)).then(function (d) {
                    if (n !== urutan) return;
                    saran.replaceChildren.apply(saran, d.hasil.length ? d.hasil.map(W.barisHasil) : [W.el('p', 'wk-kosong', 'Tidak ada yang cocok.')]);
                    saran.hidden = false;
                }).catch(function () { saran.hidden = true; });
            }, 250);
        });
        kotak.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowDown' && !saran.hidden) { e.preventDefault(); var a = $('a', saran); if (a) a.focus(); }
        });
        saran.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowDown' && e.key !== 'ArrowUp') return;
            e.preventDefault();
            var k = document.activeElement, t = e.key === 'ArrowDown' ? k.nextElementSibling : k.previousElementSibling;
            (t || kotak).focus();
        });
    }

    // ---- Pintasan keyboard (nonaktif saat mengetik) ----
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { tutupDrop(); if ($('.wk-saran')) $('.wk-saran').hidden = true; }
        if (e.ctrlKey || e.metaKey || e.altKey || e.defaultPrevented || e.target.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName) || $('dialog[open], .swal2-container') || $('#wkEditor')) return;
        if (e.key === '/' && kotak) { e.preventDefault(); kotak.focus(); return; }
        var t = $$('[data-pintasan]').filter(function (x) { return x.dataset.pintasan === e.key; })[0];
        if (t) { e.preventDefault(); t.click(); }
    });
    $$('[data-pintasan]').forEach(function (t) {
        if (t.dataset.pintasan && !t.title) t.title = 'Pintasan: ' + t.dataset.pintasan.replace('Arrow', 'panah ').replace('Left', 'kiri').replace('Right', 'kanan');
    });

    // ---- Form: tag, buka/tutup, saring ----
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-tambah-baris], [data-hapus-baris]');
        if (!b) return;
        var w = b.closest('[data-tagform]'), baris = $$(':scope > div', w);
        if (b.hasAttribute('data-tambah-baris')) {
            var k = baris[0].cloneNode(true);
            $$('input', k).forEach(function (i) { i.value = ''; });
            w.insertBefore(k, b);
            $('input', k).focus();
        } else if (baris.length > 1) {
            b.parentElement.remove();
        } else {
            $$('input', baris[0]).forEach(function (i) { i.value = ''; });
        }
    });
    $$('[data-buka]').forEach(function (c) { c.addEventListener('change', function () { $(c.dataset.buka).hidden = !c.checked; }); });
    $$('[data-buka-nilai]').forEach(function (s) {
        var p = s.dataset.bukaNilai.split(':');
        s.addEventListener('change', function () { $(p[1]).hidden = s.value !== p[0]; });
    });
    $$('[data-saring]').forEach(function (i) {
        i.addEventListener('input', function () {
            var q = i.value.toLowerCase();
            $$(i.dataset.saring).forEach(function (l) { l.hidden = l.textContent.toLowerCase().indexOf(q) < 0; });
        });
        i.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    });

    // ---- Seret & lepas (susun buku di rak, urutkan isi buku) ----
    function seret(wadah, boleh, selesai) {
        var kini = null;
        wadah.addEventListener('dragstart', function (e) {
            kini = e.target.closest && e.target.closest('li');
            if (!kini) return;
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', kini.dataset.id);
            setTimeout(function () { if (kini) kini.classList.add('diseret'); }, 0);
        });
        wadah.addEventListener('dragover', function (e) {
            if (!kini) return;
            var li = e.target.closest('li'), ul = e.target.closest('ul');
            if (li === kini || (li && kini.contains(li)) || !ul || !wadah.contains(ul)) return;
            e.preventDefault();
            if (li) {
                if (!boleh(kini, li.parentElement)) return;
                var k = (li.firstElementChild || li).getBoundingClientRect();
                li.parentElement.insertBefore(kini, e.clientY < k.top + k.height / 2 ? li : li.nextSibling);
            } else if (boleh(kini, ul)) {
                ul.appendChild(kini);
            }
        });
        wadah.addEventListener('drop', function (e) { if (kini) e.preventDefault(); });
        wadah.addEventListener('dragend', function () { if (kini) kini.classList.remove('diseret'); kini = null; selesai(); });
    }
    var pilih = $('[data-pilihbuku]');
    if (pilih) {
        var kiri = $('[data-kolom=rak]', pilih), lain = $('[data-kolom=lain]', pilih);
        var catat = function () { $('[name=buku_urut]', pilih).value = $$('li', kiri).map(function (l) { return l.dataset.id; }).join(','); };
        seret(pilih, function () { return true; }, catat);
        pilih.addEventListener('click', function (e) {
            var b = e.target.closest('li button');
            if (!b) return;
            var li = b.closest('li');
            (li.parentElement === kiri ? lain : kiri).appendChild(li);
            catat();
        });
    }
    var susun = $('[data-susun]');
    if (susun) {
        var anak = function (ul) { return $$(':scope > li', ul); };
        var simpan = function () {
            $('[name=susunan]').value = JSON.stringify(anak(susun).map(function (l) {
                var ul = $(':scope > ul', l), o = { id: +l.dataset.id };
                if (ul) o.halaman = anak(ul).map(function (h) { return +h.dataset.id; });
                return o;
            }));
        };
        seret(susun, function (li, ul) { return ul === susun || li.dataset.tipe === 'halaman'; }, simpan);
        susun.addEventListener('click', function (e) {
            var b = e.target.closest('[data-naik], [data-turun]');
            if (!b) return;
            var li = b.closest('li'), naik = b.hasAttribute('data-naik'), ttg = naik ? li.previousElementSibling : li.nextElementSibling, ul = li.parentElement;
            if (ttg) {
                var dalam = li.dataset.tipe === 'halaman' && ttg.dataset.tipe === 'bab' && $(':scope > ul', ttg);
                if (dalam) { naik ? dalam.append(li) : dalam.prepend(li); } else { ul.insertBefore(li, naik ? ttg : ttg.nextElementSibling); }
            } else if (ul !== susun) {
                var bab = ul.closest('li');
                susun.insertBefore(li, naik ? bab : bab.nextElementSibling);
            }
            simpan();
            b.focus();
        });
        document.addEventListener('click', function (e) {
            var b = e.target.closest('[data-urutkan]');
            if (!b) return;
            var k = b.dataset.urutkan, ulang = b._k === k; // klik kedua membalik urutan
            b._k = ulang ? null : k;
            [susun].concat($$('ul', susun)).forEach(function (ul) {
                var l = anak(ul);
                if (k.indexOf('bab-') === 0) {
                    var v = function (x) { return (x.dataset.tipe === 'bab') === (k === 'bab-awal') ? 0 : 1; };
                    l.sort(function (a, c) { return v(a) - v(c); });
                } else {
                    l.sort(function (a, c) { return a.dataset[k].localeCompare(c.dataset[k], 'id', { numeric: true }) * (ulang ? -1 : 1); });
                }
                l.forEach(function (x) { ul.appendChild(x); });
            });
            simpan();
        });
        simpan();
    }

    // ---- Sinkron otomatis selama Wiki JWI terbuka (cadangan bila cron tidak ada; server yang menentukan waktunya) ----
    (function otomatis(jeda) {
        setTimeout(function () {
            if (document.hidden) { otomatis(120000); return; }
            W.kirim('sinkron/otomatis', new FormData()).then(function (r) { otomatis(r.sisa ? 1000 : 120000); }).catch(function () { otomatis(600000); });
        }, jeda);
    })(4000);

    // ---- Sinkron dari wiki sumber (halaman Pengaturan) ----
    var sin = $('#wkSinkron');
    if (sin) sin.addEventListener('click', function () {
        var st = $('#wkSinkronStatus'), jml = { baru: 0, ubah: 0, hapus: 0 }, catatan = [];
        sin.disabled = true;
        st.textContent = 'Membaca daftar isi wiki.jwi.id...';
        (function lanjut() {
            W.kirim('sinkron', new FormData()).then(function (r) {
                Object.keys(jml).forEach(function (k) { jml[k] += r[k]; });
                catatan = catatan.concat(r.peringatan);
                if (r.sisa) { st.textContent = (jml.baru + jml.ubah) + ' halaman selesai, ' + r.sisa + ' lagi. Biarkan halaman ini terbuka.'; lanjut(); return; }
                st.textContent = 'Selesai: ' + jml.baru + ' halaman baru, ' + jml.ubah + ' diperbarui, ' + jml.hapus + ' dihapus' + (r.bentrok ? ', ' + r.bentrok + ' berubah di kedua tempat (muat ulang untuk memilih)' : '') + '.';
                catatan.forEach(function (c) { st.append(W.el('div', '', c)); });
                sin.disabled = false;
            }).catch(function (e) { sin.disabled = false; st.textContent = 'Berhenti: ' + e.message; });
        })();
    });

    // ---- Komentar ----
    var fk = $('#formKomentar');
    if (fk) {
        var info = $('.wk-membalas', fk);
        document.addEventListener('click', function (e) {
            var b = e.target.closest('[data-balas]'), u = e.target.closest('[data-ubah-komentar]');
            if (b) {
                fk.induk_id.value = b.dataset.balas;
                $('b', info).textContent = b.dataset.nama;
                info.hidden = false;
                fk.isi.focus();
            }
            if (u) { var f = $('form:not(.wk-form1)', u.closest('.wk-komen')); f.hidden = !f.hidden; if (!f.hidden) f.isi.focus(); }
        });
        $('button', info).addEventListener('click', function () { fk.induk_id.value = ''; info.hidden = true; });
    }

    // ---- Isi halaman ----
    function salin(teks, tombol) {
        var selesai = function () { var l = tombol.innerHTML; tombol.textContent = 'Tersalin'; setTimeout(function () { tombol.innerHTML = l; }, 1500); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(teks).then(selesai); return; }
        var t = W.el('textarea'); // http biasa: clipboard API tidak tersedia
        t.value = teks; t.style.position = 'fixed'; t.style.opacity = '0';
        document.body.append(t); t.select(); document.execCommand('copy'); t.remove(); selesai();
    }
    $$('.wk-konten').forEach(function (isi) {
        if (isi.id === 'wkPratinjau') return;
        $$('table', isi).forEach(function (t) {
            if (t.parentElement.closest('table')) return;
            var g = W.el('div', 'wk-gulir'); t.before(g); g.append(t);
        });
        $$('pre', isi).forEach(function (p) {
            var g = W.el('div', 'wk-kode'), b = W.el('button', 'no-print', 'Salin'), c = $('code', p) || p, teks = c.textContent;
            b.type = 'button'; p.before(g); g.append(b, p);
            b.addEventListener('click', function () { salin(teks, b); });
            if (window.hljs && $('code', p) && teks.length < 60000) {
                var m = /language-([\w+#.-]+)/.exec(c.className);
                if (m && !hljs.getLanguage(m[1])) c.className = 'nohighlight';
                hljs.highlightElement(c);
            }
        });
        $$('h1[id],h2[id],h3[id],h4[id],h5[id],h6[id]', isi).forEach(function (h) {
            var b = W.el('button', 'wk-jangkar no-print'); b.type = 'button'; b.title = 'Salin tautan ke bagian ini'; b.setAttribute('aria-label', b.title);
            b.append(W.el('i', 'ti ti-link')); h.append(b);
            b.addEventListener('click', function () { history.replaceState(null, '', '#' + h.id); salin(location.href, b); });
        });
        $$('img', isi).forEach(function (g) {
            g.loading = 'lazy';
            var a = g.closest('a');
            if (a && !/\/Wiki\/gambar\/\d+$/i.test(a.href)) return;
            g.classList.add('bisa-besar');
            g.addEventListener('click', function (e) {
                e.preventDefault();
                var d = W.el('dialog', 'wk-besar'), i = W.el('img'); i.src = a ? a.href : g.src; i.alt = g.alt; d.append(i); document.body.append(d);
                d.addEventListener('click', function () { d.close(); }); d.addEventListener('close', function () { d.remove(); }); d.showModal();
            });
        });
    });
    var toc = $$('.wk-toc a');
    if (toc.length && 'IntersectionObserver' in window) {
        var pantau = new IntersectionObserver(function (es) {
            es.forEach(function (x) {
                if (!x.isIntersecting) return;
                toc.forEach(function (a) { a.classList.toggle('kini', a.getAttribute('href') === '#' + x.target.id); });
            });
        }, { rootMargin: '-80px 0px -70% 0px' });
        toc.forEach(function (a) { var t = document.getElementById(a.getAttribute('href').slice(1)); if (t) pantau.observe(t); });
    }
    // buka lagi bagian <details> bila tautan menuju ke dalamnya
    if (location.hash) {
        var tuju = document.getElementById(decodeURIComponent(location.hash.slice(1)));
        for (var d = tuju && tuju.closest('details'); d; d = d.parentElement.closest('details')) d.open = true;
        if (tuju) tuju.scrollIntoView();
    }
})();
