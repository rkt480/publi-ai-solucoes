<?php

declare(strict_types=1);

function crm_agent_demo_catalog_url_is_valid(string $url): bool
{
    if (strlen($url) > 500 || !filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }
    $parts = parse_url($url);
    if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
        return false;
    }

    $host = strtolower($parts['host'] ?? '');
    if (in_array($host, ['localhost', '127.0.0.1'], true)) {
        return ($parts['scheme'] ?? '') === 'http' && ($parts['port'] ?? 80) === 80;
    }

    return ($parts['scheme'] ?? '') === 'https' && ($parts['port'] ?? 443) === 443
        && preg_match('/^[a-z0-9-]+(?:\.[a-z0-9-]+)+$/D', $host) === 1;
}

function crm_agent_demo_catalog_url(array $settings): string
{
    return trim((string) ($settings['demo_catalog_url'] ?? (getenv('CRM_DEMO_CATALOG_URL') ?: '')));
}

function crm_agent_demo_catalog(?array $settings = null): ?array
{
    $settings ??= crm_read_settings();
    $url = crm_agent_demo_catalog_url($settings);
    if ($url === '') {
        return null;
    }

    if (!crm_agent_demo_catalog_url_is_valid($url)) {
        return null;
    }
    $host = strtolower((string) parse_url($url, PHP_URL_HOST));
    if (in_array($host, ['localhost', '127.0.0.1'], true)) {
        $resolve = $host . ':80:127.0.0.1';
    } else {
        $addresses = gethostbynamel($host) ?: [];
        foreach ($addresses as $address) {
            if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                return null;
            }
        }
        if ($addresses === []) {
            return null;
        }
        $resolve = $host . ':443:' . $addresses[0];
    }

    $body = '';
    $curl = curl_init($url);
    if ($curl === false) {
        return null;
    }
    curl_setopt_array($curl, [
        CURLOPT_RESOLVE => [$resolve],
        CURLOPT_NOPROXY => '*',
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
    $data = json_decode($body, true, 64);
    if ($ok !== true || $status !== 200 || !is_array($data)) {
        error_log('Agente CRM: catálogo de demonstração indisponível.');
        return null;
    }

    return crm_agent_catalog_payload($data);
}

/** A consulta aceita qualquer objeto/lista JSON. O envio de mídia usa itens com identificador e imagens. */
function crm_agent_catalog_payload(array $data): array
{
    $mediaItems = [];
    $legacy = !isset($data['items']) && is_array($data['imoveis'] ?? null);
    $items = $legacy ? $data['imoveis'] : ($data['items'] ?? []);
    foreach (array_slice(is_array($items) ? $items : [], 0, 30) as $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = $legacy ? ($item['codigo'] ?? null) : ($item['id'] ?? null);
        if ((!is_string($id) && !is_int($id)) || trim((string) $id) === '' || strlen((string) $id) > 128) {
            continue;
        }
        if ($legacy) {
            unset($item['galeria_urls']);
            $item['legacy_media'] = true;
            $mediaItems[$id] = $item;
            continue;
        }
        $images = is_array($item['images'] ?? null) ? array_values(array_filter($item['images'], 'is_string')) : [];
        if ($images !== []) {
            $mediaItems[$id] = ['codigo' => (string) $id, 'foto_url' => $images[0], 'galeria_urls' => array_slice($images, 1)];
        }
    }

    return ['data' => $data, 'items' => $mediaItems];
}

function crm_agent_demo_photo(array $item): ?string
{
    $local = null;
    if (!empty($item['legacy_media'])) {
        require_once dirname(__DIR__, 2) . '/demo-imoveis/catalogo.php';
        $local = demo_photo_path((string) ($item['foto'] ?? ''));
    }
    $bytes = $local !== null ? file_get_contents($local) : null;
    if (!is_string($bytes)) {
        $url = (string) ($item['foto_url'] ?? '');
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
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


/** @return array<string, array> Fotos indexadas pela identidade da ficha e do arquivo. */
function crm_agent_demo_photo_items(array $item, string $selection, array $sent): array
{
    $cover = (string) ($item['foto'] ?? '');
    $coverSource = $cover !== '' ? $cover : (string) ($item['foto_url'] ?? '');
    $items = [];
    if ($selection !== 'galeria' && $coverSource !== '') {
        $items[hash('sha256', $item['codigo'] . "\0" . $coverSource)] = $item;
    }
    if ($selection === 'capa') {
        return $items;
    }

    $gallery = is_array($item['galeria'] ?? null) ? $item['galeria'] : [];
    foreach ($gallery as $file) {
        if (!is_string($file) || $file === '' || $file === $cover) {
            continue;
        }
        $items[hash('sha256', $item['codigo'] . "\0" . $file)] = ['foto' => $file, 'legacy_media' => true];
    }
    foreach ($item['galeria_urls'] ?? [] as $url) {
        if ($url !== '' && $url !== $coverSource) {
            $items[hash('sha256', $item['codigo'] . "\0" . $url)] = ['foto_url' => $url];
        }
    }
    return $selection === 'galeria' ? array_diff_key($items, $sent) : $items;
}

/** @return array<string, string> Arquivos temporários indexados pela identidade da foto. */
function crm_agent_demo_photos(array $item, string $selection, array $sent): array
{
    $paths = [];
    $extras = 0;
    foreach (crm_agent_demo_photo_items($item, $selection, $sent) as $key => $photo) {
        $isCover = isset($photo['codigo']);
        if ($selection === 'apresentacao' && !$isCover && $extras >= 3) {
            break;
        }
        $path = crm_agent_demo_photo($photo);
        if ($path !== null) {
            $paths[$key] = $path;
            $extras += $isCover ? 0 : 1;
        }
    }
    return $paths;
}
