<?php $utama = $balas = $arsip = [];
foreach ($komentar as $k) {
    if ($k['induk_id']) {
        $balas[$k['induk_id']][] = $k;
    } elseif ($k['arsip']) {
        $arsip[] = $k;
    } else {
        $utama[] = $k;
    }
}
$satu = static function (array $k, bool $bisaArsip) use ($wiki, $item): string {
    $punya = $wiki->isAdmin() || (int) $k['created_by'] === $wiki->userId();
    $nama  = $wiki->namaUser($k['created_by']);
    ob_start(); ?>
    <div class="wk-komen" id="komentar-<?= (int) $k['id'] ?>">
        <span class="wk-ava" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($nama, 0, 1))) ?></span>
        <div>
            <header><b><?= e($nama) ?></b> <small><?= wk_waktu($k['created_at']) ?><?= $k['updated_at'] ? ', diubah ' . wk_waktu($k['updated_at']) : '' ?></small>
                <span class="alat no-print">
                    <button type="button" data-balas="<?= (int) ($k['induk_id'] ?: $k['id']) ?>" data-nama="<?= e($nama) ?>">Balas</button>
                    <?php if ($bisaArsip && ($punya || $wiki->boleh($item, 'ubah'))) : ?><?= wk_post('komentar/arsip/' . $k['id'], $k['arsip'] ? 'Buka arsip' : 'Arsipkan', '') ?><?php endif; ?>
                    <?php if ($punya) : ?><button type="button" data-ubah-komentar>Ubah</button><?= wk_post('komentar/hapus/' . $k['id'], 'Hapus', '', 'Hapus komentar ini? Komentar yang dihapus tidak bisa dikembalikan.') ?><?php endif; ?>
                </span></header>
            <p><?= nl2br(e($k['isi'])) ?></p>
            <?php if ($punya) : ?>
                <form method="post" action="<?= url('wiki/komentar/ubah/' . $k['id']) ?>" hidden><?= wk_token() ?><textarea name="isi" class="wk-input" rows="3" maxlength="5000" required aria-label="Ubah komentar"><?= e($k['isi']) ?></textarea><button class="wk-btn utama">Simpan</button></form>
            <?php endif; ?>
        </div>
    </div>
<?php return ob_get_clean(); };
?>
<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => $judulHalaman, 'menu' => 'buku']) ?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@highlightjs/cdn-assets@11.11.1/styles/github-dark.min.css">
<script src="https://cdn.jsdelivr.net/npm/@highlightjs/cdn-assets@11.11.1/highlight.min.js" defer></script>
<div class="wk-3 lebar">
    <aside class="wk-kiri no-print">
        <?= wk_view('_tag', ['tag' => $tag]) ?>
        <?php if ($lampiran) : ?>
            <section><h2>Lampiran</h2>
                <?php foreach ($lampiran as $l) : ?><a class="wk-item ringkas" href="<?= url('wiki/lampiran/' . $l['id']) ?>" <?= $l['link'] ? 'target="_blank" rel="noopener noreferrer"' : 'data-no-loader' ?>><i class="ti <?= $l['link'] ? 'ti-external-link' : 'ti-paperclip' ?>"></i><span><b><?= e($l['nama']) ?></b><?php if (! $l['link']) : ?><small><?= wk_ukuran((int) $l['ukuran']) ?></small><?php endif; ?></span></a><?php endforeach; ?>
            </section>
        <?php endif; ?>
        <?php if ($daftarIsi) : ?>
            <section><h2>Daftar Isi</h2><ol class="wk-toc">
                <?php foreach ($daftarIsi as $d) : ?><li style="padding-left:<?= $d['level'] * 14 ?>px"><a href="#<?= e($d['id']) ?>"><?= e($d['teks']) ?></a></li><?php endforeach; ?>
            </ol></section>
        <?php endif; ?>
        <?= wk_view('_navbuku', ['navBuku' => $navBuku, 'item' => $item, 'wiki' => $wiki]) ?>
    </aside>
    <div>
        <?= wk_view('_jejak', ['item' => $item, 'wiki' => $wiki]) ?>
        <?php if ($draftSaya) : ?><div class="wk-pesan info no-print"><i class="ti ti-file-pencil"></i> Anda punya draft yang belum disimpan untuk halaman ini. <a href="<?= url('wiki/ubah/' . $item['id']) ?>">Lanjutkan mengubah</a></div><?php endif; ?>
        <main class="card"><article class="card-body">
            <?= wk_view('_judul', ['item' => $item, 'wiki' => $wiki, 'asal' => $asal]) ?>
            <div class="wk-konten"><?= $html !== '' ? $html : wk_kosong('Halaman ini belum berisi apa pun.', 'ti-file-text') ?></div>
        </article></main>
        <?= wk_view('_apit', ['apit' => $apit]) ?>

        <section id="komentar" class="card no-print"><div class="card-body">
            <h2 class="wk-sub"><?= count($utama) + array_sum(array_map(static fn ($k) => count($balas[$k['id']] ?? []), $utama)) ?> Komentar</h2>
            <?php foreach ($utama as $k) : ?>
                <?= $satu($k, true) ?>
                <?php if (! empty($balas[$k['id']])) : ?><div class="wk-balas"><?php foreach ($balas[$k['id']] as $b) : ?><?= $satu($b, false) ?><?php endforeach; ?></div><?php endif; ?>
            <?php endforeach; ?>
            <?php if ($arsip) : ?>
                <details class="wk-arsip"><summary><?= count($arsip) ?> komentar diarsipkan</summary><?php foreach ($arsip as $k) : ?><?= $satu($k, true) ?><?php if (! empty($balas[$k['id']])) : ?><div class="wk-balas"><?php foreach ($balas[$k['id']] as $b) : ?><?= $satu($b, false) ?><?php endforeach; ?></div><?php endif; ?><?php endforeach; ?></details>
            <?php endif; ?>
            <form method="post" action="<?= url('wiki/komentar') ?>" id="formKomentar"><?= wk_token() ?>
                <input type="hidden" name="halaman_id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="induk_id" value="">
                <p class="wk-membalas" hidden>Membalas <b></b> <button type="button">Batal</button></p>
                <label for="isiKomentar">Tulis komentar</label>
                <textarea id="isiKomentar" name="isi" class="wk-input" rows="3" maxlength="5000" required></textarea>
                <button class="wk-btn utama"><i class="ti ti-send"></i> Kirim Komentar</button>
            </form>
        </div></section>
    </div>
    <aside class="wk-kanan no-print"><?= wk_view('_samping', get_defined_vars()) ?></aside>
</div>
<?= wk_view('_bawah') ?>
