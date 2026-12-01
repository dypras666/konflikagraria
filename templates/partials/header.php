<?php /** @var \App\View\TemplateEngine $this */ ?>
<header class="top">
  <div class="brand">
    <h1><?= $this->e($appTitle) ?></h1>
    <small>Provinsi Lampung · pemetaan kasus per kecamatan dan kampung</small>
  </div>
  <nav class="crumbs" id="crumbs" aria-label="Tingkat wilayah"></nav>
  <span class="demo">Data contoh, bukan kasus nyata</span>
  <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
    <?php if (!empty($loggedIn)): ?>
      <span style="font-size:12px;color:var(--muted)">
        <strong><?= $this->e((string) $username) ?></strong>
        <span style="border:1px solid var(--line);border-radius:999px;padding:2px 7px;font-size:11px;font-weight:600;margin-left:3px"><?= $this->e((string) $roleLabel) ?></span>
      </span>
      <a class="btn" href="admin.php" style="text-decoration:none;padding:5px 10px;font-size:12px">Admin SQLite</a>
      <a class="btn" href="admin.php?action=logout&amp;redirect=index.php" style="text-decoration:none;padding:5px 10px;font-size:12px">Keluar</a>
    <?php else: ?>
      <a class="btn primary" href="admin.php?action=login&amp;redirect=index.php" style="text-decoration:none;padding:5px 12px;font-size:12px">Masuk (Admin / Operator)</a>
    <?php endif; ?>
  </div>
</header>
