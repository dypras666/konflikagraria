<?php

declare(strict_types=1);

namespace App\Geo;

use App\Config\AppConfig;
use InvalidArgumentException;

final class CaseValidator
{
    public function __construct(private readonly AppConfig $config)
    {
    }

    /**
     * Validate and normalize case payload against domain rules and Tulang Bawang boundaries.
     *
     * @param array<string, mixed> $input
     * @param array<string, mixed> $bundle
     * @return array<string, mixed>
     */
    public function validate(array $input, array $bundle): array
    {
        $judul = trim((string) ($input['judul'] ?? ''));
        $detail = trim((string) ($input['detail'] ?? ''));
        $pihak = trim((string) ($input['pihak'] ?? ''));
        $jenis = trim((string) ($input['jenis'] ?? ''));
        $status = trim((string) ($input['status'] ?? ''));
        $kampung = trim((string) ($input['kampung'] ?? ''));
        $tahun = filter_var($input['tahun'] ?? null, FILTER_VALIDATE_INT);
        $luas = is_numeric($input['luas'] ?? null) ? max(0, (int) round((float) $input['luas'])) : 0;
        $kk = is_numeric($input['kk'] ?? null) ? max(0, (int) round((float) $input['kk'])) : 0;
        $lat = filter_var($input['lat'] ?? null, FILTER_VALIDATE_FLOAT);
        $lng = filter_var($input['lng'] ?? null, FILTER_VALIDATE_FLOAT);

        if ($judul === '' || $pihak === '') {
            throw new InvalidArgumentException('Isi ringkasan konflik dan pihak lawan.', 422);
        }
        if ($this->textLength($judul) > 120 || $this->textLength($pihak) > 80) {
            throw new InvalidArgumentException('Ringkasan atau pihak lawan terlalu panjang.', 422);
        }
        if ($this->textLength($detail) > 5000) {
            throw new InvalidArgumentException('Detail konflik maksimal 5000 karakter.', 422);
        }
        if ($tahun === false || $tahun < 1960 || $tahun > 2026) {
            throw new InvalidArgumentException('Tahun mulai harus antara 1960 dan 2026.', 422);
        }
        if (!in_array($jenis, AppConfig::JENIS, true)) {
            throw new InvalidArgumentException('Jenis konflik tidak valid.', 422);
        }
        if (!in_array($status, $this->config->allowedStatusNames(), true)) {
            throw new InvalidArgumentException('Status penanganan tidak valid.', 422);
        }
        if ($lat === false || $lng === false || $lat < -90 || $lat > 90 || $lng < -180 || $lng > 180) {
            throw new InvalidArgumentException('Koordinat tidak valid.', 422);
        }

        $geoValidator = new GeoValidator($bundle['kec']['features'] ?? []);
        $kec = $geoValidator->findKecamatanAt((float) $lat, (float) $lng);
        if ($kec === null) {
            throw new InvalidArgumentException('Koordinat berada di luar wilayah Kabupaten Tulang Bawang.', 422);
        }

        $validKampung = $bundle['kampung'][$kec] ?? [];
        if ($kampung === '' || !in_array($kampung, $validKampung, true)) {
            throw new InvalidArgumentException('Kampung tidak sesuai dengan kecamatan koordinat.', 422);
        }

        return [
            'kec' => $kec,
            'kampung' => $kampung,
            'jenis' => $jenis,
            'judul' => $judul,
            'detail' => $detail,
            'pihak' => $pihak,
            'luas' => $luas,
            'kk' => $kk,
            'status' => $status,
            'tahun' => $tahun,
            'lat' => round((float) $lat, 6),
            'lng' => round((float) $lng, 6),
        ];
    }

    private function textLength(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8');
        }
        $count = preg_match_all('/./us', $value);
        return $count === false ? strlen($value) : $count;
    }
}
