<?php /** Kolom kanan: Detail + Aksi. Dipakai rak, buku, bab, halaman. */
use App\Services\Wiki\WikiData;

$id     = (int) $item['id'];
$t      = $item['tipe'];
$ubah   = $wiki->boleh($item, 'ubah');
$hapus  = $wiki->boleh($item, 'hapus');
$buat   = $wiki->boleh($item, 'buat');
$aturan = $wiki->aturanIzin($item);
$sendiri = $aturan && (int) reset($aturan)['item_id'] === $id;
$a = static fn (string $jalur, string $ikon, string $nama, string $kunci = '') => '<a href="' . url('wiki/' . $jalur) . '" class="wk-aksi"' . ($kunci ? ' data-pintasan="' . $kunci . '"' : '') . '><i class="ti ' . $ikon . '"></i> ' . $nama . '</a>';
?>
<section>
    <h2>Detail</h2>
    <ul class="wk-detail">
        <?php if ($t === 'halaman') : ?>
            <li><i class="ti ti-history"></i> <a href="<?= url('wiki/revisi/' . $id) ?>">Revisi #<?= (int) $item['jml_revisi'] ?></a></li>
        <?php endif; ?>
        <li><i class="ti ti-sparkles"></i> <span>Dibuat <?= wk_waktu($item['created_at']) ?> <?php if ($item['created_by']) : ?>oleh <?= e($wiki->namaUser($item['created_by'])) ?><?php endif; ?></span></li>
        <li><i class="ti ti-pencil"></i> <span>Diubah <?= wk_waktu($item['updated_at']) ?> <?php if ($item['updated_by']) : ?>oleh <?= e($wiki->namaUser($item['updated_by'])) ?><?php elseif (! empty($asal['oleh'])) : ?>oleh <?= e($asal['oleh']) ?><?php endif; ?></span></li>
        <?php if ($asal && $asal['url']) : ?><li><i class="ti ti-refresh"></i> <a href="<?= e($asal['url']) ?>" target="_blank" rel="noopener noreferrer">Buka di <?= e(parse_url($asal['url'], PHP_URL_HOST)) ?></a></li><?php endif; ?>
        <?php if ((int) $item['pemilik_id'] !== (int) $item['created_by']) : ?>
            <li><i class="ti ti-user"></i> <span>Pemilik: <?= e($wiki->namaUser($item['pemilik_id'])) ?></span></li>
        <?php endif; ?>
        <?php if ($aturan) : ?>
            <li><i class="ti ti-lock"></i> <span><?= $sendiri ? 'Izin khusus aktif' : 'Izin mengikuti ' . ((int) reset($aturan)['item_id'] === (int) $item['bab_id'] ? 'bab' : 'buku') ?></span></li>
        <?php endif; ?>
        <?php if (! empty($item['template'])) : ?><li><i class="ti ti-template"></i> <span>Halaman template</span></li><?php endif; ?>
        <?php if ($tautan) : ?><li><i class="ti ti-link"></i> <a href="<?= url('wiki/tautan/' . $id) ?>">Ditautkan dari <?= $tautan ?> isi</a></li><?php endif; ?>
        <?php if ($pantau) : ?><li><i class="ti ti-eye"></i> <span>Pantau: <?= WikiData::PANTAU[$pantau][0] ?></span></li><?php endif; ?>
    </ul>
</section>

<section>
    <h2>Aksi</h2>
    <div class="wk-aksi-daftar">
        <?php if ($t === 'rak' && $ubah) : ?><?= $a('tambah/buku?rak=' . $id, 'ti-plus', 'Buku Baru', 'n') ?><?php endif; ?>
        <?php if ($t === 'buku' && $buat) : ?><?= $a('tulis?buku=' . $id, 'ti-plus', 'Halaman Baru', 'n') ?><?= $a('tambah/bab?buku=' . $id, 'ti-plus', 'Bab Baru') ?><?php endif; ?>
        <?php if ($t === 'bab' && $buat) : ?><?= $a('tulis?bab=' . $id, 'ti-plus', 'Halaman Baru', 'n') ?><?php endif; ?>
        <?php if (in_array($t, ['rak', 'buku', 'bab'], true) && ($buat || $ubah)) : ?><hr><?php endif; ?>
        <?php if ($ubah) : ?><?= $a('ubah/' . $id, 'ti-pencil', 'Ubah', 'e') ?><?php endif; ?>
        <?php if ($t === 'buku' && $ubah) : ?><?= $a('urut/' . $id, 'ti-arrows-sort', 'Urutkan') ?><?php endif; ?>
        <?= $a('salin/' . $id, 'ti-copy', 'Salin') ?>
        <?php if (in_array($t, ['bab', 'halaman'], true) && $ubah && $hapus) : ?><?= $a('pindah/' . $id, 'ti-folder-symlink', 'Pindah') ?><?php endif; ?>
        <?php if ($t === 'halaman') : ?><?= $a('revisi/' . $id, 'ti-history', 'Revisi') ?><?php endif; ?>
        <?php if ($wiki->bolehAturIzin($item)) : ?><?= $a('izin/' . $id, 'ti-lock', 'Izin') ?><?php endif; ?>
        <?php if ($hapus) : ?>
            <?= wk_post('hapus/' . $id, '<i class="ti ti-trash"></i> Hapus', 'wk-aksi merah', 'Pindahkan "' . $item['judul'] . '" ke Sampah?' . ($t === 'buku' || $t === 'bab' ? ' Semua isinya ikut dipindahkan.' : '')) ?>
        <?php endif; ?>
        <hr>
        <div class="wk-drop">
            <button type="button" class="wk-aksi" data-drop aria-haspopup="true" aria-expanded="false"><i class="ti ti-eye"></i> Pantau</button>
            <div class="wk-drop-isi kanan">
                <?php foreach (['' => ['Bawaan', 'Ikut pengaturan induknya']] + WikiData::PANTAU as $lv => [$nama, $ket]) : ?>
                    <?= wk_post('pantau/' . $id, '<i class="ti ' . ((string) $pantau === (string) $lv ? 'ti-check' : '') . '"></i><span><b>' . $nama . '</b><small>' . $ket . '</small></span>', 'wk-pilih', null, ['level' => $lv]) ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?= wk_post('favorit/' . $id, '<i class="ti ' . ($favorit ? 'ti-star-filled' : 'ti-star') . '"></i> ' . ($favorit ? 'Hapus Favorit' : 'Favorit'), 'wk-aksi', null, [], 'data-pintasan="f"') ?>
        <?php if ($t !== 'rak') : ?>
            <div class="wk-drop">
                <button type="button" class="wk-aksi" data-drop aria-haspopup="true" aria-expanded="false"><i class="ti ti-file-export"></i> Ekspor</button>
                <div class="wk-drop-isi kanan">
                    <?php foreach (['html' => 'Halaman web (.html)', 'pdf' => 'PDF (.pdf)', 'txt' => 'Teks (.txt)', 'md' => 'Markdown (.md)', 'zip' => 'ZIP untuk impor (.zip)'] as $f => $n) : ?>
                        <a href="<?= url("wiki/ekspor/$id/$f") ?>" data-no-loader><?= $n ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
