<?php /** Daftar bab & halaman dengan cuplikan. $isi */
$cup = static fn ($h) => e(mb_strimwidth(preg_replace('/\s+/u', ' ', (string) ($h['cuplikan'] ?? '')), 0, 170, '…')); ?>
<div class="wk-isi-daftar">
    <?php foreach ($isi as $i) : ?>
        <?php if ($i['tipe'] === 'bab') : ?>
            <div class="wk-blok t-bab">
                <a href="<?= wk_url($i) ?>"><b><?= e($i['judul']) ?></b><?php if ($i['deskripsi']) : ?><span><?= e($i['deskripsi']) ?></span><?php endif; ?></a>
                <?php if ($i['halaman']) : ?>
                    <details><summary><i class="ti ti-chevron-right"></i> <?= count($i['halaman']) ?> halaman</summary>
                        <?php foreach ($i['halaman'] as $h) : ?><a class="wk-blok t-halaman" href="<?= wk_url($h) ?>"><b><?= e($h['judul']) ?></b><span><?= $cup($h) ?></span></a><?php endforeach; ?></details>
                <?php endif; ?>
            </div>
        <?php else : ?>
            <a class="wk-blok t-halaman" href="<?= wk_url($i) ?>"><b><?= e($i['judul']) ?></b><span><?= $cup($i) ?></span></a>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
