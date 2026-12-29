<?php /** $aktivitas */
foreach ($aktivitas as $a) :
    $nama = $wiki->namaUser($a['user_id']); ?>
    <div class="wk-akt">
        <span class="wk-ava" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($nama, 0, 1))) ?></span>
        <div><b><?= e($nama) ?></b> <?= e(\App\Services\Wiki\WikiData::kalimat($a['aksi'])) ?> <?= strtolower(\App\Services\Wiki\WikiData::TIPE[$a['tipe']][0] ?? '') ?>
            <?php if ($a['ada']) : ?><a href="<?= url('wiki/' . $a['tipe'] . '/' . $a['item_id']) ?>"><?= e($a['judul_kini']) ?></a><?php else : ?>"<?= e($a['judul']) ?>"<?php endif; ?>
            <small><i class="ti ti-clock"></i> <?= wk_waktu($a['created_at']) ?></small></div>
    </div>
<?php endforeach; ?>
<?php if (! $aktivitas) : ?><?= wk_kosong('Belum ada aktivitas.', 'ti-activity') ?><?php endif; ?>
