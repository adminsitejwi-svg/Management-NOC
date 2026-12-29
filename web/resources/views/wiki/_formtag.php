<?php /** Isian tag (nama + nilai). $tag */ ?>
<div class="wk-tagform" data-tagform>
    <?php foreach ($tag ?: [['nama' => '', 'nilai' => '']] as $t) : ?>
        <div><input name="tag_nama[]" class="wk-input" placeholder="Nama tag" aria-label="Nama tag" maxlength="100" value="<?= e($t['nama']) ?>"><input name="tag_nilai[]" class="wk-input" placeholder="Nilai (opsional)" aria-label="Nilai tag" maxlength="100" value="<?= e($t['nilai']) ?>"><button type="button" class="wk-btn" data-hapus-baris aria-label="Hapus tag"><i class="ti ti-x"></i></button></div>
    <?php endforeach; ?>
    <button type="button" class="wk-btn" data-tambah-baris><i class="ti ti-plus"></i> Tambah Tag</button>
</div>
