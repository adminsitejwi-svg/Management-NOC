<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title><?= e($d['judul']) ?></title>
<style>
body { font-family: <?= $pdf ? "'DejaVu Sans'" : "Inter, 'Segoe UI', Arial" ?>, sans-serif; font-size: <?= $pdf ? '10pt' : '15px' ?>; line-height: 1.55; color: #222; <?= $pdf ? '' : 'max-width: 860px; margin: 32px auto; padding: 0 20px;' ?> }
h1, h2, h3, h4 { line-height: 1.25; margin: 1.2em 0 .5em; font-weight: 600; }
.judul { font-size: 2em; margin-top: 0; } .bagian { font-size: 1.6em; border-bottom: 1px solid #ccc; padding-bottom: .2em; }
<?= $pdf ? '.baru { page-break-before: always; }' : '' ?>
img { max-width: 100%; height: auto; } a { color: #206ea7; }
table { border-collapse: collapse; width: 100%; margin: 1em 0; } td, th { border: 1px solid #ccc; padding: 5px 8px; vertical-align: top; text-align: left; } th { background: #f3f3f3; }
pre { background: #f5f5f5; border: 1px solid #ddd; padding: 10px; font-family: <?= $pdf ? "'DejaVu Sans Mono'" : 'Consolas' ?>, monospace; font-size: .85em; white-space: pre-wrap; word-wrap: break-word; }
code { font-family: <?= $pdf ? "'DejaVu Sans Mono'" : 'Consolas' ?>, monospace; font-size: .9em; }
blockquote { border-left: 4px solid #ccc; margin-left: 0; padding-left: 1em; color: #555; }
.callout { border-left: 4px solid #0288d1; background: #eef6fb; padding: 8px 12px; margin: 1em 0; } .callout.success { border-color: #0f7d15; background: #eafdeb; } .callout.warning { border-color: #cf4d03; background: #fef0e6; } .callout.danger { border-color: #ab0f0e; background: #fdecec; }
.toc { list-style: none; padding: 0; } .toc .anak { padding-left: 1.5em; }
</style>
</head>
<body>
<h1 class="judul"><?= e($d['judul']) ?></h1>
<?php if ($d['deskripsi']) : ?><p><?= nl2br(e($d['deskripsi'])) ?></p><?php endif; ?>
<?php if ($d['tipe'] === 'halaman') : ?>
<?= $tanam($d['bagian'][0]['html']) ?>
<?php else : ?>
<ul class="toc"><?php foreach ($d['bagian'] as $b) : ?><li><a href="#isi-<?= (int) $b['id'] ?>"><?= e($b['judul']) ?></a></li><?php foreach ($b['halaman'] ?? [] as $h) : ?><li class="anak"><a href="#isi-<?= (int) $h['id'] ?>"><?= e($h['judul']) ?></a></li><?php endforeach; ?><?php endforeach; ?></ul>
<?php foreach ($d['bagian'] as $b) : ?>
<h1 class="bagian baru" id="isi-<?= (int) $b['id'] ?>"><?= e($b['judul']) ?></h1>
<?php if ($b['tipe'] === 'bab') : ?><?php if ($b['deskripsi']) : ?><p><?= nl2br(e($b['deskripsi'])) ?></p><?php endif; ?>
<?php foreach ($b['halaman'] as $h) : ?><h1 class="bagian baru" id="isi-<?= (int) $h['id'] ?>"><?= e($h['judul']) ?></h1>
<?= $tanam($h['html']) ?>
<?php endforeach; ?><?php else : ?><?= $tanam($b['html']) ?><?php endif; ?>
<?php endforeach; ?>
<?php endif; ?>
</body>
</html>
