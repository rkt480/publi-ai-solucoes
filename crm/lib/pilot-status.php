<?php

declare(strict_types=1);

require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/settings.php';
require_once __DIR__ . '/lead-notification.php';

function pilot_status_settings(): array
{
    return crm_pilot_status_settings();
}

function pilot_status_is_configured(): bool
{
    $settings = pilot_status_settings();

    return $settings['base_url'] !== '' && $settings['api_key'] !== '';
}

function pilot_status_log(string $message, array $context = []): void
{
    $dir = dirname(__DIR__) . '/data';

    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }

    $line = '[' . date('Y-m-d H:i:s') . '] ' . $message;

    if ($context !== []) {
        $line .= ' ' . json_encode($context, JSON_UNESCAPED_UNICODE);
    }

    @file_put_contents($dir . '/pilot-status.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
}

function pilot_status_api_url(string $endpoint): string
{
    $settings = pilot_status_settings();
    $baseUrl = rtrim((string) ($settings['base_url'] ?? 'https://pilotstatus.com.br'), '/');
    $endpoint = '/' . ltrim($endpoint, '/');

    if ((str_ends_with($baseUrl, '/v1') || str_ends_with($baseUrl, '/api/v1')) && str_starts_with($endpoint, '/v1/')) {
        $endpoint = substr($endpoint, 3);
    }

    return $baseUrl . $endpoint;
}

function pilot_status_request(string $endpoint, array $payload, int $timeout = 20): array
{
    return pilot_status_json_request('POST', $endpoint, $payload, $timeout);
}

function pilot_status_json_request(string $method, string $endpoint, array $payload, int $timeout = 20): array
{
    $settings = pilot_status_settings();
    $apiKey = trim((string) $settings['api_key']);

    if ($apiKey === '') {
        return ['ok' => false, 'error' => 'API key da Pilot Status não configurada.'];
    }

    $ch = curl_init(pilot_status_api_url($endpoint));

    if ($ch === false) {
        return ['ok' => false, 'error' => 'Não foi possível iniciar o cURL da Pilot Status.'];
    }

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => strtoupper($method),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'Content-Type: application/json',
            'x-api-key: ' . $apiKey,
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT => $timeout,
    ]);

    $body = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($body === false || $curlError !== '') {
        return ['ok' => false, 'error' => $curlError ?: 'Erro desconhecido no cURL da Pilot Status.'];
    }

    $decoded = json_decode((string) $body, true);

    if ($httpCode < 200 || $httpCode >= 300) {
        pilot_status_log('Pilot Status erro HTTP.', [
            'endpoint' => $endpoint,
            'http_code' => $httpCode,
            'response' => is_array($decoded) ? $decoded : $body,
        ]);

        return ['ok' => false, 'error' => 'Pilot Status HTTP ' . $httpCode . ': ' . $body, 'response' => $decoded];
    }

    return ['ok' => true, 'response' => is_array($decoded) ? $decoded : $body];
}

function pilot_status_get_request(string $endpoint, array $query = [], int $timeout = 20): array
{
    $settings = pilot_status_settings();
    $apiKey = trim((string) $settings['api_key']);

    if ($apiKey === '') {
        return ['ok' => false, 'error' => 'API key da Pilot Status não configurada.'];
    }

    $url = pilot_status_api_url($endpoint);

    if ($query !== []) {
        $url .= '?' . http_build_query($query);
    }

    $ch = curl_init($url);

    if ($ch === false) {
        return ['ok' => false, 'error' => 'Não foi possível iniciar o cURL da Pilot Status.'];
    }

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Accept: application/json',
            'x-api-key: ' . $apiKey,
        ],
        CURLOPT_TIMEOUT => $timeout,
    ]);

    $body = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($body === false || $curlError !== '') {
        return ['ok' => false, 'error' => $curlError ?: 'Erro desconhecido no cURL da Pilot Status.'];
    }

    $decoded = json_decode((string) $body, true);

    if ($httpCode < 200 || $httpCode >= 300) {
        pilot_status_log('Pilot Status erro HTTP GET.', [
            'endpoint' => $endpoint,
            'http_code' => $httpCode,
            'response' => is_array($decoded) ? $decoded : $body,
        ]);

        return ['ok' => false, 'error' => 'Pilot Status HTTP ' . $httpCode . ': ' . $body, 'response' => $decoded];
    }

    return ['ok' => true, 'response' => is_array($decoded) ? $decoded : $body];
}

function pilot_status_template_name(string $name): string
{
    $normalized = strtolower(trim($name));
    $normalized = preg_replace('/\s+/', '_', $normalized) ?? '';
    $normalized = preg_replace('/[^a-z0-9_]+/', '', $normalized) ?? '';
    $normalized = preg_replace('/_+/', '_', $normalized) ?? '';

    return trim($normalized, '_');
}

function pilot_status_list_templates(): array
{
    if (!pilot_status_is_configured()) {
        return ['ok' => false, 'error' => 'Pilot Status ainda não configurada.'];
    }

    return pilot_status_get_request('/v1/templates', [], 30);
}

function pilot_status_create_webhook(string $url, array $events = []): array
{
    if (!pilot_status_is_configured()) {
        return ['ok' => false, 'error' => 'Pilot Status ainda não configurada.'];
    }

    $url = trim($url);

    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return ['ok' => false, 'error' => 'URL do webhook inválida.'];
    }

    if ($events === []) {
        $events = pilot_status_default_webhook_events();
    }

    return pilot_status_request('/v1/webhooks', [
        'url' => $url,
        'name' => 'Publi CRM',
        'events' => array_values($events),
    ], 30);
}

function pilot_status_list_webhooks(): array
{
    if (!pilot_status_is_configured()) {
        return ['ok' => false, 'error' => 'Pilot Status ainda não configurada.'];
    }

    return pilot_status_get_request('/v1/webhooks', [], 30);
}

function pilot_status_update_webhook(string $webhookId, string $url, array $events = []): array
{
    $webhookId = trim($webhookId);
    $url = trim($url);

    if (!pilot_status_is_configured()) {
        return ['ok' => false, 'error' => 'Pilot Status ainda não configurada.'];
    }

    if ($webhookId === '') {
        return ['ok' => false, 'error' => 'ID do webhook inválido.'];
    }

    if (filter_var($url, FILTER_VALIDATE_URL) === false) {
        return ['ok' => false, 'error' => 'URL do webhook inválida.'];
    }

    if ($events === []) {
        $events = pilot_status_default_webhook_events();
    }

    return pilot_status_json_request('PATCH', '/v1/webhooks/' . rawurlencode($webhookId), [
        'name' => 'Publi CRM',
        'url' => $url,
        'active' => true,
        'events' => array_values($events),
    ], 30);
}

function pilot_status_default_webhook_events(): array
{
    return ['*'];
}

function pilot_status_ensure_webhook(string $url): array
{
    $events = pilot_status_default_webhook_events();
    $listResult = pilot_status_list_webhooks();

    if (($listResult['ok'] ?? false) !== true) {
        return $listResult;
    }

    $response = $listResult['response'] ?? [];
    $webhooks = is_array($response)
        ? (array_is_list($response) ? $response : (is_array($response['data'] ?? null) ? $response['data'] : []))
        : [];
    $matched = [];

    foreach ($webhooks as $webhook) {
        if (!is_array($webhook)) {
            continue;
        }

        if (rtrim((string) ($webhook['url'] ?? ''), '/') === rtrim($url, '/')) {
            $matched[] = $webhook;
        }
    }

    if ($matched === []) {
        return pilot_status_create_webhook($url, $events);
    }

    $results = [];

    foreach ($matched as $webhook) {
        $webhookId = (string) ($webhook['id'] ?? '');
        $updateResult = pilot_status_update_webhook($webhookId, $url, $events);

        if (($updateResult['ok'] ?? false) !== true) {
            return $updateResult;
        }

        $results[] = $updateResult['response'] ?? [];
    }

    return ['ok' => true, 'response' => ['updated' => $results]];
}

function pilot_status_webhook_logs(string $webhookId): array
{
    $webhookId = trim($webhookId);

    if (!pilot_status_is_configured()) {
        return ['ok' => false, 'error' => 'Pilot Status ainda não configurada.'];
    }

    if ($webhookId === '') {
        return ['ok' => false, 'error' => 'ID do webhook inválido.'];
    }

    return pilot_status_get_request('/v1/webhooks/' . rawurlencode($webhookId) . '/logs', [
        'limit' => 10,
    ], 30);
}

function pilot_status_create_template(string $name, string $category, string $language, string $body, array $examples = []): array
{
    $normalizedName = pilot_status_template_name($name);
    $normalizedCategory = strtoupper(trim($category));
    $normalizedLanguage = trim($language);
    $normalizedBody = trim($body);
    $allowedCategories = ['MARKETING', 'UTILITY', 'OTP'];

    if (!pilot_status_is_configured()) {
        return ['ok' => false, 'error' => 'Pilot Status ainda não configurada.'];
    }

    if ($normalizedName === '' || strlen($normalizedName) > 512) {
        return ['ok' => false, 'error' => 'Informe um nome de modelo com letras, números ou sublinhado.'];
    }

    if (!in_array($normalizedCategory, $allowedCategories, true)) {
        return ['ok' => false, 'error' => 'Categoria de modelo inválida.'];
    }

    if (!preg_match('/^[a-z]{2}_[A-Z]{2}$/', $normalizedLanguage)) {
        return ['ok' => false, 'error' => 'Idioma inválido. Use formatos como pt_BR, en_US ou es_ES.'];
    }

    if ($normalizedBody === '' || strlen($normalizedBody) > 1024) {
        return ['ok' => false, 'error' => 'Informe o texto do modelo com até 1024 caracteres.'];
    }

    $payload = [
        'name' => $normalizedName,
        'category' => $normalizedCategory,
        'language' => $normalizedLanguage,
        'body' => [
            'body' => [
                'text' => $normalizedBody,
            ],
        ],
    ];

    if ($examples !== []) {
        $payload['examples'] = $examples;
    }

    return pilot_status_request('/v1/templates', $payload, 30);
}

function pilot_status_service_window(string $number): array
{
    if (!pilot_status_is_configured()) {
        return ['ok' => false, 'error' => 'Pilot Status ainda não configurada.'];
    }

    $to = crm_normalize_whatsapp_number($number);

    if ($to === '') {
        return ['ok' => false, 'error' => 'WhatsApp inválido.'];
    }

    return pilot_status_get_request('/v1/service-window', [
        'destinationNumber' => $to,
    ], 20);
}

function pilot_status_send_text(string $number, string $text): array
{
    $to = crm_normalize_whatsapp_number($number);

    if ($to === '') {
        return ['ok' => false, 'error' => 'WhatsApp inválido.'];
    }

    return pilot_status_request('/v1/messages/send', [
        'destinationNumber' => $to,
        'text' => $text,
    ]);
}

function pilot_status_send_template(string $number, string $templateId, array $variables = []): array
{
    $to = crm_normalize_whatsapp_number($number);
    $templateId = trim($templateId);

    if ($to === '') {
        return ['ok' => false, 'error' => 'WhatsApp inválido.'];
    }

    if ($templateId === '') {
        return ['ok' => false, 'error' => 'Selecione um template.'];
    }

    return pilot_status_request('/v1/messages/send', [
        'destinationNumber' => $to,
        'templateId' => $templateId,
        'variables' => $variables,
    ]);
}

function pilot_status_render_internal_notification(array $lead): string
{
    $settings = pilot_status_settings();
    return crm_render_lead_notification($lead, (string) ($settings['internal_notification_message'] ?? ''));
}

function pilot_status_render_custom_message(string $message, array $lead): string
{
    $replacements = [
        '{{name}}' => (string) ($lead['name'] ?? ''),
        '{{company}}' => (string) ($lead['company'] ?? ''),
        '{{segment}}' => (string) ($lead['segment'] ?? ''),
    ];

    return strtr($message, $replacements);
}

function pilot_status_send_lead_notification(array $lead): array
{
    if (!pilot_status_is_configured()) {
        crm_update_whatsapp_status((string) $lead['id'], 'nao_configurado', 'Pilot Status ainda não configurada.');
        return ['ok' => false, 'error' => 'Pilot Status ainda não configurada.'];
    }

    $number = crm_whatsapp_number();

    if ($number === '') {
        crm_update_whatsapp_status((string) $lead['id'], 'notifica_sem_numero', 'Número interno do WhatsApp não configurado.');
        return ['ok' => false, 'error' => 'Número interno do WhatsApp não configurado.'];
    }

    $sourceNumber = crm_normalize_whatsapp_number((string) ($lead['utm_content'] ?? ''));

    if ($sourceNumber !== '' && $number === $sourceNumber) {
        return ['ok' => true, 'skipped' => true, 'reason' => 'Notificação interna ignorada para evitar envio do número conectado para ele mesmo.'];
    }

    $result = pilot_status_send_text($number, pilot_status_render_internal_notification($lead));

    if (($result['ok'] ?? false) === true) {
        crm_update_whatsapp_status((string) $lead['id'], 'notifica_enviada');
        return $result;
    }

    crm_update_whatsapp_status((string) $lead['id'], 'notifica_falhou', (string) ($result['error'] ?? 'Falha ao enviar.'));
    return $result;
}

function pilot_status_send_followup(array $queueItem): array
{
    if (!pilot_status_is_configured()) {
        return ['ok' => false, 'error' => 'Pilot Status ainda não configurada.'];
    }

    $number = crm_normalize_whatsapp_number((string) ($queueItem['whatsapp'] ?? ''));

    if ($number === '') {
        return ['ok' => false, 'error' => 'WhatsApp inválido.'];
    }

    return pilot_status_send_text($number, pilot_status_render_custom_message((string) $queueItem['message'], $queueItem));
}

function pilot_status_message_history(DateTimeInterface $startDate, ?DateTimeInterface $endDate = null, int $pageSize = 50): array
{
    if (!pilot_status_is_configured()) {
        return ['ok' => false, 'error' => 'Pilot Status ainda não configurada.'];
    }

    $query = [
        'startDate' => $startDate->format(DateTimeInterface::ATOM),
        'page' => 1,
        'pageSize' => max(1, min(100, $pageSize)),
    ];

    if ($endDate instanceof DateTimeInterface) {
        $query['endDate'] = $endDate->format(DateTimeInterface::ATOM);
    }

    return pilot_status_get_request('/v1/messages/history', $query, 30);
}

function pilot_status_unread_messages(int $pageSize = 50): array
{
    if (!pilot_status_is_configured()) {
        return ['ok' => false, 'error' => 'Pilot Status ainda não configurada.'];
    }

    return pilot_status_get_request('/v1/messages/unread', [
        'page' => 1,
        'pageSize' => max(1, min(100, $pageSize)),
    ], 30);
}

function pilot_status_response_messages(mixed $response): array
{
    if (!is_array($response)) {
        return [];
    }

    if (is_array($response['messages'] ?? null)) {
        return $response['messages'];
    }

    if (is_array($response['data']['messages'] ?? null)) {
        return $response['data']['messages'];
    }

    if (array_is_list($response)) {
        return $response;
    }

    return [];
}

function pilot_status_history_item_to_incoming(array $item): array
{
    $direction = strtoupper(trim((string) ($item['direction'] ?? '')));

    if ($direction !== '' && $direction !== 'INBOUND') {
        return [];
    }

    $number = crm_normalize_whatsapp_number((string) (
        $item['participantPhone']
        ?? $item['from']
        ?? $item['contactPhone']
        ?? $item['phone']
        ?? ''
    ));

    if ($number === '') {
        return [];
    }

    $text = trim((string) (
        $item['text']
        ?? $item['content']
        ?? $item['mediaCaption']
        ?? ''
    ));
    $media = is_array($item['media'] ?? null) ? $item['media'] : [];

    if ($text === '' && $media !== []) {
        $mediaType = trim((string) ($media['mimeType'] ?? $item['messageType'] ?? $item['type'] ?? 'mídia'));
        $mediaUrl = trim((string) ($media['url'] ?? ''));
        $text = 'Mídia recebida pela Pilot Status' . ($mediaType !== '' ? ' (' . $mediaType . ')' : '') . ($mediaUrl !== '' ? "\n" . $mediaUrl : '');
    }

    if ($text === '') {
        $text = 'Mensagem recebida pela Pilot Status.';
    }

    return [
        'id' => trim((string) ($item['id'] ?? '')),
        'message_id' => trim((string) ($item['externalMessageId'] ?? $item['messageId'] ?? '')),
        'conversation_id' => trim((string) ($item['conversationId'] ?? '')),
        'number' => $number,
        'name' => trim((string) ($item['participantName'] ?? $item['fromName'] ?? '')),
        'text' => $text,
        'type' => trim((string) ($item['messageType'] ?? $item['type'] ?? '')),
        'created_at' => trim((string) ($item['providerTimestamp'] ?? $item['createdAt'] ?? '')),
        'redacted' => !empty($item['redacted']),
    ];
}

function pilot_status_sync_reference_note(array $incoming): string
{
    $lines = ['Referência Pilot Status'];

    if (($incoming['id'] ?? '') !== '') {
        $lines[] = 'Pilot ID: ' . (string) $incoming['id'];
    }

    if (($incoming['message_id'] ?? '') !== '') {
        $lines[] = 'Message ID: ' . (string) $incoming['message_id'];
    }

    if (($incoming['conversation_id'] ?? '') !== '') {
        $lines[] = 'Conversation ID: ' . (string) $incoming['conversation_id'];
    }

    return implode("\n", $lines);
}

function pilot_status_lead_has_message_reference(array $lead, array $incoming): bool
{
    $haystack = implode("\n", [
        (string) ($lead['message'] ?? ''),
        (string) ($lead['notes'] ?? ''),
    ]);

    foreach ([
        (string) ($incoming['id'] ?? ''),
        (string) ($incoming['message_id'] ?? ''),
        (string) ($incoming['conversation_id'] ?? ''),
    ] as $needle) {
        $needle = trim($needle);

        if ($needle !== '' && str_contains($haystack, $needle)) {
            return true;
        }
    }

    return false;
}

function pilot_status_sync_recent_inbound_messages(string $number = '', int $hours = 48): array
{
    $normalizedNumber = crm_normalize_whatsapp_number($number);
    $ownNumber = crm_whatsapp_number();
    $startDate = new DateTimeImmutable('-' . max(1, $hours) . ' hours');
    $historyResult = pilot_status_message_history($startDate, null, 100);
    $unreadResult = pilot_status_unread_messages(100);
    $historyOk = ($historyResult['ok'] ?? false) === true;
    $unreadOk = ($unreadResult['ok'] ?? false) === true;

    if (!$historyOk && !$unreadOk) {
        $historyError = (string) ($historyResult['error'] ?? 'Histórico indisponível.');
        $unreadError = (string) ($unreadResult['error'] ?? 'Não lidas indisponível.');
        pilot_status_log('Falha ao sincronizar histórico da Pilot Status.', [
            'number' => $normalizedNumber,
            'history_error' => $historyError,
            'unread_error' => $unreadError,
        ]);

        return [
            'ok' => false,
            'error' => $historyError . ' / ' . $unreadError,
            'synced' => 0,
            'skipped' => 0,
            'total' => 0,
            'hours' => max(1, $hours),
        ];
    }

    if (!$historyOk) {
        pilot_status_log('Histórico da Pilot Status indisponível; usando não lidas.', [
            'number' => $normalizedNumber,
            'error' => (string) ($historyResult['error'] ?? 'Erro desconhecido.'),
        ]);
    }

    if (!$unreadOk) {
        pilot_status_log('Mensagens não lidas da Pilot Status indisponíveis; usando histórico.', [
            'number' => $normalizedNumber,
            'error' => (string) ($unreadResult['error'] ?? 'Erro desconhecido.'),
        ]);
    }

    $itemsByKey = [];

    foreach ([
        'history' => $historyOk ? pilot_status_response_messages($historyResult['response'] ?? []) : [],
        'unread' => $unreadOk ? pilot_status_response_messages($unreadResult['response'] ?? []) : [],
    ] as $source => $sourceItems) {
        foreach ($sourceItems as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $key = trim((string) ($item['id'] ?? $item['externalMessageId'] ?? $item['messageId'] ?? ''));

            if ($key === '') {
                $key = $source . ':' . (string) $index;
            }

            $itemsByKey[$key] = $item;
        }
    }

    $items = array_values($itemsByKey);
    $synced = 0;
    $skipped = 0;
    $matchedLeadIds = [];
    $matchedNumbers = [];
    $syncedLeadIds = [];
    $syncedNumbers = [];
    $skipReasons = [
        'invalid' => 0,
        'own_number' => 0,
        'other_number' => 0,
        'duplicate' => 0,
    ];

    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }

        $incoming = pilot_status_history_item_to_incoming($item);

        if ($incoming === []) {
            $skipped++;
            $skipReasons['invalid']++;
            continue;
        }

        if ($ownNumber !== '' && crm_whatsapp_numbers_match((string) $incoming['number'], $ownNumber)) {
            $skipped++;
            $skipReasons['own_number']++;
            continue;
        }

        if ($normalizedNumber !== '' && !crm_whatsapp_numbers_match((string) $incoming['number'], $normalizedNumber)) {
            $skipped++;
            $skipReasons['other_number']++;
            continue;
        }

        $leadPayload = [
            'name' => (string) (($incoming['name'] ?? '') !== '' ? $incoming['name'] : 'Contato WhatsApp ' . substr((string) $incoming['number'], -4)),
            'whatsapp' => (string) $incoming['number'],
            'company' => 'Não informado',
            'segment' => 'WhatsApp',
            'advertises' => 'whatsapp',
            'message' => (string) $incoming['text'],
            'page' => 'Pilot Status',
            'utm_source' => 'pilot_status',
            'utm_medium' => 'whatsapp',
            'utm_campaign' => 'historico_sincronizado',
            'landing_path' => 'crm/lib/pilot-status.php',
        ];
        $leadResult = crm_create_lead_once($leadPayload);
        $lead = $leadResult['lead'];
        $leadId = (string) ($lead['id'] ?? '');

        if ($leadId !== '') {
            $matchedLeadIds[$leadId] = true;
        }

        $matchedNumbers[(string) $incoming['number']] = true;

        if (pilot_status_lead_has_message_reference($lead, $incoming)) {
            $skipped++;
            $skipReasons['duplicate']++;
            continue;
        }

        $receivedAt = strtotime((string) ($incoming['created_at'] ?? ''));
        $receivedLabel = $receivedAt !== false ? date('d/m/Y H:i', $receivedAt) : date('d/m/Y H:i');
        $referenceNote = pilot_status_sync_reference_note($incoming);

        if (($leadResult['created'] ?? false) === true) {
            crm_append_lead_note((string) $lead['id'], $referenceNote);
        } else {
            crm_append_lead_note(
                (string) $lead['id'],
                'Mensagem recebida pela Pilot Status em ' . $receivedLabel . ":\n" . (string) $incoming['text'] . "\n\n" . $referenceNote
            );
        }

        if ($leadId !== '') {
            $syncedLeadIds[$leadId] = true;
        }

        $syncedNumbers[(string) $incoming['number']] = true;
        $synced++;
    }

    $matchedLeadIds = array_keys($matchedLeadIds);
    $matchedNumbers = array_keys($matchedNumbers);
    $syncedLeadIds = array_keys($syncedLeadIds);
    $syncedNumbers = array_keys($syncedNumbers);
    $firstLeadId = (string) ($syncedLeadIds[0] ?? $matchedLeadIds[0] ?? '');

    pilot_status_log('Histórico da Pilot Status sincronizado.', [
        'number' => $normalizedNumber,
        'synced' => $synced,
        'skipped' => $skipped,
        'synced_numbers' => $syncedNumbers,
        'matched_numbers' => $matchedNumbers,
        'skip_reasons' => $skipReasons,
        'total' => count($items),
        'hours' => max(1, $hours),
    ]);

    return [
        'ok' => true,
        'synced' => $synced,
        'skipped' => $skipped,
        'synced_lead_ids' => $syncedLeadIds,
        'synced_numbers' => $syncedNumbers,
        'matched_lead_ids' => $matchedLeadIds,
        'matched_numbers' => $matchedNumbers,
        'first_synced_lead_id' => $firstLeadId,
        'skip_reasons' => $skipReasons,
        'total' => count($items),
        'hours' => max(1, $hours),
    ];
}

function pilot_status_read_path(array $payload, array $path): mixed
{
    $value = $payload;

    foreach ($path as $key) {
        if (!is_array($value) || !array_key_exists($key, $value)) {
            return null;
        }

        $value = $value[$key];
    }

    return $value;
}

function pilot_status_first_payload_value(array $payload, array $paths): string
{
    foreach ($paths as $path) {
        $value = pilot_status_read_path($payload, $path);

        if (is_scalar($value)) {
            $value = trim((string) $value);

            if ($value !== '') {
                return $value;
            }
        }
    }

    return '';
}

function pilot_status_normalize_phone_candidate(string $phone): string
{
    $phone = preg_replace('/@.+$/', '', trim($phone)) ?? '';
    $digits = preg_replace('/\D+/', '', $phone) ?? '';
    $length = strlen($digits);

    if ($length === 10 || $length === 11) {
        return '55' . $digits;
    }

    if (($length === 12 || $length === 13) && str_starts_with($digits, '55')) {
        return $digits;
    }

    return '';
}

function pilot_status_phone_field_score(string $key, string $raw): int
{
    $key = strtolower($key);
    $raw = strtolower($raw);
    $score = 0;

    if (str_contains($raw, '@s.whatsapp.net') || str_contains($raw, '@c.us')) {
        $score += 80;
    }

    foreach (['contactreplyto', 'sender', 'from', 'remotejid', 'number', 'phone', 'whatsapp', 'wa_id', 'waid', 'platform_id'] as $hint) {
        if (str_contains($key, $hint)) {
            $score += 20;
            break;
        }
    }

    if (str_contains($key, 'message') && str_contains($key, 'from')) {
        $score += 60;
    }

    if (str_contains($key, 'contact') || str_contains($key, 'participant')) {
        $score += 35;
    }

    foreach (['destination', 'recipient', 'source', 'connected', 'own', 'metadata', 'display_phone'] as $outgoingHint) {
        if (str_contains($key, $outgoingHint)) {
            $score -= 30;
            break;
        }
    }

    if (in_array($key, ['to', 'tonumber'], true)) {
        $score -= 30;
    }

    return $score;
}

function pilot_status_collect_phone_candidates(mixed $value, string $key = ''): array
{
    $candidates = [];

    if (is_array($value)) {
        foreach ($value as $childKey => $childValue) {
            $childKey = is_scalar($childKey) ? (string) $childKey : '';
            $childPath = $key !== '' && $childKey !== '' ? $key . '.' . $childKey : $childKey;
            array_push($candidates, ...pilot_status_collect_phone_candidates($childValue, $childPath));
        }

        return $candidates;
    }

    if (!is_scalar($value)) {
        return [];
    }

    $raw = trim((string) $value);
    $number = pilot_status_normalize_phone_candidate($raw);

    if ($number === '') {
        return [];
    }

    return [[
        'raw' => $raw,
        'number' => $number,
        'is_group' => str_contains(strtolower($raw), '@g.us'),
        'score' => pilot_status_phone_field_score($key, $raw),
    ]];
}

function pilot_status_find_phone_payload_value(array $payload, string $ownNumber = ''): array
{
    foreach ([
        ['payload', 'contact', 'phone_number'],
        ['payload', 'contact', 'platform_id'],
        ['payload', 'contact', 'waId'],
        ['payload', 'from'],
        ['payload', 'sender'],
        ['payload', 'phone'],
        ['payload', 'whatsapp'],
        ['data', 'contact', 'phone_number'],
        ['data', 'contact', 'platform_id'],
        ['contactReplyTo'],
        ['from'],
        ['sender'],
        ['fromNumber'],
        ['remoteJid'],
        ['number'],
        ['phone'],
        ['whatsapp'],
        ['senderPn'],
        ['cleanedSenderPn'],
        ['contact', 'number'],
        ['contact', 'phone'],
        ['contact', 'waId'],
        ['data', 'contactReplyTo'],
        ['data', 'from'],
        ['data', 'sender'],
        ['data', 'fromNumber'],
        ['data', 'remoteJid'],
        ['data', 'number'],
        ['data', 'phone'],
        ['data', 'senderPn'],
        ['data', 'cleanedSenderPn'],
        ['data', 'contact', 'number'],
        ['message', 'from'],
        ['message', 'sender'],
        ['message', 'fromNumber'],
        ['message', 'remoteJid'],
        ['message', 'contactReplyTo'],
        ['message', 'contact', 'number'],
        ['data', 'message', 'from'],
        ['data', 'message', 'sender'],
        ['data', 'message', 'fromNumber'],
        ['data', 'message', 'remoteJid'],
        ['data', 'message', 'contactReplyTo'],
        ['key', 'remoteJid'],
        ['key', 'senderPn'],
        ['key', 'cleanedSenderPn'],
        ['messages', 'key', 'remoteJid'],
        ['messages', 'key', 'senderPn'],
        ['messages', 'key', 'cleanedSenderPn'],
        ['data', 'key', 'remoteJid'],
        ['data', 'key', 'senderPn'],
        ['data', 'key', 'cleanedSenderPn'],
        ['data', 'messages', 'key', 'remoteJid'],
        ['data', 'messages', 'key', 'senderPn'],
        ['data', 'messages', 'key', 'cleanedSenderPn'],
        ['data', 'message', 'key', 'remoteJid'],
    ] as $path) {
        $value = pilot_status_read_path($payload, $path);

        if (!is_scalar($value)) {
            continue;
        }

        $raw = trim((string) $value);
        $number = pilot_status_normalize_phone_candidate($raw);

        if ($number !== '') {
            if ($ownNumber !== '' && crm_whatsapp_numbers_match($number, $ownNumber)) {
                continue;
            }

            return [
                'raw' => $raw,
                'number' => $number,
                'is_group' => str_contains(strtolower($raw), '@g.us'),
            ];
        }
    }

    $candidates = pilot_status_collect_phone_candidates($payload);

    if ($candidates === []) {
        return ['raw' => '', 'number' => '', 'is_group' => false];
    }

    usort($candidates, static fn(array $a, array $b): int => ($b['score'] <=> $a['score']));

    if ($ownNumber !== '') {
        foreach ($candidates as $candidate) {
            if (!crm_whatsapp_numbers_match((string) $candidate['number'], $ownNumber)) {
                return [
                    'raw' => (string) $candidate['raw'],
                    'number' => (string) $candidate['number'],
                    'is_group' => (bool) $candidate['is_group'],
                ];
            }
        }
    }

    return [
        'raw' => (string) $candidates[0]['raw'],
        'number' => (string) $candidates[0]['number'],
        'is_group' => (bool) $candidates[0]['is_group'],
    ];
}

function pilot_status_payload_is_from_me(array $payload): bool
{
    foreach ([
        ['fromMe'],
        ['from_me'],
        ['isFromMe'],
        ['direction'],
        ['data', 'fromMe'],
        ['data', 'from_me'],
        ['data', 'isFromMe'],
        ['data', 'direction'],
        ['payload', 'fromMe'],
        ['payload', 'from_me'],
        ['payload', 'isFromMe'],
        ['payload', 'direction'],
        ['message', 'fromMe'],
        ['message', 'from_me'],
        ['message', 'isFromMe'],
        ['message', 'direction'],
        ['key', 'fromMe'],
        ['messages', 'key', 'fromMe'],
        ['data', 'key', 'fromMe'],
        ['data', 'messages', 'key', 'fromMe'],
        ['data', 'message', 'key', 'fromMe'],
        ['data', 'message', 'fromMe'],
        ['data', 'message', 'from_me'],
        ['data', 'message', 'isFromMe'],
        ['data', 'message', 'direction'],
    ] as $path) {
        $value = pilot_status_read_path($payload, $path);

        if (is_bool($value)) {
            return $value;
        }

        if (is_scalar($value)) {
            $normalized = strtolower(trim((string) $value));

            if (in_array($normalized, ['1', 'true', 'yes', 'sim', 'outbound', 'outgoing', 'sent'], true)) {
                return true;
            }
        }
    }

    return false;
}

function pilot_status_extract_incoming_message(array $payload): array
{
    $ownNumber = crm_whatsapp_number();
    $phone = pilot_status_find_phone_payload_value($payload, $ownNumber);
    $to = crm_normalize_whatsapp_number(pilot_status_first_payload_value($payload, [
        ['to'],
        ['toNumber'],
        ['destinationNumber'],
        ['recipient'],
        ['sourceNumber'],
        ['data', 'to'],
        ['data', 'toNumber'],
        ['data', 'destinationNumber'],
        ['data', 'recipient'],
        ['data', 'sourceNumber'],
        ['payload', 'to'],
        ['payload', 'toNumber'],
        ['payload', 'destinationNumber'],
        ['payload', 'recipient'],
        ['message', 'to'],
        ['message', 'toNumber'],
        ['message', 'sourceNumber'],
        ['messages', 'to'],
        ['messages', 'toNumber'],
        ['messages', 'sourceNumber'],
        ['data', 'message', 'to'],
        ['data', 'message', 'toNumber'],
        ['data', 'message', 'sourceNumber'],
        ['data', 'messages', 'to'],
        ['data', 'messages', 'toNumber'],
        ['data', 'messages', 'sourceNumber'],
    ]));
    $text = pilot_status_first_payload_value($payload, [
        ['text'],
        ['text', 'body'],
        ['body'],
        ['content'],
        ['content', 'payload'],
        ['messageBody'],
        ['mediaCaption'],
        ['message'],
        ['message', 'text'],
        ['message', 'text', 'body'],
        ['message', 'body'],
        ['message', 'content'],
        ['message', 'content', 'payload'],
        ['message', 'messageBody'],
        ['message', 'mediaCaption'],
        ['message', 'conversation'],
        ['data', 'text'],
        ['data', 'text', 'body'],
        ['data', 'body'],
        ['data', 'content'],
        ['data', 'content', 'payload'],
        ['data', 'messageBody'],
        ['data', 'mediaCaption'],
        ['data', 'message'],
        ['data', 'message', 'text'],
        ['data', 'message', 'text', 'body'],
        ['data', 'message', 'body'],
        ['data', 'message', 'content'],
        ['data', 'message', 'content', 'payload'],
        ['data', 'message', 'messageBody'],
        ['data', 'message', 'mediaCaption'],
        ['data', 'message', 'conversation'],
        ['payload', 'text'],
        ['payload', 'text', 'body'],
        ['payload', 'body'],
        ['payload', 'content'],
        ['payload', 'content', 'payload'],
        ['messages', 'messageBody'],
        ['messages', 'message', 'conversation'],
        ['messages', 'message', 'extendedTextMessage', 'text'],
        ['messages', 'message', 'imageMessage', 'caption'],
        ['messages', 'message', 'videoMessage', 'caption'],
        ['data', 'messages', 'messageBody'],
        ['data', 'messages', 'message', 'conversation'],
        ['data', 'messages', 'message', 'extendedTextMessage', 'text'],
        ['data', 'messages', 'message', 'imageMessage', 'caption'],
        ['data', 'messages', 'message', 'videoMessage', 'caption'],
        ['data', 'message', 'message', 'conversation'],
        ['data', 'message', 'extendedTextMessage', 'text'],
        ['data', 'message', 'imageMessage', 'caption'],
        ['data', 'message', 'videoMessage', 'caption'],
        ['message', 'message', 'conversation'],
        ['message', 'extendedTextMessage', 'text'],
        ['message', 'imageMessage', 'caption'],
        ['message', 'videoMessage', 'caption'],
    ]);
    $name = pilot_status_first_payload_value($payload, [
        ['name'],
        ['participantName'],
        ['pushName'],
        ['senderName'],
        ['contact', 'name'],
        ['contact', 'pushName'],
        ['payload', 'contact', 'name'],
        ['payload', 'contact', 'pushName'],
        ['payload', 'name'],
        ['message', 'name'],
        ['message', 'participantName'],
        ['message', 'pushName'],
        ['message', 'senderName'],
        ['message', 'contact', 'name'],
        ['messages', 'name'],
        ['messages', 'participantName'],
        ['messages', 'pushName'],
        ['messages', 'senderName'],
        ['data', 'name'],
        ['data', 'messages', 'name'],
        ['data', 'messages', 'participantName'],
        ['data', 'messages', 'pushName'],
        ['data', 'messages', 'senderName'],
        ['data', 'participantName'],
        ['data', 'pushName'],
        ['data', 'senderName'],
        ['data', 'contact', 'name'],
        ['data', 'message', 'participantName'],
        ['data', 'message', 'pushName'],
        ['data', 'message', 'senderName'],
        ['data', 'message', 'contact', 'name'],
    ]);
    $id = pilot_status_first_payload_value($payload, [
        ['id'],
        ['event_id'],
        ['messageId'],
        ['message_id'],
        ['wamid'],
        ['externalMessageId'],
        ['key', 'id'],
        ['message', 'id'],
        ['message', 'messageId'],
        ['message', 'wamid'],
        ['message', 'key', 'id'],
        ['messages', 'key', 'id'],
        ['data', 'id'],
        ['data', 'event_id'],
        ['data', 'messageId'],
        ['data', 'message_id'],
        ['data', 'wamid'],
        ['data', 'key', 'id'],
        ['payload', 'id'],
        ['payload', 'messageId'],
        ['payload', 'message_id'],
        ['data', 'messages', 'key', 'id'],
        ['data', 'message', 'id'],
        ['data', 'message', 'messageId'],
        ['data', 'message', 'wamid'],
        ['data', 'message', 'key', 'id'],
    ]);
    $type = pilot_status_first_payload_value($payload, [
        ['type'],
        ['messageType'],
        ['message', 'type'],
        ['message', 'messageType'],
        ['data', 'type'],
        ['data', 'messageType'],
        ['data', 'message', 'type'],
        ['data', 'message', 'messageType'],
    ]);
    $timestamp = pilot_status_first_payload_value($payload, [
        ['timestamp'],
        ['createdAt'],
        ['message', 'timestamp'],
        ['message', 'createdAt'],
        ['data', 'timestamp'],
        ['data', 'createdAt'],
        ['payload', 'timestamp'],
        ['payload', 'createdAt'],
        ['payload', 'received_at'],
        ['data', 'message', 'timestamp'],
        ['data', 'message', 'createdAt'],
    ]);

    return [
        'id' => $id,
        'raw_number' => $phone['raw'],
        'number' => $phone['number'],
        'to' => $to,
        'text' => $text,
        'name' => $name,
        'type' => $type,
        'timestamp' => $timestamp,
        'from_me' => pilot_status_payload_is_from_me($payload),
        'is_group' => (bool) $phone['is_group'],
    ];
}

function pilot_status_meta_message_text(array $message): string
{
    $type = (string) ($message['type'] ?? '');

    if ($type === 'text') {
        return trim((string) ($message['text']['body'] ?? ''));
    }

    if (isset($message['button']['text'])) {
        return trim((string) $message['button']['text']);
    }

    if (isset($message['interactive']['button_reply']['title'])) {
        return trim((string) $message['interactive']['button_reply']['title']);
    }

    if (isset($message['interactive']['list_reply']['title'])) {
        return trim((string) $message['interactive']['list_reply']['title']);
    }

    foreach (['image', 'video', 'document'] as $mediaType) {
        if (isset($message[$mediaType]['caption'])) {
            return trim((string) $message[$mediaType]['caption']);
        }
    }

    return '';
}

function pilot_status_extract_meta_cloud_messages(array $payload): array
{
    $messages = [];

    foreach ((array) ($payload['entry'] ?? []) as $entry) {
        if (!is_array($entry)) {
            continue;
        }

        foreach ((array) ($entry['changes'] ?? []) as $change) {
            if (!is_array($change)) {
                continue;
            }

            $value = $change['value'] ?? [];

            if (!is_array($value)) {
                continue;
            }

            $contactsByWaId = [];

            foreach ((array) ($value['contacts'] ?? []) as $contact) {
                if (!is_array($contact)) {
                    continue;
                }

                $waId = crm_normalize_whatsapp_number((string) ($contact['wa_id'] ?? $contact['waId'] ?? ''));

                if ($waId !== '') {
                    $contactsByWaId[$waId] = $contact;
                }
            }

            $to = crm_normalize_whatsapp_number((string) ($value['metadata']['display_phone_number'] ?? ''));

            foreach ((array) ($value['messages'] ?? []) as $message) {
                if (!is_array($message)) {
                    continue;
                }

                $number = crm_normalize_whatsapp_number((string) ($message['from'] ?? ''));

                if ($number === '') {
                    continue;
                }

                $contact = $contactsByWaId[$number] ?? [];
                $text = pilot_status_meta_message_text($message);
                $type = trim((string) ($message['type'] ?? ''));

                if ($text === '' && $type !== '') {
                    $text = 'Mensagem recebida pela Pilot Status (' . $type . ').';
                }

                $messages[] = [
                    'id' => (string) ($message['id'] ?? ''),
                    'raw_number' => (string) ($message['from'] ?? ''),
                    'number' => $number,
                    'to' => $to,
                    'text' => $text,
                    'name' => trim((string) ($contact['profile']['name'] ?? $contact['name'] ?? '')),
                    'type' => $type,
                    'timestamp' => (string) ($message['timestamp'] ?? ''),
                    'from_me' => false,
                    'is_group' => false,
                ];
            }
        }
    }

    return $messages;
}

function pilot_status_extract_incoming_messages(array $payload): array
{
    $event = strtolower(pilot_status_first_payload_value($payload, [
        ['event'],
        ['type'],
        ['eventType'],
        ['data', 'event'],
        ['data', 'type'],
        ['payload', 'event'],
        ['payload', 'type'],
    ]));

    if ($event !== '' && preg_match('/(status|sent|delivered|read|failed|deleted|group|newsletter)/', $event) === 1) {
        return [];
    }

    $messages = [];

    foreach (pilot_status_extract_meta_cloud_messages($payload) as $incoming) {
        $key = implode('|', [
            (string) ($incoming['id'] ?? ''),
            (string) ($incoming['number'] ?? ''),
            (string) ($incoming['text'] ?? ''),
        ]);
        $messages[$key] = $incoming;
    }

    if ($messages !== []) {
        return array_values($messages);
    }

    $payloads = [$payload];

    foreach ([['message'], ['data'], ['data', 'message'], ['payload'], ['payload', 'message']] as $path) {
        $value = pilot_status_read_path($payload, $path);

        if (is_array($value)) {
            $payloads[] = $value;
        }
    }

    foreach ([['messages'], ['data', 'messages'], ['payload', 'messages']] as $path) {
        $value = pilot_status_read_path($payload, $path);

        if (!is_array($value)) {
            continue;
        }

        if (!array_is_list($value)) {
            $payloads[] = $value;
        } else {
            foreach ($value as $item) {
                if (is_array($item)) {
                    $payloads[] = $item;
                }
            }
        }
    }

    foreach ($payloads as $candidate) {
        $incoming = pilot_status_extract_incoming_message($candidate);

        if (($incoming['from_me'] ?? false) === true || ($incoming['number'] ?? '') === '') {
            continue;
        }

        $key = implode('|', [
            (string) ($incoming['id'] ?? ''),
            (string) ($incoming['number'] ?? ''),
            (string) ($incoming['text'] ?? ''),
        ]);
        $messages[$key] = $incoming;
    }

    return array_values($messages);
}

function pilot_status_extract_statuses(array $payload): array
{
    $event = strtolower(pilot_status_first_payload_value($payload, [
        ['event'],
        ['type'],
        ['eventType'],
        ['data', 'event'],
        ['data', 'type'],
    ]));

    if ($event === '' || preg_match('/(status|sent|delivered|read|failed|deleted)/', $event) !== 1) {
        return [];
    }

    return [[
        'id' => pilot_status_first_payload_value($payload, [
            ['id'],
            ['messageId'],
            ['wamid'],
            ['externalMessageId'],
            ['message', 'id'],
            ['data', 'id'],
            ['data', 'messageId'],
            ['data', 'correlationId'],
            ['data', 'message', 'id'],
        ]),
        'message_id' => pilot_status_first_payload_value($payload, [
            ['messageId'],
            ['wamid'],
            ['externalMessageId'],
            ['data', 'messageId'],
            ['data', 'wamid'],
            ['data', 'externalMessageId'],
            ['data', 'message', 'messageId'],
        ]),
        'correlation_id' => pilot_status_first_payload_value($payload, [
            ['correlationId'],
            ['data', 'correlationId'],
            ['data', 'message', 'correlationId'],
        ]),
        'status' => pilot_status_first_payload_value($payload, [
            ['status'],
            ['messageStatus'],
            ['data', 'status'],
            ['data', 'messageStatus'],
            ['message', 'status'],
            ['data', 'message', 'status'],
        ]) ?: $event,
        'event' => $event,
        'to' => crm_normalize_whatsapp_number(pilot_status_first_payload_value($payload, [
            ['to'],
            ['destinationNumber'],
            ['recipient'],
            ['data', 'to'],
            ['data', 'destinationNumber'],
            ['data', 'recipient'],
        ])),
        'from' => crm_normalize_whatsapp_number(pilot_status_first_payload_value($payload, [
            ['from'],
            ['sourceNumber'],
            ['data', 'from'],
            ['data', 'sourceNumber'],
        ])),
        'error' => pilot_status_first_payload_value($payload, [
            ['error'],
            ['errorMessage'],
            ['data', 'error'],
            ['data', 'errorMessage'],
        ]),
        'error_code' => pilot_status_first_payload_value($payload, [
            ['errorCode'],
            ['code'],
            ['data', 'errorCode'],
            ['data', 'code'],
        ]),
        'timestamp' => pilot_status_first_payload_value($payload, [
            ['timestamp'],
            ['createdAt'],
            ['data', 'timestamp'],
            ['data', 'createdAt'],
        ]),
    ]];
}

function pilot_status_delivery_status_label(string $status): string
{
    $status = strtolower(trim($status));

    return match ($status) {
        'message.sent', 'sent', 'queued' => 'enviada para o provedor',
        'message.delivered', 'delivered' => 'entregue',
        'message.read', 'read' => 'lida',
        'message.failed', 'failed' => 'falhou',
        default => $status !== '' ? $status : 'status recebido',
    };
}

function pilot_status_update_lead_from_status(array $status): bool
{
    $messageIds = array_values(array_filter([
        (string) ($status['id'] ?? ''),
        (string) ($status['message_id'] ?? ''),
        (string) ($status['correlation_id'] ?? ''),
    ], static fn(string $value): bool => trim($value) !== ''));
    $to = crm_normalize_whatsapp_number((string) ($status['to'] ?? ''));
    $leads = crm_read_leads();
    $lead = null;

    foreach ($leads as $candidate) {
        $notes = (string) ($candidate['notes'] ?? '');

        foreach ($messageIds as $messageId) {
            if ($messageId !== '' && str_contains($notes, $messageId)) {
                $lead = $candidate;
                break 2;
            }
        }
    }

    if ($lead === null && $to !== '') {
        $lead = crm_find_lead_by_whatsapp($to);
    }

    if ($lead === null) {
        return false;
    }

    $label = pilot_status_delivery_status_label((string) (($status['status'] ?? '') ?: ($status['event'] ?? '')));
    $note = 'Status Pilot Status em ' . date('d/m/Y H:i') . ': ' . $label;

    if (($status['id'] ?? '') !== '') {
        $note .= "\nPilot ID: " . (string) $status['id'];
    }

    if (($status['message_id'] ?? '') !== '') {
        $note .= "\nMessage ID: " . (string) $status['message_id'];
    }

    if (($status['correlation_id'] ?? '') !== '') {
        $note .= "\nCorrelação: " . (string) $status['correlation_id'];
    }

    if (($status['error'] ?? '') !== '') {
        $note .= "\nErro: " . (string) $status['error'];
    }

    if (($status['error_code'] ?? '') !== '') {
        $note .= "\nCódigo: " . (string) $status['error_code'];
    }

    crm_append_lead_note((string) $lead['id'], $note);

    $normalizedStatus = strtolower((string) (($status['status'] ?? '') ?: ($status['event'] ?? '')));

    if (str_contains($normalizedStatus, 'failed')) {
        crm_update_whatsapp_status((string) $lead['id'], 'falhou', trim((string) (($status['error_code'] ?? '') . ' ' . ($status['error'] ?? ''))));
    } elseif (str_contains($normalizedStatus, 'delivered') || str_contains($normalizedStatus, 'read')) {
        crm_update_whatsapp_status((string) $lead['id'], 'entregue');
    } elseif (str_contains($normalizedStatus, 'sent')) {
        crm_update_whatsapp_status((string) $lead['id'], 'enviado');
    }

    return true;
}

function pilot_status_validate_webhook(string $body, array $payload): bool
{
    $settings = pilot_status_settings();
    $secret = trim((string) ($settings['webhook_secret'] ?? ''));

    if ($secret === '') {
        return true;
    }

    $receivedToken = trim((string) ($_GET['token'] ?? ''));

    if ($receivedToken === '') {
        $receivedToken = trim((string) ($_SERVER['HTTP_X_PILOT_STATUS_TOKEN'] ?? $_SERVER['HTTP_X_WEBHOOK_TOKEN'] ?? ''));
    }

    if ($receivedToken === '') {
        $receivedToken = trim((string) ($payload['token'] ?? $payload['secret'] ?? ''));
    }

    if ($receivedToken !== '' && hash_equals($secret, $receivedToken)) {
        return true;
    }

    $signature = trim((string) ($_SERVER['HTTP_X_PILOT_STATUS_SIGNATURE'] ?? $_SERVER['HTTP_X_SIGNATURE'] ?? ''));

    if ($signature === '') {
        return false;
    }

    $expected = hash_hmac('sha256', $body, $secret);
    $normalizedSignature = str_starts_with($signature, 'sha256=') ? substr($signature, 7) : $signature;

    return hash_equals($expected, $normalizedSignature);
}
