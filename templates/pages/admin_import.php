<?php /** @var \App\View\TemplateEngine $this */ ?>
<?php $this->startSection('head'); ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700;800&family=Public+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="assets/css/admin.css?v=<?= $this->e($version) ?>">
<?php $this->endSection(); ?>

<header class="adm-header">
  <div class="adm-brand">
    <h1>Impor Data Excel / CSV ke SQLite</h1>
    <small>
      Masuk sebagai <strong><?= $this->e($username) ?></strong>
      <span class="role-badge role-<?= $this->e($role) ?>"><?= $this->e($roleLabel) ?></span>
    </small>
  </div>
  <nav class="adm-nav">
    <a class="btn" href="admin.php?action=import_template&amp;format=xlsx">Unduh Template .xlsx</a>
    <a class="btn" href="admin.php?action=import_template&amp;format=csv">Unduh Template .csv</a>
    <a class="btn" href="admin.php">← Kembali ke Dashboard</a>
  </nav>
</header>

<main class="adm-wrap" style="max-width:820px">
  <?php if (!empty($error)): ?>
    <div class="alert error"><?= $this->e($error) ?></div>
  <?php endif; ?>

  <?php if (!empty($report)): ?>
    <div class="alert <?= $report['failed'] === 0 ? 'ok' : 'warn' ?>">
      <strong>Hasil Impor:</strong>
      <?= (int) $report['inserted'] ?> baris ditambahkan,
      <?= (int) $report['updated'] ?> baris diperbarui,
      <?= (int) $report['failed'] ?> baris gagal validasi.
    </div>
    <?php if (!empty($report['errors'])): ?>
      <section class="adm-card">
        <strong style="color:var(--err-ink)">Rincian Baris Gagal:</strong>
        <ul style="margin:8px 0 0;padding-left:20px;font-size:13px">
          <?php foreach ($report['errors'] as $errLine): ?>
            <li><?= $this->e($errLine) ?></li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>
  <?php endif; ?>

  <section class="adm-card" style="display:grid;gap:14px">
    <h2 style="margin:0;font-family:var(--f-display);font-size:18px">Unggah Berkas Excel (.xlsx) atau CSV (.csv)</h2>

    <form method="post" action="admin.php?action=import" enctype="multipart/form-data" style="display:grid;gap:12px">
      <input type="hidden" name="csrf_token" value="<?= $this->e($csrfToken) ?>">

      <label style="display:grid;gap:5px;font-size:12px;color:var(--muted);font-weight:600">
        Pilih Berkas (.xlsx / .csv)
        <input type="file" name="file" accept=".xlsx,.csv" required style="background:var(--bg);border:1px solid var(--line);border-radius:6px;padding:10px">
      </label>

      <label style="display:grid;gap:5px;font-size:12px;color:var(--muted);font-weight:600">
        Mode Impor
        <select name="mode" style="background:var(--bg);border:1px solid var(--line);border-radius:6px;padding:8px 10px">
          <option value="upsert">Tambah baru atau perbarui jika ID sudah ada (Upsert)</option>
          <option value="insert">Selalu buat ID baru (Insert)</option>
        </select>
      </label>

      <div style="display:flex;gap:10px">
        <button class="btn primary" type="submit">Proses Impor ke SQLite</button>
        <a class="btn" href="admin.php">Batal</a>
      </div>
    </form>
  </section>

  <section class="adm-card" style="font-size:13px;display:grid;gap:8px">
    <strong>Panduan Kolom Header</strong>
    <p style="margin:0;color:var(--muted)">
      Baris pertama wajib berisi header kolom:
      <code>kampung, jenis, judul, pihak, status, tahun, lat, lng</code>
      (opsional: <code>id, luas, kk</code>). Kecamatan akan dideteksi otomatis dari koordinat <code>lat, lng</code>.
    </p>
    <p style="margin:0;color:var(--muted)">
      <strong>Jenis valid:</strong> <?= $this->e(implode(', ', $jenisList)) ?><br>
      <strong>Status valid:</strong> <?= $this->e(implode(', ', array_column($statuses, 'k'))) ?>
    </p>
  </section>
</main>

<footer class="adm-footer">
  <span><?= $this->e($appTitle) ?> · Impor SQLite</span>
  <span>Versi <span class="mono"><?= $this->e($version) ?></span> · <?= $this->e($buildDate) ?></span>
</footer>
