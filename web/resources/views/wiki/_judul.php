<?php /** Judul isi + keterangan singkat. $item, $wiki, $asal */ [$nama, $ikon] = \App\Services\Wiki\WikiData::TIPE[$item['tipe']]; ?>
<header class="wk-kop t-<?= $item['tipe'] ?>">
    <span class="wk-kop-ic"><i class="ti <?= $ikon ?>"></i></span>
    <div><h1 class="wk-judul"><?= e($item['judul']) ?></h1>
        <p><?= $nama ?> · diperbarui <?= wk_waktu($item['updated_at']) ?><?php if ($asal) : ?> · <span class="wk-lencana"><i class="ti ti-refresh"></i> Tersinkron</span><?php endif; ?></p></div>
</header>
