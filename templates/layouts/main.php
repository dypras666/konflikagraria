<?php /** @var \App\View\TemplateEngine $this */ ?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="description" content="<?= $this->e($description ?? 'Sistem informasi geografis konflik agraria Kabupaten Tulang Bawang, Lampung.') ?>">
<title><?= $this->e($pageTitle ?? 'Peta Konflik Agraria Tulang Bawang') ?></title>
<meta name="claude:viewport-fit-sides" content="cover">
<?= $this->section('head') ?>
</head>
<body>
<?= $content ?>
<?= $this->section('scripts') ?>
</body>
</html>
