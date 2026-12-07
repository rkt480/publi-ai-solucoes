<?php

declare(strict_types=1);

function crm_agent_demo_catalog(): ?array
{
    $url = trim(getenv('CRM_DEMO_CATALOG_URL') ?: '');
    if ($url === '') {
        return null;
    }

    $body = '';
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT => 4,
        CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (&$body): int {
            if (strlen($body) + strlen($chunk) > 128 * 1024) {
                return 0;
            }
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    $ok = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    $items = json_decode($body, true)['imoveis'] ?? null;
    if ($ok !== true || $status !== 200 || !is_array($items)) {
        error_log('Agente CRM: catálogo de demonstração indisponível.');
        return [];
    }

    $catalog = [];
    foreach (array_slice($items, 0, 30) as $item) {
        if (is_array($item) && is_string($item['codigo'] ?? null)) {
            $catalog[$item['codigo']] = $item;
        }
    }
    return $catalog;
}

function crm_agent_demo_photo(array $item): ?string
{
    require_once dirname(__DIR__, 2) . '/demo-imoveis/catalogo.php';

    $local = demo_photo_path((string) ($item['foto'] ?? ''));
    $bytes = $local !== null ? file_get_contents($local) : null;
    if (!is_string($bytes)) {
        $url = (string) ($item['foto_url'] ?? '');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (!in_array($host, ['static.kazullo.com.br', 'images.sysone.com.br'], true)) {
            return null;
        }
        $bytes = crm_agent_download_pilot_attachment($url, $host);
    }
    if ($bytes === null) {
        return null;
    }

    $info = @getimagesizefromstring($bytes);
    if ($info === false || $info[0] * $info[1] > 16000000) {
        return null;
    }
    $path = tempnam(sys_get_temp_dir(), 'crm-demo-photo-');
    if ($path === false) {
        return null;
    }
    if (in_array($info['mime'], ['image/jpeg', 'image/png'], true) && file_put_contents($path, $bytes) === strlen($bytes)) {
        return $path;
    }
    if ($info['mime'] === 'image/webp' && function_exists('imagecreatefromstring')) {
        $image = @imagecreatefromstring($bytes);
        if ($image !== false && imagejpeg($image, $path, 88) && filesize($path) > 0) {
            return $path;
        }
    }
    unlink($path);
    return null;
}
