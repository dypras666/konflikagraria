<?php /** @var \App\View\TemplateEngine $this */ ?>
<?php
$statusVarMap = [];
foreach ($statuses as $s) {
    $statusVarMap[$s['k']] = $s['v'];
}
$images = ($case !== null && is_array($case['images'] ?? null)) ? $case['images'] : [];
?>
<?php $this->startSection('head'); ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700;800&family=Public+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap">
<style>
<?= $leafletCss ?>
</style>
<link rel="stylesheet" href="assets/css/admin.css?v=<?= $this->e($version) ?>">
<style>
  .detail-grid{display:grid;grid-template-columns:1.15fr 1fr;gap:18px;align-items:start}
  @media (max-width:860px){.detail-grid{grid-template-columns:1fr}}
  .detail-dl{display:grid;grid-template-columns:140px 1fr;gap:10px 14px;margin:0;font-size:13.5px}
  .detail-dl dt{color:var(--muted);font-weight:600}
  .detail-dl dd{margin:0}
  #detail-map{height:360px;border-radius:8px;border:1px solid var(--line);background:var(--bg)}
  .detail-prose{background:var(--bg);border:1px solid var(--line);border-radius:8px;padding:12px 14px;font-size:13.5px;line-height:1.6}
  .gallery-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:12px}
  .gallery-item{border:1px solid var(--line);border-radius:8px;overflow:hidden;background:var(--bg);display:grid}
  .gallery-item img{width:100%;height:140px;object-fit:cover;display:block}
  .gallery-cap{padding:7px 10px;font-size:11.5px;color:var(--muted);display:flex;justify-content:space-between;gap:8px}
</style>
<?php $this->endSection(); ?>

<header class="adm-header">
  <div class="adm-brand">
    <h1>Detail Kasus Konflik Agraria</h1>
    <small>
      Masuk sebagai <strong><?= $this->e($username) ?></strong>
      <span class="role-badge role-<?= $this->e($role) ?>"><?= $this->e($roleLabel) ?></span>
    </small>
  </div>
  <nav class="adm-nav">
    <?php if ($case !== null && $canEdit): ?>
      <a class="btn primary" href="admin.php?action=edit&amp;id=<?= urlencode((string) $case['id']) ?>">Edit Kasus</a>
    <?php endif; ?>
    <a class="btn" href="admin.php">Admin SQLite</a>
    <a class="btn" href="index.php">← Kembali ke Peta</a>
  </nav>
</header>

<main class="adm-wrap" style="max-width:1060px">
  <?php if ($case === null): ?>
    <section class="adm-card" style="text-align:center;padding:32px">
      <h2 style="margin:0 0 8px;font-family:var(--f-display)">Kasus Tidak Ditemukan</h2>
      <p style="margin:0 0 16px;color:var(--muted)">Data kasus yang diminta tidak tersedia di database SQLite.</p>
      <a class="btn primary" href="index.php">Kembali ke Peta</a>
    </section>
  <?php else: ?>
    <section class="detail-grid">
      <div class="adm-card" style="display:grid;gap:16px">
        <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap">
          <div style="display:flex;align-items:center;gap:8px">
            <span class="mono" style="font-size:13px;font-weight:600"><?= $this->e($case['id']) ?></span>
            <span class="badge <?= $case['is_seed'] ? '' : 'input' ?>"><?= $case['is_seed'] ? 'Data Contoh' : 'Input Pengguna' ?></span>
          </div>
          <span class="pill" style="font-size:13px">
            <i class="dot" style="background:var(<?= $this->e($statusVarMap[$case['status']] ?? '--st-lapor') ?>)"></i>
            <?= $this->e($case['status']) ?>
          </span>
        </div>

        <h2 style="margin:0;font-family:var(--f-display);font-size:22px;line-height:1.25"><?= $this->e($case['judul']) ?></h2>

        <dl class="detail-dl">
          <dt>Kecamatan</dt>
          <dd>Kec. <?= $this->e($case['kec']) ?></dd>

          <dt>Kampung</dt>
          <dd>Kp. <?= $this->e($case['kampung']) ?></dd>

          <dt>Jenis Konflik</dt>
          <dd><?= $this->e($case['jenis']) ?></dd>

          <dt>Pihak Lawan</dt>
          <dd>Warga vs <?= $this->e($case['pihak']) ?></dd>

          <dt>Luas Lahan</dt>
          <dd class="mono"><?= number_format((int) $case['luas'], 0, ',', '.') ?> hektare</dd>

          <dt>Warga Terdampak</dt>
          <dd class="mono"><?= number_format((int) $case['kk'], 0, ',', '.') ?> KK</dd>

          <dt>Tahun Mulai</dt>
          <dd class="mono"><?= (int) $case['tahun'] ?></dd>

          <dt>Koordinat</dt>
          <dd class="mono"><?= $this->e((string) $case['lat']) ?>, <?= $this->e((string) $case['lng']) ?></dd>

          <dt>Dicatat / Diubah</dt>
          <dd class="mono" style="font-size:12px;color:var(--muted)"><?= $this->e($case['created_at']) ?> / <?= $this->e($case['updated_at']) ?></dd>
        </dl>

        <div style="display:grid;gap:6px">
          <strong style="font-size:12.5px;color:var(--muted);text-transform:uppercase;letter-spacing:.05em">Detail Konflik</strong>
          <div class="detail-prose">
            <?php if (trim((string) ($case['detail'] ?? '')) !== ''): ?>
              <?= nl2br($this->e((string) $case['detail'])) ?>
            <?php else: ?>
              <span style="color:var(--muted)">Belum ada uraian detail konflik.</span>
            <?php endif; ?>
          </div>
        </div>
      </div>

      <div style="display:grid;gap:18px">
        <div class="adm-card" style="display:grid;gap:10px">
          <div style="display:flex;justify-content:space-between;align-items:center">
            <strong style="font-size:13px">Lokasi Kasus di Peta</strong>
            <span class="mono" style="font-size:11px;color:var(--muted)">Kec. <?= $this->e($case['kec']) ?></span>
          </div>
          <div id="detail-map"></div>
        </div>

        <div class="adm-card" style="display:grid;gap:12px">
          <div style="display:flex;justify-content:space-between;align-items:center;gap:10px">
            <strong style="font-size:14px">Dokumentasi Gambar Lapangan (<?= count($images) ?>)</strong>
            <?php if ($canEdit): ?>
              <a class="btn sm" href="admin.php?action=edit&amp;id=<?= urlencode((string) $case['id']) ?>">Kelola Gambar</a>
            <?php endif; ?>
          </div>

          <?php if (empty($images)): ?>
            <p style="margin:0;color:var(--muted);font-size:13px">Belum ada gambar yang diunggah untuk kasus ini.</p>
          <?php else: ?>
            <div class="gallery-grid">
              <?php foreach ($images as $img): ?>
                <a class="gallery-item" href="media.php?id=<?= (int) $img['id'] ?>" target="_blank" rel="noopener" style="text-decoration:none;color:inherit">
                  <img src="media.php?id=<?= (int) $img['id'] ?>" alt="<?= $this->e((string) $img['original_name']) ?>">
                  <div class="gallery-cap">
                    <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= $this->e((string) $img['original_name']) ?></span>
                    <span class="mono"><?= round(((int) $img['size_bytes']) / 1024, 1) ?> KB</span>
                  </div>
                </a>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </section>
  <?php endif; ?>
</main>

<footer class="adm-footer">
  <span><?= $this->e($appTitle) ?> · View Detail Kasus (PHP <?= $this->e(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION) ?>)</span>
  <span>Versi <span class="mono"><?= $this->e($version) ?></span> · <?= $this->e($buildDate) ?></span>
</footer>

<?php if ($case !== null): ?>
<?php $this->startSection('scripts'); ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<script>
const kecFeature = <?= $kecFeatureJson ?>;
const lat = <?= json_encode((float) $case['lat']) ?>;
const lng = <?= json_encode((float) $case['lng']) ?>;
const map = L.map('detail-map').setView([lat, lng], 12);
L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
  maxZoom: 19,
  attribution: '© OpenStreetMap'
}).addTo(map);
if (kecFeature) {
  L.geoJSON(kecFeature, { style: { color: '#1f5b4b', weight: 2, fillOpacity: 0.15 } }).addTo(map);
}
L.circleMarker([lat, lng], {
  radius: 9,
  weight: 3,
  color: '#ffffff',
  fillColor: '#b23a2a',
  fillOpacity: 1
}).addTo(map).bindPopup(<?= json_encode($case['id'] . ' — ' . $case['judul']) ?>).openPopup();
</script>
<?php $this->endSection(); ?>
<?php endif; ?>
