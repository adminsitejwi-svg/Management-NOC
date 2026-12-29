<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => $judulHalaman, 'menu' => 'buku']) ?>
<div class="wk-3">
    <aside class="wk-kiri">
        <?= wk_view('_caridalam', ['item' => $item]) ?>
        <?= wk_view('_tag', ['tag' => $tag]) ?>
        <?= wk_view('_navbuku', ['navBuku' => $navBuku, 'item' => $item, 'wiki' => $wiki]) ?>
    </aside>
    <div>
        <?= wk_view('_jejak', ['item' => $item, 'wiki' => $wiki]) ?>
        <main class="card"><div class="card-body">
            <?= wk_view('_judul', ['item' => $item, 'wiki' => $wiki, 'asal' => $asal]) ?>
            <?php if ($item['deskripsi']) : ?><p class="wk-desk"><?= nl2br(e($item['deskripsi'])) ?></p><?php endif; ?>
            <?php if ($isi) : ?><?= wk_view('_isi', ['isi' => $isi]) ?><?php else : ?><?= wk_kosong('Bab ini belum berisi halaman.', 'ti-file-text') ?><?php endif; ?>
        </div></main>
        <?= wk_view('_apit', ['apit' => $apit]) ?>
    </div>
    <aside class="wk-kanan"><?= wk_view('_samping', get_defined_vars()) ?></aside>
</div>
<?= wk_view('_bawah') ?>
