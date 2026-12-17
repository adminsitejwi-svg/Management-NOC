// Viewer Data Topologi: mode interaktif draw.io (viewer-static.min.js) dan cadangan gambar PNG.
(() => {
    const xmlEl = document.getElementById('xml');
    if (!xmlEl) return;

    const XML = JSON.parse(xmlEl.textContent || '""');
    const viewerEl = document.getElementById('viewer');
    const gambarEl = document.getElementById('gambar');
    const zoomEl = document.getElementById('zoom');
    const hintEl = document.getElementById('petunjuk');
    const gagalEl = document.getElementById('gagal');
    const img = gambarEl?.querySelector('img') || null;
    const zoomVal = zoomEl?.querySelector('span') || null;
    const tombolInteraktif = document.querySelector('[data-mode="interaktif"]');
    const tombolGambar = document.querySelector('[data-mode="gambar"]');

    let viewerOk = false;
    let viewerGraph = null;
    let skala = 1;

    const setMode = (mode) => {
        if (tombolInteraktif) tombolInteraktif.setAttribute('aria-pressed', String(mode === 'interaktif'));
        if (tombolGambar) tombolGambar.setAttribute('aria-pressed', String(mode === 'gambar'));
    };

    const pasDiagram = () => {
        if (!viewerGraph) return;
        viewerGraph.maxFitScale = 1.5;
        viewerGraph.fit(30);
        viewerGraph.center(true, true);
    };

    const tampilGagal = () => {
        if (viewerEl) viewerEl.hidden = true;
        if (gambarEl) gambarEl.hidden = true;
        if (zoomEl) zoomEl.hidden = true;
        if (hintEl) hintEl.hidden = true;
        if (gagalEl) gagalEl.hidden = false;
    };

    const setSkala = (s) => {
        if (!img || !img.naturalWidth) return;
        skala = Math.min(4, Math.max(0.1, s));
        img.style.width = Math.round(img.naturalWidth * skala) + 'px';
        if (zoomVal) zoomVal.textContent = Math.round(skala * 100) + '%';
    };

    const skalaPas = () => {
        if (!img || !img.naturalWidth || !gambarEl) return 1;
        return Math.min(1, (gambarEl.clientWidth - 40) / img.naturalWidth, (gambarEl.clientHeight - 40) / img.naturalHeight);
    };

    const tampilGambar = () => {
        if (!img || !gambarEl) return false;
        if (viewerEl) viewerEl.hidden = true;
        if (gagalEl) gagalEl.hidden = true;
        gambarEl.hidden = false;
        if (zoomEl) zoomEl.hidden = false;
        if (hintEl) {
            hintEl.hidden = false;
            hintEl.textContent = hintEl.dataset.gambar || '';
        }
        const mulai = () => setSkala(skalaPas());
        if (img.complete && img.naturalWidth) mulai();
        else img.addEventListener('load', mulai, { once: true });
        setMode('gambar');
        return true;
    };

    const tampilViewer = () => {
        if (!XML || !viewerEl || typeof GraphViewer === 'undefined') return false;
        try {
            if (!viewerOk) {
                viewerEl.className = 'mxgraph';
                viewerEl.setAttribute('data-mxgraph', JSON.stringify({
                    xml: XML,
                    toolbar: 'zoom pages layers',
                    'toolbar-nohide': true,
                    nav: true,
                    resize: false,
                    'auto-fit': true,
                    center: true,
                    highlight: '#04a9f5',
                }));
                GraphViewer.createViewerForElement(viewerEl, (v) => {
                    viewerGraph = v && v.graph;
                    if (!viewerGraph) return;
                    Object.assign(viewerEl.style, {
                        position: 'absolute',
                        left: '0',
                        right: '0',
                        top: '0',
                        bottom: '0',
                        width: 'auto',
                        height: 'auto',
                        maxWidth: 'none',
                        overflow: 'hidden',
                    });
                    const zo = viewerEl.querySelector('[title="Zoom Out"]');
                    if (zo && zo.parentNode) {
                        Object.assign(zo.parentNode.style, { width: 'auto', left: '0', right: '0' });
                    }
                    pasDiagram();
                    window.addEventListener('resize', pasDiagram);
                });
                viewerOk = true;
                setTimeout(() => {
                    if (!viewerEl.querySelector('svg')) {
                        viewerOk = false;
                        if (!tampilGambar()) tampilGagal();
                    }
                }, 3000);
                viewerEl.addEventListener('wheel', (e) => {
                    if (!viewerGraph) return;
                    e.preventDefault();
                    if (e.deltaY < 0) viewerGraph.zoomIn();
                    else viewerGraph.zoomOut();
                }, { passive: false });
            }
            viewerEl.hidden = false;
            if (gambarEl) gambarEl.hidden = true;
            if (zoomEl) zoomEl.hidden = true;
            if (gagalEl) gagalEl.hidden = true;
            if (hintEl) {
                hintEl.hidden = false;
                hintEl.textContent = hintEl.dataset.interaktif || '';
            }
            setMode('interaktif');
            return true;
        } catch (err) {
            console.error(err);
            return false;
        }
    };

    if (img && gambarEl) {
        if (zoomEl) {
            zoomEl.addEventListener('click', (e) => {
                const b = e.target.closest('button[data-z]');
                if (!b) return;
                const z = Number(b.dataset.z);
                setSkala(z === 0 ? skalaPas() : skala * (z > 0 ? 1.25 : 0.8));
            });
        }
        gambarEl.addEventListener('wheel', (e) => {
            if (!e.ctrlKey) return;
            e.preventDefault();
            setSkala(skala * (e.deltaY < 0 ? 1.1 : 0.9));
        }, { passive: false });

        let drag = null;
        gambarEl.addEventListener('mousedown', (e) => {
            drag = { x: e.clientX, y: e.clientY, l: gambarEl.scrollLeft, t: gambarEl.scrollTop };
            gambarEl.style.cursor = 'grabbing';
        });
        window.addEventListener('mouseup', () => {
            drag = null;
            gambarEl.style.cursor = 'grab';
        });
        window.addEventListener('mousemove', (e) => {
            if (!drag) return;
            gambarEl.scrollLeft = drag.l - (e.clientX - drag.x);
            gambarEl.scrollTop = drag.t - (e.clientY - drag.y);
        });
    }

    if (tombolInteraktif) {
        tombolInteraktif.addEventListener('click', () => {
            if (!tampilViewer()) tampilGambar();
        });
    }
    if (tombolGambar) {
        tombolGambar.addEventListener('click', tampilGambar);
    }

    const layarPenuh = document.getElementById('layar-penuh');
    if (layarPenuh) {
        layarPenuh.addEventListener('click', () => {
            if (document.fullscreenElement) document.exitFullscreen();
            else if (document.documentElement.requestFullscreen) document.documentElement.requestFullscreen();
        });
    }

    if (!tampilViewer() && !tampilGambar()) tampilGagal();
})();
