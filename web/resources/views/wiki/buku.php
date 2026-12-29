<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => $judulHalaman, 'menu' => 'buku']) ?>
<div class="wk-3">
    <aside class="wk-kiri">
        <?= wk_view('_caridalam', ['item' => $item]) ?>
        <?= wk_view('_tag', ['tag' => $tag]) ?>
        <?php if ($rak) : ?><section><h2>Rak</h2><?php foreach ($rak as $r) : ?><?= wk_item($r, '', true) ?><?php endforeach; ?></section><?php endif; ?>
        <?php if ($riwayat) : ?><section><h2>Aktivitas</h2><?= wk_view('_aktivitas', ['aktivitas' => $riwayat, 'wiki' => $wiki]) ?></section><?php endif; ?>
    </aside>
    <div>
        <?= wk_view('_jejak', ['item' => $item, 'wiki' => $wiki]) ?>
        <main class="card"><div class="card-body">
            <?= wk_view('_judul', ['item' => $item, 'wiki' => $wiki, 'asal' => $asal]) ?>
            <?php if ($item['deskripsi']) : ?><p class="wk-desk"><?= nl2br(e($item['deskripsi'])) ?></p><?php endif; ?>
            <?php if ($isi) : ?><?= wk_view('_isi', ['isi' => $isi]) ?>
            <?php else : ?><?= wk_kosong('Buku ini belum berisi halaman atau bab.', 'ti-file-text') ?>
                <?php if ($wiki->boleh($item, 'buat')) : ?><div class="wk-tombol tengah"><a class="wk-btn utama" href="<?= url('wiki/tulis?buku=' . $item['id']) ?>"><i class="ti ti-plus"></i> Halaman Baru</a><a class="wk-btn" href="<?= url('wiki/tambah/bab?buku=' . $item['id']) ?>"><i class="ti ti-plus"></i> Bab Baru</a></div><?php endif; ?>
            <?php endif; ?>
        </div></main>
    </div>
    <aside class="wk-kanan"><?= wk_view('_samping', get_defined_vars()) ?></aside>
</div>
<?= wk_view('_bawah') ?>
