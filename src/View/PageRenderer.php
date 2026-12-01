<?php

declare(strict_types=1);

namespace App\View;

use App\Auth\AdminAuth;
use App\Auth\Rbac;
use App\Config\AppConfig;
use App\Repository\CaseRepository;

final class PageRenderer
{
    private readonly TemplateEngine $templates;

    public function __construct(
        private readonly AppConfig $config,
        private readonly CaseRepository $repository,
        private readonly AdminAuth $auth,
        ?TemplateEngine $templates = null,
    ) {
        $this->templates = $templates ?? new TemplateEngine($this->config->baseDir . '/templates');
    }

    public function render(bool $plainMode = false): string
    {
        $canDetail = $this->auth->can('cases.detail');
        $role = $this->auth->role();

        return $this->templates->renderWithLayout('pages/map', 'layouts/main', [
            'pageTitle' => 'Peta Konflik Agraria Tulang Bawang',
            'description' => 'Sistem informasi geografis konflik agraria Kabupaten Tulang Bawang, Lampung (purwarupa PHP OOP).',
            'appTitle' => AppConfig::TITLE,
            'version' => $this->config->version(),
            'buildDate' => $this->config->formatDateId(),
            'leafletCss' => $this->leafletCss(),
            'appDataJson' => $this->appDataJson($canDetail),
            'plainMode' => $plainMode,
            'hasBasemap' => $this->hasBasemapScript(),
            'loggedIn' => $this->auth->check(),
            'username' => $this->auth->username(),
            'role' => $role,
            'roleLabel' => $role !== '' ? Rbac::roleLabel($role) : '',
            'canViewDetails' => $canDetail,
        ]);
    }

    public function renderCaseDetail(string $id): string
    {
        $case = $this->repository->findById($id);
        $bundle = $this->repository->getBundle();
        $kecFeature = null;
        if ($case !== null) {
            foreach ($bundle['kec']['features'] ?? [] as $feat) {
                if (($feat['properties']['nama'] ?? '') === $case['kec']) {
                    $kecFeature = $feat;
                    break;
                }
            }
        }

        $role = $this->auth->role();
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

        return $this->templates->renderWithLayout('pages/case_detail', 'layouts/main', [
            'pageTitle' => ($case !== null ? "Detail Kasus {$case['id']}" : 'Kasus Tidak Ditemukan') . ' · ' . AppConfig::TITLE,
            'description' => 'Tampilan detail kasus konflik agraria Kabupaten Tulang Bawang.',
            'appTitle' => AppConfig::TITLE,
            'version' => $this->config->version(),
            'buildDate' => $this->config->formatDateId(),
            'leafletCss' => $this->leafletCss(),
            'case' => $case,
            'kecFeatureJson' => (string) json_encode($kecFeature, $flags),
            'statuses' => AppConfig::STATUSES,
            'username' => $this->auth->username() ?? '',
            'role' => $role,
            'roleLabel' => $role !== '' ? Rbac::roleLabel($role) : '',
            'canEdit' => $this->auth->can('cases.edit'),
        ]);
    }

    public function leafletCss(): string
    {
        $path = $this->config->geoDir . '/leaflet.css';
        if (!is_file($path)) {
            return '';
        }
        $css = (string) file_get_contents($path);
        return (string) preg_replace('/url\(images\/[^)]*\)/', 'none', $css);
    }

    public function appDataJson(bool $canViewDetails): string
    {
        $bundle = $this->repository->getBundle();
        $allCases = $this->repository->getAllCases();

        // Public/viewer sees map summary fields, while full detail records & detail.php stay restricted to admin/operator.
        $cases = $canViewDetails
            ? $allCases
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
            ], $allCases);

        $role = $this->auth->role();
        $payload = [
            'bundle' => [
                'kec' => $bundle['kec'] ?? ['type' => 'FeatureCollection', 'features' => []],
                'kampung' => $bundle['kampung'] ?? [],
            ],
            'lampung' => $this->repository->getLampungGeoJson(),
            'cases' => $cases,
            'statuses' => AppConfig::STATUSES,
            'jenis' => AppConfig::JENIS,
            'apiUrl' => 'api/cases.php',
            'session' => [
                'loggedIn' => $this->auth->check(),
                'username' => $this->auth->username(),
                'role' => $role,
                'roleLabel' => $role !== '' ? Rbac::roleLabel($role) : '',
                'canViewDetails' => $canViewDetails,
                'canCreate' => $this->auth->can('cases.create'),
                'canDelete' => $this->auth->can('cases.delete'),
            ],
        ];

        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        return (string) json_encode($payload, $flags);
    }

    public function hasBasemapScript(): bool
    {
        return is_file($this->config->baseDir . '/tools/basemap.js');
    }
}
