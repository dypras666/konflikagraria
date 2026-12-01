<?php

declare(strict_types=1);

namespace App\Http;

use App\Auth\AdminAuth;
use App\Config\AppConfig;
use App\Geo\CaseValidator;
use App\Repository\CaseRepository;
use App\Storage\CaseImageUploader;
use InvalidArgumentException;
use Throwable;

final class CaseController
{
    private readonly CaseValidator $validator;
    private readonly CaseImageUploader $uploader;

    public function __construct(
        private readonly AppConfig $config,
        private readonly CaseRepository $repository,
        private readonly AdminAuth $auth,
        ?CaseImageUploader $uploader = null,
        ?CaseValidator $validator = null,
    ) {
        $this->uploader = $uploader ?? new CaseImageUploader($this->config);
        $this->validator = $validator ?? new CaseValidator($this->config);
    }

    public function handle(string $method): never
    {
        try {
            match ($method) {
                'GET' => $this->index(),
                'POST' => $this->store(),
                'DELETE' => $this->destroy(),
                default => JsonResponse::error('Metode HTTP tidak didukung.', 405),
            };
        } catch (InvalidArgumentException $e) {
            JsonResponse::error($e->getMessage(), (int) ($e->getCode() ?: 422));
        } catch (Throwable $e) {
            $code = (int) $e->getCode();
            JsonResponse::error($e->getMessage(), ($code >= 400 && $code < 600) ? $code : 500);
        }
    }

    private function index(): never
    {
        $filtered = $this->repository->filterCases([
            'jenis' => (string) ($_GET['jenis'] ?? ''),
            'status' => (string) ($_GET['status'] ?? ''),
            'tahun' => (string) ($_GET['tahun'] ?? ''),
            'kec' => (string) ($_GET['kec'] ?? ''),
        ]);

        $canDetail = $this->auth->can('cases.detail');
        $cases = $canDetail
            ? $filtered
            : array_map(static fn(array $c): array => [
                'id' => $c['id'],
                'kec' => $c['kec'],
                'kampung' => $c['kampung'],
                'jenis' => $c['jenis'],
                'judul' => $c['judul'],
                'pihak' => $c['pihak'],
                'luas' => $c['luas'],
                'kk' => $c['kk'],
                'status' => $c['status'],
                'tahun' => $c['tahun'],
                'lat' => $c['lat'],
                'lng' => $c['lng'],
                'image_count' => $c['image_count'],
                'preview_image_id' => $c['preview_image_id'],
                'saved' => $c['saved'],
                'restricted' => true,
            ], $filtered);

        JsonResponse::send([
            'cases' => $cases,
            'total' => count($cases),
            'restricted' => !$canDetail,
        ]);
    }

    private function store(): never
    {
        if (!$this->auth->check()) {
            JsonResponse::error('Silakan masuk sebagai Admin atau Operator terlebih dahulu.', 401);
        }
        if (!$this->auth->can('cases.create')) {
            JsonResponse::error('Anda tidak memiliki izin untuk menambah kasus.', 403);
        }

        $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
        if (str_contains($contentType, 'multipart/form-data')) {
            $input = $_POST;
        } else {
            $raw = file_get_contents('php://input');
            $input = json_decode($raw ?: '', true);
            if (!is_array($input)) {
                JsonResponse::error('Payload JSON tidak valid.', 400);
            }
        }

        $validated = $this->validator->validate($input, $this->repository->getBundle());
        $uploadedImages = $this->uploader->uploadMany($_FILES['images'] ?? null);

        try {
            $case = $this->repository->create($validated, false, $uploadedImages);
        } catch (Throwable $e) {
            foreach ($uploadedImages as $img) {
                $this->uploader->deleteFile($img['filename']);
            }
            throw $e;
        }

        JsonResponse::send(['case' => $case], 201);
    }

    private function destroy(): never
    {
        if (!$this->auth->check()) {
            JsonResponse::error('Silakan masuk sebagai Admin terlebih dahulu.', 401);
        }
        if (!$this->auth->can('cases.delete')) {
            JsonResponse::error('Hanya Super Admin yang memiliki izin menghapus kasus.', 403);
        }

        $id = trim((string) ($_GET['id'] ?? ''));
        if ($id === '') {
            JsonResponse::error('Parameter id wajib diisi.', 400);
        }

        if (!$this->repository->delete($id)) {
            JsonResponse::error('Kasus tersimpan tidak ditemukan (data contoh bawaan dikelola melalui Admin Panel).', 404);
        }

        JsonResponse::send(['deleted' => $id]);
    }
}
