<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => 'Wiki JWI', 'menu' => 'beranda']) ?>
<div class="wk-kepala">
    <div class="wk-kepala-judul">
        <span class="rfo-title-ic"><i class="ti ti-books"></i></span>
        <div><h1 class="rfo-title">Wiki JWI</h1>
            <p class="rfo-subtitle">SOP, tutorial, topologi, dan konfigurasi jaringan<?php if ($sinkronAkhir) : ?> · disinkron <?= wk_waktu($sinkronAkhir) ?><?php endif; ?></p></div>
    </div>
    <div class="wk-tombol">
        <a href="<?= url('wiki/impor') ?>" class="wk-btn"><i class="ti ti-file-import"></i> Impor</a>
        <a href="<?= url('wiki/tambah/rak') ?>" class="wk-btn"><i class="ti ti-plus"></i> Rak Baru</a>
        <a href="<?= url('wiki/tambah/buku') ?>" class="wk-btn utama" data-pintasan="n"><i class="ti ti-plus"></i> Buku Baru</a>
    </div>
</div>
<?php if (! array_sum($jumlah)) : ?>
    <div class="card"><div class="card-body wk-mulai">
        <i class="ti ti-books"></i>
        <h2>Wiki masih kosong</h2>
        <p>Isinya disusun dari Rak, Buku, Bab, lalu Halaman. Buat buku pertama<?= $wiki->isAdmin() ? ', atau sambungkan ke wiki.jwi.id supaya isinya masuk otomatis' : '' ?>.</p>
        <div class="wk-tombol"><?php if ($wiki->isAdmin()) : ?><a href="<?= url('wiki/pengaturan') ?>#sinkron" class="wk-btn utama"><i class="ti ti-refresh"></i> Sambungkan wiki.jwi.id</a><?php endif; ?><a href="<?= url('wiki/tambah/buku') ?>" class="wk-btn"><i class="ti ti-plus"></i> Buku Baru</a></div>
    </div></div>
<?php else : ?>
<div class="wk-beranda">
    <div>
        <?php if ($draft) : ?>
            <div class="card"><div class="card-body"><h2>Draft Saya</h2>
                <?php foreach ($draft as $d) : ?>
                    <a class="wk-item t-draft" href="<?= url($d['halaman_id'] ? 'wiki/ubah/' . $d['halaman_id'] : 'wiki/tulis?draft=' . $d['id']) ?>"><i class="ti ti-file-pencil"></i><span><b><?= e($d['judul'] ?: 'Halaman Baru') ?></b><small><?= $d['halaman_id'] ? 'Perubahan' : 'Halaman baru' ?>, <?= wk_waktu($d['updated_at']) ?></small></span></a>
                <?php endforeach; ?></div></div>
        <?php endif; ?>
        <?php foreach ($rak as $r) : ?>
            <section class="wk-rak"><header><a href="<?= wk_url($r) ?>" class="t-rak"><i class="ti ti-books"></i> <h2><?= e($r['judul']) ?></h2></a><small><?= count($r['buku']) ?> buku</small></header>
                <?php if ($r['buku']) : ?><?= wk_view('_kartu', ['items' => $r['buku'], 'mode' => 'kartu', 'wiki' => $wiki]) ?><?php else : ?><?= wk_kosong('Rak ini belum berisi buku.', 'ti-book-2') ?><?php endif; ?></section>
        <?php endforeach; ?>
        <?php if ($lepas) : ?>
            <section class="wk-rak"><header><span class="t-buku"><i class="ti ti-book-2"></i> <h2><?= $rak ? 'Buku lainnya' : 'Buku' ?></h2></span><small><?= count($lepas) ?> buku</small></header>
                <?= wk_view('_kartu', ['items' => $lepas, 'mode' => 'kartu', 'wiki' => $wiki]) ?></section>
        <?php endif; ?>
    </div>
    <aside>
        <?php if ($favorit) : ?>
            <div class="card"><div class="card-body"><h2>Favorit Saya</h2><?php foreach ($favorit as $i) : ?><?= wk_item($i, wk_lokasi($wiki, $i), true) ?><?php endforeach; ?></div></div>
        <?php endif; ?>
        <div class="card"><div class="card-body"><h2>Halaman Terbaru Diubah</h2>
            <?php foreach (array_slice($terbaru, 0, 6) as $i) : ?><?= wk_item($i, trim(wk_lokasi($wiki, $i) . ' · ' . wk_waktu($i['updated_at']), ' ·'), true) ?><?php endforeach; ?>
            <?php if (! $terbaru) : ?><?= wk_kosong('Belum ada halaman.', 'ti-file-text') ?><?php else : ?><a class="wk-semua" href="<?= url('wiki/terbaru') ?>">Lihat semua</a><?php endif; ?></div></div>
        <?php if ($dilihat) : ?>
            <div class="card"><div class="card-body"><h2>Terakhir Dilihat</h2><?php foreach (array_slice($dilihat, 0, 6) as $i) : ?><?= wk_item($i, wk_lokasi($wiki, $i), true) ?><?php endforeach; ?></div></div>
        <?php endif; ?>
        <?php if ($aktivitas) : ?>
            <div class="card"><div class="card-body"><h2>Aktivitas Terbaru</h2><?= wk_view('_aktivitas', ['aktivitas' => array_slice($aktivitas, 0, 6), 'wiki' => $wiki]) ?></div></div>
        <?php endif; ?>
    </aside>
</div>
<?php endif; ?>
<?= wk_view('_bawah') ?>
