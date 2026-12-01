<?php

declare(strict_types=1);

namespace App\Storage;

use App\Config\AppConfig;
use InvalidArgumentException;
use RuntimeException;

final class CaseImageUploader
{
    private const int MAX_FILE_BYTES = 5_242_880; // 5 MB per image
    private const int MAX_FILES = 10;

    /** @var array<int, string> */
    private const array ALLOWED_TYPES = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
        IMAGETYPE_GIF => 'gif',
    ];

    public function __construct(private readonly AppConfig $config)
    {
    }

    public function uploadDir(): string
    {
        return $this->config->storageDir . '/uploads/cases';
    }

    /**
     * Validate and store uploaded multiple image files from $_FILES['images'].
     *
     * @param array<string, mixed>|null $fileInput
     * @return list<array{filename: string, original_name: string, mime_type: string, size_bytes: int}>
     */
    public function uploadMany(?array $fileInput): array
    {
        $normalized = $this->normalizeFiles($fileInput);
        if (empty($normalized)) {
            return [];
        }
        if (count($normalized) > self::MAX_FILES) {
            throw new InvalidArgumentException('Maksimal ' . self::MAX_FILES . ' gambar per unggahan.', 422);
        }

        $dir = $this->uploadDir();
        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            throw new RuntimeException('Gagal membuat folder penyimpanan gambar.', 500);
        }

        $saved = [];
        try {
            foreach ($normalized as $file) {
                $saved[] = $this->storeOne($file, $dir);
            }
        } catch (\Throwable $e) {
            foreach ($saved as $item) {
                $this->deleteFile($item['filename']);
            }
            throw $e;
        }

        return $saved;
    }

    public function deleteFile(string $filename): void
    {
        $clean = basename($filename);
        if ($clean === '' || $clean !== $filename) {
            return;
        }
        $path = $this->uploadDir() . '/' . $clean;
        if (is_file($path)) {
            @unlink($path);
        }
    }

    public function fullPath(string $filename): string
    {
        return $this->uploadDir() . '/' . basename($filename);
    }

    /**
     * @param array<string, mixed>|null $fileInput
     * @return list<array{name: string, tmp_name: string, error: int, size: int}>
     */
    private function normalizeFiles(?array $fileInput): array
    {
        if (!is_array($fileInput) || !isset($fileInput['name'])) {
            return [];
        }

        $names = is_array($fileInput['name']) ? $fileInput['name'] : [$fileInput['name']];
        $tmpNames = is_array($fileInput['tmp_name']) ? $fileInput['tmp_name'] : [$fileInput['tmp_name']];
        $errors = is_array($fileInput['error']) ? $fileInput['error'] : [$fileInput['error']];
        $sizes = is_array($fileInput['size']) ? $fileInput['size'] : [$fileInput['size']];

        $out = [];
        foreach ($names as $i => $name) {
            $err = (int) ($errors[$i] ?? UPLOAD_ERR_NO_FILE);
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $out[] = [
                'name' => (string) $name,
                'tmp_name' => (string) ($tmpNames[$i] ?? ''),
                'error' => $err,
                'size' => (int) ($sizes[$i] ?? 0),
            ];
        }
        return $out;
    }

    /**
     * @param array{name: string, tmp_name: string, error: int, size: int} $file
     * @return array{filename: string, original_name: string, mime_type: string, size_bytes: int}
     */
    private function storeOne(array $file, string $dir): array
    {
        $origName = basename($file['name']) ?: 'gambar';
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException("Gagal mengunggah '{$origName}' (kode error {$file['error']}).", 422);
        }
        if ($file['size'] <= 0 || $file['size'] > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException("Ukuran '{$origName}' harus antara 1 byte dan 5 MB.", 422);
        }
        if ($file['tmp_name'] === '' || !is_file($file['tmp_name'])) {
            throw new InvalidArgumentException("Berkas sementara untuk '{$origName}' tidak ditemukan.", 422);
        }

        $info = @getimagesize($file['tmp_name']);
        if (!is_array($info) || !isset($info[2], self::ALLOWED_TYPES[(int) $info[2]])) {
            throw new InvalidArgumentException("'{$origName}' bukan gambar yang valid (hanya JPG, PNG, WEBP, GIF).", 422);
        }

        $type = (int) $info[2];
        $ext = self::ALLOWED_TYPES[$type];
        $mime = image_type_to_mime_type($type);
        $storedName = bin2hex(random_bytes(16)) . '.' . $ext;
        $dest = $dir . '/' . $storedName;

        $moved = is_uploaded_file($file['tmp_name'])
            ? move_uploaded_file($file['tmp_name'], $dest)
            : copy($file['tmp_name'], $dest);

        if (!$moved) {
            throw new RuntimeException("Gagal menyimpan gambar '{$origName}'.", 500);
        }

        return [
            'filename' => $storedName,
            'original_name' => substr($origName, 0, 120),
            'mime_type' => $mime,
            'size_bytes' => $file['size'],
        ];
    }
}
