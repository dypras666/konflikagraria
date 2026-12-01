<?php

declare(strict_types=1);

namespace App\Repository;

use App\Config\AppConfig;
use App\Database\SqliteConnection;
use App\Storage\CaseImageUploader;
use PDO;

final class CaseRepository
{
    /** @var array<string, mixed>|null */
    private ?array $bundleCache = null;

    public function __construct(
        private readonly AppConfig $config,
        private readonly SqliteConnection $db,
        private readonly ?CaseImageUploader $uploader = null,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function getBundle(): array
    {
        if ($this->bundleCache !== null) {
            return $this->bundleCache;
        }
        return $this->bundleCache = $this->readJsonFile($this->config->geoDir . '/bundle.json');
    }

    /**
     * @return array<string, mixed>
     */
    public function getLampungGeoJson(): array
    {
        return $this->readJsonFile($this->config->geoDir . '/kab_lampung.json');
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAllCases(): array
    {
        $rows = $this->db->pdo()
            ->query(
                'SELECT c.*, COALESCE(ci.cnt, 0) AS image_count, ci.preview_id AS preview_image_id
                 FROM cases c
                 LEFT JOIN (SELECT case_id, COUNT(*) AS cnt, MIN(id) AS preview_id FROM case_images GROUP BY case_id) ci ON ci.case_id = c.id
                 ORDER BY c.is_seed ASC, c.tahun DESC, c.id ASC'
            )
            ->fetchAll();

        return array_map([$this, 'formatRow'], $rows);
    }

    /**
     * @param array{jenis?: string, status?: string, tahun?: string, kec?: string, q?: string} $filters
     * @return list<array<string, mixed>>
     */
    public function filterCases(array $filters): array
    {
        [$whereSql, $params] = $this->buildWhereClause($filters);
        $sql = 'SELECT c.*, COALESCE(ci.cnt, 0) AS image_count, ci.preview_id AS preview_image_id
                FROM cases c
                LEFT JOIN (SELECT case_id, COUNT(*) AS cnt, MIN(id) AS preview_id FROM case_images GROUP BY case_id) ci ON ci.case_id = c.id'
            . $whereSql
            . ' ORDER BY c.is_seed ASC, c.tahun DESC, c.updated_at DESC, c.id ASC';

        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute($params);

        return array_map([$this, 'formatRow'], $stmt->fetchAll());
    }

    /**
     * @param array{jenis?: string, status?: string, tahun?: string, kec?: string, q?: string} $filters
     * @return array{items: list<array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int, offset: int}
     */
    public function paginateCases(array $filters, int $page = 1, int $perPage = 10): array
    {
        $perPage = max(5, min(100, $perPage));
        [$whereSql, $params] = $this->buildWhereClause($filters);

        $pdo = $this->db->pdo();
        $countStmt = $pdo->prepare('SELECT COUNT(*) FROM cases c' . $whereSql);
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();

        $totalPages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($totalPages, $page));
        $offset = ($page - 1) * $perPage;

        $sql = 'SELECT c.*, COALESCE(ci.cnt, 0) AS image_count, ci.preview_id AS preview_image_id
                FROM cases c
                LEFT JOIN (SELECT case_id, COUNT(*) AS cnt, MIN(id) AS preview_id FROM case_images GROUP BY case_id) ci ON ci.case_id = c.id'
            . $whereSql
            . ' ORDER BY c.is_seed ASC, c.tahun DESC, c.updated_at DESC, c.id ASC LIMIT :limit OFFSET :offset';

        $stmt = $pdo->prepare($sql);
        foreach ($params as $key => $val) {
            $stmt->bindValue($key, $val);
        }
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return [
            'items' => array_map([$this, 'formatRow'], $stmt->fetchAll()),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => $totalPages,
            'offset' => $offset,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(string $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT c.*, COALESCE(ci.cnt, 0) AS image_count, ci.preview_id AS preview_image_id
             FROM cases c
             LEFT JOIN (SELECT case_id, COUNT(*) AS cnt, MIN(id) AS preview_id FROM case_images GROUP BY case_id) ci ON ci.case_id = c.id
             WHERE c.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        if (!is_array($row)) {
            return null;
        }

        $formatted = $this->formatRow($row);
        $formatted['images'] = $this->getImages($id);
        return $formatted;
    }

    /**
     * @param array<string, mixed> $caseData
     * @param list<array{filename: string, original_name: string, mime_type: string, size_bytes: int}> $images
     * @return array<string, mixed>
     */
    public function create(array $caseData, bool $isSeed = false, array $images = []): array
    {
        $pdo = $this->db->pdo();
        $tahun = (int) $caseData['tahun'];
        $id = $this->nextId($pdo, $tahun);
        $now = date('c');

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO cases
                (id, kec, kampung, jenis, judul, detail, pihak, luas, kk, status, tahun, lat, lng, is_seed, created_at, updated_at)
                VALUES
                (:id, :kec, :kampung, :jenis, :judul, :detail, :pihak, :luas, :kk, :status, :tahun, :lat, :lng, :is_seed, :created_at, :updated_at)'
            );
            $stmt->execute([
                ':id' => $id,
                ':kec' => (string) $caseData['kec'],
                ':kampung' => (string) $caseData['kampung'],
                ':jenis' => (string) $caseData['jenis'],
                ':judul' => (string) $caseData['judul'],
                ':detail' => (string) ($caseData['detail'] ?? ''),
                ':pihak' => (string) $caseData['pihak'],
                ':luas' => (int) ($caseData['luas'] ?? 0),
                ':kk' => (int) ($caseData['kk'] ?? 0),
                ':status' => (string) $caseData['status'],
                ':tahun' => $tahun,
                ':lat' => (float) $caseData['lat'],
                ':lng' => (float) $caseData['lng'],
                ':is_seed' => $isSeed ? 1 : 0,
                ':created_at' => $now,
                ':updated_at' => $now,
            ]);

            $this->insertImages($pdo, $id, $images);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return $this->findById($id) ?? [];
    }

    /**
     * @param array<string, mixed> $caseData
     * @param list<array{filename: string, original_name: string, mime_type: string, size_bytes: int}> $newImages
     * @return array<string, mixed>|null
     */
    public function update(string $id, array $caseData, array $newImages = []): ?array
    {
        $pdo = $this->db->pdo();
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare(
                'UPDATE cases
                 SET kec = :kec, kampung = :kampung, jenis = :jenis, judul = :judul,
                     detail = :detail, pihak = :pihak, luas = :luas, kk = :kk, status = :status,
                     tahun = :tahun, lat = :lat, lng = :lng, updated_at = :updated_at
                 WHERE id = :id'
            );
            $stmt->execute([
                ':id' => $id,
                ':kec' => (string) $caseData['kec'],
                ':kampung' => (string) $caseData['kampung'],
                ':jenis' => (string) $caseData['jenis'],
                ':judul' => (string) $caseData['judul'],
                ':detail' => (string) ($caseData['detail'] ?? ''),
                ':pihak' => (string) $caseData['pihak'],
                ':luas' => (int) ($caseData['luas'] ?? 0),
                ':kk' => (int) ($caseData['kk'] ?? 0),
                ':status' => (string) $caseData['status'],
                ':tahun' => (int) $caseData['tahun'],
                ':lat' => (float) $caseData['lat'],
                ':lng' => (float) $caseData['lng'],
                ':updated_at' => date('c'),
            ]);

            if ($stmt->rowCount() === 0 && $this->findById($id) === null) {
                $pdo->rollBack();
                return null;
            }

            $this->insertImages($pdo, $id, $newImages);
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return $this->findById($id);
    }

    public function delete(string $id, bool $allowSeed = false): bool
    {
        $images = $this->getImages($id);
        $sql = $allowSeed
            ? 'DELETE FROM cases WHERE id = :id'
            : 'DELETE FROM cases WHERE id = :id AND is_seed = 0';

        $stmt = $this->db->pdo()->prepare($sql);
        $stmt->execute([':id' => $id]);

        if ($stmt->rowCount() <= 0) {
            return false;
        }

        if ($this->uploader !== null) {
            foreach ($images as $img) {
                $this->uploader->deleteFile((string) $img['filename']);
            }
        }
        return true;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getImages(string $caseId): array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT id, case_id, filename, original_name, mime_type, size_bytes, created_at
             FROM case_images WHERE case_id = :id ORDER BY id ASC'
        );
        $stmt->execute([':id' => $caseId]);
        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findImageById(int $imageId): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT id, case_id, filename, original_name, mime_type, size_bytes, created_at
             FROM case_images WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $imageId]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    public function isFirstPreviewImage(int $imageId, string $caseId): bool
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT MIN(id) FROM case_images WHERE case_id = :case_id'
        );
        $stmt->execute([':case_id' => $caseId]);
        $firstId = $stmt->fetchColumn();
        return $firstId !== false && (int) $firstId === $imageId;
    }

    public function deleteImage(int $imageId, string $caseId): bool
    {
        $img = $this->findImageById($imageId);
        if ($img === null || (string) $img['case_id'] !== $caseId) {
            return false;
        }

        $stmt = $this->db->pdo()->prepare('DELETE FROM case_images WHERE id = :id AND case_id = :case_id');
        $stmt->execute([':id' => $imageId, ':case_id' => $caseId]);

        if ($stmt->rowCount() > 0 && $this->uploader !== null) {
            $this->uploader->deleteFile((string) $img['filename']);
        }
        return $stmt->rowCount() > 0;
    }

    public function resetSeedData(): int
    {
        $pdo = $this->db->pdo();
        $bundle = $this->getBundle();
        $seedCases = is_array($bundle['cases'] ?? null) ? $bundle['cases'] : [];
        $now = date('c');

        $stmt = $pdo->prepare(
            'INSERT OR REPLACE INTO cases
            (id, kec, kampung, jenis, judul, detail, pihak, luas, kk, status, tahun, lat, lng, is_seed, created_at, updated_at)
            VALUES
            (:id, :kec, :kampung, :jenis, :judul, :detail, :pihak, :luas, :kk, :status, :tahun, :lat, :lng, 1, :created_at, :updated_at)'
        );

        $pdo->beginTransaction();
        try {
            $restored = 0;
            foreach ($seedCases as $c) {
                $stmt->execute([
                    ':id' => (string) $c['id'],
                    ':kec' => (string) $c['kec'],
                    ':kampung' => (string) $c['kampung'],
                    ':jenis' => (string) $c['jenis'],
                    ':judul' => (string) $c['judul'],
                    ':detail' => (string) ($c['detail'] ?? ''),
                    ':pihak' => (string) $c['pihak'],
                    ':luas' => (int) ($c['luas'] ?? 0),
                    ':kk' => (int) ($c['kk'] ?? 0),
                    ':status' => (string) $c['status'],
                    ':tahun' => (int) $c['tahun'],
                    ':lat' => (float) $c['lat'],
                    ':lng' => (float) $c['lng'],
                    ':created_at' => $now,
                    ':updated_at' => $now,
                ]);
                $restored++;
            }
            $pdo->commit();
            return $restored;
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * @return array{total: int, total_luas: int, total_kk: int, seed_count: int, custom_count: int, db_path: string, db_size_kb: float, by_status: array<string, int>, by_kec: list<array{kec: string, total: int}>}
     */
    public function getStats(): array
    {
        $pdo = $this->db->pdo();
        $summary = $pdo->query(
            'SELECT
                COUNT(*) AS total,
                COALESCE(SUM(luas), 0) AS total_luas,
                COALESCE(SUM(kk), 0) AS total_kk,
                COALESCE(SUM(CASE WHEN is_seed = 1 THEN 1 ELSE 0 END), 0) AS seed_count,
                COALESCE(SUM(CASE WHEN is_seed = 0 THEN 1 ELSE 0 END), 0) AS custom_count
             FROM cases'
        )->fetch() ?: [];

        $statusRows = $pdo->query('SELECT status, COUNT(*) AS cnt FROM cases GROUP BY status')->fetchAll();
        $byStatus = [];
        foreach ($statusRows as $r) {
            $byStatus[(string) $r['status']] = (int) $r['cnt'];
        }

        $kecRows = $pdo->query('SELECT kec, COUNT(*) AS total FROM cases GROUP BY kec ORDER BY total DESC, kec ASC')->fetchAll();
        $byKec = [];
        foreach ($kecRows as $r) {
            $byKec[] = ['kec' => (string) $r['kec'], 'total' => (int) $r['total']];
        }

        $dbPath = $this->db->dbPath();
        $sizeBytes = is_file($dbPath) ? (int) filesize($dbPath) : 0;

        return [
            'total' => (int) ($summary['total'] ?? 0),
            'total_luas' => (int) ($summary['total_luas'] ?? 0),
            'total_kk' => (int) ($summary['total_kk'] ?? 0),
            'seed_count' => (int) ($summary['seed_count'] ?? 0),
            'custom_count' => (int) ($summary['custom_count'] ?? 0),
            'db_path' => $dbPath,
            'db_size_kb' => round($sizeBytes / 1024, 1),
            'by_status' => $byStatus,
            'by_kec' => $byKec,
        ];
    }

    /**
     * @return list<string>
     */
    public function getAvailableYears(): array
    {
        $rows = $this->db->pdo()->query('SELECT DISTINCT tahun FROM cases ORDER BY tahun DESC')->fetchAll();
        return array_map(static fn(array $r): string => (string) $r['tahun'], $rows);
    }

    /**
     * @param list<array{filename: string, original_name: string, mime_type: string, size_bytes: int}> $images
     */
    private function insertImages(PDO $pdo, string $caseId, array $images): void
    {
        if (empty($images)) {
            return;
        }
        $stmt = $pdo->prepare(
            'INSERT INTO case_images (case_id, filename, original_name, mime_type, size_bytes, created_at)
             VALUES (:case_id, :filename, :original_name, :mime_type, :size_bytes, :created_at)'
        );
        $now = date('c');
        foreach ($images as $img) {
            $stmt->execute([
                ':case_id' => $caseId,
                ':filename' => $img['filename'],
                ':original_name' => $img['original_name'],
                ':mime_type' => $img['mime_type'],
                ':size_bytes' => $img['size_bytes'],
                ':created_at' => $now,
            ]);
        }
    }

    /**
     * @param array{jenis?: string, status?: string, tahun?: string, kec?: string, q?: string} $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildWhereClause(array $filters): array
    {
        $clauses = [];
        $params = [];

        $jenis = trim((string) ($filters['jenis'] ?? ''));
        $status = trim((string) ($filters['status'] ?? ''));
        $tahun = trim((string) ($filters['tahun'] ?? ''));
        $kec = trim((string) ($filters['kec'] ?? ''));
        $q = trim((string) ($filters['q'] ?? ''));

        if ($jenis !== '') {
            $clauses[] = 'c.jenis = :jenis';
            $params[':jenis'] = $jenis;
        }
        if ($status !== '') {
            $clauses[] = 'c.status = :status';
            $params[':status'] = $status;
        }
        if ($tahun !== '' && is_numeric($tahun)) {
            $clauses[] = 'c.tahun >= :tahun';
            $params[':tahun'] = (int) $tahun;
        }
        if ($kec !== '') {
            $clauses[] = 'c.kec = :kec';
            $params[':kec'] = $kec;
        }
        if ($q !== '') {
            $clauses[] = '(c.id LIKE :q OR c.judul LIKE :q OR c.detail LIKE :q OR c.pihak LIKE :q OR c.kampung LIKE :q OR c.kec LIKE :q)';
            $params[':q'] = '%' . $q . '%';
        }

        $whereSql = empty($clauses) ? '' : ' WHERE ' . implode(' AND ', $clauses);
        return [$whereSql, $params];
    }

    private function nextId(PDO $pdo, int $tahun): string
    {
        $stmt = $pdo->prepare('SELECT id FROM cases WHERE id LIKE :prefix');
        $stmt->execute([':prefix' => sprintf('KA-%d-S%%', $tahun)]);
        $existing = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $seq = 1;
        do {
            $candidate = sprintf('KA-%d-S%02d', $tahun, $seq);
            $seq++;
        } while (in_array($candidate, $existing, true));

        return $candidate;
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatRow(array $row): array
    {
        $isSeed = ((int) ($row['is_seed'] ?? 0)) === 1;
        return [
            'id' => (string) $row['id'],
            'kec' => (string) $row['kec'],
            'kampung' => (string) $row['kampung'],
            'jenis' => (string) $row['jenis'],
            'judul' => (string) $row['judul'],
            'detail' => (string) ($row['detail'] ?? ''),
            'pihak' => (string) $row['pihak'],
            'luas' => (int) $row['luas'],
            'kk' => (int) $row['kk'],
            'status' => (string) $row['status'],
            'tahun' => (int) $row['tahun'],
            'lat' => (float) $row['lat'],
            'lng' => (float) $row['lng'],
            'image_count' => (int) ($row['image_count'] ?? 0),
            'preview_image_id' => isset($row['preview_image_id']) ? (int) $row['preview_image_id'] : null,
            'is_seed' => $isSeed,
            'saved' => !$isSeed,
            'created_at' => (string) ($row['created_at'] ?? ''),
            'updated_at' => (string) ($row['updated_at'] ?? ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function readJsonFile(string $path): array
    {
        if (!is_file($path)) {
            return [];
        }
        $raw = file_get_contents($path);
        if ($raw === false || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }
}
