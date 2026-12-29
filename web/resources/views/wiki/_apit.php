<?php [$sblm, $ssdh] = $apit; if ($sblm || $ssdh) : ?>
<nav class="wk-apit no-print" aria-label="Halaman sebelum dan sesudah">
    <?php if ($sblm) : ?><a href="<?= wk_url($sblm) ?>" data-pintasan="ArrowLeft"><small><i class="ti ti-arrow-left"></i> Sebelumnya</small><b><?= e($sblm['judul']) ?></b></a><?php endif; ?>
    <?php if ($ssdh) : ?><a href="<?= wk_url($ssdh) ?>" class="kanan" data-pintasan="ArrowRight"><small>Berikutnya <i class="ti ti-arrow-right"></i></small><b><?= e($ssdh['judul']) ?></b></a><?php endif; ?>
</nav>
<?php endif; ?>
