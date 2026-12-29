<?php $hlm = static fn (int $n) => e('?' . http_build_query(array_filter($f) + ['hal' => $n])); ?>
<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => 'Audit Log - Wiki JWI', 'menu' => 'audit']) ?>
<main class="card"><div class="card-body">
    <h1 class="wk-judul kecil">Audit Log</h1><p class="wk-desk">Semua aktivitas di wiki, tidak disaring oleh izin. <?= $total ?> catatan.</p>
    <form method="get" class="wk-filter">
        <label>Akun<select name="user" class="wk-input"><option value="">Semua</option><?php foreach ($users as $id => $u) : ?><option value="<?= (int) $id ?>" <?= $f['user'] === (int) $id ? 'selected' : '' ?>><?= e($u) ?></option><?php endforeach; ?></select></label>
        <label>Aktivitas<select name="aksi" class="wk-input"><option value="">Semua</option><?php foreach ($aksi as $a) : ?><option value="<?= e($a) ?>" <?= $f['aksi'] === $a ? 'selected' : '' ?>><?= e(ucfirst(\App\Services\Wiki\WikiData::kalimat($a))) ?></option><?php endforeach; ?></select></label>
        <label>Dari<input type="date" name="dari" class="wk-input" value="<?= e($f['dari']) ?>"></label><label>Sampai<input type="date" name="sampai" class="wk-input" value="<?= e($f['sampai']) ?>"></label><button class="wk-btn utama">Terapkan</button></form>
    <div class="wk-gulir"><table class="wk-tabel"><thead><tr><th>Waktu</th><th>Akun</th><th>Aktivitas</th><th>Item</th><th>IP</th></tr></thead><tbody>
        <?php foreach ($rows as $r) : ?><tr><td><?= date('d-m-Y H:i', strtotime($r['created_at'])) ?></td><td><?= e($wiki->namaUser($r['user_id'])) ?></td><td><?= e(ucfirst(\App\Services\Wiki\WikiData::kalimat($r['aksi']))) ?></td><td><?= e($r['judul']) ?><?php if ($r['item_id']) : ?><small><?= e(\App\Services\Wiki\WikiData::TIPE[$r['tipe']][0] ?? '') ?> #<?= (int) $r['item_id'] ?></small><?php endif; ?></td><td><?= e($r['ip'] ?: '-') ?></td></tr><?php endforeach; ?></tbody></table></div>
    <?php if (! $rows) : ?><?= wk_kosong('Tidak ada catatan yang cocok.', 'ti-list-search') ?><?php endif; ?>
    <?php if ($total > 50) : ?><div class="wk-tombol tengah"><?php if ($hal > 1) : ?><a class="wk-btn" href="<?= $hlm($hal - 1) ?>">Sebelumnya</a><?php endif; ?><span class="wk-hal">Halaman <?= $hal ?> dari <?= (int) ceil($total / 50) ?></span><?php if ($hal * 50 < $total) : ?><a class="wk-btn" href="<?= $hlm($hal + 1) ?>">Berikutnya</a><?php endif; ?></div><?php endif; ?>
</div></main>
<?= wk_view('_bawah') ?>
