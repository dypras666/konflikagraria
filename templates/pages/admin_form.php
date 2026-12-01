<?php /** @var \App\View\TemplateEngine $this */ ?>
<?php
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE;
$selectedKec = (string) ($form['kec'] ?? '');
$kampungs = $kampungMap[$selectedKec] ?? [];
$existingImages = is_array($form['images'] ?? null) ? $form['images'] : [];
?>
<?php $this->startSection('head'); ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700;800&family=Public+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap">
<link rel="stylesheet" href="assets/css/admin.css?v=<?= $this->e($version) ?>">
<style>
  .adm-form textarea{background:var(--bg);border:1px solid var(--line);border-radius:6px;padding:8px 10px;font-size:14px;color:var(--ink);width:100%;font-family:inherit;resize:vertical}
  .img-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(130px,1fr));gap:10px}
  .img-card{border:1px solid var(--line);border-radius:8px;padding:6px;background:var(--bg);display:grid;gap:6px}
  .img-card img{width:100%;height:96px;object-fit:cover;border-radius:5px;display:block}
</style>
<?php $this->endSection(); ?>

<header class="adm-header">
  <div class="adm-brand">
    <h1><?= $isEdit ? 'Edit Kasus ' . $this->e((string) $form['id']) : 'Tambah Kasus Baru' ?></h1>
    <small>Data akan divalidasi terhadap batas poligon kecamatan Tulang Bawang sebelum disimpan ke SQLite</small>
  </div>
  <nav class="adm-nav">
    <a class="btn" href="admin.php">← Kembali ke Daftar</a>
    <a class="btn" href="index.php">Lihat Peta</a>
  </nav>
</header>

<main class="adm-wrap" style="max-width:780px">
  <?php if (!empty($error)): ?>
    <div class="alert error"><?= $this->e($error) ?></div>
  <?php endif; ?>

  <form class="adm-card adm-form" method="post" enctype="multipart/form-data" action="admin.php?action=<?= $isEdit ? 'edit&amp;id=' . urlencode((string) $form['id']) : 'create' ?>">
    <input type="hidden" name="csrf_token" value="<?= $this->e($csrfToken) ?>">

    <label>
      Kecamatan (untuk pilihan kampung &amp; pusat koordinat)
      <select id="adm-kec" name="kec">
        <?php foreach (array_keys($kecCenters) as $kecName): ?>
          <option value="<?= $this->e($kecName) ?>" <?= $selectedKec === $kecName ? 'selected' : '' ?>><?= $this->e($kecName) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label>
      Kampung
      <select id="adm-kampung" name="kampung" required>
        <?php foreach ($kampungs as $kp): ?>
          <option value="<?= $this->e($kp) ?>" <?= ($form['kampung'] ?? '') === $kp ? 'selected' : '' ?>><?= $this->e($kp) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label>
      Latitude
      <input id="adm-lat" name="lat" value="<?= $this->e((string) $form['lat']) ?>" required>
    </label>

    <label>
      Longitude
      <input id="adm-lng" name="lng" value="<?= $this->e((string) $form['lng']) ?>" required>
    </label>

    <div class="full" style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
      <small style="color:var(--muted)">Koordinat dicek ke poligon kecamatan saat disimpan.</small>
      <button type="button" class="btn sm" id="adm-center-btn">Isi koordinat pusat kecamatan</button>
    </div>

    <label class="full">
      Ringkasan Konflik
      <input name="judul" maxlength="120" value="<?= $this->e((string) $form['judul']) ?>" required placeholder="mis. Klaim lahan kebun warga di dalam HGU">
    </label>

    <label class="full">
      Detail Konflik (kronologi, objek sengketa, catatan lapangan)
      <textarea name="detail" rows="4" maxlength="5000" placeholder="Jelaskan kronologi lengkap, luas batas yang disengketakan, atau tindak lanjut..."><?= $this->e((string) ($form['detail'] ?? '')) ?></textarea>
    </label>

    <label>
      Jenis Konflik
      <select name="jenis" required>
        <?php foreach ($jenisList as $j): ?>
          <option value="<?= $this->e($j) ?>" <?= ($form['jenis'] ?? '') === $j ? 'selected' : '' ?>><?= $this->e($j) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label>
      Status Penanganan
      <select name="status" required>
        <?php foreach ($statuses as $s): ?>
          <option value="<?= $this->e($s['k']) ?>" <?= ($form['status'] ?? '') === $s['k'] ? 'selected' : '' ?>><?= $this->e($s['k']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>

    <label class="full">
      Pihak Lawan
      <input name="pihak" maxlength="80" value="<?= $this->e((string) $form['pihak']) ?>" required placeholder="mis. Perusahaan perkebunan">
    </label>

    <label>
      Luas (ha)
      <input type="number" name="luas" min="0" step="1" value="<?= (int) $form['luas'] ?>">
    </label>

    <label>
      KK Terdampak
      <input type="number" name="kk" min="0" step="1" value="<?= (int) $form['kk'] ?>">
    </label>

    <label>
      Tahun Mulai
      <input type="number" name="tahun" min="1960" max="2026" value="<?= (int) $form['tahun'] ?>" required>
    </label>

    <label class="full">
      Upload Gambar Lapangan (Multiple · JPG/PNG/WEBP/GIF, maks. 5 MB/file, 10 file)
      <input id="adm-images" type="file" name="images[]" accept="image/jpeg,image/png,image/webp,image/gif" multiple>
      <small id="adm-img-info" style="color:var(--muted);font-weight:400"></small>
    </label>

    <?php if (!empty($existingImages)): ?>
      <div class="full" style="display:grid;gap:8px">
        <span style="font-size:12px;color:var(--muted);font-weight:600">Gambar Tersimpan Saat Ini (centang untuk menghapus)</span>
        <div class="img-grid">
          <?php foreach ($existingImages as $img): ?>
            <div class="img-card">
              <a href="media.php?id=<?= (int) $img['id'] ?>" target="_blank" rel="noopener">
                <img src="media.php?id=<?= (int) $img['id'] ?>" alt="<?= $this->e((string) $img['original_name']) ?>">
              </a>
              <small class="mono" style="font-size:11px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= $this->e((string) $img['original_name']) ?></small>
              <label style="display:flex;align-items:center;gap:5px;font-size:11.5px;color:var(--err-ink);font-weight:600">
                <input type="checkbox" name="remove_images[]" value="<?= (int) $img['id'] ?>" style="width:auto"> Hapus
              </label>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>

    <div class="full" style="display:flex;gap:10px;padding-top:6px">
      <button class="btn primary" type="submit"><?= $isEdit ? 'Simpan Perubahan' : 'Simpan ke SQLite' ?></button>
      <a class="btn" href="admin.php">Batal</a>
    </div>
  </form>
</main>

<?php $this->startSection('scripts'); ?>
<script>
const KAMPUNG_MAP = <?= json_encode($kampungMap, $flags) ?>;
const KEC_CENTERS = <?= json_encode($kecCenters, $flags) ?>;
const kecSel = document.getElementById('adm-kec');
const kpSel = document.getElementById('adm-kampung');
const latInput = document.getElementById('adm-lat');
const lngInput = document.getElementById('adm-lng');
const centerBtn = document.getElementById('adm-center-btn');
const imgInput = document.getElementById('adm-images');
const imgInfo = document.getElementById('adm-img-info');

kecSel.addEventListener('change', () => {
  const list = KAMPUNG_MAP[kecSel.value] || [];
  kpSel.innerHTML = list.map(k => `<option value="${k.replace(/"/g, '&quot;')}">${k}</option>`).join('');
  if (KEC_CENTERS[kecSel.value] && !<?= $isEdit ? 'true' : 'false' ?>) {
    latInput.value = KEC_CENTERS[kecSel.value][0];
    lngInput.value = KEC_CENTERS[kecSel.value][1];
  }
});

centerBtn.addEventListener('click', () => {
  const pt = KEC_CENTERS[kecSel.value];
  if (pt) {
    latInput.value = pt[0];
    lngInput.value = pt[1];
  }
});

imgInput.addEventListener('change', () => {
  const files = Array.from(imgInput.files || []);
  imgInfo.textContent = files.length
    ? `${files.length} gambar dipilih: ${files.map(f => f.name).join(', ')}`
    : '';
});
</script>
<?php $this->endSection(); ?>
