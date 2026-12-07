<?php

declare(strict_types=1);

require __DIR__ . '/catalogo.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    exit;
}

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
if (isset($_GET['foto'])) {
    $path = demo_photo_path(is_string($_GET['foto']) ? $_GET['foto'] : '');
    if ($path === null) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . (str_ends_with($path, '.jpg') ? 'image/jpeg' : 'image/png'));
    readfile($path);
    exit;
}

$items = demo_catalog();
foreach (['codigo', 'bairro', 'tipo', 'quartos'] as $field) {
    $value = $_GET[$field] ?? '';
    if (!is_string($value)) {
        http_response_code(400);
        exit;
    }
    if ($value !== '') {
        $items = array_filter($items, fn(array $item): bool => strcasecmp((string) $item[$field], trim($value)) === 0);
    }
}
if (isset($_GET['valor_max'])) {
    $max = filter_var($_GET['valor_max'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
    if ($max === false) {
        http_response_code(400);
        exit;
    }
    $items = array_filter($items, fn(array $item): bool => $item['valor'] > 0 && $item['valor'] <= $max);
}
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['imoveis' => array_values($items)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
