<?php /** @var \App\View\TemplateEngine $this */ ?>
<?php use App\Auth\Rbac; ?>
<?php $this->startSection('head'); ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700;800&family=Public+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="assets/css/admin.css?v=<?= $this->e($version) ?>">
<?php $this->endSection(); ?>

<header class="adm-header">
  <div class="adm-brand">
    <h1>Manajemen Pengguna &amp; RBAC</h1>
    <small>Masuk sebagai <strong><?= $this->e($username) ?></strong> <span class="role-badge role-<?= $this->e($role) ?>"><?= $this->e($roleLabel) ?></span></small>
  </div>
  <nav class="adm-nav">
    <a class="btn" href="admin.php">← Kembali ke Dashboard</a>
    <a class="btn" href="index.php">Lihat Peta</a>
    <a class="btn danger" href="admin.php?action=logout">Keluar</a>
  </nav>
</header>

<main class="adm-wrap">
  <?php if (!empty($flash)): ?>
    <div class="alert <?= $flash['type'] === 'ok' ? 'ok' : 'error' ?>"><?= $this->e($flash['message']) ?></div>
  <?php endif; ?>

  <section class="adm-card">
    <h2 style="margin:0 0 12px;font-family:var(--f-display);font-size:17px">Tambah Pengguna Baru</h2>
    <form class="adm-form" method="post" action="admin.php?action=user_create" style="grid-template-columns:repeat(4,minmax(0,1fr));align-items:end">
      <input type="hidden" name="csrf_token" value="<?= $this->e($csrfToken) ?>">
      <label>
        Username
        <input name="username" required minlength="3" maxlength="32" placeholder="mis. operator2">
      </label>
      <label>
        Kata Sandi
        <input type="password" name="password" required minlength="6" placeholder="Min. 6 karakter">
      </label>
      <label>
        Role RBAC
        <select name="role">
          <?php foreach ($roles as $rKey => $rLabel): ?>
            <option value="<?= $this->e($rKey) ?>"><?= $this->e($rLabel) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <div>
        <button class="btn primary" type="submit" style="width:100%">+ Tambah Pengguna</button>
      </div>
    </form>
  </section>

  <section class="table-scroll">
    <table>
      <thead>
        <tr>
          <th class="num">No</th>
          <th>Username</th>
          <th>Role Saat Ini</th>
          <th>Ubah Role / Status / Sandi</th>
          <th>Hapus</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($userList as $idx => $u): ?>
          <tr>
            <td class="num"><?= $idx + 1 ?></td>
            <td>
              <strong><?= $this->e($u['username']) ?></strong>
              <?php if ((int) $u['id'] === $currentUserId): ?>
                <span class="badge input">Anda</span>
              <?php endif; ?>
              <div style="font-size:11px;color:var(--muted)">ID #<?= (int) $u['id'] ?></div>
            </td>
            <td>
              <span class="role-badge role-<?= $this->e($u['role']) ?>"><?= $this->e(Rbac::roleLabel($u['role'])) ?></span>
              <div style="font-size:11px;color:var(--muted);margin-top:4px"><?= $u['is_active'] ? 'Aktif' : 'Nonaktif' ?></div>
            </td>
            <td>
              <form method="post" action="admin.php?action=user_update" style="display:flex;flex-wrap:wrap;gap:6px;align-items:center">
                <input type="hidden" name="csrf_token" value="<?= $this->e($csrfToken) ?>">
                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                <select name="role" style="background:var(--bg);border:1px solid var(--line);border-radius:6px;padding:4px 8px;font-size:12px">
                  <?php foreach ($roles as $rKey => $rLabel): ?>
                    <option value="<?= $this->e($rKey) ?>" <?= $u['role'] === $rKey ? 'selected' : '' ?>><?= $this->e($rLabel) ?></option>
                  <?php endforeach; ?>
                </select>
                <label style="display:inline-flex;align-items:center;gap:4px;font-size:12px;color:var(--muted)">
                  <input type="checkbox" name="is_active" value="1" <?= $u['is_active'] ? 'checked' : '' ?>> Aktif
                </label>
                <input type="password" name="new_password" placeholder="Sandi baru (opsional)" style="background:var(--bg);border:1px solid var(--line);border-radius:6px;padding:4px 8px;font-size:12px;width:150px">
                <button class="btn sm primary" type="submit">Simpan</button>
              </form>
            </td>
            <td>
              <?php if ((int) $u['id'] !== $currentUserId): ?>
                <form method="post" action="admin.php?action=user_delete" onsubmit="return confirm('Hapus pengguna <?= $this->e($u['username']) ?>?')">
                  <input type="hidden" name="csrf_token" value="<?= $this->e($csrfToken) ?>">
                  <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
                  <button class="btn sm danger" type="submit">Hapus</button>
                </form>
              <?php else: ?>
                <span style="font-size:12px;color:var(--muted)">Sedang login</span>
              <?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </section>

  <section class="table-scroll">
    <table>
      <thead>
        <tr>
          <th class="num">No</th>
          <th>Hak Akses (Permission)</th>
          <?php foreach ($roles as $rKey => $rLabel): ?>
            <th style="text-align:center"><?= $this->e($rLabel) ?></th>
          <?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
        <?php $pNo = 1; foreach ($permissions as $pKey => $pLabel): ?>
          <tr>
            <td class="num"><?= $pNo++ ?></td>
            <td>
              <strong><?= $this->e($pLabel) ?></strong>
              <span class="mono" style="color:var(--muted);margin-left:6px"><?= $this->e($pKey) ?></span>
            </td>
            <?php foreach (array_keys($roles) as $rKey): ?>
              <td style="text-align:center;font-weight:700;color:<?= Rbac::can($rKey, $pKey) ? 'var(--ok-ink)' : 'var(--muted)' ?>">
                <?= Rbac::can($rKey, $pKey) ? '✓' : '—' ?>
              </td>
            <?php endforeach; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </section>
</main>

<footer class="adm-footer">
  <span><?= $this->e($appTitle) ?> · RBAC SQLite</span>
  <span>Versi <span class="mono"><?= $this->e($version) ?></span> · <?= $this->e($buildDate) ?></span>
</footer>
