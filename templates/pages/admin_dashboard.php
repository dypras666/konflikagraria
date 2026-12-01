<?php /** @var \App\View\TemplateEngine $this */ ?>
<?php
$statusVarMap = [];
foreach ($statuses as $s) {
    $statusVarMap[$s['k']] = $s['v'];
}

$total = (int) $pagination['total'];
$page = (int) $pagination['page'];
$perPage = (int) $pagination['per_page'];
$totalPages = (int) $pagination['total_pages'];
$offset = (int) $pagination['offset'];
$from = $total > 0 ? $offset + 1 : 0;
$to = min($total, $offset + count($cases));

$pageUrl = static function (int $targetPage) use ($filters, $perPage): string {
    $query = array_filter([
        'q' => $filters['q'] ?? '',
        'kec' => $filters['kec'] ?? '',
        'jenis' => $filters['jenis'] ?? '',
        'status' => $filters['status'] ?? '',
        'tahun' => $filters['tahun'] ?? '',
        'per_page' => $perPage !== 10 ? (string) $perPage : '',
        'page' => $targetPage > 1 ? (string) $targetPage : '',
    ], static fn(string $v): bool => $v !== '');

    return 'admin.php' . (empty($query) ? '' : '?' . http_build_query($query));
};
?>
<?php $this->startSection('head'); ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700;800&family=Public+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="assets/css/admin.css?v=<?= $this->e($version) ?>">
<?php $this->endSection(); ?>

<header class="adm-header">
  <div class="adm-brand">
    <h1>Admin Panel SQLite · <?= $this->e($appTitle) ?></h1>
    <small>
      Masuk sebagai <strong><?= $this->e($username) ?></strong>
      <span class="role-badge role-<?= $this->e($role) ?>"><?= $this->e($roleLabel) ?></span>
      · Database: <span class="mono">storage/konflik.sqlite</span> (<?= $this->e((string) $stats['db_size_kb']) ?> KB)
    </small>
  </div>
  <nav class="adm-nav">
    <?php if ($auth->can('cases.create')): ?>
      <a class="btn primary" href="admin.php?action=create">+ Tambah Kasus</a>
    <?php endif; ?>
    <?php if ($auth->can('cases.import')): ?>
      <a class="btn" href="admin.php?action=import">Impor Excel/CSV</a>
    <?php endif; ?>
    <?php if ($auth->can('users.manage')): ?>
      <a class="btn" href="admin.php?action=users">Pengguna &amp; RBAC</a>
    <?php endif; ?>
    <?php if ($auth->can('cases.export')): ?>
      <a class="btn" href="admin.php?action=export&amp;format=xlsx">Ekspor Excel</a>
      <a class="btn" href="admin.php?action=export&amp;format=pdf">Ekspor PDF</a>
      <a class="btn" href="admin.php?action=export&amp;format=csv">CSV</a>
      <a class="btn" href="admin.php?action=export&amp;format=json">JSON</a>
    <?php endif; ?>
    <a class="btn" href="index.php">← Lihat Peta</a>
    <a class="btn danger" href="admin.php?action=logout">Keluar</a>
  </nav>
</header>

<main class="adm-wrap">
  <?php if (!empty($flash)): ?>
    <div class="alert <?= $flash['type'] === 'ok' ? 'ok' : 'error' ?>"><?= $this->e($flash['message']) ?></div>
  <?php endif; ?>

  <section class="adm-kpis">
    <div class="adm-kpi"><span>Total Kasus (SQLite)</span><b><?= number_format($stats['total'], 0, ',', '.') ?></b></div>
    <div class="adm-kpi"><span>Total Luas Konflik</span><b><?= number_format($stats['total_luas'], 0, ',', '.') ?> ha</b></div>
    <div class="adm-kpi"><span>KK Terdampak</span><b><?= number_format($stats['total_kk'], 0, ',', '.') ?></b></div>
    <div class="adm-kpi"><span>Input Pengguna / Contoh</span><b><?= $stats['custom_count'] ?> / <?= $stats['seed_count'] ?></b></div>
  </section>

  <section class="adm-card">
    <div class="adm-toolbar">
      <form class="adm-filters" method="get" action="admin.php">
        <input name="q" value="<?= $this->e($filters['q']) ?>" placeholder="Cari ID, judul, pihak, kampung...">
        <select name="kec">
          <option value="">Semua kecamatan</option>
          <?php foreach ($kecNames as $k): ?>
            <option value="<?= $this->e($k) ?>" <?= $filters['kec'] === $k ? 'selected' : '' ?>><?= $this->e($k) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="jenis">
          <option value="">Semua jenis</option>
          <?php foreach ($jenisList as $j): ?>
            <option value="<?= $this->e($j) ?>" <?= $filters['jenis'] === $j ? 'selected' : '' ?>><?= $this->e($j) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="status">
          <option value="">Semua status</option>
          <?php foreach ($statuses as $s): ?>
            <option value="<?= $this->e($s['k']) ?>" <?= $filters['status'] === $s['k'] ? 'selected' : '' ?>><?= $this->e($s['k']) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="tahun">
          <option value="">Semua tahun</option>
          <?php foreach ($years as $y): ?>
            <option value="<?= $this->e($y) ?>" <?= $filters['tahun'] === $y ? 'selected' : '' ?>>Sejak <?= $this->e($y) ?></option>
          <?php endforeach; ?>
        </select>
        <select name="per_page" aria-label="Baris per halaman">
          <?php foreach ([10, 15, 25, 50] as $opt): ?>
            <option value="<?= $opt ?>" <?= $perPage === $opt ? 'selected' : '' ?>><?= $opt ?> / hal</option>
          <?php endforeach; ?>
        </select>
        <button class="btn primary" type="submit">Saring</button>
        <?php if (array_filter($filters) || $perPage !== 10): ?>
          <a class="btn" href="admin.php">Reset</a>
        <?php endif; ?>
      </form>

      <?php if ($auth->can('cases.reset')): ?>
        <form method="post" action="admin.php?action=reset" onsubmit="return confirm('Pulihkan 50 data contoh bawaan ke SQLite? Data input Anda tetap aman.')">
          <input type="hidden" name="csrf_token" value="<?= $this->e($csrfToken) ?>">
          <button class="btn" type="submit">Pulihkan Data Contoh</button>
        </form>
      <?php endif; ?>
    </div>

    <div class="adm-meta" style="margin-top:12px">
      <span>Menampilkan <strong><?= $from ?>–<?= $to ?></strong> dari <strong><?= $total ?></strong> hasil (halaman <?= $page ?> / <?= $totalPages ?>).</span>
      <?php foreach ($statuses as $s): ?>
        <span><i class="dot" style="background:var(<?= $this->e($statusVarMap[$s['k']]) ?>)"></i> <?= $this->e($s['k']) ?>: <?= $stats['by_status'][$s['k']] ?? 0 ?></span>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="table-scroll">
    <table>
      <thead>
        <tr>
          <th class="num">No</th>
          <th>ID &amp; Sumber</th>
          <th>Ringkasan &amp; Pihak Lawan</th>
          <th>Lokasi</th>
          <th>Jenis</th>
          <th>Status</th>
          <th class="num">Luas (ha)</th>
          <th class="num">KK</th>
          <th class="num">Tahun</th>
          <?php if ($auth->can('cases.detail') || $auth->can('cases.edit') || $auth->can('cases.delete')): ?>
            <th>Aksi</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($cases)): ?>
          <tr><td colspan="10" style="text-align:center;color:var(--muted);padding:24px">Tidak ada data kasus yang cocok dengan filter.</td></tr>
        <?php endif; ?>
        <?php foreach ($cases as $idx => $c): ?>
          <tr>
            <td class="num"><?= $offset + $idx + 1 ?></td>
            <td>
              <div class="mono"><?= $this->e($c['id']) ?></div>
              <span class="badge <?= $c['is_seed'] ? '' : 'input' ?>"><?= $c['is_seed'] ? 'Contoh' : 'Input' ?></span>
              <?php if ((int) ($c['image_count'] ?? 0) > 0): ?>
                <span class="badge"><?= (int) $c['image_count'] ?> foto</span>
              <?php endif; ?>
            </td>
            <td>
              <strong><?= $this->e($c['judul']) ?></strong>
              <div style="font-size:12px;color:var(--muted)">Warga vs <?= $this->e($c['pihak']) ?></div>
            </td>
            <td>
              <div>Kp. <?= $this->e($c['kampung']) ?></div>
              <div style="font-size:12px;color:var(--muted)">Kec. <?= $this->e($c['kec']) ?></div>
            </td>
            <td><?= $this->e($c['jenis']) ?></td>
            <td>
              <span class="pill">
                <i class="dot" style="background:var(<?= $this->e($statusVarMap[$c['status']] ?? '--st-lapor') ?>)"></i>
                <?= $this->e($c['status']) ?>
              </span>
            </td>
            <td class="num"><?= number_format((int) $c['luas'], 0, ',', '.') ?></td>
            <td class="num"><?= number_format((int) $c['kk'], 0, ',', '.') ?></td>
            <td class="num"><?= (int) $c['tahun'] ?></td>
            <?php if ($auth->can('cases.detail') || $auth->can('cases.edit') || $auth->can('cases.delete')): ?>
              <td>
                <div class="row-actions">
                  <?php if ($auth->can('cases.detail')): ?>
                    <a class="btn sm" href="detail.php?id=<?= urlencode((string) $c['id']) ?>">Detail</a>
                  <?php endif; ?>
                  <?php if ($auth->can('cases.edit')): ?>
                    <a class="btn sm" href="admin.php?action=edit&amp;id=<?= urlencode((string) $c['id']) ?>">Edit</a>
                  <?php endif; ?>
                  <?php if ($auth->can('cases.delete')): ?>
                    <form method="post" action="admin.php?action=delete" onsubmit="return confirm('Hapus kasus <?= $this->e($c['id']) ?> dari SQLite?')">
                      <input type="hidden" name="csrf_token" value="<?= $this->e($csrfToken) ?>">
                      <input type="hidden" name="id" value="<?= $this->e($c['id']) ?>">
                      <button class="btn sm danger" type="submit">Hapus</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            <?php endif; ?>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <?php if ($totalPages > 1): ?>
      <div class="adm-paging" aria-label="Navigasi halaman">
        <span style="font-size:12px;color:var(--muted)">Halaman <strong><?= $page ?></strong> dari <?= $totalPages ?> (<?= $total ?> data)</span>
        <div class="adm-page-links">
          <a class="btn sm <?= $page <= 1 ? 'disabled' : '' ?>" href="<?= $this->e($pageUrl(1)) ?>">« Awal</a>
          <a class="btn sm <?= $page <= 1 ? 'disabled' : '' ?>" href="<?= $this->e($pageUrl(max(1, $page - 1))) ?>">‹ Sebelumnya</a>

          <?php
          $startPage = max(1, $page - 2);
          $endPage = min($totalPages, $page + 2);
          for ($p = $startPage; $p <= $endPage; $p++):
          ?>
            <a class="btn sm <?= $p === $page ? 'active' : '' ?>" href="<?= $this->e($pageUrl($p)) ?>"><?= $p ?></a>
          <?php endfor; ?>

          <a class="btn sm <?= $page >= $totalPages ? 'disabled' : '' ?>" href="<?= $this->e($pageUrl(min($totalPages, $page + 1))) ?>">Berikutnya ›</a>
          <a class="btn sm <?= $page >= $totalPages ? 'disabled' : '' ?>" href="<?= $this->e($pageUrl($totalPages)) ?>">Akhir »</a>
        </div>
      </div>
    <?php endif; ?>
  </section>
</main>

<footer class="adm-footer">
  <span><?= $this->e($appTitle) ?> · SQLite Admin RBAC (PHP <?= $this->e(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION) ?>)</span>
  <span>Versi <span class="mono"><?= $this->e($version) ?></span> · <?= $this->e($buildDate) ?></span>
</footer>
