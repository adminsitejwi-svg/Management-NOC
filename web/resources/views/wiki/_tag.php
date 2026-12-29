<?php /** Daftar tag item */ if ($tag) : ?>
<section>
    <h2>Tag</h2>
    <div class="wk-tag-daftar">
        <?php foreach ($tag as $t) : ?>
            <a class="wk-tag" href="<?= url('wiki/cari') . '?' . http_build_query(['q' => '[' . $t['nama'] . ($t['nilai'] !== '' ? '=' . $t['nilai'] : '') . ']']) ?>"><i class="ti ti-tag"></i><?= e($t['nama']) ?><?php if ($t['nilai'] !== '') : ?><b><?= e($t['nilai']) ?></b><?php endif; ?></a>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
