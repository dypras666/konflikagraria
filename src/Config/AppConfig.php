<?php

declare(strict_types=1);

namespace App\Config;

final readonly class AppConfig
{
    public const string TITLE = 'SIG Konflik Agraria Tulang Bawang';

    public const array STATUSES = [
        ['k' => 'Dilaporkan', 'v' => '--st-lapor'],
        ['k' => 'Verifikasi', 'v' => '--st-verif'],
        ['k' => 'Mediasi', 'v' => '--st-mediasi'],
        ['k' => 'Proses hukum', 'v' => '--st-hukum'],
        ['k' => 'Selesai', 'v' => '--st-selesai'],
    ];

    public const array JENIS = [
        'Perkebunan',
        'Tambak & pesisir',
        'Kehutanan',
        'Tanah ulayat',
        'Infrastruktur',
        'Antar-warga',
    ];

    public string $baseDir;
    public string $geoDir;
    public string $versionFile;
    public string $storageDir;
    public string $storageFile;

    public function __construct(?string $baseDir = null)
    {
        $this->baseDir = rtrim($baseDir ?? dirname(__DIR__, 2), '/\\');
        $this->geoDir = $this->baseDir . '/tools/geo';
        $this->versionFile = $this->baseDir . '/tools/VERSION';
        $this->storageDir = $this->baseDir . '/storage';
        $this->storageFile = $this->storageDir . '/cases.json';
    }

    public function version(): string
    {
        if (!is_file($this->versionFile)) {
            return '1.0.0';
        }
        return trim((string) file_get_contents($this->versionFile)) ?: '1.0.0';
    }

    public function formatDateId(?int $timestamp = null): string
    {
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        $ts = $timestamp ?? time();
        return sprintf('%d %s %s', (int) date('j', $ts), $months[(int) date('n', $ts) - 1], date('Y', $ts));
    }

    /**
     * @return list<string>
     */
    public function allowedStatusNames(): array
    {
        return array_column(self::STATUSES, 'k');
    }
}
