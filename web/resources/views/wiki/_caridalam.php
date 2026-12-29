<form class="wk-cari penuh no-print" action="<?= url('wiki/cari') ?>" method="get"><i class="ti ti-search"></i>
    <input type="hidden" name="di" value="<?= (int) $item['id'] ?>"><input type="search" name="q" placeholder="Cari di <?= $item['tipe'] ?> ini" aria-label="Cari di <?= $item['tipe'] ?> ini"></form>
