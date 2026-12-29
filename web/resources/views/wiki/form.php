<?php
[$nama] = \App\Services\Wiki\WikiData::TIPE[$tipe];
$judul  = ($item ? 'Ubah ' : '') . $nama . ($item ? '' : ' Baru');
$batal  = $item ? wk_url($item) : ($induk ? wk_url($induk) : url('wiki/' . ($tipe === 'rak' ? 'rak' : 'buku')));
$dipilih = array_column($bukuRak, 'id');
?>
<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => $judul . ' - Wiki JWI', 'menu' => $tipe === 'rak' ? 'rak' : 'buku']) ?>
<?php if ($item || $induk) : ?><?= wk_view('_jejak', ['item' => $item ?? $induk, 'wiki' => $wiki, 'ekor' => $judul]) ?><?php endif; ?>
<main class="card wk-sempit"><form class="card-body wk-form" method="post" action="<?= url('wiki/simpan') ?>" enctype="multipart/form-data"><?= wk_token() ?>
    <h1 class="wk-judul kecil"><?= $judul ?></h1>
    <input type="hidden" name="tipe" value="<?= $tipe ?>"><input type="hidden" name="id" value="<?= (int) ($item['id'] ?? 0) ?>">
    <?php if ($induk && ! $item) : ?><input type="hidden" name="<?= $induk['tipe'] ?>_id" value="<?= (int) $induk['id'] ?>"><?php endif; ?>
    <label for="judul">Nama</label><input id="judul" name="judul" class="wk-input" required maxlength="255" value="<?= e(old('judul', $item['judul'] ?? '', false)) ?>" <?= $item ? '' : 'autofocus' ?>>
    <label for="deskripsi">Deskripsi</label><textarea id="deskripsi" name="deskripsi" class="wk-input" rows="4" maxlength="2000"><?= e(old('deskripsi', $item['deskripsi'] ?? '', false)) ?></textarea>

    <?php if ($tipe === 'rak') : ?>
        <p class="wk-label">Buku di rak ini</p>
        <p class="wk-ket">Pindahkan buku ke kolom kiri dengan menyeret atau tombol. Urutannya mengikuti kolom kiri.</p>
        <div class="wk-pilihbuku" data-pilihbuku>
            <div><b>Di rak ini</b><ul data-kolom="rak"><?php foreach ($bukuRak as $b) : ?><li draggable="true" data-id="<?= (int) $b['id'] ?>"><i class="ti ti-grip-vertical"></i><span><?= e($b['judul']) ?></span><button type="button" aria-label="Pindahkan"><i class="ti ti-switch-horizontal"></i></button></li><?php endforeach; ?></ul></div>
            <div><b>Buku lain</b><ul data-kolom="lain"><?php foreach ($semuaBuku as $b) : if (! in_array($b['id'], $dipilih)) : ?><li draggable="true" data-id="<?= (int) $b['id'] ?>"><i class="ti ti-grip-vertical"></i><span><?= e($b['judul']) ?></span><button type="button" aria-label="Pindahkan"><i class="ti ti-switch-horizontal"></i></button></li><?php endif; endforeach; ?></ul></div>
            <input type="hidden" name="buku_urut" value="<?= implode(',', $dipilih) ?>">
        </div>
    <?php endif; ?>

    <?php if ($tipe !== 'bab') : ?>
        <label for="sampul">Gambar sampul</label>
        <?php if (! empty($item['sampul_id'])) : ?><img class="wk-sampul" src="<?= url('wiki/gambar/' . (int) $item['sampul_id']) ?>" alt="Sampul saat ini"><label class="cek"><input type="checkbox" name="hapus_sampul" value="1"> Hapus sampul</label><?php endif; ?>
        <input id="sampul" type="file" name="sampul" accept="image/png,image/jpeg,image/gif,image/webp" class="wk-input"><p class="wk-ket">Ukuran yang pas 440 × 250 piksel.</p>
    <?php endif; ?>
    <?php if ($tipe !== 'rak') : ?>
        <label for="template_id">Template untuk halaman baru</label><select id="template_id" name="template_id" class="wk-input"><option value="">Tanpa template</option><?php foreach ($template as $t) : ?><option value="<?= (int) $t['id'] ?>" <?= (int) ($item['template_id'] ?? 0) === (int) $t['id'] ? 'selected' : '' ?>><?= e($t['judul']) ?></option><?php endforeach; ?></select>
        <p class="wk-ket">Halaman menjadi pilihan di sini setelah dicentang "Jadikan template" di editornya.</p>
    <?php endif; ?>
    <p class="wk-label">Tag</p><?= wk_view('_formtag', ['tag' => $tag]) ?>
    <div class="wk-tombol akhir"><a class="wk-btn" href="<?= $batal ?>">Batal</a><button class="wk-btn utama">Simpan <?= $nama ?></button></div>
</form>
<?php if ($item && in_array($tipe, ['bab', 'buku'], true) && $wiki->boleh($item, 'hapus')) : ?>
    <div class="card-body wk-garis"><h2 class="wk-sub"><?= $tipe === 'bab' ? 'Jadikan Buku' : 'Jadikan Rak' ?></h2>
        <p class="wk-desk"><?= $tipe === 'bab' ? 'Bab ini menjadi buku tersendiri beserta semua halamannya.' : 'Buku ini menjadi rak. Setiap bab di dalamnya menjadi buku, dan halaman di luar bab dikumpulkan dalam satu buku.' ?></p>
        <?= wk_post('ubahjadi/' . $item['id'], $tipe === 'bab' ? 'Jadikan Buku' : 'Jadikan Rak', 'wk-btn', 'Ubah "' . $item['judul'] . '" menjadi ' . ($tipe === 'bab' ? 'buku' : 'rak') . '? Susunannya tidak bisa dikembalikan otomatis.') ?></div>
<?php endif; ?></main>
<?= wk_view('_bawah') ?>
