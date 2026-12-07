<?php

declare(strict_types=1);

const DEMO_DATA = __DIR__ . '/../crm/data';
const DEMO_CATALOG = DEMO_DATA . '/demo-imoveis.json';

function demo_catalog(): array
{
    $path = is_file(DEMO_CATALOG) ? DEMO_CATALOG : __DIR__ . '/amostra.json';
    return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
}

function demo_photo_path(string $file): ?string
{
    if (preg_match('/^amostra-([0-9]{7}\.[0-9]{3})\.jpg$/D', $file, $matches)) {
        $path = __DIR__ . '/fotos/' . $matches[1] . '.jpg';
        return is_file($path) ? $path : null;
    }
    if (!preg_match('/^[a-f0-9]{32}\.(jpg|png)$/D', $file)) {
        return null;
    }
    $path = DEMO_DATA . '/demo-foto-' . $file;
    return is_file($path) && !is_link($path) ? $path : null;
}

function demo_url(string $url): string
{
    if ($url !== '' && (!filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https')) {
        throw new InvalidArgumentException('Use um endereço HTTPS válido.');
    }
    return $url;
}
