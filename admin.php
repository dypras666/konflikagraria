<?php

declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

use App\Auth\AdminAuth;
use App\Config\AppConfig;
use App\Database\SqliteConnection;
use App\Http\AdminController;
use App\Repository\CaseRepository;
use App\Repository\UserRepository;
use App\Storage\CaseImageUploader;

$config = new AppConfig(__DIR__);
$db = new SqliteConnection($config);
$uploader = new CaseImageUploader($config);
$repository = new CaseRepository($config, $db, $uploader);
$users = new UserRepository($db);
$auth = new AdminAuth($users);
$controller = new AdminController($config, $repository, $users, $auth, $uploader);

$action = trim((string) ($_GET['action'] ?? 'index'));
$controller->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $action);
