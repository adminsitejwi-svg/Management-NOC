<?php [$nama] = \App\Services\Wiki\WikiData::TIPE[$tipe]; ?>
<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => $nama . ' - Wiki JWI', 'menu' => $tipe]) ?>
<div class="wk-3">
    <aside class="wk-kiri">
        <?php foreach (['Terakhir Dilihat' => $dilihat, 'Paling Sering Dibuka' => $populer, 'Baru Dibuat' => $baru] as $j => $daftar) : if ($daftar) : ?>
            <section><h2><?= $j ?></h2><?php foreach ($daftar as $i) : ?><?= wk_item($i, '', true) ?><?php endforeach; ?></section>
        <?php endif; endforeach; ?>
    </aside>
    <main class="card"><div class="card-body">
        <div class="wk-kepala dalam">
            <h1><?= $nama ?></h1>
            <form method="get" class="wk-urut">
                <label for="urut">Urutkan</label>
                <select id="urut" name="urut" class="wk-input" onchange="this.form.submit()">
                    <?php foreach (['judul' => 'Nama', 'created_at' => 'Tanggal dibuat', 'updated_at' => 'Tanggal diubah'] as $k => $v) : ?><option value="<?= $k ?>" <?= $urut === $k ? 'selected' : '' ?>><?= $v ?></option><?php endforeach; ?>
                </select>
                <button class="wk-btn" name="arah" value="<?= $arah === 'asc' ? 'desc' : 'asc' ?>" title="Balik urutan" aria-label="Balik urutan"><i class="ti <?= $arah === 'asc' ? 'ti-sort-ascending' : 'ti-sort-descending' ?>"></i></button>
            </form>
        </div>
        <?php if ($items) : ?><?= wk_view('_kartu', ['items' => $items, 'mode' => $mode, 'wiki' => $wiki]) ?>
        <?php else : ?><?= wk_kosong('Belum ada ' . strtolower($nama) . '.', \App\Services\Wiki\WikiData::TIPE[$tipe][1]) ?><?php endif; ?>
    </div></main>
    <aside class="wk-kanan">
        <section><h2>Aksi</h2><div class="wk-aksi-daftar">
            <a class="wk-aksi" href="<?= url('wiki/tambah/' . $tipe) ?>" data-pintasan="n"><i class="ti ti-plus"></i> <?= $nama ?> Baru</a>
            <a class="wk-aksi" href="?mode=<?= $mode === 'kartu' ? 'baris' : 'kartu' ?>"><i class="ti <?= $mode === 'kartu' ? 'ti-list' : 'ti-layout-grid' ?>"></i> Tampilan <?= $mode === 'kartu' ? 'Daftar' : 'Kartu' ?></a>
            <a class="wk-aksi" href="<?= url('wiki/tag') ?>"><i class="ti ti-tag"></i> Lihat Tag</a>
            <?php if ($tipe === 'buku') : ?><a class="wk-aksi" href="<?= url('wiki/impor') ?>"><i class="ti ti-file-import"></i> Impor</a><?php endif; ?>
        </div></section>
    </aside>
</div>
<?= wk_view('_bawah') ?>
