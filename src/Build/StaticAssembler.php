<?php

declare(strict_types=1);

namespace App\Build;

use App\Config\AppConfig;
use RuntimeException;

final class StaticAssembler
{
    public function __construct(
        private readonly AppConfig $config,
        private readonly string $toolsDir,
    ) {
    }

    /**
     * @return array{version: string, buildDate: string}
     */
    public function build(): array
    {
        $template = $this->readRequired($this->toolsDir . '/template.html');
        $leafletCssRaw = $this->readRequired($this->toolsDir . '/geo/leaflet.css');
        $bundleRaw = $this->readRequired($this->toolsDir . '/geo/bundle.json');
        $lampungRaw = $this->readRequired($this->toolsDir . '/geo/kab_lampung.json');
        $basemapJs = $this->readRequired($this->toolsDir . '/basemap.js');

        $version = $this->config->version();
        $buildDate = $this->config->formatDateId();

        $css = (string) preg_replace('/url\(images\/[^)]*\)/', 'none', $leafletCssRaw);
        $extraCss = '.leaflet-control-layers{background:var(--surface);color:var(--ink);border:1px solid var(--line)!important;font-size:12px}.leaflet-control-layers-expanded{padding:6px 10px}';

        $rendered = str_replace(
            ['__VERSION__', '__BUILD_DATE__', '__LEAFLET_CSS__', '__DATA__', '__LAMPUNG__'],
            [$version, $buildDate, $css . "\n" . $extraCss, $bundleRaw, $lampungRaw],
            $template
        );

        $rootDir = $this->config->baseDir;
        file_put_contents($rootDir . '/peta-konflik-agraria.html', str_replace('/*__BASEMAP__*/', '', $rendered));

        $site = str_replace('/*__BASEMAP__*/', $basemapJs, $rendered);
        $head = "<!doctype html>\n<html lang=\"id\">\n<head>\n<meta charset=\"utf-8\">\n<meta name=\"viewport\" content=\"width=device-width, initial-scale=1, viewport-fit=cover\">\n<meta name=\"description\" content=\"Sistem informasi geografis konflik agraria Kabupaten Tulang Bawang, Lampung (purwarupa).\">\n<style>:root{color-scheme:light;padding-top:env(safe-area-inset-top,0px);padding-bottom:env(safe-area-inset-bottom,0px)}body{margin:0}img{max-width:100%}[hidden]{display:none!important}</style>\n";
        $appPos = strpos($site, '<div class="app">');
        if ($appPos === false) {
            throw new RuntimeException('Marker <div class="app"> tidak ditemukan di template.html.');
        }

        $siteDir = $rootDir . '/site';
        if (!is_dir($siteDir)) {
            mkdir($siteDir, 0775, true);
        }
        file_put_contents($siteDir . '/index.html', $head . substr($site, 0, $appPos) . "</head>\n<body>\n" . substr($site, $appPos) . "\n</body>\n</html>\n");

        if (preg_match_all('/<script>(.*?)<\/script>/s', $site, $matches) && !empty($matches[1])) {
            file_put_contents($this->toolsDir . '/app.js', end($matches[1]));
        }

        return ['version' => $version, 'buildDate' => $buildDate];
    }

    private function readRequired(string $path): string
    {
        $content = file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException("Gagal membaca berkas sumber: {$path}");
        }
        return $content;
    }
}
