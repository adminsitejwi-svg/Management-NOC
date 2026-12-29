<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => 'Sampah - Wiki JWI', 'menu' => 'sampah']) ?>
<main class="card"><div class="card-body">
    <div class="wk-kepala dalam"><h1>Sampah</h1><?php if ($rows) : ?><?= wk_post('sampah/kosongkan', '<i class="ti ti-trash-x"></i> Kosongkan Sampah', 'wk-btn merah', 'Hapus permanen semua isi Sampah, termasuk gambar dan lampirannya? Tidak bisa dikembalikan.') ?><?php endif; ?></div>
    <?php if ($rows) : ?><div class="wk-gulir"><table class="wk-tabel"><thead><tr><th>Item</th><th>Dari</th><th>Dihapus oleh</th><th>Waktu</th><th>Aksi</th></tr></thead><tbody>
        <?php foreach ($rows as $r) : ?><tr><td><span class="wk-item ringkas t-<?= $r['tipe'] ?>"><i class="ti <?= \App\Services\Wiki\WikiData::TIPE[$r['tipe']][1] ?>"></i><span><b><?= e($r['judul']) ?></b><?php if ($r['isi']) : ?><small>beserta <?= $r['isi'] ?> isi di dalamnya</small><?php endif; ?></span></span></td>
            <td><?= $r['induk'] ? e($r['induk']['judul']) . ($r['induk']['deleted_at'] ? '<small>bukunya juga di sampah</small>' : '') : '-' ?></td><td><?= e($wiki->namaUser($r['deleted_by'])) ?></td><td><?= date('d-m-Y H:i', strtotime($r['deleted_at'])) ?></td>
            <td class="wk-sel"><?= wk_post('sampah/pulihkan/' . $r['id'], 'Pulihkan', 'wk-btn') ?><?= wk_post('sampah/hapus/' . $r['id'], 'Hapus Permanen', 'wk-btn merah', 'Hapus permanen "' . $r['judul'] . '"? Tidak bisa dikembalikan.') ?></td></tr><?php endforeach; ?></tbody></table></div>
    <?php else : ?><?= wk_kosong('Sampah kosong.', 'ti-trash') ?><?php endif; ?>
</div></main>
<?= wk_view('_bawah') ?>
