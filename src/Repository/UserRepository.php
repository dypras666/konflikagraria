<?php

declare(strict_types=1);

namespace App\Repository;

use App\Auth\Rbac;
use App\Database\SqliteConnection;
use InvalidArgumentException;
use PDO;

final class UserRepository
{
    public function __construct(private readonly SqliteConnection $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getAll(): array
    {
        $rows = $this->db->pdo()
            ->query('SELECT id, username, role, is_active, created_at FROM admin_users ORDER BY id ASC')
            ->fetchAll();

        return array_map([$this, 'formatRow'], $rows);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT id, username, role, is_active, created_at FROM admin_users WHERE id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return is_array($row) ? $this->formatRow($row) : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findAuthByUsername(string $username): ?array
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT id, username, password_hash, role, is_active, created_at FROM admin_users WHERE username = :u LIMIT 1'
        );
        $stmt->execute([':u' => trim($username)]);
        $row = $stmt->fetch();

        return is_array($row) ? $row : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function create(string $username, string $password, string $role): array
    {
        $username = trim($username);
        if (!preg_match('/^[a-zA-Z0-9_.-]{3,32}$/', $username)) {
            throw new InvalidArgumentException('Username harus 3-32 karakter (huruf, angka, ., _, -).');
        }
        if (strlen($password) < 6) {
            throw new InvalidArgumentException('Kata sandi minimal 6 karakter.');
        }
        if (!Rbac::isValidRole($role)) {
            throw new InvalidArgumentException('Role tidak valid.');
        }
        if ($this->findAuthByUsername($username) !== null) {
            throw new InvalidArgumentException("Username '{$username}' sudah terdaftar.");
        }

        $pdo = $this->db->pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO admin_users (username, password_hash, role, is_active, created_at)
             VALUES (:u, :p, :r, 1, :c)'
        );
        $stmt->execute([
            ':u' => $username,
            ':p' => password_hash($password, PASSWORD_DEFAULT),
            ':r' => $role,
            ':c' => date('c'),
        ]);

        return $this->findById((int) $pdo->lastInsertId()) ?? [];
    }

    public function update(int $id, string $role, bool $isActive, ?string $newPassword, int $currentUserId): void
    {
        $target = $this->findById($id);
        if ($target === null) {
            throw new InvalidArgumentException('Pengguna tidak ditemukan.');
        }
        if (!Rbac::isValidRole($role)) {
            throw new InvalidArgumentException('Role tidak valid.');
        }
        if ($id === $currentUserId && (!$isActive || $role !== Rbac::ROLE_SUPERADMIN)) {
            throw new InvalidArgumentException('Anda tidak dapat menonaktifkan atau menurunkan role akun sendiri.');
        }
        if ($target['role'] === Rbac::ROLE_SUPERADMIN && ($role !== Rbac::ROLE_SUPERADMIN || !$isActive)) {
            if ($this->activeSuperAdminCount() <= 1) {
                throw new InvalidArgumentException('Minimal harus ada 1 Super Admin aktif.');
            }
        }

        $pdo = $this->db->pdo();
        if ($newPassword !== null && $newPassword !== '') {
            if (strlen($newPassword) < 6) {
                throw new InvalidArgumentException('Kata sandi baru minimal 6 karakter.');
            }
            $stmt = $pdo->prepare(
                'UPDATE admin_users SET role = :r, is_active = :a, password_hash = :p WHERE id = :id'
            );
            $stmt->execute([
                ':r' => $role,
                ':a' => $isActive ? 1 : 0,
                ':p' => password_hash($newPassword, PASSWORD_DEFAULT),
                ':id' => $id,
            ]);
            return;
        }

        $stmt = $pdo->prepare('UPDATE admin_users SET role = :r, is_active = :a WHERE id = :id');
        $stmt->execute([
            ':r' => $role,
            ':a' => $isActive ? 1 : 0,
            ':id' => $id,
        ]);
    }

    public function delete(int $id, int $currentUserId): void
    {
        if ($id === $currentUserId) {
            throw new InvalidArgumentException('Tidak dapat menghapus akun yang sedang digunakan.');
        }
        $target = $this->findById($id);
        if ($target === null) {
            throw new InvalidArgumentException('Pengguna tidak ditemukan.');
        }
        if ($target['role'] === Rbac::ROLE_SUPERADMIN && $target['is_active'] && $this->activeSuperAdminCount() <= 1) {
            throw new InvalidArgumentException('Minimal harus ada 1 Super Admin aktif.');
        }

        $stmt = $this->db->pdo()->prepare('DELETE FROM admin_users WHERE id = :id');
        $stmt->execute([':id' => $id]);
    }

    private function activeSuperAdminCount(): int
    {
        $stmt = $this->db->pdo()->prepare(
            'SELECT COUNT(*) FROM admin_users WHERE role = :r AND is_active = 1'
        );
        $stmt->execute([':r' => Rbac::ROLE_SUPERADMIN]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function formatRow(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'username' => (string) $row['username'],
            'role' => (string) $row['role'],
            'is_active' => ((int) $row['is_active']) === 1,
            'created_at' => (string) $row['created_at'],
        ];
    }
}
