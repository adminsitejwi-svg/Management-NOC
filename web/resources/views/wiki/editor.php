<?php
use App\Services\Wiki\WikiHtml;

$batal = $item['id'] ? wk_url($item) : wk_url($bab ?? $buku);
?>
<?= wk_view('_atas', ['wiki' => $wiki, 'judulHalaman' => $judulHalaman, 'menu' => 'buku']) ?>
<script src="https://cdn.jsdelivr.net/npm/tinymce@6.8.5/tinymce.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/marked@12.0.2/marked.min.js" defer></script>
<script src="https://cdn.jsdelivr.net/npm/dompurify@3.1.6/dist/purify.min.js" defer></script>
<script src="<?= asset('js/wiki-editor.js') ?>?v=<?= filemtime(public_path('js/wiki-editor.js')) ?>" defer></script>
<?= wk_view('_jejak', ['item' => $item['id'] ? $item : ($bab ?? $buku), 'wiki' => $wiki, 'ekor' => $item['id'] ? 'Ubah' : 'Halaman Baru']) ?>
<form id="wkEditor" class="wk-editor" method="post" action="<?= url('wiki/simpanHalaman') ?>" enctype="multipart/form-data" data-no-loader data-batal="<?= $batal ?>" data-editor="<?= e($isi['editor']) ?>"><?= wk_token() ?>
    <input type="hidden" name="id" value="<?= (int) $item['id'] ?>"><input type="hidden" name="buku_id" value="<?= (int) $item['buku_id'] ?>"><input type="hidden" name="bab_id" value="<?= (int) $item['bab_id'] ?: '' ?>">
    <input type="hidden" name="draft_id" value="<?= (int) ($draft['id'] ?? 0) ?>"><input type="hidden" name="versi" value="<?= e((string) $item['updated_at']) ?>"><input type="hidden" name="editor" value="<?= e($isi['editor']) ?>">
    <div class="wk-edbar card">
        <span id="wkStatus" role="status"><?= $draft ? 'Melanjutkan draft ' . wk_waktu($draft['updated_at']) : 'Belum ada perubahan' ?></span>
        <div class="wk-tombol">
            <?php if ($draft) : ?><button type="button" class="wk-btn" id="wkBuangDraft">Buang Draft</button><?php endif; ?>
            <button type="button" class="wk-btn" id="wkGantiEditor"></button>
            <a class="wk-btn" href="<?= $batal ?>" id="wkBatal">Batal</a>
            <button type="submit" class="wk-btn utama" id="wkSimpan"><i class="ti ti-device-floppy"></i> Simpan Halaman</button>
        </div>
    </div>
    <div id="wkPeringatan" class="wk-pesan warn" <?= $lain ? '' : 'hidden' ?>><i class="ti ti-alert-triangle"></i> <span><?= $lain ? e(implode(', ', $lain)) . ' juga sedang mengubah halaman ini.' : '' ?></span></div>
    <?php if ($asal) : ?><div class="wk-pesan info"><i class="ti ti-refresh"></i> <span>Halaman ini disinkron dari wiki sumber. Sebaiknya <a href="<?= e((string) $asal['url']) ?>" target="_blank" rel="noopener noreferrer">ubah di sana</a>. Setelah diubah di sini, perubahan berikutnya dari sana tidak masuk otomatis.</span></div><?php endif; ?>
    <div class="wk-edgrid">
        <div class="card wk-edutama">
            <input name="judul" class="wk-edjudul" placeholder="Judul halaman" aria-label="Judul halaman" maxlength="255" value="<?= e((string) $isi['judul']) ?>">
            <div id="wkWys"><textarea id="wkHtml" name="html" aria-label="Isi halaman"><?= e(WikiHtml::tampil((string) $isi['html'])) ?></textarea></div>
            <div id="wkMd" hidden>
                <div class="wk-mdbar"><button type="button" class="wk-btn" data-md="gambar"><i class="ti ti-photo"></i> Gambar</button><button type="button" class="wk-btn" data-md="tautan"><i class="ti ti-link"></i> Tautan Wiki</button><button type="button" class="wk-btn" data-md="drawio"><i class="ti ti-topology-star-3"></i> Diagram</button></div>
                <div class="wk-mdgrid"><textarea id="wkMarkdown" name="markdown" class="wk-input" spellcheck="false" aria-label="Isi Markdown"><?= e(WikiHtml::tampilMarkdown((string) $isi['markdown'])) ?></textarea><div class="wk-konten" id="wkPratinjau" aria-label="Pratinjau"></div></div>
            </div>
        </div>
        <aside class="wk-edsisi">
            <div class="card"><div class="card-body wk-form"><label for="ringkasan">Ringkasan perubahan</label><input id="ringkasan" name="ringkasan" class="wk-input" maxlength="180" placeholder="Opsional, tampil di Revisi"></div></div>
            <div class="card"><div class="card-body"><h2>Tag</h2><?= wk_view('_formtag', ['tag' => $tag]) ?></div></div>
            <div class="card"><div class="card-body wk-form"><h2>Lampiran</h2>
                <?php foreach ($lampiran as $l) : ?><label class="cek wk-lamp"><input type="checkbox" name="hapus_lampiran[]" value="<?= (int) $l['id'] ?>"> <span>Hapus <b><?= e($l['nama']) ?></b></span></label><?php endforeach; ?>
                <label for="lampiran">Tambah file</label><input id="lampiran" type="file" name="lampiran[]" multiple class="wk-input"><p class="wk-ket">Maks. 40 MB, diupload saat halaman disimpan.</p>
                <label for="link_nama">Tambah link</label><input id="link_nama" name="link_nama[]" class="wk-input" placeholder="Nama link"><input name="link_url[]" type="url" class="wk-input" placeholder="https://" aria-label="Alamat link"></div></div>
            <div class="card"><div class="card-body wk-form"><h2>Template</h2><label class="cek"><input type="checkbox" name="template" value="1" <?= $item['template'] ? 'checked' : '' ?>> Jadikan halaman ini template</label>
                <?php foreach ($template as $t) : if ((int) $t['id'] !== (int) $item['id']) : ?><button type="button" class="wk-btn penuh" data-template="<?= (int) $t['id'] ?>"><i class="ti ti-template"></i> Sisipkan <?= e($t['judul']) ?></button><?php endif; endforeach; ?></div></div>
        </aside>
    </div>
</form>
<form id="wkFormBuang" method="post" action="<?= url('wiki/draft/hapus') ?>" hidden><?= wk_token() ?><input type="hidden" name="draft_id" value="<?= (int) ($draft['id'] ?? 0) ?>"><input type="hidden" name="id" value="<?= (int) $item['id'] ?>"></form>

<dialog id="wkGaleri" class="wk-dialog"><header><h2>Gambar</h2><button type="button" data-tutup aria-label="Tutup"><i class="ti ti-x"></i></button></header>
    <div class="wk-galbar"><label class="wk-btn utama"><i class="ti ti-upload"></i> Upload<input type="file" accept="image/png,image/jpeg,image/gif,image/webp" multiple hidden id="wkGalUpload"></label><input type="search" class="wk-input" placeholder="Cari nama gambar" aria-label="Cari nama gambar" id="wkGalCari"></div>
    <div class="wk-galeri" id="wkGalIsi"></div><button type="button" class="wk-btn" id="wkGalLanjut" hidden>Muat lagi</button></dialog>
<dialog id="wkTautan" class="wk-dialog kecil"><header><h2>Tautan ke Isi Wiki</h2><button type="button" data-tutup aria-label="Tutup"><i class="ti ti-x"></i></button></header>
    <input type="search" class="wk-input" placeholder="Cari judul rak, buku, bab, atau halaman" aria-label="Cari isi wiki" id="wkTautCari"><div id="wkTautIsi"></div></dialog>
<div id="wkDrawio" class="wk-drawio" hidden><iframe title="Editor diagram draw.io"></iframe></div>
<?= wk_view('_bawah') ?>
