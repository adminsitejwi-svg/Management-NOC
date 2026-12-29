<?php $hal = ctype_digit((string) $beranda); ?>
<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => 'Pengaturan - Wiki JWI', 'menu' => 'pengaturan']) ?>
<main class="card wk-sempit"><form class="card-body wk-form" method="post" action="<?= url('wiki/pengaturan') ?>"><?= wk_token() ?>
    <h1 class="wk-judul kecil">Pengaturan Wiki</h1>
    <label for="beranda">Beranda wiki</label><select id="beranda" name="beranda" class="wk-input" data-buka-nilai="halaman:#berandaHalaman"><?php foreach (['default' => 'Bawaan (draft, terbaru, aktivitas)', 'buku' => 'Daftar buku', 'rak' => 'Daftar rak', 'halaman' => 'Halaman tertentu'] as $k => $n) : ?><option value="<?= $k ?>" <?= $beranda === $k || ($k === 'halaman' && $hal) ? 'selected' : '' ?>><?= $n ?></option><?php endforeach; ?></select>
    <div id="berandaHalaman" <?= $hal ? '' : 'hidden' ?>><label for="beranda_id">Halaman beranda</label><select id="beranda_id" name="beranda_id" class="wk-input"><?php foreach ($halaman as $h) : ?><option value="<?= (int) $h['id'] ?>" <?= $hal && (int) $beranda === (int) $h['id'] ? 'selected' : '' ?>><?= e($h['judul']) ?></option><?php endforeach; ?></select></div>
    <label for="editor">Editor untuk halaman baru</label><select id="editor" name="editor" class="wk-input"><option value="wysiwyg">WYSIWYG</option><option value="markdown" <?= $editor === 'markdown' ? 'selected' : '' ?>>Markdown</option></select>
    <p class="wk-ket">Siapa yang boleh membuka wiki diatur di <a href="<?= route('hak-akses') ?>">Hak Akses</a> (halaman "Wiki JWI").</p>
    <div class="wk-tombol akhir"><button class="wk-btn utama" name="aksi" value="simpan">Simpan</button></div>
</form>
<div class="card-body wk-garis" id="sinkron"><h2 class="wk-sub">Sinkron dari wiki.jwi.id</h2>
    <?php if (! $sinkron['token']) : ?>
        <p class="wk-desk">Isi wiki.jwi.id bisa disalin otomatis ke sini: rak, buku, bab, halaman, gambar, tag, dan lampiran. Hanya membaca, wiki.jwi.id tidak diubah.</p>
        <ol class="wk-langkah"><li>Di wiki.jwi.id buka <b>Profil › Access &amp; Security › API Tokens</b>, lalu klik <b>Create Token</b>.</li><li>Isi di file <code>web/.env</code>:<pre>WIKI_URL=https://wiki.jwi.id
WIKI_TOKEN_ID=(Token ID)
WIKI_TOKEN_SECRET=(Token Secret)</pre></li><li>Muat ulang halaman ini, lalu klik Sinkronkan.</li></ol>
    <?php else : ?>
        <p class="wk-desk"><?= $sinkron['halaman'] ?> halaman tersambung. Terakhir selesai: <?= $sinkron['akhir'] ? wk_waktu($sinkron['akhir']) : 'belum pernah' ?>.</p>
        <?php if ($sinkron['galat']) : ?><div class="wk-pesan err"><i class="ti ti-alert-circle"></i> <span>Percobaan terakhir gagal: <?= e($sinkron['galat']) ?></span></div><?php endif; ?>
        <?php if ($sinkron['telat']) : ?><div class="wk-pesan err"><i class="ti ti-clock-exclamation"></i> <span>Jadwal otomatis sudah lebih dari 30 menit tidak berjalan. Untuk sementara isi hanya diperbarui saat Wiki JWI dibuka. Periksa <?= $sinkron['cron'] ? 'Cron Jobs di hosting' : 'apakah jendela jalankan.bat masih terbuka' ?>.</span></div><?php endif; ?>
        <button type="button" class="wk-btn utama" id="wkSinkron"><i class="ti ti-refresh"></i> Sinkronkan Sekarang</button>
        <div id="wkSinkronStatus" class="wk-ket" role="status"></div>
        <?php if ($sinkron['cron']) : ?><details class="wk-cron"<?= $sinkron['telat'] || ! $sinkron['akhir'] ? ' open' : '' ?>><summary>Jadwal otomatis tiap 10 menit (cron)</summary><p class="wk-ket">Pasang sekali di Cron Jobs hosting. Jadwal dan perintah diisi di kolom yang berbeda.</p><p class="wk-label">Jadwal</p><pre>*/10 * * * *</pre><p class="wk-label">Perintah</p><pre><?= e($sinkron['cron']) ?></pre></details><?php endif; ?>
        <?php if ($sinkron['bentrok']) : ?><p class="wk-label">Berubah di kedua tempat</p><p class="wk-ket">Halaman ini diubah di sini dan juga di wiki sumber, jadi tidak ditimpa.</p>
            <?php foreach ($sinkron['bentrok'] as $b) : ?><div class="wk-bentrok"><?= wk_item($b, '', true) ?><?= wk_post('sinkron/sumber/' . $b['id'], 'Pakai versi wiki.jwi.id', 'wk-btn', 'Pakai versi wiki.jwi.id untuk "' . $b['judul'] . '"? Versi di sini tetap tersimpan di Revisi.') ?></div><?php endforeach; ?><?php endif; ?>
    <?php endif; ?></div>
<div class="card-body wk-garis"><h2 class="wk-sub">Bersihkan Gambar</h2><p class="wk-desk"><?= (int) $gambar['n'] ?> gambar tersimpan (<?= wk_ukuran((int) $gambar['u']) ?>). Gambar yang tidak dipakai di isi, draft, revisi, maupun sampul akan dihapus. Upload kurang dari 1 hari dilewati.</p>
    <form method="post" action="<?= url('wiki/pengaturan') ?>" data-tanya="Hapus permanen semua gambar yang tidak terpakai?"><?= wk_token() ?><input type="hidden" name="aksi" value="gambar"><label class="cek"><input type="checkbox" name="abaikan_revisi" value="1"> Hapus juga gambar yang hanya ada di revisi lama</label><button class="wk-btn">Bersihkan</button></form></div>
<div class="card-body wk-garis"><h2 class="wk-sub">Buat Ulang Indeks Tautan</h2><p class="wk-desk">Memperbaiki daftar "Ditautkan dari" bila isi pernah diubah langsung lewat database.</p><?= wk_post('pengaturan', 'Buat Ulang', 'wk-btn', null, ['aksi' => 'referensi']) ?></div>
<div class="card-body wk-garis"><h2 class="wk-sub">Sampah</h2><p class="wk-desk"><?= $sampah ?> item di sampah.</p><a class="wk-btn" href="<?= url('wiki/sampah') ?>">Buka Sampah</a></div></main>
<?= wk_view('_bawah') ?>
