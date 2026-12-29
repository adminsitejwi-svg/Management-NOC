<?php /** Kartu / baris rak & buku. $items, $mode, $wiki */ $jml = isset($wiki) ? $wiki->jumlahHalaman() : []; ?>
<div class="<?= $mode === 'baris' ? 'wk-baris' : 'wk-kartu' ?>">
    <?php foreach ($items as $i) : ?>
        <a href="<?= wk_url($i) ?>" class="t-<?= $i['tipe'] ?>">
            <span class="sampul" <?php if ($i['sampul_id']) : ?>style="background-image:url('<?= url('wiki/gambar/' . (int) $i['sampul_id']) ?>')" <?php endif; ?>><?php if (! $i['sampul_id']) : ?><i class="ti <?= \App\Services\Wiki\WikiData::TIPE[$i['tipe']][1] ?>"></i><?php endif; ?></span>
            <span class="isi"><b><?= e($i['judul']) ?></b>
                <?php if ($i['deskripsi']) : ?><span class="desk"><?= e($i['deskripsi']) ?></span><?php endif; ?>
                <small><?php if ($i['tipe'] === 'buku') : ?><span><i class="ti ti-file-text"></i> <?= $jml[$i['id']] ?? 0 ?> halaman</span><?php endif; ?><span><i class="ti ti-clock"></i> <?= wk_waktu($i['updated_at']) ?></span></small></span>
        </a>
    <?php endforeach; ?>
</div>
