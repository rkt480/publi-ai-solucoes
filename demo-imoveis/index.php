<?php

declare(strict_types=1);

require __DIR__ . '/catalogo.php';

$editIps = array_map('trim', explode(',', getenv('DEMO_IMOVEIS_EDIT_IPS') ?: ''));
$canEdit = in_array($_SERVER['REMOTE_ADDR'] ?? null, array_merge(['127.0.0.1', '::1'], $editIps), true);
$error = '';
if ($canEdit) {
    session_start();
    $_SESSION['demo_imoveis_csrf'] ??= bin2hex(random_bytes(32));
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!$canEdit || !is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['demo_imoveis_csrf'], $_POST['csrf'])) {
        http_response_code(403);
        exit('Edição indisponível neste endereço.');
    }

    $lock = fopen(DEMO_DATA . '/demo-imoveis.lock', 'c');
    $pendingFile = null;
    $newPhoto = null;
    try {
        if (!$lock || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('Não foi possível abrir o catálogo para edição.');
        }
        $items = array_column(demo_catalog(), null, 'codigo');
        $item = [];
        $textFields = ['codigo' => 30, 'titulo' => 120, 'tipo' => 40, 'bairro' => 80, 'descricao' => 1500,
            'anuncio' => 500, 'video' => 500, 'foto_url' => 500];
        foreach ($textFields as $key => $limit) {
            $value = $_POST[$key] ?? '';
            if (!is_string($value) || mb_strlen($value) > $limit) {
                throw new InvalidArgumentException('Confira o tamanho dos campos.');
            }
            $item[$key] = trim($value);
        }
        if (!preg_match('/^[a-zA-Z0-9.-]{1,30}$/D', $item['codigo']) || $item['titulo'] === '' || $item['bairro'] === ''
            || !in_array($item['tipo'], ['Apartamento', 'Casa', 'Sobrado', 'Terreno', 'Comercial'], true)) {
            throw new InvalidArgumentException('Preencha código, título, tipo e bairro.');
        }
        foreach (['anuncio', 'video', 'foto_url'] as $key) {
            $item[$key] = demo_url($item[$key]);
        }
        foreach (['valor' => 100000000, 'quartos' => 100] as $key => $max) {
            $item[$key] = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => $max]]);
            if ($item[$key] === false) {
                throw new InvalidArgumentException('Informe valores inteiros para preço e quartos.');
            }
        }

        $item['foto'] = $items[$item['codigo']]['foto'] ?? '';
        $item['galeria'] = $items[$item['codigo']]['galeria'] ?? [];
        $upload = $_FILES['foto'] ?? [];
        if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png'];
            if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 5 * 1024 * 1024) {
                throw new InvalidArgumentException('Envie uma foto de até 5 MB.');
            }
            $image = @getimagesize($upload['tmp_name']);
            $extension = $extensions[$image['mime'] ?? ''] ?? null;
            if ($extension === null) {
                throw new InvalidArgumentException('Envie uma foto JPG ou PNG.');
            }
            $item['foto'] = bin2hex(random_bytes(16)) . '.' . $extension;
            $newPhoto = DEMO_DATA . '/demo-foto-' . $item['foto'];
            if (!move_uploaded_file($upload['tmp_name'], $newPhoto)) {
                throw new RuntimeException('Falha ao gravar a foto.');
            }
        }

        $items[$item['codigo']] = $item;
        if (count($items) > 30) {
            throw new InvalidArgumentException('O catálogo de demonstração aceita até 30 imóveis.');
        }
        $pendingFile = tempnam(DEMO_DATA, 'demo-imoveis-');
        $json = json_encode(array_values($items), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($pendingFile === false || file_put_contents($pendingFile, $json) !== strlen($json) || !rename($pendingFile, DEMO_CATALOG)) {
            throw new RuntimeException('Não foi possível salvar o catálogo.');
        }
        $pendingFile = null;
        $newPhoto = null;
        header('Location: ./', true, 303);
        exit;
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (Throwable $exception) {
        $error = 'Não foi possível salvar a ficha. Verifique se o diretório de dados permite gravação.';
        error_log($exception->getMessage());
    } finally {
        foreach ([$newPhoto, $pendingFile] as $file) {
            if (is_string($file) && is_file($file)) {
                unlink($file);
            }
        }
        if (is_resource($lock)) {
            fclose($lock);
        }
    }
}

function esc(string|int $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$items = demo_catalog();
$selected = is_string($_GET['editar'] ?? null) ? (array_column($items, null, 'codigo')[$_GET['editar']] ?? []) : [];
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Imóveis | Demo Moron</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#f5f5ef;color:#1b2c25;font:16px/1.5 system-ui,sans-serif}main{max-width:1080px;margin:auto;padding:44px 22px}
header{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:12px;border-bottom:1px solid #ccd5cb;padding-bottom:18px;margin-bottom:26px}h1,h2,p{margin:0 0 10px}h1{font:clamp(2rem,5vw,3.4rem) Georgia,serif}h2{font-size:1.25rem}a{color:#215e45}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr));gap:16px}article,form{background:white;border:1px solid #dce2d9;border-radius:14px;overflow:hidden}article img{display:block;width:100%;height:170px;object-fit:cover}.body,form{padding:19px}.meta,label{color:#426053}.price{font-size:1.25rem;font-weight:700}form{margin-top:26px}
.fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr));gap:12px;margin:16px 0}label{display:grid;gap:4px}input,select,textarea,button{font:inherit}input,select,textarea{width:100%;padding:8px;border:1px solid #b8c7ba;border-radius:6px;background:white;color:#1b2c25}textarea{min-height:90px}button{margin-top:12px;padding:9px 15px;background:#215e45;color:white;border:0;border-radius:6px;cursor:pointer}.error{color:#8a2218}
.galeria{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:6px;padding:6px 6px 0}.galeria a{display:block;min-width:0}.galeria img{height:auto;aspect-ratio:4/3;border-radius:5px}
</style>
</head>
<body><main>
<header><div><h1>Imóveis da Moron</h1><p>Catálogo de demonstração</p></div><a href="consulta.php">Consultar catálogo (JSON)</a></header>
<section class="grid" aria-label="Imóveis cadastrados">
<?php foreach ($items as $item): ?>
<article>
<?php $photo = demo_photo_path($item['foto']) ? 'consulta.php?foto=' . rawurlencode($item['foto']) : $item['foto_url']; ?>
<?php if ($photo !== ''): ?><img src="<?= esc($photo) ?>" alt="<?= esc($item['titulo']) ?>" loading="lazy"><?php endif; ?>
<?php if (!empty($item['galeria'])): ?>
<div class="galeria" role="group" aria-label="<?= esc('Galeria de ' . $item['titulo']) ?>">
<?php foreach ($item['galeria'] as $index => $galleryPhoto): ?>
<?php $galleryUrl = 'consulta.php?foto=' . rawurlencode($galleryPhoto); ?>
<a href="<?= esc($galleryUrl) ?>" target="_blank" rel="noopener"><img src="<?= esc($galleryUrl) ?>" alt="<?= esc('Foto adicional ' . ($index + 1) . ' de ' . $item['titulo']) ?>" loading="lazy"></a>
<?php endforeach; ?>
</div>
<?php endif; ?>
<div class="body">
<p class="meta"><?= esc($item['bairro']) ?> · <?= esc($item['quartos']) ?> quartos · <?= esc($item['codigo']) ?></p>
<h2><?= esc($item['titulo']) ?></h2>
<p class="price"><?= $item['valor'] > 0 ? 'R$ ' . number_format($item['valor'], 0, ',', '.') : 'Valor a confirmar' ?></p>
<p><?= esc($item['descricao']) ?></p>
<?php if ($item['anuncio'] !== ''): ?><a href="<?= esc($item['anuncio']) ?>">Anúncio</a><?php endif; ?>
<?php if ($item['video'] !== ''): ?> · <a href="<?= esc($item['video']) ?>">Vídeo</a><?php endif; ?>
<?php if ($canEdit): ?> · <a href="?editar=<?= rawurlencode($item['codigo']) ?>#cadastro">Editar ficha</a><?php endif; ?>
</div></article>
<?php endforeach; ?>
</section>
<?php if ($canEdit): ?>
<form id="cadastro" method="post" enctype="multipart/form-data">
<h2><?= $selected !== [] ? 'Editar imóvel' : 'Cadastrar imóvel' ?></h2>
<?php if ($error !== ''): ?><p class="error" role="alert"><?= esc($error) ?></p><?php endif; ?>
<input type="hidden" name="csrf" value="<?= esc($_SESSION['demo_imoveis_csrf']) ?>">
<div class="fields">
<?php foreach (['codigo' => 'Código', 'titulo' => 'Título', 'bairro' => 'Bairro'] as $field => $label): ?>
<label><?= esc($label) ?><input required name="<?= esc($field) ?>" value="<?= esc($selected[$field] ?? '') ?>" <?= $field === 'codigo' && $selected !== [] ? 'readonly' : '' ?>></label>
<?php endforeach; ?>
<label>Tipo<select name="tipo">
<?php foreach (['Apartamento', 'Casa', 'Sobrado', 'Terreno', 'Comercial'] as $type): ?>
<option <?= ($selected['tipo'] ?? '') === $type ? 'selected' : '' ?>><?= esc($type) ?></option>
<?php endforeach; ?>
</select></label>
<label>Quartos<input required type="number" min="0" name="quartos" value="<?= esc($selected['quartos'] ?? 0) ?>"></label>
<label>Preço (R$)<input required type="number" min="0" name="valor" value="<?= esc($selected['valor'] ?? 0) ?>"></label>
<label>Link do anúncio<input type="url" name="anuncio" value="<?= esc($selected['anuncio'] ?? '') ?>"></label>
<label>Link do vídeo<input type="url" name="video" value="<?= esc($selected['video'] ?? '') ?>"></label>
<label>Link direto da foto<input type="url" name="foto_url" value="<?= esc($selected['foto_url'] ?? '') ?>"></label>
<label>Foto JPG ou PNG<input type="file" accept="image/jpeg,image/png" name="foto"></label>
</div>
<label>Descrição<textarea name="descricao" maxlength="1500"><?= esc($selected['descricao'] ?? '') ?></textarea></label>
<button type="submit">Salvar imóvel</button> <?php if ($selected !== []): ?><a href="./#cadastro">Novo imóvel</a><?php endif; ?>
</form>
<?php endif; ?>
</main></body></html>
