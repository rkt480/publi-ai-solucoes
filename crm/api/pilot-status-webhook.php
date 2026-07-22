<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/storage.php';
require_once dirname(__DIR__) . '/lib/pilot-status.php';
require_once dirname(__DIR__) . '/lib/whatsapp.php';
require_once dirname(__DIR__) . '/lib/email.php';
require_once dirname(__DIR__) . '/lib/meta-capi.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    echo json_encode([
        'ok' => true,
        'endpoint' => 'Pilot Status webhook',
        'method_expected' => 'POST',
        'recommended_subscription' => '*',
        'events' => [
            'message.received',
            'message.reply',
            'message.sent',
            'message.delivered',
            'message.read',
            'message.failed',
        ],
        'note' => 'Abra no navegador apenas para teste. A Pilot Status precisa enviar eventos por POST para esta URL.',
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Método não permitido.']);
    exit;
}

$body = file_get_contents('php://input') ?: '';
$payload = json_decode($body !== '' ? $body : '{}', true);

if (!is_array($payload)) {
    pilot_status_log('Webhook Pilot Status recebeu JSON inválido.', [
        'body_prefix' => substr($body, 0, 500),
    ]);
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'JSON inválido.']);
    exit;
}

pilot_status_log('Webhook Pilot Status recebido.', [
    'event' => (string) ($payload['event'] ?? $payload['type'] ?? ''),
    'idempotency_key' => (string) ($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''),
    'signature_present' => trim((string) ($_SERVER['HTTP_X_PILOT_STATUS_SIGNATURE'] ?? '')) !== '',
]);

if (!pilot_status_validate_webhook($body, $payload)) {
    pilot_status_log('Webhook Pilot Status rejeitado por assinatura/token.', [
        'event' => (string) ($payload['event'] ?? $payload['type'] ?? ''),
    ]);
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Webhook não autorizado.']);
    exit;
}

$incomingMessages = pilot_status_extract_incoming_messages($payload);
$statuses = pilot_status_extract_statuses($payload);

pilot_status_log('Webhook Pilot Status extraído.', [
    'event' => (string) ($payload['event'] ?? $payload['type'] ?? ''),
    'incoming_count' => count($incomingMessages),
    'status_count' => count($statuses),
]);

if ($statuses !== []) {
    foreach ($statuses as $status) {
        pilot_status_log('Status de mensagem recebido pela Pilot Status.', ['status' => $status]);
        pilot_status_update_lead_from_status($status);
    }
}

if ($incomingMessages === []) {
    echo json_encode([
        'ok' => true,
        'skipped' => true,
        'reason' => 'Nenhuma mensagem recebida no payload.',
        'statuses' => $statuses,
    ]);
    exit;
}

$results = [];

foreach ($incomingMessages as $incoming) {
    if (($incoming['is_group'] ?? false) === true) {
        $results[] = [
            'ok' => true,
            'skipped' => true,
            'reason' => 'Mensagem de grupo ignorada.',
            'message_id' => (string) ($incoming['id'] ?? ''),
        ];
        continue;
    }

    $whatsapp = (string) ($incoming['number'] ?? '');
    $message = trim((string) ($incoming['text'] ?? ''));
    $name = trim((string) ($incoming['name'] ?? ''));
    $ownNumber = crm_whatsapp_number();

    if ($whatsapp === '') {
        pilot_status_log('Número do contato não encontrado.', [
            'incoming' => $incoming,
            'payload' => $payload,
        ]);

        $results[] = [
            'ok' => false,
            'error' => 'Número do contato não encontrado no payload.',
        ];
        continue;
    }

    if ($ownNumber !== '' && crm_normalize_whatsapp_number($whatsapp) === $ownNumber) {
        pilot_status_log('Mensagem Pilot Status ignorada por ser do próprio número conectado.', [
            'incoming' => $incoming,
            'own_number' => $ownNumber,
        ]);

        $results[] = [
            'ok' => true,
            'skipped' => true,
            'reason' => 'Mensagem do próprio número conectado ignorada.',
            'message_id' => (string) ($incoming['id'] ?? ''),
        ];
        continue;
    }

    if ($name === '') {
        $name = 'Contato WhatsApp ' . substr($whatsapp, -4);
    }

    $leadPayload = [
        'name' => $name,
        'whatsapp' => $whatsapp,
        'company' => 'Não informado',
        'segment' => 'WhatsApp',
        'advertises' => 'whatsapp',
        'message' => $message !== '' ? $message : 'Mensagem recebida pela Pilot Status.',
        'page' => 'Pilot Status',
        'utm_source' => 'pilot_status',
        'utm_medium' => 'whatsapp',
        'utm_campaign' => 'mensagem_recebida',
        'utm_content' => (string) ($incoming['to'] ?? ''),
        'landing_path' => 'crm/api/pilot-status-webhook.php',
    ];

    try {
        $leadResult = crm_create_lead_once($leadPayload);
        $lead = $leadResult['lead'];

        if (($leadResult['created'] ?? false) === false && $message !== '') {
            crm_append_lead_note(
                (string) $lead['id'],
                'Mensagem recebida pela Pilot Status em ' . date('d/m/Y H:i') . ":\n" . $message
            );
        }

        pilot_status_log('Mensagem Pilot Status processada no CRM.', [
            'lead_id' => (string) $lead['id'],
            'created' => (bool) ($leadResult['created'] ?? false),
            'whatsapp' => $whatsapp,
            'message_id' => (string) ($incoming['id'] ?? ''),
        ]);
    } catch (Throwable $error) {
        pilot_status_log('Erro ao processar mensagem recebida.', [
            'incoming' => $incoming,
            'error' => $error->getMessage(),
        ]);

        $results[] = [
            'ok' => false,
            'whatsapp' => $whatsapp,
            'error' => 'Não foi possível processar a mensagem recebida.',
        ];
        continue;
    }

    $metaResult = ['ok' => true, 'skipped' => true, 'reason' => 'Lead já existe no CRM.'];
    $whatsappResult = ['ok' => true, 'skipped' => true, 'reason' => 'Notificação interna não repetida.'];
    $emailResult = ['ok' => true, 'skipped' => true, 'reason' => 'Notificação por e-mail não repetida.'];

    if (($leadResult['created'] ?? false) === true) {
        try {
            $metaResult = meta_capi_send_lead_created($lead, $leadPayload);
        } catch (Throwable $error) {
            pilot_status_log('Erro Meta CAPI webhook Pilot Status Lead.', [
                'lead_id' => (string) $lead['id'],
                'error' => $error->getMessage(),
            ]);
            $metaResult = ['ok' => false, 'error' => 'Meta CAPI falhou.'];
        }

        try {
            $whatsappResult = crm_whatsapp_send_lead_notification($lead);
        } catch (Throwable $error) {
            crm_update_whatsapp_status((string) $lead['id'], 'falhou', 'Erro ao enviar WhatsApp: ' . $error->getMessage());
            pilot_status_log('Erro notificação WhatsApp webhook Lead.', [
                'lead_id' => (string) $lead['id'],
                'error' => $error->getMessage(),
            ]);
            $whatsappResult = ['ok' => false, 'error' => 'Notificação interna falhou.'];
        }

        try {
            $emailResult = crm_send_lead_email_notification($lead);

            if (($emailResult['ok'] ?? false) !== true && ($emailResult['skipped'] ?? false) !== true) {
                pilot_status_log('Erro e-mail webhook Pilot Status Lead.', [
                    'lead_id' => (string) $lead['id'],
                    'error' => (string) ($emailResult['error'] ?? 'Erro desconhecido.'),
                ]);
            }
        } catch (Throwable $error) {
            pilot_status_log('Erro e-mail webhook Pilot Status Lead.', [
                'lead_id' => (string) $lead['id'],
                'error' => $error->getMessage(),
            ]);
            $emailResult = ['ok' => false, 'error' => 'Notificação por e-mail falhou.'];
        }
    }

    $results[] = [
        'ok' => true,
        'lead_id' => $lead['id'],
        'created' => (bool) ($leadResult['created'] ?? false),
        'message_id' => (string) ($incoming['id'] ?? ''),
        'whatsapp' => $whatsappResult,
        'email' => $emailResult,
        'meta' => $metaResult,
    ];
}

http_response_code(200);
echo json_encode([
    'ok' => true,
    'processed' => count($results),
    'statuses' => $statuses,
    'results' => $results,
]);
