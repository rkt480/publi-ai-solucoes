<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/storage.php';
require_once __DIR__ . '/lib/whatsapp.php';

crm_require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: whatsapp.php');
    exit;
}

crm_require_valid_csrf();

$leadId = trim((string) ($_POST['lead_id'] ?? ''));
$message = trim((string) ($_POST['message'] ?? ''));
$providerFilter = trim((string) ($_POST['provider_filter'] ?? 'all'));

if (!in_array($providerFilter, ['all', 'meta_cloud', 'btzap'], true)) {
    $providerFilter = 'all';
}

$redirect = 'whatsapp.php?provider=' . rawurlencode($providerFilter);

if ($leadId !== '') {
    $redirect .= '&lead=' . rawurlencode($leadId);
}

if ($message === '') {
    header('Location: ' . $redirect . '&send_error=' . rawurlencode('Digite uma mensagem antes de enviar.'));
    exit;
}

$lead = crm_find_lead($leadId);

if ($lead === null) {
    header('Location: whatsapp.php?send_error=' . rawurlencode('Contato não encontrado.'));
    exit;
}

$number = crm_normalize_lead_whatsapp((string) ($lead['whatsapp'] ?? ''));

if ($number === '') {
    header('Location: ' . $redirect . '&send_error=' . rawurlencode('Este contato não tem WhatsApp válido.'));
    exit;
}

$providerLabel = crm_whatsapp_provider_label();
$result = crm_whatsapp_send_text($number, $message, false);

if (($result['ok'] ?? false) === true) {
    crm_append_lead_note(
        $leadId,
        'Mensagem enviada via ' . $providerLabel . ' em ' . date('d/m/Y H:i') . ":\n" . $message
    );
    crm_update_whatsapp_status($leadId, 'enviado');
    header('Location: ' . $redirect . '&sent=1');
    exit;
}

$error = 'Falha ao enviar via ' . $providerLabel . ': ' . (string) ($result['error'] ?? 'Erro desconhecido.');
crm_append_lead_note(
    $leadId,
    'Falha ao enviar via ' . $providerLabel . ' em ' . date('d/m/Y H:i') . ":\n" . $error
);

header('Location: ' . $redirect . '&send_error=' . rawurlencode($error));
exit;
