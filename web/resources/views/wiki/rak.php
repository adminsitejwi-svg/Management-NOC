<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => $judulHalaman, 'menu' => 'rak']) ?>
<div class="wk-3">
    <aside class="wk-kiri"><?= wk_view('_tag', ['tag' => $tag]) ?>
        <?php if ($riwayat) : ?><section><h2>Aktivitas</h2><?= wk_view('_aktivitas', ['aktivitas' => $riwayat, 'wiki' => $wiki]) ?></section><?php endif; ?></aside>
    <div>
        <?= wk_view('_jejak', ['item' => $item, 'wiki' => $wiki]) ?>
        <main class="card"><div class="card-body">
            <?= wk_view('_judul', ['item' => $item, 'wiki' => $wiki, 'asal' => $asal]) ?>
            <?php if ($item['deskripsi']) : ?><p class="wk-desk"><?= nl2br(e($item['deskripsi'])) ?></p><?php endif; ?>
            <?php if ($buku) : ?><?= wk_view('_kartu', ['items' => $buku, 'mode' => $mode, 'wiki' => $wiki]) ?>
            <?php else : ?><?= wk_kosong('Rak ini belum berisi buku.', 'ti-book-2') ?><?php endif; ?>
        </div></main>
    </div>
    <aside class="wk-kanan"><?= wk_view('_samping', get_defined_vars()) ?></aside>
</div>
<?= wk_view('_bawah') ?>
