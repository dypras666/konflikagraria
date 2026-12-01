<?php

declare(strict_types=1);

require_once __DIR__ . '/src/bootstrap.php';

use App\Auth\AdminAuth;
use App\Config\AppConfig;
use App\Database\SqliteConnection;
use App\Repository\CaseRepository;
use App\Repository\UserRepository;
use App\View\PageRenderer;

$config = new AppConfig(__DIR__);
$db = new SqliteConnection($config);
$repository = new CaseRepository($config, $db);
$users = new UserRepository($db);
$auth = new AdminAuth($users);
$page = new PageRenderer($config, $repository, $auth);

echo $page->render(isset($_GET['plain']) && $_GET['plain'] === '1');
