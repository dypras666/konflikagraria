<?php

declare(strict_types=1);

namespace App\Auth;

use App\Repository\UserRepository;

final class AdminAuth
{
    /** @var array<string, mixed>|null */
    private ?array $cachedUser = null;

    public function __construct(private readonly UserRepository $users)
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start([
                'cookie_httponly' => true,
                'cookie_samesite' => 'Lax',
            ]);
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    public function user(): ?array
    {
        if ($this->cachedUser !== null) {
            return $this->cachedUser;
        }

        $id = isset($_SESSION['admin_user_id']) ? (int) $_SESSION['admin_user_id'] : 0;
        if ($id <= 0) {
            return null;
        }

        $user = $this->users->findById($id);
        if ($user === null || !$user['is_active']) {
            $this->logout();
            return null;
        }

        return $this->cachedUser = $user;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function id(): int
    {
        return (int) ($this->user()['id'] ?? 0);
    }

    public function username(): ?string
    {
        $u = $this->user();
        return $u !== null ? (string) $u['username'] : null;
    }

    public function role(): string
    {
        $u = $this->user();
        return $u !== null ? (string) $u['role'] : '';
    }

    public function can(string $permission): bool
    {
        $role = $this->role();
        return $role !== '' && Rbac::can($role, $permission);
    }

    public function attempt(string $username, string $password): bool
    {
        $row = $this->users->findAuthByUsername($username);
        if ($row === null || ((int) ($row['is_active'] ?? 0)) !== 1) {
            return false;
        }
        if (!password_verify($password, (string) $row['password_hash'])) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['admin_user_id'] = (int) $row['id'];
        $_SESSION['admin_user'] = (string) $row['username'];
        $this->cachedUser = null;
        return true;
    }

    public function logout(): void
    {
        $this->cachedUser = null;
        unset($_SESSION['admin_user_id'], $_SESSION['admin_user'], $_SESSION['csrf_token']);
        session_regenerate_id(true);
    }

    public function csrfToken(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['csrf_token'];
    }

    public function verifyCsrf(?string $token): bool
    {
        $sessionToken = $_SESSION['csrf_token'] ?? '';
        return is_string($token) && $sessionToken !== '' && hash_equals($sessionToken, $token);
    }
}
