<?php

declare(strict_types=1);

namespace App\Auth;

final class Rbac
{
    public const string ROLE_SUPERADMIN = 'superadmin';
    public const string ROLE_EDITOR = 'editor';
    public const string ROLE_VIEWER = 'viewer';

    /** @var array<string, string> */
    public const array ROLE_LABELS = [
        self::ROLE_SUPERADMIN => 'Super Admin',
        self::ROLE_EDITOR => 'Operator Data',
        self::ROLE_VIEWER => 'Viewer (Baca Saja)',
    ];

    /** @var array<string, string> */
    public const array PERMISSION_LABELS = [
        'cases.view' => 'Lihat daftar ringkas kasus & statistik',
        'cases.detail' => 'Lihat detail kasus individu (peta & halaman detail)',
        'cases.create' => 'Tambah kasus baru',
        'cases.edit' => 'Ubah data kasus',
        'cases.delete' => 'Hapus kasus',
        'cases.import' => 'Impor data kasus (Excel / CSV)',
        'cases.export' => 'Ekspor data (Excel / PDF / CSV / JSON)',
        'cases.reset' => 'Pulihkan data contoh bawaan',
        'users.manage' => 'Kelola pengguna & role RBAC',
    ];

    /** @var array<string, list<string>> */
    private const array ROLE_PERMISSIONS = [
        self::ROLE_SUPERADMIN => [
            'cases.view',
            'cases.detail',
            'cases.create',
            'cases.edit',
            'cases.delete',
            'cases.import',
            'cases.export',
            'cases.reset',
            'users.manage',
        ],
        self::ROLE_EDITOR => [
            'cases.view',
            'cases.detail',
            'cases.create',
            'cases.edit',
            'cases.import',
            'cases.export',
        ],
        self::ROLE_VIEWER => [
            'cases.view',
            'cases.export',
        ],
    ];

    public static function isValidRole(string $role): bool
    {
        return array_key_exists($role, self::ROLE_LABELS);
    }

    public static function roleLabel(string $role): string
    {
        return self::ROLE_LABELS[$role] ?? $role;
    }

    /**
     * @return list<string>
     */
    public static function permissionsFor(string $role): array
    {
        return self::ROLE_PERMISSIONS[$role] ?? [];
    }

    public static function can(string $role, string $permission): bool
    {
        return in_array($permission, self::permissionsFor($role), true);
    }
}
