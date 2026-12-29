<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => 'Revisi #' . $r['nomor'] . ' - Wiki JWI', 'menu' => 'buku']) ?>
<?= wk_view('_jejak', ['item' => $item, 'wiki' => $wiki, 'ekor' => 'Revisi #' . $r['nomor']]) ?>
<div class="wk-pesan info"><i class="ti ti-history"></i> <span>Revisi #<?= (int) $r['nomor'] ?> oleh <?= e($wiki->namaUser($r['created_by'])) ?>, <?= date('d-m-Y H:i', strtotime($r['created_at'])) ?><?= $r['ringkasan'] ? '. ' . e($r['ringkasan']) : '' ?>. <a href="<?= url('wiki/revisi/' . $item['id']) ?>">Semua revisi</a></span></div>
<main class="card"><div class="card-body">
    <h1 class="wk-judul"><?= e($r['judul']) ?></h1>
    <?php if ($banding === null) : ?><div class="wk-konten"><?= $html ?></div>
    <?php else : ?>
        <p class="wk-desk"><?= $lama ? 'Dibandingkan dengan revisi #' . (int) $lama['nomor'] . '.' : 'Tidak ada versi sebelumnya untuk dibandingkan, jadi seluruh isinya tampil sebagai tambahan.' ?> Yang dibandingkan adalah teksnya; perubahan gambar dan format tidak terlihat di sini.</p>
        <?php $ada = array_filter($banding, static fn ($b) => $b[0] !== '='); ?>
        <?php if (! $ada) : ?><?= wk_kosong('Teksnya sama. Yang berubah hanya judul, gambar, atau format.', 'ti-equal') ?><?php else : ?>
        <div class="wk-banding"><?php $sama = 0; $n = count($banding);
            foreach ($banding as $i => [$t, $b]) :
                $dekat = false;
                for ($x = max(0, $i - 3); $x <= min($n - 1, $i + 3); $x++) { if ($banding[$x][0] !== '=') { $dekat = true; break; } }
                if (! $dekat) { $sama++; continue; }
                if ($sama) { echo '<div class="lewat">' . $sama . ' baris sama</div>'; $sama = 0; } ?>
                <div class="<?= ['=' => '', '-' => 'kurang', '+' => 'tambah'][$t] ?>"><span aria-label="<?= ['=' => 'sama', '-' => 'dihapus', '+' => 'ditambah'][$t] ?>"><?= $t === '=' ? '' : $t ?></span><?= e($b) ?: '&nbsp;' ?></div>
            <?php endforeach; if ($sama) { echo '<div class="lewat">' . $sama . ' baris sama</div>'; } ?></div><?php endif; ?>
    <?php endif; ?>
</div></main>
<?= wk_view('_bawah') ?>
