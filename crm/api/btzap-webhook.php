<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/storage.php';
require_once dirname(__DIR__) . '/lib/btzap.php';
require_once dirname(__DIR__) . '/lib/whatsapp.php';
require_once dirname(__DIR__) . '/lib/email.php';
require_once dirname(__DIR__) . '/lib/meta-capi.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método não permitido.']);
    exit;
}

$payload = json_decode(file_get_contents('php://input') ?: '{}', true);

if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'JSON inválido.']);
    exit;
}

if (!btzap_validate_incoming_webhook($payload)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Webhook não autorizado.']);
    exit;
}

$incoming = btzap_extract_incoming_message($payload);

function btzap_webhook_log(string $message, array $context = []): void
{
    $dir = dirname(__DIR__) . '/data';

    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $line = json_encode([
        'at' => date('Y-m-d H:i:s'),
        'message' => $message,
        'context' => $context,
    ], JSON_UNESCAPED_UNICODE);

    if ($line !== false) {
        @file_put_contents($dir . '/btzap-webhook.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
}

if (($incoming['from_me'] ?? false) === true) {
    echo json_encode(['ok' => true, 'skipped' => true, 'reason' => 'Mensagem enviada pelo próprio número.']);
    exit;
}

if (($incoming['is_group'] ?? false) === true) {
    echo json_encode(['ok' => true, 'skipped' => true, 'reason' => 'Mensagem de grupo ignorada.']);
    exit;
}

$whatsapp = (string) ($incoming['number'] ?? '');

if ($whatsapp === '') {
    btzap_webhook_log('Número do contato não encontrado.', [
        'incoming' => $incoming,
        'payload' => $payload,
    ]);

    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'Número do contato não encontrado no payload.']);
    exit;
}

$message = trim((string) ($incoming['text'] ?? ''));
$name = trim((string) ($incoming['name'] ?? ''));

if ($name === '') {
    $name = 'Contato WhatsApp ' . substr($whatsapp, -4);
}

$leadPayload = [
    'name' => $name,
    'whatsapp' => $whatsapp,
    'company' => 'Não informado',
    'segment' => 'WhatsApp',
    'advertises' => 'whatsapp',
    'message' => $message !== '' ? $message : 'Mensagem recebida pelo BTZap.',
    'page' => 'BTZap',
    'utm_source' => 'btzap',
    'utm_medium' => 'whatsapp',
    'utm_campaign' => 'mensagem_recebida',
    'landing_path' => 'crm/api/btzap-webhook.php',
];

try {
    $leadResult = crm_create_lead_once($leadPayload);
    $lead = $leadResult['lead'];

    if (($leadResult['created'] ?? false) === false && $message !== '') {
        crm_append_lead_note(
            (string) $lead['id'],
            'Mensagem recebida pelo BTZap em ' . date('d/m/Y H:i') . ":\n" . $message
        );
    }
} catch (Throwable $error) {
    error_log('Erro webhook BTZap CRM: ' . $error->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Não foi possível processar a mensagem recebida.']);
    exit;
}

$metaResult = ['ok' => true, 'skipped' => true, 'reason' => 'Lead já existe no CRM.'];
$whatsappResult = ['ok' => true, 'skipped' => true, 'reason' => 'Notificação interna não repetida.'];
$emailResult = ['ok' => true, 'skipped' => true, 'reason' => 'Notificação por e-mail não repetida.'];

if (($leadResult['created'] ?? false) === true) {
    try {
        $metaResult = meta_capi_send_lead_created($lead, $leadPayload);
    } catch (Throwable $error) {
        error_log('Erro Meta CAPI webhook BTZap Lead ' . (string) $lead['id'] . ': ' . $error->getMessage());
        $metaResult = ['ok' => false, 'error' => 'Meta CAPI falhou.'];
    }

    try {
        $whatsappResult = crm_whatsapp_send_lead_notification($lead);
    } catch (Throwable $error) {
        crm_update_whatsapp_status((string) $lead['id'], 'falhou', 'Erro ao enviar WhatsApp: ' . $error->getMessage());
        error_log('Erro notificação WhatsApp webhook Lead ' . (string) $lead['id'] . ': ' . $error->getMessage());
        $whatsappResult = ['ok' => false, 'error' => 'Notificação interna falhou.'];
    }

    try {
        $emailResult = crm_send_lead_email_notification($lead);

        if (($emailResult['ok'] ?? false) !== true && ($emailResult['skipped'] ?? false) !== true) {
            error_log('Erro e-mail webhook BTZap Lead ' . (string) $lead['id'] . ': ' . (string) ($emailResult['error'] ?? 'Erro desconhecido.'));
        }
    } catch (Throwable $error) {
        error_log('Erro e-mail webhook BTZap Lead ' . (string) $lead['id'] . ': ' . $error->getMessage());
        $emailResult = ['ok' => false, 'error' => 'Notificação por e-mail falhou.'];
    }
}

http_response_code(($leadResult['created'] ?? false) === true ? 201 : 200);
echo json_encode([
    'ok' => true,
    'lead_id' => $lead['id'],
    'created' => (bool) ($leadResult['created'] ?? false),
    'whatsapp' => $whatsappResult,
    'email' => $emailResult,
    'meta' => $metaResult,
]);
