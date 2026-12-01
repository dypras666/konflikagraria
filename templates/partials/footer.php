<?php /** @var \App\View\TemplateEngine $this */ ?>
<footer>
  <span><?= $this->e($appTitle) ?> · purwarupa PHP <?= $this->e(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION) ?> (OOP)</span>
  <span>Versi <span class="ver"><?= $this->e($version) ?></span> · diperbarui <?= $this->e($buildDate) ?></span>
</footer>
