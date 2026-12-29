<?php /** Navigasi isi buku. $navBuku, $item, $wiki */ $induk = $wiki->induk((int) $item['buku_id']); ?>
<section>
    <h2>Isi Buku</h2>
    <div class="wk-navbuku">
        <?php if ($induk && $wiki->boleh($induk)) : ?><a href="<?= wk_url($induk) ?>" class="t-buku"><?= e($induk['judul']) ?></a><?php endif; ?>
        <?php foreach ($navBuku as $n) : ?>
            <?php if ($n['tipe'] === 'bab') : $buka = (int) $n['id'] === (int) $item['id'] || (int) $n['id'] === (int) $item['bab_id']; ?>
                <details <?= $buka ? 'open' : '' ?>>
                    <summary class="t-bab"><a href="<?= wk_url($n) ?>" class="<?= (int) $n['id'] === (int) $item['id'] ? 'kini' : '' ?>"><?= e($n['judul']) ?></a> <small><?= count($n['halaman']) ?></small></summary>
                    <?php foreach ($n['halaman'] as $h) : ?><a href="<?= wk_url($h) ?>" class="t-halaman anak <?= (int) $h['id'] === (int) $item['id'] ? 'kini' : '' ?>"><?= e($h['judul']) ?></a><?php endforeach; ?>
                </details>
            <?php else : ?>
                <a href="<?= wk_url($n) ?>" class="t-halaman <?= (int) $n['id'] === (int) $item['id'] ? 'kini' : '' ?>"><?= e($n['judul']) ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</section>
