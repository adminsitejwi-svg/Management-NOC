<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => 'Impor - Wiki JWI', 'menu' => 'buku']) ?>
<?php foreach ($ok ?? [] as $o) : ?><div class="wk-pesan ok"><i class="ti ti-circle-check"></i> <span><a href="<?= wk_url($o['item']) ?>"><?= e($o['item']['judul']) ?></a> diimpor, <?= $o['jumlah'] ?> halaman.<?php foreach ($o['peringatan'] as $p) : ?><br><?= e($p) ?><?php endforeach; ?></span></div><?php endforeach; ?>
<?php foreach ($gagal ?? [] as $g) : ?><div class="wk-pesan err"><i class="ti ti-alert-circle"></i> <?= e($g) ?></div><?php endforeach; ?>
<main class="card wk-sempit"><form class="card-body wk-form" method="post" enctype="multipart/form-data" action="<?= url('wiki/impor') ?>"><?= wk_token() ?>
    <h1 class="wk-judul kecil">Impor</h1>
    <p class="wk-desk">Pakai file ZIP dari BookStack (buka buku, lalu Export, Portable ZIP) atau dari menu Ekspor ZIP di wiki ini. Teks, gambar, diagram, lampiran, tag, dan tautan antar halaman di buku yang sama ikut masuk. Riwayat revisi dan komentar tidak ada di file ZIP.</p>
    <label for="zip">File ZIP</label><input id="zip" type="file" name="zip[]" accept=".zip,application/zip" multiple required class="wk-input"><p class="wk-ket">Boleh beberapa file, total maksimal <?= e(ini_get('post_max_size')) ?>B sekali kirim.</p>
    <label for="tujuan">Tujuan untuk ZIP bab atau halaman</label><select id="tujuan" name="tujuan" class="wk-input"><option value="">Tidak perlu, file berisi buku</option><?php foreach ($tujuan as $t) : ?><?php if ($t['boleh']) : ?><option value="buku:<?= (int) $t['buku']['id'] ?>"><?= e($t['buku']['judul']) ?></option><?php endif; ?><?php foreach ($t['bab'] as $b) : ?><option value="bab:<?= (int) $b['id'] ?>">&nbsp;&nbsp;› <?= e($b['judul']) ?></option><?php endforeach; ?><?php endforeach; ?></select>
    <div class="wk-tombol akhir"><a class="wk-btn" href="<?= url('wiki/buku') ?>">Batal</a><button class="wk-btn utama"><i class="ti ti-file-import"></i> Impor</button></div>
</form></main>
<?= wk_view('_bawah') ?>
