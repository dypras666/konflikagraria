<?php

declare(strict_types=1);

namespace App\Http;

use App\Auth\AdminAuth;
use App\Auth\Rbac;
use App\Config\AppConfig;
use App\Export\SimplePdfWriter;
use App\Export\XlsxReader;
use App\Export\XlsxWriter;
use App\Geo\CaseValidator;
use App\Repository\CaseRepository;
use App\Repository\UserRepository;
use App\Storage\CaseImageUploader;
use App\View\TemplateEngine;
use InvalidArgumentException;
use Throwable;

final class AdminController
{
    private readonly TemplateEngine $templates;
    private readonly CaseValidator $validator;
    private readonly CaseImageUploader $uploader;

    public function __construct(
        private readonly AppConfig $config,
        private readonly CaseRepository $repository,
        private readonly UserRepository $users,
        private readonly AdminAuth $auth,
        ?CaseImageUploader $uploader = null,
        ?TemplateEngine $templates = null,
        ?CaseValidator $validator = null,
    ) {
        $this->uploader = $uploader ?? new CaseImageUploader($this->config);
        $this->templates = $templates ?? new TemplateEngine($this->config->baseDir . '/templates');
        $this->validator = $validator ?? new CaseValidator($this->config);
    }

    public function handle(string $method, string $action): void
    {
        if ($action === 'login') {
            $this->handleLogin($method);
            return;
        }

        if ($action === 'logout') {
            $this->auth->logout();
            $redirect = $this->sanitizeRedirect((string) ($_GET['redirect'] ?? ''), 'admin.php?action=login');
            $this->redirect($redirect);
        }

        if (!$this->auth->check()) {
            $this->redirect('admin.php?action=login');
        }

        match ($action) {
            'create' => $this->guard('cases.create', fn() => $this->handleForm($method, null)),
            'edit' => $this->guard('cases.edit', fn() => $this->handleForm($method, trim((string) ($_GET['id'] ?? '')))),
            'delete' => $this->guard('cases.delete', fn() => $this->handleDelete($method)),
            'reset' => $this->guard('cases.reset', fn() => $this->handleReset($method)),
            'export' => $this->guard('cases.export', fn() => $this->handleExport()),
            'import' => $this->guard('cases.import', fn() => $this->handleImport($method)),
            'import_template' => $this->guard('cases.import', fn() => $this->handleImportTemplate()),
            'users' => $this->guard('users.manage', fn() => $this->handleUsers()),
            'user_create' => $this->guard('users.manage', fn() => $this->handleUserCreate($method)),
            'user_update' => $this->guard('users.manage', fn() => $this->handleUserUpdate($method)),
            'user_delete' => $this->guard('users.manage', fn() => $this->handleUserDelete($method)),
            default => $this->guard('cases.view', fn() => $this->handleDashboard()),
        };
    }

    private function guard(string $permission, callable $callback): void
    {
        if (!$this->auth->can($permission)) {
            $this->renderForbidden($permission);
            return;
        }
        $callback();
    }

    private function renderForbidden(string $permission): void
    {
        http_response_code(403);
        echo $this->templates->renderWithLayout('pages/admin_forbidden', 'layouts/main', [
            'pageTitle' => '403 Akses Ditolak · Admin SQLite',
            'description' => 'Anda tidak memiliki hak akses untuk tindakan ini.',
            'appTitle' => AppConfig::TITLE,
            'version' => $this->config->version(),
            'username' => $this->auth->username() ?? 'admin',
            'role' => $this->auth->role(),
            'roleLabel' => Rbac::roleLabel($this->auth->role()),
            'requiredPermission' => Rbac::PERMISSION_LABELS[$permission] ?? $permission,
        ]);
    }

    private function handleLogin(string $method): void
    {
        $redirect = $this->sanitizeRedirect(
            (string) ($_POST['redirect'] ?? $_GET['redirect'] ?? ''),
            'admin.php'
        );

        if ($this->auth->check()) {
            $this->redirect($redirect);
        }

        $error = null;
        $username = '';

        if ($method === 'POST') {
            $username = trim((string) ($_POST['username'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $csrf = $_POST['csrf_token'] ?? null;

            if (!$this->auth->verifyCsrf(is_string($csrf) ? $csrf : null)) {
                $error = 'Sesi formulir kedaluwarsa. Muat ulang halaman lalu coba lagi.';
            } elseif ($this->auth->attempt($username, $password)) {
                $this->redirect($redirect);
            } else {
                $error = 'Nama pengguna atau kata sandi salah, atau akun tidak aktif.';
            }
        }

        echo $this->templates->renderWithLayout('pages/admin_login', 'layouts/main', [
            'pageTitle' => 'Login Admin SQLite · ' . AppConfig::TITLE,
            'description' => 'Masuk ke panel admin SQLite SIG Konflik Agraria Tulang Bawang.',
            'version' => $this->config->version(),
            'csrfToken' => $this->auth->csrfToken(),
            'error' => $error,
            'username' => $username,
            'redirect' => $redirect,
        ]);
    }

    private function handleDashboard(): void
    {
        $bundle = $this->repository->getBundle();
        $kecNames = array_map(
            static fn(array $f): string => (string) ($f['properties']['nama'] ?? ''),
            $bundle['kec']['features'] ?? []
        );
        sort($kecNames);

        $filters = [
            'q' => trim((string) ($_GET['q'] ?? '')),
            'kec' => trim((string) ($_GET['kec'] ?? '')),
            'jenis' => trim((string) ($_GET['jenis'] ?? '')),
            'status' => trim((string) ($_GET['status'] ?? '')),
            'tahun' => trim((string) ($_GET['tahun'] ?? '')),
        ];

        $page = max(1, (int) ($_GET['page'] ?? 1));
        $perPage = (int) ($_GET['per_page'] ?? 10);
        if (!in_array($perPage, [10, 15, 25, 50], true)) {
            $perPage = 10;
        }

        $pagination = $this->repository->paginateCases($filters, $page, $perPage);
        $stats = $this->repository->getStats();
        $years = $this->repository->getAvailableYears();
        $flash = $this->pullFlash();

        echo $this->templates->renderWithLayout('pages/admin_dashboard', 'layouts/main', [
            'pageTitle' => 'Admin Panel SQLite · ' . AppConfig::TITLE,
            'description' => 'Panel administrasi database SQLite SIG Konflik Agraria Tulang Bawang.',
            'appTitle' => AppConfig::TITLE,
            'version' => $this->config->version(),
            'buildDate' => $this->config->formatDateId(),
            'username' => $this->auth->username() ?? 'admin',
            'role' => $this->auth->role(),
            'roleLabel' => Rbac::roleLabel($this->auth->role()),
            'auth' => $this->auth,
            'csrfToken' => $this->auth->csrfToken(),
            'cases' => $pagination['items'],
            'pagination' => $pagination,
            'stats' => $stats,
            'filters' => $filters,
            'kecNames' => $kecNames,
            'jenisList' => AppConfig::JENIS,
            'statuses' => AppConfig::STATUSES,
            'years' => $years,
            'flash' => $flash,
        ]);
    }

    private function handleForm(string $method, ?string $id): void
    {
        $isEdit = $id !== null && $id !== '';
        $existing = $isEdit ? $this->repository->findById($id) : null;

        if ($isEdit && $existing === null) {
            $this->setFlash('error', "Kasus dengan ID {$id} tidak ditemukan.");
            $this->redirect('admin.php');
        }

        $bundle = $this->repository->getBundle();
        $kecFeatures = $bundle['kec']['features'] ?? [];
        $kecCenters = [];
        foreach ($kecFeatures as $feat) {
            $nama = (string) ($feat['properties']['nama'] ?? '');
            $lp = $feat['properties']['lp'] ?? [-4.45, 105.45];
            if ($nama !== '') {
                $kecCenters[$nama] = [(float) $lp[0], (float) $lp[1]];
            }
        }
        ksort($kecCenters);

        $defaultKec = array_key_first($kecCenters) ?? 'Menggala';
        $defaultCenter = $kecCenters[$defaultKec] ?? [-4.45, 105.45];
        $defaultKampung = $bundle['kampung'][$defaultKec][0] ?? '';

        $form = $existing ?? [
            'id' => '',
            'kec' => $defaultKec,
            'kampung' => $defaultKampung,
            'jenis' => AppConfig::JENIS[0],
            'judul' => '',
            'detail' => '',
            'pihak' => '',
            'luas' => 0,
            'kk' => 0,
            'status' => AppConfig::STATUSES[0]['k'],
            'tahun' => 2026,
            'lat' => $defaultCenter[0],
            'lng' => $defaultCenter[1],
            'images' => [],
        ];

        $error = null;

        if ($method === 'POST') {
            $csrf = $_POST['csrf_token'] ?? null;
            $form = [
                'id' => $id ?? '',
                'kec' => trim((string) ($_POST['kec'] ?? $defaultKec)),
                'kampung' => trim((string) ($_POST['kampung'] ?? '')),
                'jenis' => trim((string) ($_POST['jenis'] ?? '')),
                'judul' => trim((string) ($_POST['judul'] ?? '')),
                'detail' => trim((string) ($_POST['detail'] ?? '')),
                'pihak' => trim((string) ($_POST['pihak'] ?? '')),
                'luas' => (int) ($_POST['luas'] ?? 0),
                'kk' => (int) ($_POST['kk'] ?? 0),
                'status' => trim((string) ($_POST['status'] ?? '')),
                'tahun' => (int) ($_POST['tahun'] ?? 2026),
                'lat' => trim((string) ($_POST['lat'] ?? '')),
                'lng' => trim((string) ($_POST['lng'] ?? '')),
                'images' => $existing['images'] ?? [],
            ];

            if (!$this->auth->verifyCsrf(is_string($csrf) ? $csrf : null)) {
                $error = 'Token keamanan tidak valid. Silakan coba lagi.';
            } else {
                $uploadedImages = [];
                try {
                    $validated = $this->validator->validate($form, $bundle);
                    $uploadedImages = $this->uploader->uploadMany($_FILES['images'] ?? null);

                    if ($isEdit && $id !== null) {
                        $removeIds = array_map('intval', (array) ($_POST['remove_images'] ?? []));
                        foreach ($removeIds as $imgId) {
                            if ($imgId > 0) {
                                $this->repository->deleteImage($imgId, $id);
                            }
                        }
                        $this->repository->update($id, $validated, $uploadedImages);
                        $this->setFlash('ok', "Kasus {$id} berhasil diperbarui di SQLite.");
                    } else {
                        $created = $this->repository->create($validated, false, $uploadedImages);
                        $this->setFlash('ok', "Kasus baru {$created['id']} berhasil disimpan ke SQLite.");
                    }
                    $this->redirect('admin.php');
                } catch (InvalidArgumentException $e) {
                    foreach ($uploadedImages as $img) {
                        $this->uploader->deleteFile($img['filename']);
                    }
                    $error = $e->getMessage();
                } catch (Throwable $e) {
                    foreach ($uploadedImages as $img) {
                        $this->uploader->deleteFile($img['filename']);
                    }
                    $error = $e->getMessage();
                }
            }
        }

        echo $this->templates->renderWithLayout('pages/admin_form', 'layouts/main', [
            'pageTitle' => ($isEdit ? "Edit Kasus {$id}" : 'Tambah Kasus Baru') . ' · Admin SQLite',
            'description' => 'Formulir pengelolaan data kasus konflik agraria di database SQLite.',
            'appTitle' => AppConfig::TITLE,
            'version' => $this->config->version(),
            'buildDate' => $this->config->formatDateId(),
            'username' => $this->auth->username() ?? 'admin',
            'csrfToken' => $this->auth->csrfToken(),
            'isEdit' => $isEdit,
            'form' => $form,
            'error' => $error,
            'kampungMap' => $bundle['kampung'] ?? [],
            'kecCenters' => $kecCenters,
            'jenisList' => AppConfig::JENIS,
            'statuses' => AppConfig::STATUSES,
        ]);
    }

    private function handleDelete(string $method): void
    {
        if ($method !== 'POST') {
            $this->redirect('admin.php');
        }

        $csrf = $_POST['csrf_token'] ?? null;
        if (!$this->auth->verifyCsrf(is_string($csrf) ? $csrf : null)) {
            $this->setFlash('error', 'Token keamanan tidak valid.');
            $this->redirect('admin.php');
        }

        $id = trim((string) ($_POST['id'] ?? ''));
        if ($id !== '' && $this->repository->delete($id, true)) {
            $this->setFlash('ok', "Kasus {$id} telah dihapus dari SQLite.");
        } else {
            $this->setFlash('error', "Kasus {$id} gagal dihapus atau tidak ditemukan.");
        }

        $this->redirect('admin.php');
    }

    private function handleReset(string $method): void
    {
        if ($method !== 'POST') {
            $this->redirect('admin.php');
        }

        $csrf = $_POST['csrf_token'] ?? null;
        if (!$this->auth->verifyCsrf(is_string($csrf) ? $csrf : null)) {
            $this->setFlash('error', 'Token keamanan tidak valid.');
            $this->redirect('admin.php');
        }

        $restored = $this->repository->resetSeedData();
        $this->setFlash('ok', "{$restored} data contoh bawaan telah dipulihkan ke SQLite.");
        $this->redirect('admin.php');
    }

    private function handleExport(): void
    {
        $format = strtolower(trim((string) ($_GET['format'] ?? 'csv')));
        $cases = $this->repository->getAllCases();

        if ($format === 'json') {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="konflik-agraria-sqlite.json"');
            echo json_encode($cases, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if ($format === 'xlsx') {
            $headers = ['id', 'kec', 'kampung', 'jenis', 'judul', 'pihak', 'luas', 'kk', 'status', 'tahun', 'lat', 'lng', 'sumber'];
            $rows = [];
            foreach ($cases as $c) {
                $rows[] = [
                    (string) $c['id'],
                    (string) $c['kec'],
                    (string) $c['kampung'],
                    (string) $c['jenis'],
                    (string) $c['judul'],
                    (string) $c['pihak'],
                    (int) $c['luas'],
                    (int) $c['kk'],
                    (string) $c['status'],
                    (int) $c['tahun'],
                    (float) $c['lat'],
                    (float) $c['lng'],
                    $c['is_seed'] ? 'contoh' : 'input',
                ];
            }
            $binary = (new XlsxWriter())->build($headers, $rows, 'Konflik Agraria');
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="konflik-agraria-sqlite.xlsx"');
            header('Content-Length: ' . strlen($binary));
            echo $binary;
            exit;
        }

        if ($format === 'pdf') {
            $stats = $this->repository->getStats();
            $pdf = (new SimplePdfWriter())->buildCasesReport(
                'Laporan Data Konflik Agraria - Kabupaten Tulang Bawang',
                $cases,
                $stats
            );
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="konflik-agraria-sqlite.pdf"');
            header('Content-Length: ' . strlen($pdf));
            echo $pdf;
            exit;
        }

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="konflik-agraria-sqlite.csv"');
        $out = fopen('php://output', 'w');
        if ($out !== false) {
            fputcsv($out, ['id', 'kec', 'kampung', 'jenis', 'judul', 'pihak', 'luas', 'kk', 'status', 'tahun', 'lat', 'lng', 'sumber']);
            foreach ($cases as $c) {
                fputcsv($out, [
                    $c['id'],
                    $c['kec'],
                    $c['kampung'],
                    $c['jenis'],
                    $c['judul'],
                    $c['pihak'],
                    $c['luas'],
                    $c['kk'],
                    $c['status'],
                    $c['tahun'],
                    $c['lat'],
                    $c['lng'],
                    $c['is_seed'] ? 'contoh' : 'input',
                ]);
            }
            fclose($out);
        }
        exit;
    }

    private function handleImportTemplate(): void
    {
        $format = strtolower(trim((string) ($_GET['format'] ?? 'xlsx')));
        $headers = ['id', 'kampung', 'jenis', 'judul', 'pihak', 'luas', 'kk', 'status', 'tahun', 'lat', 'lng'];
        $sample = ['', 'Menggala Kota', 'Perkebunan', 'Contoh sengketa lahan kebun', 'Perusahaan Perkebunan X', 120, 45, 'Dilaporkan', 2026, -4.4812, 105.2491];

        if ($format === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="template-impor-kasus.csv"');
            $out = fopen('php://output', 'w');
            if ($out !== false) {
                fputcsv($out, $headers);
                fputcsv($out, $sample);
                fclose($out);
            }
            exit;
        }

        $binary = (new XlsxWriter())->build($headers, [$sample], 'Template Impor');
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="template-impor-kasus.xlsx"');
        header('Content-Length: ' . strlen($binary));
        echo $binary;
        exit;
    }

    private function handleImport(string $method): void
    {
        $report = null;
        $error = null;

        if ($method === 'POST') {
            $csrf = $_POST['csrf_token'] ?? null;
            if (!$this->auth->verifyCsrf(is_string($csrf) ? $csrf : null)) {
                $error = 'Token keamanan tidak valid.';
            } elseif (empty($_FILES['file']) || ($_FILES['file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $error = 'Pilih berkas Excel (.xlsx) atau CSV (.csv) yang valid untuk diunggah.';
            } else {
                $tmpPath = (string) $_FILES['file']['tmp_name'];
                $origName = (string) ($_FILES['file']['name'] ?? '');
                $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
                $mode = (string) ($_POST['mode'] ?? 'upsert');

                try {
                    $rawRows = match ($ext) {
                        'xlsx' => (new XlsxReader())->readFile($tmpPath),
                        'csv' => $this->readCsvRows($tmpPath),
                        default => throw new InvalidArgumentException('Format berkas harus .xlsx (Excel) atau .csv.'),
                    };

                    $report = $this->processImportRows($rawRows, $mode);
                } catch (Throwable $e) {
                    $error = $e->getMessage();
                }
            }
        }

        echo $this->templates->renderWithLayout('pages/admin_import', 'layouts/main', [
            'pageTitle' => 'Impor Excel / CSV · Admin SQLite',
            'description' => 'Impor data konflik agraria dari berkas Excel (.xlsx) atau CSV ke SQLite.',
            'appTitle' => AppConfig::TITLE,
            'version' => $this->config->version(),
            'buildDate' => $this->config->formatDateId(),
            'username' => $this->auth->username() ?? 'admin',
            'role' => $this->auth->role(),
            'roleLabel' => Rbac::roleLabel($this->auth->role()),
            'csrfToken' => $this->auth->csrfToken(),
            'report' => $report,
            'error' => $error,
            'jenisList' => AppConfig::JENIS,
            'statuses' => AppConfig::STATUSES,
        ]);
    }

    /**
     * @return list<list<string>>
     */
    private function readCsvRows(string $path): array
    {
        $fp = fopen($path, 'rb');
        if ($fp === false) {
            throw new InvalidArgumentException('Gagal membaca berkas CSV.');
        }

        $rows = [];
        try {
            $firstLine = true;
            while (($cols = fgetcsv($fp)) !== false) {
                if ($firstLine && isset($cols[0])) {
                    $cols[0] = (string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $cols[0]);
                    $firstLine = false;
                }
                if ($cols === [null] || empty(array_filter($cols, static fn($v): bool => trim((string) $v) !== ''))) {
                    continue;
                }
                $rows[] = array_map(static fn($v): string => (string) $v, $cols);
            }
        } finally {
            fclose($fp);
        }

        return $rows;
    }

    /**
     * @param list<list<string>> $rawRows
     * @return array{inserted: int, updated: int, failed: int, errors: list<string>}
     */
    private function processImportRows(array $rawRows, string $mode): array
    {
        if (count($rawRows) < 2) {
            throw new InvalidArgumentException('Berkas tidak memiliki baris data (minimal header + 1 baris).');
        }

        $headerRow = array_map(static fn(string $h): string => strtolower(trim($h)), $rawRows[0]);
        $requiredCols = ['kampung', 'jenis', 'judul', 'pihak', 'status', 'tahun', 'lat', 'lng'];
        foreach ($requiredCols as $req) {
            if (!in_array($req, $headerRow, true)) {
                throw new InvalidArgumentException("Kolom wajib '{$req}' tidak ditemukan pada header berkas.");
            }
        }

        $bundle = $this->repository->getBundle();
        $inserted = 0;
        $updated = 0;
        $errors = [];

        $totalRows = count($rawRows);
        for ($i = 1; $i < $totalRows; $i++) {
            $lineNo = $i + 1;
            $row = $rawRows[$i];
            $assoc = [];
            foreach ($headerRow as $colIdx => $colName) {
                $assoc[$colName] = trim((string) ($row[$colIdx] ?? ''));
            }

            if (empty(array_filter($assoc, static fn(string $v): bool => $v !== ''))) {
                continue;
            }

            try {
                $validated = $this->validator->validate($assoc, $bundle);
                $rowId = $assoc['id'] ?? '';

                if ($mode === 'upsert' && $rowId !== '' && $this->repository->findById($rowId) !== null) {
                    $this->repository->update($rowId, $validated);
                    $updated++;
                } else {
                    $this->repository->create($validated);
                    $inserted++;
                }
            } catch (InvalidArgumentException $e) {
                $errors[] = "Baris {$lineNo}: {$e->getMessage()}";
            }
        }

        return [
            'inserted' => $inserted,
            'updated' => $updated,
            'failed' => count($errors),
            'errors' => $errors,
        ];
    }

    private function handleUsers(): void
    {
        echo $this->templates->renderWithLayout('pages/admin_users', 'layouts/main', [
            'pageTitle' => 'Manajemen Pengguna & RBAC · Admin SQLite',
            'description' => 'Kelola akun pengguna, role, dan hak akses RBAC di database SQLite.',
            'appTitle' => AppConfig::TITLE,
            'version' => $this->config->version(),
            'buildDate' => $this->config->formatDateId(),
            'username' => $this->auth->username() ?? 'admin',
            'currentUserId' => $this->auth->id(),
            'role' => $this->auth->role(),
            'roleLabel' => Rbac::roleLabel($this->auth->role()),
            'csrfToken' => $this->auth->csrfToken(),
            'userList' => $this->users->getAll(),
            'roles' => Rbac::ROLE_LABELS,
            'permissions' => Rbac::PERMISSION_LABELS,
            'flash' => $this->pullFlash(),
        ]);
    }

    private function handleUserCreate(string $method): void
    {
        if ($method !== 'POST') {
            $this->redirect('admin.php?action=users');
        }

        $csrf = $_POST['csrf_token'] ?? null;
        if (!$this->auth->verifyCsrf(is_string($csrf) ? $csrf : null)) {
            $this->setFlash('error', 'Token keamanan tidak valid.');
            $this->redirect('admin.php?action=users');
        }

        try {
            $created = $this->users->create(
                (string) ($_POST['username'] ?? ''),
                (string) ($_POST['password'] ?? ''),
                (string) ($_POST['role'] ?? Rbac::ROLE_VIEWER)
            );
            $this->setFlash('ok', "Pengguna '{$created['username']}' (" . Rbac::roleLabel($created['role']) . ') berhasil ditambahkan.');
        } catch (InvalidArgumentException $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('admin.php?action=users');
    }

    private function handleUserUpdate(string $method): void
    {
        if ($method !== 'POST') {
            $this->redirect('admin.php?action=users');
        }

        $csrf = $_POST['csrf_token'] ?? null;
        if (!$this->auth->verifyCsrf(is_string($csrf) ? $csrf : null)) {
            $this->setFlash('error', 'Token keamanan tidak valid.');
            $this->redirect('admin.php?action=users');
        }

        try {
            $id = (int) ($_POST['id'] ?? 0);
            $role = (string) ($_POST['role'] ?? Rbac::ROLE_VIEWER);
            $isActive = isset($_POST['is_active']) && $_POST['is_active'] === '1';
            $newPass = (string) ($_POST['new_password'] ?? '');

            $this->users->update($id, $role, $isActive, $newPass !== '' ? $newPass : null, $this->auth->id());
            $this->setFlash('ok', "Data pengguna #{$id} berhasil diperbarui.");
        } catch (InvalidArgumentException $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('admin.php?action=users');
    }

    private function handleUserDelete(string $method): void
    {
        if ($method !== 'POST') {
            $this->redirect('admin.php?action=users');
        }

        $csrf = $_POST['csrf_token'] ?? null;
        if (!$this->auth->verifyCsrf(is_string($csrf) ? $csrf : null)) {
            $this->setFlash('error', 'Token keamanan tidak valid.');
            $this->redirect('admin.php?action=users');
        }

        try {
            $id = (int) ($_POST['id'] ?? 0);
            $this->users->delete($id, $this->auth->id());
            $this->setFlash('ok', "Pengguna #{$id} berhasil dihapus.");
        } catch (InvalidArgumentException $e) {
            $this->setFlash('error', $e->getMessage());
        }

        $this->redirect('admin.php?action=users');
    }

    private function sanitizeRedirect(string $candidate, string $fallback): string
    {
        $candidate = trim($candidate);
        if ($candidate === '') {
            return $fallback;
        }
        if (preg_match('#^(index\.php|admin\.php|detail\.php)(\?[a-zA-Z0-9_=&%.-]*)?$#', $candidate)) {
            return $candidate;
        }
        return $fallback;
    }

    private function setFlash(string $type, string $message): void
    {
        $_SESSION['admin_flash'] = ['type' => $type, 'message' => $message];
    }

    /**
     * @return array{type: string, message: string}|null
     */
    private function pullFlash(): ?array
    {
        $flash = $_SESSION['admin_flash'] ?? null;
        unset($_SESSION['admin_flash']);
        return is_array($flash) ? $flash : null;
    }

    private function redirect(string $url): never
    {
        header('Location: ' . $url);
        exit;
    }
}
