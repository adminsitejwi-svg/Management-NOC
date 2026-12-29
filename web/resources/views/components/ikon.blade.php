@props(['nama'])
<svg {{ $attributes }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($nama)
        @case('mata') <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/> @break
        @case('mata-tutup') <path d="M9.9 5.2A10 10 0 0 1 12 5c6.4 0 10 7 10 7a17 17 0 0 1-3 3.8M6.2 6.2A16.5 16.5 0 0 0 2 12s3.6 7 10 7a10 10 0 0 0 5.8-1.8M9.9 9.9a3 3 0 0 0 4.2 4.2M3 3l18 18"/> @break
        @case('panah') <path d="M5 12h14M13 6l6 6-6 6"/> @break
        @case('bulan') <path d="M20 14.5A8.5 8.5 0 0 1 9.5 4 8.5 8.5 0 1 0 20 14.5Z"/> @break
        @case('matahari') <circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/> @break
        @case('menu') <path d="M4 6h16M4 12h16M4 18h16"/> @break
        @case('silang') <path d="m6 6 12 12M18 6 6 18"/> @break
        @case('server') <rect x="3" y="4" width="18" height="7" rx="2"/><rect x="3" y="13" width="18" height="7" rx="2"/><path d="M7 7.5h.01M7 16.5h.01"/> @break
        @case('kisi') <path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z"/> @break
        @case('tambah') <path d="M12 5v14M5 12h14"/> @break
        @case('dasbor') <rect x="4" y="4" width="6" height="7" rx="1"/><rect x="14" y="4" width="6" height="4" rx="1"/><rect x="4" y="15" width="6" height="5" rx="1"/><rect x="14" y="12" width="6" height="8" rx="1"/> @break
        @case('awan-ada') <path d="M11 18H6.7C4 18 2 16 2 13.5S4 9 6.7 9c.4-1.7 1.8-3.2 3.6-3.7 1.9-.6 4-.2 5.5 1 1.5 1.2 2.1 3 1.8 4.7h1c1.4 0 2.5.9 3.1 2"/><path d="m15 19 2 2 4-4"/> @break
        @case('awan-mati') <path d="M9.6 5.5l.7-.2c1.9-.6 4-.2 5.5 1 1.5 1.2 2.1 3 1.8 4.7h1a3.5 3.5 0 0 1 2.4 6M18 18H6.7C4 18 2 16 2 13.5S4 9 6.7 9c.1-.6.4-1.1.7-1.6M3 3l18 18"/> @break
        @case('grafik-garis') <path d="M4 19h16M4 15l4-6 4 2 4-5 4 4"/> @break
        @case('antena') <path d="M6 18v-3M10 18v-6M14 18V9M18 18V6"/> @break
        @case('rata-rata') <path d="M3 21 21 3"/><circle cx="12" cy="12" r="8"/> @break
        @case('tren-turun') <path d="m3 7 6 6 4-4 8 8"/><path d="M21 10v7h-7"/> @break
        @case('tren-naik') <path d="m3 17 6-6 4 4 8-8"/><path d="M14 7h7v7"/> @break
        @case('aktivitas') <path d="M3 12h4l3 8 4-16 3 8h4"/> @break
        @case('denyut') <rect x="3" y="4" width="18" height="16" rx="2"/><path d="M6 12h3l2-4 3 8 2-4h2"/> @break
        @case('bola') <circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c5 5.5 5 12.5 0 18M12 3c-5 5.5-5 12.5 0 18"/> @break
        @case('grafik') <path d="M4 20h16M6 16v-3M11 16v-6M16 16v-4M4 9l5-4 4 2 7-4"/> @break
        @case('perisai') <path d="M12 3 5 6v5c0 4.5 3 8 7 10 4-2 7-5.5 7-10V6ZM9 12l2 2 4-4"/> @break
        @case('seru') <circle cx="12" cy="12" r="9"/><path d="M12 7v6M12 16.5h.01"/> @break
        @case('lonceng-mati') <path d="M8.500 4.200A6 6 0 0 1 18 9.200V14M6 9.500V17l-2 1h14M10 21h4M3 3l18 18"/> @break
        @case('saring') <path d="M4 5h16l-6 7.500V18l-4 2v-7.500Z"/> @break
        @case('segitiga') <path d="M12 4 3 20h18ZM12 10v4M12 17h.01"/> @break
        @case('papan') <rect x="5" y="5" width="14" height="16" rx="2"/><path d="M9 3h6v4H9ZM9 12h6M9 16h4"/> @break
        @case('tiket') <path d="M3 7h18v3.5a1.5 1.5 0 0 0 0 3V17H3v-3.5a1.5 1.5 0 0 0 0-3ZM14 7v10"/> @break
        @case('kalender') <rect x="4" y="5" width="16" height="16" rx="2"/><path d="M4 10h16M8 3v4M16 3v4M8 14h.01M12 14h.01M16 14h.01M8 17.5h.01M12 17.5h.01"/> @break
        @case('kalender-jam') <path d="M11 21H6a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v4M4 10h16M8 3v4M16 3v4"/><circle cx="17" cy="17" r="4"/><path d="M17 15.5V17l1 1"/> @break
        @case('riwayat') <path d="M4 5v5h5M4.5 10A8 8 0 1 1 4 13M12 8v5l3 2"/> @break
        @case('jam') <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/> @break
        @case('daftar') <path d="m3 6 1.5 1.5L7 5M3 12l1.5 1.5L7 11M3 18l1.5 1.5L7 17M11 6.5h10M11 12.5h10M11 18.5h10"/> @break
        @case('dokumen') <path d="M6 3h9l4 4v14H6ZM9 11h7M9 15h7"/> @break
        @case('database') <ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v12c0 1.7 3 3 7 3s7-1.3 7-3V6M5 12c0 1.7 3 3 7 3s7-1.3 7-3"/> @break
        @case('orang') <circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.5 2.5-6 6-6s6 2.5 6 6M15.5 4.8a3.5 3.5 0 0 1 0 6.4M17.5 14.5c2.2.8 3.5 2.9 3.5 5.5"/> @break
        @case('toko') <path d="M4 10v10h16V10M3 9l2-5h14l2 5a3 3 0 0 1-6 0 3 3 0 0 1-6 0 3 3 0 0 1-6 0ZM9 20v-5h6v5"/> @break
        @case('buku') <path d="M12 6c-2-1.5-5-2-9-2v14c4 0 7 .5 9 2 2-1.5 5-2 9-2V4c-4 0-7 .5-9 2ZM12 6v14"/> @break
        @case('gigi') <path d="M4 7h9M17 7h3M4 17h3M11 17h9"/><circle cx="15" cy="7" r="2.5"/><circle cx="9" cy="17" r="2.5"/> @break
        @case('cari') <circle cx="10.5" cy="10.5" r="6.5"/><path d="m15.5 15.5 5 5"/> @break
        @case('lonceng') <path d="M6 17V11a6 6 0 0 1 12 0v6l2 1H4ZM10 21h4M12 3v2"/> @break
        @case('palet') <path d="M12 3a9 9 0 1 0 0 18c1.5 0 2-1 1.5-2.2-.6-1.6.3-2.8 2-2.8H18a3 3 0 0 0 3-3c0-5.5-4-10-9-10Z"/><path d="M7.5 12h.01M9.5 7.5h.01M14.5 7.5h.01M17 11h.01"/> @break
        @case('titik') <path d="M5 12h.01M12 12h.01M19 12h.01"/> @break
        @case('bawah') <path d="m7 10 5 5 5-5"/> @break
        @case('kanan') <path d="m10 7 5 5-5 5"/> @break
        @case('kiri') <path d="m14 7-5 5 5 5"/> @break
        @case('keluar') <path d="M14 4h5v16h-5M4 12h10M10 8l4 4-4 4"/> @break
        @case('centang') <path d="m5 12.5 4.5 4.5L19 7.5"/> @break
        @case('jeda') <path d="M9 6v12M15 6v12"/> @break
        @case('ubah') <path d="m4 20 1-4L16 5l3 3L8 19Z"/> @break
        @case('segar') <path d="M20 5v5h-5M4 19v-5h5M19.5 10A8 8 0 0 0 6 6.5M4.5 14A8 8 0 0 0 18 17.5"/> @break
        @case('layar') <rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/> @break
        @case('jaringan') <rect x="9" y="3" width="6" height="5" rx="1"/><rect x="3" y="16" width="6" height="5" rx="1"/><rect x="15" y="16" width="6" height="5" rx="1"/><path d="M12 8v4M6 16v-4h12v4"/> @break
        @case('lipat') <rect x="4" y="5" width="16" height="14" rx="2"/><path d="M9 5v14M15 10l-2 2 2 2"/> @break
        @case('orang-atur') <circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.5 2.5-6 6-6 1 0 1.8.2 2.6.5"/><circle cx="17" cy="17" r="2"/><path d="M17 13v1.5M17 19.5V21M13 17h1.5M19.5 17H21"/> @break
        @case('kunci') <rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4M12 15v2"/> @break
        @case('anak-kunci') <path d="M16.555 3.843l3.602 3.602a2.877 2.877 0 0 1 0 4.069l-2.643 2.643a2.877 2.877 0 0 1 -4.069 0l-.301 -.301l-6.558 6.558a2 2 0 0 1 -1.239 .578l-.175 .008h-1.172a1 1 0 0 1 -.993 -.883l-.007 -.117v-1.172a2 2 0 0 1 .467 -1.284l.119 -.13l.414 -.414h2v-2h2v-2l2.144 -2.144l-.301 -.301a2.877 2.877 0 0 1 0 -4.069l2.643 -2.643a2.877 2.877 0 0 1 4.069 0zM15 9h.01"/> @break
        @case('sampah') <path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/> @break
        @case('kartu') <rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M6 16c.4-1.4 1.5-2 3-2s2.6.6 3 2M15 10h3M15 14h3"/> @break
        @case('permata') <path d="M7 4h10l4 5-9 11L3 9ZM3 9h18M9 9l3 11 3-11-3-5Z"/> @break
        @case('keluar-tab') <path d="M14 4h6v6M20 4l-9 9M18 14v6H4V6h6"/> @break
        @case('folder') <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2Z"/> @break
        @case('folder-tambah') <path d="M3 7a2 2 0 0 1 2-2h4l2 2h8a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2ZM12 10.5v5M9.5 13h5"/> @break
        @case('gedung') <path d="M4 21V5l9-2v18M13 9l7 2v10M3 21h18M7.5 8h2M7.5 12h2M7.5 16h2M16.5 14h.01M16.5 17.5h.01"/> @break
        @case('unduh') <path d="M12 4v11M7.5 11l4.5 4.5 4.5-4.5M5 20h14"/> @break
        @case('unggah') <path d="M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2 -2v-2M7 9l5 -5l5 5M12 4l0 12"/> @break
        @case('colok') <path d="M9 3v5M15 3v5M6 8h12v3a6 6 0 0 1-12 0ZM12 17v4"/> @break
        @case('info') <circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/> @break
        @case('topologi') <path d="M10 19a2 2 0 1 0 -4 0a2 2 0 0 0 4 0zM18 5a2 2 0 1 0 -4 0a2 2 0 0 0 4 0zM10 5a2 2 0 1 0 -4 0a2 2 0 0 0 4 0zM6 12a2 2 0 1 0 -4 0a2 2 0 0 0 4 0zM18 19a2 2 0 1 0 -4 0a2 2 0 0 0 4 0zM14 12a2 2 0 1 0 -4 0a2 2 0 0 0 4 0zM22 12a2 2 0 1 0 -4 0a2 2 0 0 0 4 0zM6 12h4M14 12h4M15 7l-2 3M9 7l2 3M11 14l-2 3M13 14l2 3"/> @break
        @case('ubah-tambah') <path d="M4 20h4l10.5 -10.5a2.828 2.828 0 1 0 -4 -4l-10.5 10.5v4M13.5 6.5l4 4M16 19h6M19 16v6"/> @break
        @case('sunting') <path d="M7 7h-1a2 2 0 0 0 -2 2v9a2 2 0 0 0 2 2h9a2 2 0 0 0 2 -2v-1M20.385 6.585a2.1 2.1 0 0 0 -2.97 -2.97l-8.415 8.385v3h3l8.385 -8.415zM16 5l3 3"/> @break
        @case('simpan') <path d="M6 4h10l4 4v10a2 2 0 0 1 -2 2h-12a2 2 0 0 1 -2 -2v-12a2 2 0 0 1 2 -2M12 14m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0M14 4l0 4l-6 0l0 -4"/> @break
        @case('gambar') <path d="M15 8h.01M3 6a3 3 0 0 1 3 -3h12a3 3 0 0 1 3 3v12a3 3 0 0 1 -3 3h-12a3 3 0 0 1 -3 -3v-12zM3 16l5 -5c.928 -.893 2.072 -.893 3 0l5 5M14 14l1 -1c.928 -.893 2.072 -.893 3 0l3 3"/> @break
        @case('layar-penuh') <path d="M4 8v-2a2 2 0 0 1 2 -2h2M4 16v2a2 2 0 0 0 2 2h2M16 4h2a2 2 0 0 1 2 2v2M16 20h2a2 2 0 0 0 2 -2v-2"/> @break
        @case('kurang') <path d="M5 12l14 0"/> @break
        @case('pas-layar') <path d="M5 9l4 0l0 -4M3 3l6 6M5 15l4 0l0 4M3 21l6 -6M19 9l-4 0l0 -4M15 9l6 -6M19 15l-4 0l0 4M15 15l6 6"/> @break
        @case('panah-kiri') <path d="M5 12l14 0M5 12l6 6M5 12l6 -6"/> @break
        @case('awan-centang') <path d="M11 18.004h-4.343c-2.572 -.004 -4.657 -2.011 -4.657 -4.487c0 -2.475 2.085 -4.482 4.657 -4.482c.393 -1.762 1.794 -3.2 3.675 -3.773c1.88 -.572 3.956 -.193 5.444 1c1.488 1.19 2.162 3.007 1.77 4.769h.99c1.388 0 2.585 .82 3.138 2.007M15 19l2 2l4 -4"/> @break
        @case('putar') <path d="M12 3a9 9 0 1 0 9 9"/> @break
        @case('colok-putus') <path d="M20 16l-4 4M7 12l5 5l-1.5 1.5a3.536 3.536 0 1 1 -5 -5l1.5 -1.5zM17 12l-5 -5l1.5 -1.5a3.536 3.536 0 1 1 5 5l-1.5 1.5zM3 21l2.5 -2.5M18.5 5.5l2.5 -2.5M10 11l-2 2M13 14l-2 2M16 16l4 4"/> @break
        @case('jari') <path d="M8 13v-8.5a1.5 1.5 0 0 1 3 0v7.5M11 11.5v-2a1.5 1.5 0 1 1 3 0v2.5M14 10.5a1.5 1.5 0 0 1 3 0v1.5M17 11.5a1.5 1.5 0 0 1 3 0v4.5a6 6 0 0 1 -6 6h-2h.208a6 6 0 0 1 -5.012 -2.7a69.74 69.74 0 0 1 -.196 -.3c-.312 -.479 -1.407 -2.388 -3.286 -5.728a1.5 1.5 0 0 1 .536 -2.022a1.867 1.867 0 0 1 2.28 .28l1.47 1.47"/> @break
        @case('tukar') <path d="M7 10h14l-4 -4M17 14h-14l4 4"/> @break
        @case('klip') <path d="M15 7l-6.5 6.5a1.5 1.5 0 0 0 3 3l6.5 -6.5a3 3 0 0 0 -6 -6l-6.5 6.5a4.5 4.5 0 0 0 9 9l6.5 -6.5"/> @break
        @case('sambung') <path d="M7 12l5 5l-1.5 1.5a3.536 3.536 0 1 1 -5 -5l1.5 -1.5zM17 12l-5 -5l1.5 -1.5a3.536 3.536 0 1 1 5 5l-1.5 1.5zM3 21l2.5 -2.5M18.5 5.5l2.5 -2.5M10 11l-2 2M13 14l-2 2"/> @break
        @case('centang-bulat') <path d="M3 12a9 9 0 1 0 18 0a9 9 0 1 0 -18 0M9 12l2 2l4 -4"/> @break
        @case('silang-bulat') <path d="M3 12a9 9 0 1 0 18 0a9 9 0 1 0 -18 0M10 10l4 4m0 -4l-4 4"/> @break
        @case('batang') <path d="M3 13a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v6a1 1 0 0 1 -1 1h-4a1 1 0 0 1 -1 -1zM15 9a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v10a1 1 0 0 1 -1 1h-4a1 1 0 0 1 -1 -1zM9 5a1 1 0 0 1 1 -1h4a1 1 0 0 1 1 1v14a1 1 0 0 1 -1 1h-4a1 1 0 0 1 -1 -1zM4 20h14"/> @break
        @case('naik-turun') <path d="M17 3l0 18M10 18l-3 3l-3 -3M7 21l0 -18M20 6l-3 -3l-3 3"/> @break
        @case('grafik-area') <path d="M4 19l4 -6l4 2l4 -5l4 4l0 5l-16 0M4 12l3 -4l4 2l5 -6l4 4"/> @break
        @case('panah-bawah') <path d="M12 5l0 14M18 13l-6 6M6 13l6 6"/> @break
        @case('panah-atas') <path d="M12 5l0 14M18 11l-6 -6M6 11l6 -6"/> @break
        @case('cabut') <path d="M16.123 16.092l-.177 .177a5.81 5.81 0 1 1 -8.215 -8.215l.159 -.159M4 20l3.5 -3.5M15 4l-3.5 3.5M20 9l-3.5 3.5M3 3l18 18"/> @break
        @case('putus') <path d="M17 22v-2M9 15l6 -6M11 6l.463 -.536a5 5 0 0 1 7.071 7.072l-.534 .464M13 18l-.397 .534a5.068 5.068 0 0 1 -7.127 0a4.972 4.972 0 0 1 0 -7.071l.524 -.463M20 17h2M2 7h2M7 2v2"/> @break
        @case('tanya') <path d="M3 12a9 9 0 1 0 18 0a9 9 0 0 0 -18 0M12 16v.01M12 13a2 2 0 0 0 .914 -3.782a1.98 1.98 0 0 0 -2.414 .483"/> @break
        @case('layar-grafik') <path d="M3 5a1 1 0 0 1 1 -1h16a1 1 0 0 1 1 1v10a1 1 0 0 1 -1 1h-16a1 1 0 0 1 -1 -1zM7 20h10M9 16v4M15 16v4M9 12v-4M12 12v-1M15 12v-2"/> @break
        @case('ruter') <path d="M3 15a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v4a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2zM17 17l0 .01M13 17l0 .01M15 13l0 -2M11.75 8.75a4 4 0 0 1 6.5 0M8.5 6.5a8 8 0 0 1 13 0"/> @break
        @case('bumi-jaringan') <path d="M6 9a6 6 0 1 0 12 0a6 6 0 0 0 -12 0M12 3c1.333 .333 2 2.333 2 6s-.667 5.667 -2 6M12 3c-1.333 .333 -2 2.333 -2 6s.667 5.667 2 6M6 9h12M3 20h7M14 20h7M10 20a2 2 0 1 0 4 0a2 2 0 0 0 -4 0M12 15v3"/> @break
        @case('truk') <path d="M5 17H3V6h11v11H9M14 9h4l3 4v4h-2M14 17h1"/><circle cx="7" cy="17" r="2"/><circle cx="17" cy="17" r="2"/> @break
        @case('gawai') <path d="M13 9a1 1 0 0 1 1 -1h6a1 1 0 0 1 1 1v10a1 1 0 0 1 -1 1h-6a1 1 0 0 1 -1 -1v-10M18 8v-3a1 1 0 0 0 -1 -1h-13a1 1 0 0 0 -1 1v12a1 1 0 0 0 1 1h9M16 9h2"/> @break
        @case('jam-kilat') <path d="M20.984 12.53a9 9 0 1 0 -7.552 8.355M12 7v5l3 3M19 16l-2 3h4l-2 3"/> @break
        @case('gelombang') <path d="M3 12h5v8h4v-16h4v8h5"/> @break
        @case('prosesor') <path d="M5 6a1 1 0 0 1 1 -1h12a1 1 0 0 1 1 1v12a1 1 0 0 1 -1 1h-12a1 1 0 0 1 -1 -1l0 -12M9 9h6v6h-6l0 -6M3 10h2M3 14h2M10 3v2M14 3v2M21 10h-2M21 14h-2M14 21v-2M10 21v-2"/> @break
        @case('meteran') <path d="M3 12a9 9 0 1 0 18 0a9 9 0 1 0 -18 0M11 12a1 1 0 1 0 2 0a1 1 0 1 0 -2 0M13.41 10.59l2.59 -2.59M7 12a5 5 0 0 1 5 -5"/> @break
        @case('daftar-angka') <path d="M11 6h9M11 12h9M12 18h8M4 16a2 2 0 1 1 4 0c0 .591 -.5 1 -1 1.5l-3 2.5h4M6 10v-6l-2 2"/> @break
        @case('layar-kecil') <path d="M15 19v-2a2 2 0 0 1 2 -2h2M15 5v2a2 2 0 0 0 2 2h2M5 15h2a2 2 0 0 1 2 2v2M5 9h2a2 2 0 0 0 2 -2v-2"/> @break
        @case('kanban') <rect x="3" y="5" width="18" height="14" rx="2"/><path d="M9 5v14M15 5v14"/> @break
        @case('baris') <rect x="4" y="4" width="16" height="16" rx="2"/><path d="M4 9.500h16M4 14.500h16"/> @break
        @case('label') <path d="M4 6h11l5 6-5 6H4Z"/> @break
        @case('bendera') <path d="M6 21V4h12l-2.500 4.500L18 13H6"/> @break
        @case('ulangi') <path d="M4 12V9a3 3 0 0 1 3-3h13M17 3l3 3-3 3M20 12v3a3 3 0 0 1-3 3H4M7 21l-3-3 3-3"/> @break
        @case('cabang') <path d="M6 4v8a3 3 0 0 0 3 3h11M16 11l4 4-4 4"/> @break
        @case('cetak') <path d="M7 9V4h10v5M7 17H4V9h16v8h-3M7 14h10v6H7Z"/> @break
        @case('bagi') <circle cx="10" cy="8" r="3.500"/><path d="M3.500 20c0-3.500 2.700-6 6.500-6 1 0 2 .2 2.800.5M18 14v6M15 17h6"/> @break
        @case('salin') <rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/> @break
        @case('kuas') <path d="M20 4 10 13M4 20c0-3 1-6 4-6a2.500 2.500 0 0 1 2.500 2.500C10.500 19 8 20 4 20Z"/> @break
        @case('urut') <path d="M4 7h16M4 12h11M4 17h6"/> @break
        @case('rumah') <path d="M4 11 12 4l8 7v9h-5v-6H9v6H4Z"/> @break
        @case('target') <circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><path d="M12 12h.01"/> @break
        @case('bulat') <circle cx="12" cy="12" r="9"/> @break
    @endswitch
</svg>
