<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => $judul . ' - Wiki JWI', 'menu' => $ikon === 'ti-star' ? 'favorit' : ($ikon === 'ti-clock-edit' ? 'terbaru' : '')]) ?>
<?php if (! empty($induk)) : ?><?= wk_view('_jejak', ['item' => $induk, 'wiki' => $wiki, 'ekor' => $judul]) ?><?php endif; ?>
<main class="card wk-sempit"><div class="card-body">
    <h1 class="wk-judul kecil"><?= e($judul) ?></h1>
    <?php foreach ($items as $i) : ?><?= wk_item($i, trim(wk_lokasi($wiki, $i) . ' · diubah ' . wk_waktu($i['updated_at']) . ' oleh ' . e($wiki->namaUser($i['updated_by'])), ' ·')) ?><?php endforeach; ?>
    <?php if (! $items) : ?><?= wk_kosong($kosong, $ikon) ?><?php endif; ?>
    <?php if (! empty($hal) && ($hal > 1 || $lanjut)) : ?><div class="wk-tombol tengah"><?php if ($hal > 1) : ?><a class="wk-btn" href="?hal=<?= $hal - 1 ?>">Sebelumnya</a><?php endif; ?><?php if ($lanjut) : ?><a class="wk-btn" href="?hal=<?= $hal + 1 ?>">Berikutnya</a><?php endif; ?></div><?php endif; ?>
</div></main>
<?= wk_view('_bawah') ?>
