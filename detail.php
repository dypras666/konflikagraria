<?php

declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

use App\Auth\AdminAuth;
use App\Auth\Rbac;
use App\Config\AppConfig;
use App\Database\SqliteConnection;
use App\Repository\CaseRepository;
use App\Repository\UserRepository;
use App\View\PageRenderer;
use App\View\TemplateEngine;

$config = new AppConfig(__DIR__);
$db = new SqliteConnection($config);
$repository = new CaseRepository($config, $db);
$users = new UserRepository($db);
$auth = new AdminAuth($users);

$id = trim((string) ($_GET['id'] ?? ''));

if (!$auth->check()) {
    $redirect = $id !== '' ? 'detail.php?id=' . urlencode($id) : 'index.php';
    header('Location: admin.php?action=login&redirect=' . urlencode($redirect));
    exit;
}

if (!$auth->can('cases.detail')) {
    http_response_code(403);
    $templates = new TemplateEngine($config->baseDir . '/templates');
    echo $templates->renderWithLayout('pages/admin_forbidden', 'layouts/main', [
        'pageTitle' => '403 Akses Ditolak · ' . AppConfig::TITLE,
        'description' => 'Hanya Admin dan Operator yang dapat melihat detail kasus.',
        'appTitle' => AppConfig::TITLE,
        'version' => $config->version(),
        'username' => $auth->username() ?? '',
        'role' => $auth->role(),
        'roleLabel' => Rbac::roleLabel($auth->role()),
        'requiredPermission' => Rbac::PERMISSION_LABELS['cases.detail'],
    ]);
    exit;
}

$page = new PageRenderer($config, $repository, $auth);
echo $page->renderCaseDetail($id);
