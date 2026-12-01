<?php

declare(strict_types=1);

namespace App\Geo;

final class GeoValidator
{
    /**
     * @param list<array<string, mixed>> $kecFeatures
     */
    public function __construct(private readonly array $kecFeatures)
    {
    }

    /**
     * Ray-casting point-in-polygon check for a single linear ring.
     *
     * @param list<array{0: float|int, 1: float|int}> $ring
     */
    public function pointInRing(float $lng, float $lat, array $ring): bool
    {
        $inside = false;
        $count = count($ring);
        for ($i = 0, $j = $count - 1; $i < $count; $j = $i++) {
            $xi = (float) ($ring[$i][0] ?? 0);
            $yi = (float) ($ring[$i][1] ?? 0);
            $xj = (float) ($ring[$j][0] ?? 0);
            $yj = (float) ($ring[$j][1] ?? 0);

            $intersects = (($yi > $lat) !== ($yj > $lat))
                && ($lng < ($xj - $xi) * ($lat - $yi) / (($yj - $yi) ?: 1e-12) + $xi);
            if ($intersects) {
                $inside = !$inside;
            }
        }
        return $inside;
    }

    /**
     * @param array<string, mixed> $geometry
     */
    public function pointInGeometry(float $lng, float $lat, array $geometry): bool
    {
        $type = $geometry['type'] ?? '';
        $coords = $geometry['coordinates'] ?? [];
        $polys = $type === 'Polygon' ? [$coords] : ($type === 'MultiPolygon' ? $coords : []);

        foreach ($polys as $poly) {
            if (empty($poly) || !$this->pointInRing($lng, $lat, $poly[0])) {
                continue;
            }
            $inHole = false;
            $polyCount = count($poly);
            for ($h = 1; $h < $polyCount; $h++) {
                if ($this->pointInRing($lng, $lat, $poly[$h])) {
                    $inHole = true;
                    break;
                }
            }
            if (!$inHole) {
                return true;
            }
        }
        return false;
    }

    public function findKecamatanAt(float $lat, float $lng): ?string
    {
        foreach ($this->kecFeatures as $feature) {
            $geom = $feature['geometry'] ?? null;
            if (is_array($geom) && $this->pointInGeometry($lng, $lat, $geom)) {
                return $feature['properties']['nama'] ?? null;
            }
        }
        return null;
    }
}
