<?php /** @var \App\View\TemplateEngine $this */ ?>
<?php $this->startSection('head'); ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700;800&family=Public+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="assets/css/admin.css?v=<?= $this->e($version) ?>">
<?php $this->endSection(); ?>

<div class="adm-login-wrap">
  <form class="adm-card adm-login-card" method="post" action="admin.php?action=login">
    <div>
      <small class="mono" style="color:var(--muted)">SQLite Admin Panel · RBAC</small>
      <h1>Masuk Administrator</h1>
    </div>

    <?php if (!empty($error)): ?>
      <div class="alert error"><?= $this->e($error) ?></div>
    <?php endif; ?>

    <input type="hidden" name="csrf_token" value="<?= $this->e($csrfToken) ?>">
    <input type="hidden" name="redirect" value="<?= $this->e($redirect ?? 'admin.php') ?>">

    <label style="display:grid;gap:5px;font-size:12px;color:var(--muted);font-weight:600">
      Nama Pengguna
      <input name="username" value="<?= $this->e($username) ?>" required autocomplete="username" style="background:var(--bg);border:1px solid var(--line);border-radius:6px;padding:8px 10px;color:var(--ink)">
    </label>

    <label style="display:grid;gap:5px;font-size:12px;color:var(--muted);font-weight:600">
      Kata Sandi
      <input type="password" name="password" required autocomplete="current-password" style="background:var(--bg);border:1px solid var(--line);border-radius:6px;padding:8px 10px;color:var(--ink)">
    </label>

    <button class="btn primary" type="submit">Masuk ke Panel SQLite</button>

    <div class="alert warn" style="font-size:12px;display:grid;gap:4px">
      <strong>Akun RBAC bawaan:</strong>
      <span><code>admin</code> / <code>admin123</code> — Super Admin (akses penuh + kelola user)</span>
      <span><code>operator</code> / <code>operator123</code> — Operator Data (tambah, edit, ekspor)</span>
      <span><code>viewer</code> / <code>viewer123</code> — Viewer (lihat &amp; ekspor saja)</span>
    </div>

    <div style="text-align:center">
      <a href="index.php" style="font-size:13px">← Kembali ke Peta WebGIS</a>
    </div>
  </form>
</div>
