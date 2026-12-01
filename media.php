<?php

declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

use App\Auth\AdminAuth;
use App\Config\AppConfig;
use App\Database\SqliteConnection;
use App\Repository\CaseRepository;
use App\Repository\UserRepository;
use App\Storage\CaseImageUploader;

$config = new AppConfig(__DIR__);
$db = new SqliteConnection($config);
$uploader = new CaseImageUploader($config);
$repository = new CaseRepository($config, $db, $uploader);
$users = new UserRepository($db);
$auth = new AdminAuth($users);

$imageId = (int) ($_GET['id'] ?? 0);
$isPreviewRequest = isset($_GET['preview']) && $_GET['preview'] === '1';
$image = $imageId > 0 ? $repository->findImageById($imageId) : null;

if ($image === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 Not Found';
    exit;
}

$canViewAll = $auth->can('cases.detail');
if (!$canViewAll) {
    $allowedPreview = $isPreviewRequest && $repository->isFirstPreviewImage($imageId, (string) $image['case_id']);
    if (!$allowedPreview) {
        http_response_code($auth->check() ? 403 : 401);
        header('Content-Type: text/plain; charset=utf-8');
        echo $auth->check() ? '403 Forbidden' : '401 Unauthorized';
        exit;
    }
}

$path = $uploader->fullPath((string) $image['filename']);
if (!is_file($path)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo '404 File Not Found';
    exit;
}

header('Content-Type: ' . (string) $image['mime_type']);
header('Content-Length: ' . (string) filesize($path));
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
readfile($path);
