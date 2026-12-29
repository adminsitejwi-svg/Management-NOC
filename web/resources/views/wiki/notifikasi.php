<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => 'Notifikasi - Wiki JWI', 'menu' => 'notifikasi']) ?>
<div class="wk-2 kanan"><main class="card"><div class="card-body">
    <h1 class="wk-judul kecil">Notifikasi Wiki</h1>
    <?php foreach ($rows as $r) : ?><a class="wk-item t-halaman <?= $r['dibaca'] ? '' : 'baru' ?>" href="<?= wk_url($r['item']) ?><?= str_starts_with($r['pesan'], 'berkomentar') ? '#komentar' : '' ?>"><i class="ti <?= str_starts_with($r['pesan'], 'berkomentar') ? 'ti-message' : 'ti-file-text' ?>"></i><span><b><?= e($wiki->namaUser($r['pelaku_id'])) ?> <?= e($r['pesan']) ?> <?= e($r['item']['judul']) ?></b><small><?= wk_waktu($r['created_at']) ?></small></span></a><?php endforeach; ?>
    <?php if (! $rows) : ?><?= wk_kosong('Belum ada notifikasi. Klik Pantau di buku, bab, atau halaman untuk diberi tahu saat isinya berubah.', 'ti-bell') ?><?php endif; ?>
</div></main>
<aside class="wk-kanan"><section><h2>Yang Dipantau</h2><?php foreach ($pantau as $p) : ?><?= wk_item($p, \App\Services\Wiki\WikiData::PANTAU[$p['level']][0]) ?><?php endforeach; ?><?php if (! $pantau) : ?><p class="wk-ket">Belum memantau apa pun. Perubahan pada halaman milik Anda dan balasan komentar tetap masuk ke sini.</p><?php endif; ?></section></aside></div>
<?= wk_view('_bawah') ?>
