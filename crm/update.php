<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/storage.php';
require_once __DIR__ . '/lib/meta-capi.php';

crm_require_login();

function crm_post_redirect_target(string $fallback = 'index.php'): string
{
    $redirectTo = trim((string) ($_POST['redirect_to'] ?? ''));

    if ($redirectTo !== '' && preg_match('/^(index|whatsapp)\.php(\?[A-Za-z0-9_%=&.\-]*)?$/', $redirectTo) === 1) {
        return $redirectTo;
    }

    return $fallback;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    crm_require_valid_csrf();

    $id = (string) ($_POST['id'] ?? '');
    $status = (string) ($_POST['status'] ?? 'novo');
    $leadBeforeUpdate = crm_find_lead($id);
    $updates = [
        'status' => $status,
    ];

    if (array_key_exists('notes', $_POST)) {
        $updates['notes'] = $_POST['notes'];
    }

    if (array_key_exists('tags', $_POST)) {
        $updates['tags'] = $_POST['tags'];
    }

    if (array_key_exists('name', $_POST)) {
        $updates['name'] = $_POST['name'];
    }

    if (array_key_exists('whatsapp', $_POST)) {
        $updates['whatsapp'] = $_POST['whatsapp'];
    }

    if (crm_update_lead($id, $updates) && is_array($leadBeforeUpdate) && (string) ($leadBeforeUpdate['status'] ?? '') !== $status) {
        try {
            $leadBeforeUpdate['status'] = $status;
            $metaResult = meta_capi_send_status_event($leadBeforeUpdate, $status);

            if (($metaResult['ok'] ?? false) !== true && ($metaResult['skipped'] ?? false) !== true) {
                error_log('Erro Meta CAPI status ' . $status . ' lead ' . $id . ': ' . (string) ($metaResult['error'] ?? 'Erro desconhecido.'));
            }
        } catch (Throwable $error) {
            error_log('Erro Meta CAPI status ' . $status . ' lead ' . $id . ': ' . $error->getMessage());
        }
    }
}

header('Location: ' . crm_post_redirect_target());
exit;
