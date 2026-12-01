<?php

declare(strict_types=1);

namespace App\Database;

use App\Auth\Rbac;
use App\Config\AppConfig;
use PDO;
use RuntimeException;

final class SqliteConnection
{
    private ?PDO $pdo = null;

    public function __construct(private readonly AppConfig $config)
    {
    }

    public function pdo(): PDO
    {
        if ($this->pdo !== null) {
            return $this->pdo;
        }

        if (!extension_loaded('pdo_sqlite')) {
            throw new RuntimeException(
                'Ekstensi PHP pdo_sqlite belum aktif. Jalankan server dengan start.bat atau flag -d extension=pdo_sqlite.'
            );
        }

        if (!is_dir($this->config->storageDir)) {
            mkdir($this->config->storageDir, 0775, true);
        }

        $dbPath = $this->dbPath();
        $pdo = new PDO('sqlite:' . $dbPath, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $this->migrate($pdo);

        return $this->pdo = $pdo;
    }

    public function dbPath(): string
    {
        return $this->config->storageDir . '/konflik.sqlite';
    }

    private function migrate(PDO $pdo): void
    {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS cases (
                id TEXT PRIMARY KEY,
                kec TEXT NOT NULL,
                kampung TEXT NOT NULL,
                jenis TEXT NOT NULL,
                judul TEXT NOT NULL,
                pihak TEXT NOT NULL,
                luas INTEGER NOT NULL DEFAULT 0,
                kk INTEGER NOT NULL DEFAULT 0,
                status TEXT NOT NULL,
                tahun INTEGER NOT NULL,
                lat REAL NOT NULL,
                lng REAL NOT NULL,
                detail TEXT NOT NULL DEFAULT "",
                is_seed INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );

        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cases_kec ON cases (kec)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cases_status ON cases (status)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cases_jenis ON cases (jenis)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_cases_tahun ON cases (tahun)');

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS case_images (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                case_id TEXT NOT NULL,
                filename TEXT NOT NULL,
                original_name TEXT NOT NULL,
                mime_type TEXT NOT NULL,
                size_bytes INTEGER NOT NULL DEFAULT 0,
                created_at TEXT NOT NULL,
                FOREIGN KEY (case_id) REFERENCES cases(id) ON DELETE CASCADE
            )'
        );
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_case_images_case_id ON case_images (case_id)');

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS admin_users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT "superadmin",
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL
            )'
        );

        $this->upgradeCasesSchema($pdo);
        $this->upgradeAdminUsersSchema($pdo);
        $this->seedAdminUsers($pdo);
        $this->seedCasesIfEmpty($pdo);
    }

    private function upgradeCasesSchema(PDO $pdo): void
    {
        $cols = $pdo->query('PRAGMA table_info(cases)')->fetchAll();
        $colNames = array_column($cols, 'name');

        if (!in_array('detail', $colNames, true)) {
            $pdo->exec('ALTER TABLE cases ADD COLUMN detail TEXT NOT NULL DEFAULT ""');
        }
    }

    private function upgradeAdminUsersSchema(PDO $pdo): void
    {
        $cols = $pdo->query('PRAGMA table_info(admin_users)')->fetchAll();
        $colNames = array_column($cols, 'name');

        if (!in_array('role', $colNames, true)) {
            $pdo->exec('ALTER TABLE admin_users ADD COLUMN role TEXT NOT NULL DEFAULT "superadmin"');
        }
        if (!in_array('is_active', $colNames, true)) {
            $pdo->exec('ALTER TABLE admin_users ADD COLUMN is_active INTEGER NOT NULL DEFAULT 1');
        }
    }

    private function seedAdminUsers(PDO $pdo): void
    {
        $defaults = [
            ['username' => 'admin', 'password' => 'admin123', 'role' => Rbac::ROLE_SUPERADMIN],
            ['username' => 'operator', 'password' => 'operator123', 'role' => Rbac::ROLE_EDITOR],
            ['username' => 'viewer', 'password' => 'viewer123', 'role' => Rbac::ROLE_VIEWER],
        ];

        $check = $pdo->prepare('SELECT id FROM admin_users WHERE username = :u LIMIT 1');
        $insert = $pdo->prepare(
            'INSERT INTO admin_users (username, password_hash, role, is_active, created_at)
             VALUES (:u, :p, :r, 1, :c)'
        );

        $now = date('c');
        foreach ($defaults as $user) {
            $check->execute([':u' => $user['username']]);
            if ($check->fetch() === false) {
                $insert->execute([
                    ':u' => $user['username'],
                    ':p' => password_hash($user['password'], PASSWORD_DEFAULT),
                    ':r' => $user['role'],
                    ':c' => $now,
                ]);
            }
        }
    }

    private function seedCasesIfEmpty(PDO $pdo): void
    {
        $count = (int) $pdo->query('SELECT COUNT(*) FROM cases')->fetchColumn();
        if ($count > 0) {
            return;
        }

        $bundlePath = $this->config->geoDir . '/bundle.json';
        $bundle = is_file($bundlePath) ? json_decode((string) file_get_contents($bundlePath), true) : [];
        $seedCases = is_array($bundle['cases'] ?? null) ? $bundle['cases'] : [];

        $legacySaved = [];
        if (is_file($this->config->storageFile)) {
            $decoded = json_decode((string) file_get_contents($this->config->storageFile), true);
            if (is_array($decoded)) {
                $legacySaved = $decoded;
            }
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT OR IGNORE INTO cases
                (id, kec, kampung, jenis, judul, pihak, luas, kk, status, tahun, lat, lng, is_seed, created_at, updated_at)
                VALUES
                (:id, :kec, :kampung, :jenis, :judul, :pihak, :luas, :kk, :status, :tahun, :lat, :lng, :is_seed, :created_at, :updated_at)'
            );

            $now = date('c');
            foreach ($seedCases as $c) {
                $stmt->execute([
                    ':id' => (string) $c['id'],
                    ':kec' => (string) $c['kec'],
                    ':kampung' => (string) $c['kampung'],
                    ':jenis' => (string) $c['jenis'],
                    ':judul' => (string) $c['judul'],
                    ':pihak' => (string) $c['pihak'],
                    ':luas' => (int) ($c['luas'] ?? 0),
                    ':kk' => (int) ($c['kk'] ?? 0),
                    ':status' => (string) $c['status'],
                    ':tahun' => (int) $c['tahun'],
                    ':lat' => (float) $c['lat'],
                    ':lng' => (float) $c['lng'],
                    ':is_seed' => 1,
                    ':created_at' => $now,
                    ':updated_at' => $now,
                ]);
            }

            foreach ($legacySaved as $c) {
                if (!is_array($c) || empty($c['id'])) {
                    continue;
                }
                $createdAt = (string) ($c['created_at'] ?? $now);
                $stmt->execute([
                    ':id' => (string) $c['id'],
                    ':kec' => (string) $c['kec'],
                    ':kampung' => (string) $c['kampung'],
                    ':jenis' => (string) $c['jenis'],
                    ':judul' => (string) $c['judul'],
                    ':pihak' => (string) $c['pihak'],
                    ':luas' => (int) ($c['luas'] ?? 0),
                    ':kk' => (int) ($c['kk'] ?? 0),
                    ':status' => (string) $c['status'],
                    ':tahun' => (int) $c['tahun'],
                    ':lat' => (float) $c['lat'],
                    ':lng' => (float) $c['lng'],
                    ':is_seed' => 0,
                    ':created_at' => $createdAt,
                    ':updated_at' => $createdAt,
                ]);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
