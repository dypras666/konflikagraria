<?php /** @var \App\View\TemplateEngine $this */ ?>
<?php $this->startSection('head'); ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700;800&family=Public+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="assets/css/admin.css?v=<?= $this->e($version) ?>">
<?php $this->endSection(); ?>

<div class="adm-login-wrap">
  <div class="adm-card adm-login-card" style="max-width:460px;text-align:center">
    <span class="mono" style="color:var(--err-ink);font-size:13px;font-weight:700">403 FORBIDDEN · RBAC</span>
    <h1>Akses Ditolak</h1>
    <p style="margin:0;color:var(--muted)">
      Akun <strong><?= $this->e($username) ?></strong> (<span class="role-badge role-<?= $this->e($role) ?>"><?= $this->e($roleLabel) ?></span>)
      tidak memiliki izin: <strong><?= $this->e($requiredPermission) ?></strong>.
    </p>
    <div style="display:flex;gap:10px;justify-content:center;padding-top:6px">
      <a class="btn primary" href="admin.php">Kembali ke Dashboard</a>
      <a class="btn" href="admin.php?action=logout">Ganti Akun</a>
    </div>
  </div>
</div>
