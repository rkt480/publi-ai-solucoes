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
$messageMode = trim((string) ($_POST['message_mode'] ?? 'text'));
$templateId = trim((string) ($_POST['template_id'] ?? ''));
$templateLanguage = trim((string) ($_POST['template_language'] ?? 'pt_BR'));
$templateVariablesJson = trim((string) ($_POST['template_variables'] ?? '{}'));
$providerFilter = trim((string) ($_POST['provider_filter'] ?? 'all'));
$requestedSendProvider = trim((string) ($_POST['send_provider'] ?? ''));

if (!in_array($providerFilter, ['all', 'meta_cloud', 'btzap', 'pilot_status'], true)) {
    $providerFilter = 'all';
}

if (!in_array($requestedSendProvider, ['meta_cloud', 'btzap', 'pilot_status'], true)) {
    $requestedSendProvider = '';
}

$redirect = 'whatsapp.php?provider=' . rawurlencode($providerFilter);

if ($leadId !== '') {
    $redirect .= '&lead=' . rawurlencode($leadId);
}

if ($requestedSendProvider !== '') {
    $redirect .= '&send_provider=' . rawurlencode($requestedSendProvider);
}

if (!in_array($messageMode, ['text', 'template'], true)) {
    $messageMode = 'text';
}

if ($messageMode === 'text' && $message === '') {
    header('Location: ' . $redirect . '&send_error=' . rawurlencode('Digite uma mensagem antes de enviar.'));
    exit;
}

if ($messageMode === 'template' && $templateId === '') {
    header('Location: ' . $redirect . '&send_error=' . rawurlencode('Selecione um template antes de enviar.'));
    exit;
}

$lead = crm_find_lead($leadId);

if ($lead === null) {
    header('Location: whatsapp.php?send_error=' . rawurlencode('Contato não encontrado.'));
    exit;
}

$number = crm_normalize_lead_whatsapp((string) ($lead['whatsapp'] ?? ''));
$sendProvider = crm_whatsapp_send_provider_for_lead($lead, $requestedSendProvider !== '' ? $requestedSendProvider : null);

if ($requestedSendProvider === '') {
    $redirect .= '&send_provider=' . rawurlencode($sendProvider);
}

if ($number === '') {
    header('Location: ' . $redirect . '&send_error=' . rawurlencode('Este contato não tem WhatsApp válido.'));
    exit;
}

$providerLabel = crm_whatsapp_provider_label($sendProvider);
$variables = [];

if ($messageMode === 'template' && $templateVariablesJson !== '') {
    $decodedVariables = json_decode($templateVariablesJson, true);

    if (!is_array($decodedVariables)) {
        header('Location: ' . $redirect . '&send_error=' . rawurlencode('As variáveis do template precisam estar em JSON válido.'));
        exit;
    }

    foreach ($decodedVariables as $key => $value) {
        if (is_scalar($value)) {
            $variables[(string) $key] = (string) $value;
        }
    }
}

$result = $messageMode === 'template'
    ? crm_whatsapp_send_template_via($sendProvider, $number, $templateId, $templateLanguage, $variables)
    : crm_whatsapp_send_text_via($sendProvider, $number, $message, false);

if (($result['ok'] ?? false) === true) {
    $historyText = $message;
    $response = $result['response'] ?? [];
    $providerStatus = '';

    if ($messageMode === 'template') {
        $historyText = 'Template: ' . $templateId;

        if ($variables !== []) {
            $historyText .= "\nVariáveis: " . json_encode($variables, JSON_UNESCAPED_UNICODE);
        }
    }

    if (is_array($response)) {
        $providerStatus = (string) ($response['status'] ?? '');

        if (($response['id'] ?? '') !== '') {
            $historyText .= "\nPilot ID: " . (string) $response['id'];
        }

        if (($response['correlationId'] ?? '') !== '') {
            $historyText .= "\nCorrelação: " . (string) $response['correlationId'];
        }

        if ($providerStatus !== '') {
            $historyText .= "\nStatus inicial: " . $providerStatus;
        }

        if (($response['sourceNumber'] ?? '') !== '') {
            $historyText .= "\nNúmero de origem: " . (string) $response['sourceNumber'];
        }
    }

    crm_append_lead_note(
        $leadId,
        'Mensagem enviada via ' . $providerLabel . ' em ' . date('d/m/Y H:i') . ":\n" . $historyText
    );
    crm_update_whatsapp_status($leadId, strtoupper($providerStatus) === 'QUEUED' ? 'enfileirado' : 'enviado');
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
