<?php /** @var \App\View\TemplateEngine $this */ ?>
<?php $this->startSection('head'); ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Archivo:wght@600;700;800&family=Public+Sans:wght@400;500;600&family=IBM+Plex+Mono:wght@400;500&display=swap">
<style>
/* Leaflet 1.9.4 (BSD-2) */
<?= $leafletCss ?>
</style>
<link rel="stylesheet" href="assets/css/app.css?v=<?= $this->e($version) ?>">
<?php $this->endSection(); ?>

<div class="app">
  <?= $this->partial('header', [
      'appTitle' => $appTitle,
      'loggedIn' => $loggedIn ?? false,
      'username' => $username ?? '',
      'role' => $role ?? '',
      'roleLabel' => $roleLabel ?? '',
  ]) ?>
  <div class="main">
    <div id="map" role="region" aria-label="Peta"></div>
    <aside id="panel" aria-live="polite"></aside>
  </div>
  <?= $this->partial('footer', ['appTitle' => $appTitle, 'version' => $version, 'buildDate' => $buildDate]) ?>
</div>

<?php $this->startSection('scripts'); ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<script>
window.__APP_DATA__ = <?= $appDataJson ?>;
</script>
<script src="assets/js/app.js?v=<?= $this->e($version) ?>"></script>
<?php if (!$plainMode && $hasBasemap): ?>
<script src="tools/basemap.js?v=<?= $this->e($version) ?>"></script>
<?php endif; ?>
<?php $this->endSection(); ?>
