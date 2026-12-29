<?php
/**
 * Bagian atas semua halaman Wiki JWI: baris menu dan kotak cari.
 * Pakai: wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => ..., 'menu' => 'beranda|rak|buku|...'])
 */
$menu   ??= '';
$jmlNotif = $wiki->jumlahNotifikasi();
$tab = [
    'beranda' => ['wiki', 'ti-home', 'Beranda'],
    'rak'     => ['wiki/rak', 'ti-books', 'Rak'],
    'buku'    => ['wiki/buku', 'ti-book-2', 'Buku'],
    'terbaru' => ['wiki/terbaru', 'ti-clock-edit', 'Terbaru'],
    'favorit' => ['wiki/favorit', 'ti-star', 'Favorit'],
    'tag'     => ['wiki/tag', 'ti-tag', 'Tag'],
];
$tabAdmin = [
    'audit'      => ['wiki/audit', 'ti-list-search', 'Audit Log'],
    'sampah'     => ['wiki/sampah', 'ti-trash', 'Sampah'],
    'pengaturan' => ['wiki/pengaturan', 'ti-settings', 'Pengaturan'],
];
?>
<!--judul:<?= e(preg_replace('~ - Wiki JWI$~', '', $judulHalaman ?? 'Wiki JWI')) ?>-->
<script>
    window.WIKI = <?= json_encode(['url' => rtrim(url('wiki'), '/'), 'token' => csrf_token(), 'drawio' => asset('drawio/index.html')], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>

<div class="wk rfo-page p-6">
    <div class="wk-bar no-print">
        <nav class="wk-tabs" aria-label="Menu wiki">
            <?php foreach ($tab as $k => [$url, $ikon, $nama]) : ?>
                <a href="<?= url($url) ?>" class="<?= $menu === $k ? 'aktif' : '' ?>" <?= $menu === $k ? 'aria-current="page"' : '' ?> data-pintasan="<?= ['beranda' => '1', 'rak' => '2', 'buku' => '3', 'favorit' => '4'][$k] ?? '' ?>"><i class="ti <?= $ikon ?>"></i> <?= $nama ?></a>
            <?php endforeach; ?>
            <?php if ($wiki->isAdmin()) : ?>
                <div class="wk-drop">
                    <button type="button" class="<?= isset($tabAdmin[$menu]) ? 'aktif' : '' ?>" data-drop aria-haspopup="true" aria-expanded="false"><i class="ti ti-shield-lock"></i> Kelola <i class="ti ti-chevron-down"></i></button>
                    <div class="wk-drop-isi">
                        <?php foreach ($tabAdmin as [$url, $ikon, $nama]) : ?>
                            <a href="<?= url($url) ?>"><i class="ti <?= $ikon ?>"></i> <?= $nama ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>
        </nav>
        <form class="wk-cari" action="<?= url('wiki/cari') ?>" method="get" role="search">
            <i class="ti ti-search"></i>
            <input type="search" name="q" value="<?= e(is_string($kunciCari ?? null) ? $kunciCari : '') ?>" placeholder="Cari di wiki" aria-label="Cari di wiki" autocomplete="off" data-saran data-pintasan-fokus="/">
            <div class="wk-saran" hidden></div>
        </form>
        <a href="<?= url('wiki/notifikasi') ?>" class="wk-notif <?= $menu === 'notifikasi' ? 'aktif' : '' ?>" title="Notifikasi wiki" aria-label="Notifikasi wiki<?= $jmlNotif ? ', ' . $jmlNotif . ' belum dibaca' : '' ?>"><i class="ti ti-bell"></i><?php if ($jmlNotif) : ?><b><?= min(99, $jmlNotif) ?></b><?php endif; ?></a>
    </div>

