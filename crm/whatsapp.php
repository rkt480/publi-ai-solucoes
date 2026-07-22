<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/storage.php';
require_once __DIR__ . '/lib/settings.php';
require_once __DIR__ . '/lib/forms.php';
require_once __DIR__ . '/lib/whatsapp.php';

crm_require_login();

$leads = crm_read_leads();
$provider = crm_whatsapp_provider();
$providerLabel = crm_whatsapp_provider_label($provider);
$metaConfigured = crm_meta_whatsapp_is_configured();
$btzapConfigured = btzap_is_configured();
$pilotStatusConfigured = crm_pilot_status_is_configured();
$followupFlows = crm_read_followup_flows(true);
$googleCalendarConnected = crm_google_calendar_is_connected();
$sent = ($_GET['sent'] ?? '') === '1';
$sendError = trim((string) ($_GET['send_error'] ?? ''));
$scheduled = ($_GET['scheduled'] ?? '') === '1';
$calendarError = (string) ($_GET['calendar_error'] ?? '');
$pilotSyncRequested = ($_GET['pilot_sync'] ?? '') === '1';
$pilotSyncResult = null;
$calendarErrorMessages = [
    'not_connected' => 'Conecte o Google Agenda nas configurações antes de criar agendamentos.',
    'lead_not_found' => 'Lead não encontrado para criar agendamento.',
    'invalid_datetime' => 'Informe uma data e horário válidos para o agendamento.',
    'invalid_email' => 'Informe um e-mail de convidado válido.',
    'create_failed' => 'Não foi possível criar o evento no Google Agenda.',
];
$providerFilter = trim((string) ($_GET['provider'] ?? 'all'));

if (!in_array($providerFilter, ['all', 'meta_cloud', 'btzap', 'pilot_status'], true)) {
    $providerFilter = 'all';
}

$sendProviderParam = trim((string) ($_GET['send_provider'] ?? ''));

if (!in_array($sendProviderParam, ['meta_cloud', 'btzap', 'pilot_status'], true)) {
    $sendProviderParam = '';
}

$requestedLeadId = trim((string) ($_GET['lead'] ?? ''));
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$host = (string) ($_SERVER['HTTP_HOST'] ?? '');
$scriptDir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/crm/whatsapp.php'))), '/');
$baseUrl = $host !== '' ? ($https ? 'https://' : 'http://') . $host . $scriptDir : '';
$metaWebhookUrl = $baseUrl !== '' ? $baseUrl . '/api/meta-whatsapp-webhook.php' : 'api/meta-whatsapp-webhook.php';
$btzapWebhookUrl = $baseUrl !== '' ? $baseUrl . '/api/btzap-webhook.php' : 'api/btzap-webhook.php';
$pilotStatusWebhookUrl = $baseUrl !== '' ? $baseUrl . '/api/pilot-status-webhook.php' : 'api/pilot-status-webhook.php';

function whatsapp_page_provider_for_lead(array $lead): string
{
    return crm_whatsapp_provider_for_lead($lead);
}

function whatsapp_page_provider_label(string $provider): string
{
    return match ($provider) {
        'meta_cloud' => 'API oficial',
        'pilot_status' => 'Pilot Status',
        'btzap' => 'API não oficial',
        default => 'CRM',
    };
}

function whatsapp_page_provider_badge_class(string $provider): string
{
    return match ($provider) {
        'meta_cloud' => 'is-official',
        'pilot_status' => 'is-pilot',
        'btzap' => 'is-unofficial',
        default => 'is-crm',
    };
}

function whatsapp_page_parse_br_datetime(string $value): string
{
    $date = DateTime::createFromFormat('d/m/Y H:i', trim($value));

    return $date instanceof DateTime ? $date->format('Y-m-d H:i:s') : date('Y-m-d H:i:s');
}

function whatsapp_page_time_label(string $date): string
{
    $timestamp = strtotime($date);

    if ($timestamp === false) {
        return '';
    }

    return date('d/m H:i', $timestamp);
}

function whatsapp_page_short_text(string $text, int $limit = 92): string
{
    $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);

    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        return mb_strlen($text, 'UTF-8') > $limit ? mb_substr($text, 0, $limit - 3, 'UTF-8') . '...' : $text;
    }

    return strlen($text) > $limit ? substr($text, 0, $limit - 3) . '...' : $text;
}

function whatsapp_page_timestamp(string $date): int
{
    $timestamp = strtotime($date);

    return $timestamp === false ? 0 : $timestamp;
}

function whatsapp_page_latest_lead_date(array $lead): string
{
    $updatedAt = trim((string) ($lead['updated_at'] ?? ''));

    return $updatedAt !== '' ? $updatedAt : (string) ($lead['created_at'] ?? date('Y-m-d H:i:s'));
}

function whatsapp_page_origin_summary(array $lead): string
{
    $source = trim((string) ($lead['utm_source'] ?? ''));
    $medium = trim((string) ($lead['utm_medium'] ?? ''));
    $campaign = trim((string) ($lead['utm_campaign'] ?? ''));

    if ($source !== '' || $medium !== '' || $campaign !== '') {
        return implode(' / ', array_filter([$source, $medium, $campaign], static fn(string $part): bool => $part !== ''));
    }

    return trim((string) ($lead['page'] ?? '')) !== '' ? (string) $lead['page'] : 'CRM';
}

function whatsapp_page_whatsapp_status(array $lead): string
{
    $status = (string) ($lead['whatsapp_status'] ?? 'pendente');
    $labels = [
        'pendente' => 'Pendente',
        'notifica_enviada' => 'Notificação enviada',
        'notifica_falhou' => 'Notificação falhou',
        'notifica_sem_numero' => 'Número interno ausente',
        'nao_configurado' => 'WhatsApp não configurado',
        'falhou' => 'Falhou',
        'enfileirado' => 'Mensagem enfileirada',
        'entregue' => 'Mensagem entregue',
        'enviado' => 'Mensagem enviada',
    ];

    return $labels[$status] ?? $status;
}

function whatsapp_page_lead_answer(array $lead, string $field): string
{
    $value = trim((string) ($lead[$field] ?? ''));

    return $value !== '' ? $value : 'Não informado';
}

function whatsapp_page_messages_for_lead(array $lead): array
{
    $provider = whatsapp_page_provider_for_lead($lead);
    $messages = [];
    $initialMessage = trim((string) ($lead['message'] ?? ''));

    if ($initialMessage !== '') {
        $messages[] = [
            'direction' => 'incoming',
            'provider' => $provider,
            'at' => (string) ($lead['created_at'] ?? date('Y-m-d H:i:s')),
            'text' => $initialMessage,
            'label' => 'Mensagem recebida',
        ];
    }

    $notes = trim((string) ($lead['notes'] ?? ''));

    if ($notes !== '') {
        foreach (preg_split("/\n{2,}/", $notes) ?: [] as $block) {
            $block = trim($block);

            if ($block === '') {
                continue;
            }

            if (preg_match('/^Status Pilot Status em [0-9]{2}\/[0-9]{2}\/[0-9]{4} [0-9]{2}:[0-9]{2}:/', $block) === 1) {
                continue;
            }

            if (str_starts_with($block, 'Referência Pilot Status')) {
                continue;
            }

            if (preg_match('/^Mensagem recebida pelo BTZap em ([0-9]{2}\/[0-9]{2}\/[0-9]{4} [0-9]{2}:[0-9]{2}):\n(.+)$/s', $block, $match) === 1) {
                $messages[] = [
                    'direction' => 'incoming',
                    'provider' => 'btzap',
                    'at' => whatsapp_page_parse_br_datetime((string) $match[1]),
                    'text' => trim((string) $match[2]),
                    'label' => 'Recebida pelo BTZap',
                ];
                continue;
            }

            if (preg_match('/^Mensagem recebida pela Meta Cloud API em ([0-9]{2}\/[0-9]{2}\/[0-9]{4} [0-9]{2}:[0-9]{2}):\n(.+)$/s', $block, $match) === 1) {
                $messages[] = [
                    'direction' => 'incoming',
                    'provider' => 'meta_cloud',
                    'at' => whatsapp_page_parse_br_datetime((string) $match[1]),
                    'text' => trim((string) $match[2]),
                    'label' => 'Recebida pela Meta Cloud API',
                ];
                continue;
            }

            if (preg_match('/^Mensagem recebida pela Pilot Status em ([0-9]{2}\/[0-9]{2}\/[0-9]{4} [0-9]{2}:[0-9]{2}):\n(.+)$/s', $block, $match) === 1) {
                $messages[] = [
                    'direction' => 'incoming',
                    'provider' => 'pilot_status',
                    'at' => whatsapp_page_parse_br_datetime((string) $match[1]),
                    'text' => trim((string) $match[2]),
                    'label' => 'Recebida pela Pilot Status',
                ];
                continue;
            }

            if (preg_match('/^Mensagem enviada via (.+) em ([0-9]{2}\/[0-9]{2}\/[0-9]{4} [0-9]{2}:[0-9]{2}):\n(.+)$/s', $block, $match) === 1) {
                $sentProviderLabel = strtolower((string) $match[1]);
                $sentProvider = 'btzap';

                if (str_contains($sentProviderLabel, 'meta')) {
                    $sentProvider = 'meta_cloud';
                } elseif (str_contains($sentProviderLabel, 'pilot')) {
                    $sentProvider = 'pilot_status';
                }

                $sentText = preg_replace(
                    '/\n(?:Pilot ID|Message ID|Correlação|Status inicial|Número de origem): .*/',
                    '',
                    trim((string) $match[3])
                ) ?? trim((string) $match[3]);

                $messages[] = [
                    'direction' => 'outgoing',
                    'provider' => $sentProvider,
                    'at' => whatsapp_page_parse_br_datetime((string) $match[2]),
                    'text' => trim($sentText),
                    'label' => 'Enviada via ' . trim((string) $match[1]),
                ];
                continue;
            }

            $messages[] = [
                'direction' => 'note',
                'provider' => $provider,
                'at' => (string) ($lead['updated_at'] ?? $lead['created_at'] ?? date('Y-m-d H:i:s')),
                'text' => $block,
                'label' => 'Observação do CRM',
            ];
        }
    }

    usort($messages, static fn(array $a, array $b): int => strtotime((string) $a['at']) <=> strtotime((string) $b['at']));

    return $messages;
}

function whatsapp_page_unique_sorted_messages(array $messages): array
{
    $uniqueMessages = [];

    foreach ($messages as $message) {
        $messageTimestamp = whatsapp_page_timestamp((string) ($message['at'] ?? ''));
        $key = implode('|', [
            (string) ($message['direction'] ?? ''),
            (string) ($message['provider'] ?? ''),
            $messageTimestamp > 0 ? date('Y-m-d H:i', $messageTimestamp) : '',
            trim((string) ($message['text'] ?? '')),
        ]);

        $uniqueMessages[$key] = $message;
    }

    $messages = array_values($uniqueMessages);
    usort($messages, static fn(array $a, array $b): int => whatsapp_page_timestamp((string) $a['at']) <=> whatsapp_page_timestamp((string) $b['at']));

    return $messages;
}

function whatsapp_page_latest_incoming_at(array $messages, ?string $provider = null): ?string
{
    $latest = null;

    foreach ($messages as $message) {
        if (($message['direction'] ?? '') !== 'incoming') {
            continue;
        }

        if ($provider !== null && (string) ($message['provider'] ?? '') !== $provider) {
            continue;
        }

        $timestamp = whatsapp_page_timestamp((string) ($message['at'] ?? ''));

        if ($timestamp <= 0) {
            continue;
        }

        if ($latest === null || $timestamp > whatsapp_page_timestamp($latest)) {
            $latest = date('Y-m-d H:i:s', $timestamp);
        }
    }

    return $latest;
}

function whatsapp_page_service_window(string $provider, string $number, array $messages): array
{
    if ($provider === 'pilot_status') {
        $result = pilot_status_service_window($number);

        if (($result['ok'] ?? false) === true && is_array($result['response'] ?? null)) {
            $response = $result['response'];

            return [
                'ok' => true,
                'open' => (bool) ($response['open'] ?? false),
                'window_type' => (string) ($response['windowType'] ?? ''),
                'last_inbound_at' => (string) ($response['lastInboundAt'] ?? ''),
                'expires_at' => (string) ($response['expiresAt'] ?? ''),
                'source' => 'pilot_status',
            ];
        }

        return [
            'ok' => false,
            'open' => true,
            'window_type' => '',
            'last_inbound_at' => '',
            'expires_at' => '',
            'source' => 'pilot_status',
            'error' => (string) ($result['error'] ?? 'Não foi possível consultar a janela de atendimento.'),
        ];
    }

    if ($provider === 'meta_cloud') {
        $lastInboundAt = whatsapp_page_latest_incoming_at($messages, 'meta_cloud');
        $expiresAt = $lastInboundAt !== null ? date('Y-m-d H:i:s', whatsapp_page_timestamp($lastInboundAt) + 86400) : '';

        return [
            'ok' => true,
            'open' => $expiresAt !== '' && time() < whatsapp_page_timestamp($expiresAt),
            'window_type' => 'META_24H',
            'last_inbound_at' => $lastInboundAt ?? '',
            'expires_at' => $expiresAt,
            'source' => 'crm',
        ];
    }

    return [
        'ok' => true,
        'open' => true,
        'window_type' => 'NONE',
        'last_inbound_at' => '',
        'expires_at' => '',
        'source' => 'crm',
    ];
}

function whatsapp_page_service_window_label(array $window): string
{
    if (($window['ok'] ?? false) !== true) {
        return 'Janela 24h indisponível';
    }

    if (($window['window_type'] ?? '') !== 'META_24H') {
        return 'Texto livre liberado';
    }

    if (($window['open'] ?? false) === true) {
        $expiresAt = whatsapp_page_timestamp((string) ($window['expires_at'] ?? ''));

        return $expiresAt > 0 ? 'Janela 24h aberta até ' . date('d/m H:i', $expiresAt) : 'Janela 24h aberta';
    }

    return 'Janela 24h fechada';
}

function whatsapp_page_template_body_text(array $template): string
{
    $body = $template['body'] ?? null;

    if (is_string($body)) {
        $decoded = json_decode($body, true);

        if (is_array($decoded)) {
            return whatsapp_page_template_body_text(['body' => $decoded]);
        }

        return trim($body);
    }

    if (is_array($body)) {
        if (is_string($body['text'] ?? null)) {
            return trim((string) $body['text']);
        }

        if (is_array($body['body'] ?? null) && is_string($body['body']['text'] ?? null)) {
            return trim((string) $body['body']['text']);
        }
    }

    $components = $template['components'] ?? [];

    if (is_array($components)) {
        foreach ($components as $component) {
            if (is_array($component) && strtoupper((string) ($component['type'] ?? '')) === 'BODY') {
                return trim((string) ($component['text'] ?? ''));
            }
        }
    }

    return '';
}

function whatsapp_page_available_templates(string $provider): array
{
    if ($provider === 'pilot_status') {
        $result = pilot_status_list_templates();
        $response = $result['response'] ?? [];
        $templates = ($result['ok'] ?? false) === true && is_array($response)
            ? (array_is_list($response) ? $response : (is_array($response['data'] ?? null) ? $response['data'] : []))
            : [];

        return array_values(array_filter($templates, static fn(mixed $template): bool => is_array($template) && (bool) ($template['sendable'] ?? false) === true));
    }

    if ($provider === 'meta_cloud') {
        $result = meta_whatsapp_list_templates();
        $response = $result['response'] ?? [];
        $templates = ($result['ok'] ?? false) === true && is_array($response) && is_array($response['data'] ?? null)
            ? $response['data']
            : [];

        return array_values(array_filter($templates, static fn(mixed $template): bool => is_array($template) && strtoupper((string) ($template['status'] ?? '')) === 'APPROVED'));
    }

    return [];
}

function whatsapp_page_template_variables_default(array $lead, array $template = []): string
{
    $keys = [];

    if (is_array($template['variables'] ?? null)) {
        $keys = array_values(array_filter(array_map('strval', $template['variables']), static fn(string $key): bool => trim($key) !== ''));
    }

    if ($keys === []) {
        $body = whatsapp_page_template_body_text($template);

        if ($body !== '' && preg_match_all('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', $body, $matches) > 0) {
            $keys = array_values(array_unique(array_map('strval', $matches[1])));
        }
    }

    if ($keys === []) {
        return '{}';
    }

    $sourceValues = [
        'nome' => (string) ($lead['name'] ?? ''),
        'name' => (string) ($lead['name'] ?? ''),
        '1' => (string) ($lead['name'] ?? ''),
        'empresa' => (string) ($lead['company'] ?? ''),
        'company' => (string) ($lead['company'] ?? ''),
        '2' => (string) ($lead['company'] ?? ''),
        'segmento' => (string) ($lead['segment'] ?? ''),
        'segment' => (string) ($lead['segment'] ?? ''),
        '3' => (string) ($lead['segment'] ?? ''),
    ];
    $variables = [];

    foreach ($keys as $key) {
        $normalizedKey = strtolower(trim($key));
        $variables[$key] = $sourceValues[$normalizedKey] ?? '';
    }

    return json_encode($variables, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) ?: '{}';
}

if ($pilotSyncRequested && $pilotStatusConfigured) {
    $pilotSyncResult = pilot_status_sync_recent_inbound_messages('', 168);

    if (($pilotSyncResult['ok'] ?? false) === true) {
        $leads = crm_read_leads();
        $syncedLeadId = (string) ($pilotSyncResult['first_synced_lead_id'] ?? '');

        if ($syncedLeadId !== '') {
            $requestedLeadId = $syncedLeadId;
            $providerFilter = 'all';
            $sendProviderParam = 'pilot_status';
        }
    }
}

$conversations = [];
$conversationGroups = [];
$providerCounts = [
    'all' => 0,
    'meta_cloud' => 0,
    'btzap' => 0,
    'pilot_status' => 0,
];

foreach ($leads as $lead) {
    $whatsapp = crm_normalize_lead_whatsapp((string) ($lead['whatsapp'] ?? ''));

    if ($whatsapp === '') {
        continue;
    }

    $leadProvider = whatsapp_page_provider_for_lead($lead);
    $messages = whatsapp_page_messages_for_lead($lead);
    $leadDate = whatsapp_page_latest_lead_date($lead);

    if (!isset($conversationGroups[$whatsapp])) {
        $conversationGroups[$whatsapp] = [
            'lead' => $lead,
            'lead_ids' => [],
            'provider' => $leadProvider,
            'messages' => [],
            'last_at' => $leadDate,
            'preview' => 'Sem mensagens registradas ainda.',
        ];
    }

    $conversationGroups[$whatsapp]['lead_ids'][] = (string) ($lead['id'] ?? '');
    $conversationGroups[$whatsapp]['messages'] = array_merge($conversationGroups[$whatsapp]['messages'], $messages);

    if (
        whatsapp_page_timestamp($leadDate) > whatsapp_page_timestamp((string) $conversationGroups[$whatsapp]['last_at'])
    ) {
        $conversationGroups[$whatsapp]['lead'] = $lead;
        $conversationGroups[$whatsapp]['last_at'] = $leadDate;
    }

    if (
        $leadProvider !== 'crm'
        && (
            (string) $conversationGroups[$whatsapp]['provider'] === 'crm'
            || whatsapp_page_timestamp($leadDate) >= whatsapp_page_timestamp((string) $conversationGroups[$whatsapp]['last_at'])
        )
    ) {
        $conversationGroups[$whatsapp]['provider'] = $leadProvider;
    }
}

foreach ($conversationGroups as $whatsapp => $conversation) {
    $messages = whatsapp_page_unique_sorted_messages($conversation['messages']);
    $lastMessage = end($messages);
    $lastAt = is_array($lastMessage) ? (string) $lastMessage['at'] : (string) $conversation['last_at'];
    $preview = is_array($lastMessage) ? (string) $lastMessage['text'] : 'Sem mensagens registradas ainda.';
    $conversation['messages'] = $messages;
    $conversation['last_at'] = $lastAt;
    $conversation['preview'] = $preview;

    $providerCounts['all']++;

    if (isset($providerCounts[(string) $conversation['provider']])) {
        $providerCounts[(string) $conversation['provider']]++;
    }

    if ($providerFilter !== 'all' && (string) $conversation['provider'] !== $providerFilter) {
        continue;
    }

    $conversations[] = $conversation;
}

usort($conversations, static fn(array $a, array $b): int => whatsapp_page_timestamp((string) $b['last_at']) <=> whatsapp_page_timestamp((string) $a['last_at']));

$activeConversation = $conversations[0] ?? null;
$requestedLead = null;

if ($requestedLeadId !== '') {
    foreach ($leads as $lead) {
        if ((string) ($lead['id'] ?? '') === $requestedLeadId) {
            $requestedLead = $lead;
            break;
        }
    }

    foreach ($conversations as $conversation) {
        if (in_array($requestedLeadId, $conversation['lead_ids'] ?? [], true)) {
            $activeConversation = $conversation;
            break;
        }
    }
}

$activeLead = is_array($requestedLead) ? $requestedLead : (is_array($activeConversation) ? $activeConversation['lead'] : null);
$activeMessages = is_array($activeConversation) ? $activeConversation['messages'] : [];
$activeProvider = is_array($activeConversation) ? (string) $activeConversation['provider'] : $provider;
$activeNumber = is_array($activeLead) ? crm_normalize_lead_whatsapp((string) ($activeLead['whatsapp'] ?? '')) : '';
$sendableProviders = crm_whatsapp_configured_send_providers();
$defaultSendProvider = in_array($activeProvider, ['meta_cloud', 'btzap', 'pilot_status'], true) ? $activeProvider : $provider;
$sendProvider = $sendProviderParam !== '' ? $sendProviderParam : $defaultSendProvider;

if ($sendableProviders !== [] && !isset($sendableProviders[$sendProvider])) {
    if (isset($sendableProviders[$defaultSendProvider])) {
        $sendProvider = $defaultSendProvider;
    } elseif (isset($sendableProviders[$provider])) {
        $sendProvider = $provider;
    } else {
        $sendProvider = (string) array_key_first($sendableProviders);
    }
}

if ($sendableProviders === []) {
    $sendProvider = crm_whatsapp_sendable_provider($sendProvider);
    $sendableProviders[$sendProvider] = crm_whatsapp_provider_label($sendProvider);
}

$sendProviderLinkParam = '&send_provider=' . rawurlencode($sendProvider);
$threadProviderSummary = whatsapp_page_provider_label($activeProvider);

if ($sendProvider !== $activeProvider) {
    $threadProviderSummary .= ' / envio ' . whatsapp_page_provider_label($sendProvider);
}

if (!$pilotSyncRequested && is_array($activeLead) && $sendProvider === 'pilot_status' && $activeNumber !== '' && $activeNumber !== crm_whatsapp_number()) {
    $pilotSyncResult = pilot_status_sync_recent_inbound_messages($activeNumber, 48);

    if (($pilotSyncResult['ok'] ?? false) === true && (int) ($pilotSyncResult['synced'] ?? 0) > 0) {
        $refreshedLeads = crm_read_leads();
        $refreshedMessages = [];
        $refreshedLead = null;

        foreach ($refreshedLeads as $lead) {
            if (!crm_whatsapp_numbers_match((string) ($lead['whatsapp'] ?? ''), $activeNumber)) {
                continue;
            }

            $refreshedMessages = array_merge($refreshedMessages, whatsapp_page_messages_for_lead($lead));

            if ((string) ($lead['id'] ?? '') === (string) ($activeLead['id'] ?? '')) {
                $refreshedLead = $lead;
            }
        }

        if (is_array($refreshedLead)) {
            $activeLead = $refreshedLead;
        }

        $activeMessages = whatsapp_page_unique_sorted_messages($refreshedMessages);
    }
}

$serviceWindow = is_array($activeLead)
    ? whatsapp_page_service_window($sendProvider, $activeNumber, $activeMessages)
    : ['ok' => true, 'open' => true, 'window_type' => 'NONE', 'last_inbound_at' => '', 'expires_at' => '', 'source' => 'crm'];
$requiresTemplate = is_array($activeLead)
    && in_array($sendProvider, ['meta_cloud', 'pilot_status'], true)
    && (($serviceWindow['open'] ?? true) === false);
$availableTemplates = $requiresTemplate ? whatsapp_page_available_templates($sendProvider) : [];
$defaultTemplateLanguage = 'pt_BR';

if (is_array($availableTemplates[0] ?? null)) {
    $defaultTemplateLanguage = (string) ($availableTemplates[0]['language'] ?? $availableTemplates[0]['metaLanguage'] ?? 'pt_BR');
}

$defaultTemplate = is_array($availableTemplates[0] ?? null) ? $availableTemplates[0] : [];
$templateVariablesDefault = is_array($activeLead) ? whatsapp_page_template_variables_default($activeLead, $defaultTemplate) : '{}';
?>
<!doctype html>
<html lang="pt-BR">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="<?= htmlspecialchars(crm_csrf_token()) ?>" />
    <title>WhatsApp | Publi CRM</title>
    <link rel="stylesheet" href="./assets/crm.css?v=20260718-whatsapp-lead-panel-2" />
  </head>
  <body class="whatsapp-page whatsapp-crm-page">
    <main class="wa-web-shell" aria-label="Atendimento WhatsApp do CRM">
      <aside class="sidebar" aria-label="Navegação do CRM">
        <a class="brand" href="index.php" aria-label="Início">
          <span class="brand-mark">P</span>
          <span>Publi CRM</span>
        </a>
        <nav class="sidebar-tabs" aria-label="Atalhos do CRM">
          <a class="active" href="whatsapp.php" title="Conversas do WhatsApp" aria-label="Conversas do WhatsApp">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <path d="M7.4 14.8H6.2a4 4 0 0 1-4-4V7.2a4 4 0 0 1 4-4h7.1a4 4 0 0 1 4 4v.6" />
              <path d="M10.7 8.2h6.2a4 4 0 0 1 4 4v2.7a4 4 0 0 1-4 4h-2.5L11 21v-2.1h-.3a4 4 0 0 1-4-4v-2.7a4 4 0 0 1 4-4Z" />
            </svg>
          </a>
        </nav>
        <a class="sidebar-exit" href="logout.php" title="Sair">Sair</a>
      </aside>

      <aside class="wa-inbox" aria-label="Lista de conversas">
        <header class="wa-inbox-header">
          <h1>WhatsApp</h1>
        </header>

        <?php if ($sent): ?>
          <div class="wa-toast success">Mensagem enviada.</div>
        <?php endif; ?>

        <?php if ($sendError !== ''): ?>
          <div class="wa-toast"><?= htmlspecialchars($sendError) ?></div>
        <?php endif; ?>

        <?php if (is_array($pilotSyncResult) && ($pilotSyncResult['ok'] ?? false) === true && (int) ($pilotSyncResult['synced'] ?? 0) > 0): ?>
          <div class="wa-toast success"><?= (int) $pilotSyncResult['synced'] ?> mensagem(ns) recebida(s) pela Pilot sincronizada(s).</div>
        <?php endif; ?>

        <?php if ($pilotSyncRequested && is_array($pilotSyncResult) && ($pilotSyncResult['ok'] ?? false) === true && (int) ($pilotSyncResult['synced'] ?? 0) === 0 && count((array) ($pilotSyncResult['matched_lead_ids'] ?? [])) > 0): ?>
          <div class="wa-toast success">Pilot consultada: as mensagens desse contato já estavam no CRM.</div>
        <?php endif; ?>

        <?php if ($pilotSyncRequested && is_array($pilotSyncResult) && ($pilotSyncResult['ok'] ?? false) === true && (int) ($pilotSyncResult['synced'] ?? 0) === 0 && count((array) ($pilotSyncResult['matched_lead_ids'] ?? [])) === 0): ?>
          <?php $pilotSkipReasons = is_array($pilotSyncResult['skip_reasons'] ?? null) ? $pilotSyncResult['skip_reasons'] : []; ?>
          <div class="wa-toast">
            Pilot consultada: <?= (int) ($pilotSyncResult['total'] ?? 0) ?> mensagem(ns) no histórico das últimas <?= (int) ($pilotSyncResult['hours'] ?? 0) ?>h,
            <?= (int) ($pilotSyncResult['skipped'] ?? 0) ?> ignorada(s)
            <?php if ((int) ($pilotSkipReasons['own_number'] ?? 0) > 0): ?>
              por serem do próprio número conectado.
            <?php elseif ((int) ($pilotSkipReasons['other_number'] ?? 0) > 0): ?>
              por serem de outro número.
            <?php elseif ((int) ($pilotSkipReasons['duplicate'] ?? 0) > 0): ?>
              por já estarem no CRM.
            <?php elseif ((int) ($pilotSkipReasons['invalid'] ?? 0) > 0): ?>
              por estarem sem telefone/conteúdo utilizável.
            <?php else: ?>
              para este contato.
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if (is_array($pilotSyncResult) && ($pilotSyncResult['ok'] ?? false) !== true): ?>
          <div class="wa-toast">Falha ao consultar histórico da Pilot: <?= htmlspecialchars((string) ($pilotSyncResult['error'] ?? 'Erro desconhecido.')) ?></div>
        <?php endif; ?>

        <?php if ($scheduled): ?>
          <div class="wa-toast success">Agendamento criado no Google Agenda.</div>
        <?php endif; ?>

        <?php if ($calendarError !== ''): ?>
          <div class="wa-toast"><?= htmlspecialchars($calendarErrorMessages[$calendarError] ?? 'Erro ao criar agendamento.') ?></div>
        <?php endif; ?>

        <label class="wa-search">
          <span>⌕</span>
          <input type="search" placeholder="Pesquisar ou começar uma nova conversa" data-wa-search />
        </label>

        <nav class="wa-provider-tabs" aria-label="Filtro por API">
          <a class="<?= $providerFilter === 'all' ? 'active' : '' ?>" href="whatsapp.php">Tudo <strong><?= (int) $providerCounts['all'] ?></strong></a>
          <a class="<?= $providerFilter === 'meta_cloud' ? 'active' : '' ?>" href="whatsapp.php?provider=meta_cloud">Oficial <strong><?= (int) $providerCounts['meta_cloud'] ?></strong></a>
          <a class="<?= $providerFilter === 'btzap' ? 'active' : '' ?>" href="whatsapp.php?provider=btzap">Não oficial <strong><?= (int) $providerCounts['btzap'] ?></strong></a>
          <a class="<?= $providerFilter === 'pilot_status' ? 'active' : '' ?>" href="whatsapp.php?provider=pilot_status">Pilot <strong><?= (int) $providerCounts['pilot_status'] ?></strong></a>
        </nav>

        <div class="wa-chat-list">
          <?php if (count($conversations) === 0): ?>
            <div class="wa-empty-list">
              <strong>Nenhuma conversa</strong>
              <span>As mensagens recebidas pelos webhooks da Meta, BTZap ou Pilot Status aparecem aqui.</span>
            </div>
          <?php endif; ?>

          <?php foreach ($conversations as $conversation): ?>
            <?php $lead = $conversation['lead']; ?>
            <?php $leadId = (string) ($lead['id'] ?? ''); ?>
            <?php $isActive = is_array($activeLead) && in_array((string) ($activeLead['id'] ?? ''), $conversation['lead_ids'] ?? [], true); ?>
            <?php $leadName = (string) ($lead['name'] ?? 'Contato WhatsApp'); ?>
            <a
              class="wa-chat-item <?= $isActive ? 'active' : '' ?>"
              href="whatsapp.php?provider=<?= htmlspecialchars($providerFilter) ?>&lead=<?= htmlspecialchars($leadId) ?><?= htmlspecialchars($sendProviderLinkParam) ?>"
              data-wa-chat
              data-search="<?= htmlspecialchars(strtolower($leadName . ' ' . (string) ($lead['whatsapp'] ?? '') . ' ' . (string) $conversation['preview'])) ?>"
            >
              <span class="wa-avatar"><?= htmlspecialchars(strtoupper(substr(trim($leadName) ?: 'C', 0, 1))) ?></span>
              <span class="wa-chat-summary">
                <strong><?= htmlspecialchars($leadName) ?></strong>
                <small><?= htmlspecialchars(whatsapp_page_short_text((string) $conversation['preview'])) ?></small>
              </span>
              <span class="wa-chat-meta">
                <time><?= htmlspecialchars(whatsapp_page_time_label((string) $conversation['last_at'])) ?></time>
                <em class="<?= htmlspecialchars(whatsapp_page_provider_badge_class((string) $conversation['provider'])) ?>">
                  <?= htmlspecialchars(whatsapp_page_provider_label((string) $conversation['provider'])) ?>
                </em>
              </span>
            </a>
          <?php endforeach; ?>
        </div>
      </aside>

      <section class="wa-thread" aria-label="Conversa selecionada">
        <?php if (!is_array($activeLead)): ?>
          <div class="wa-no-thread">
            <h2>Selecione uma conversa</h2>
            <p>Quando uma mensagem chegar pelo webhook, a conversa aparece nesta tela.</p>
          </div>
        <?php else: ?>
          <header class="wa-thread-header">
            <span class="wa-avatar large"><?= htmlspecialchars(strtoupper(substr(trim((string) ($activeLead['name'] ?? 'C')) ?: 'C', 0, 1))) ?></span>
            <div>
              <h2><?= htmlspecialchars((string) ($activeLead['name'] ?? 'Contato WhatsApp')) ?></h2>
              <p><?= htmlspecialchars($activeNumber) ?> · <?= htmlspecialchars($threadProviderSummary) ?> · <?= htmlspecialchars(whatsapp_page_service_window_label($serviceWindow)) ?></p>
            </div>
            <?php if ($sendProvider === 'pilot_status'): ?>
              <a
                class="wa-sync-action"
                href="whatsapp.php?provider=<?= htmlspecialchars($providerFilter) ?>&lead=<?= htmlspecialchars((string) ($activeLead['id'] ?? '')) ?><?= htmlspecialchars($sendProviderLinkParam) ?>&pilot_sync=1"
              >Sincronizar Pilot</a>
            <?php endif; ?>
          </header>

          <div class="wa-message-surface">
            <div class="wa-day-chip">Histórico do CRM</div>

            <?php if (count($activeMessages) === 0): ?>
              <div class="wa-message wa-message-note">
                <p>Este contato ainda não tem mensagens registradas. Envie uma mensagem para iniciar o histórico.</p>
              </div>
            <?php endif; ?>

            <?php foreach ($activeMessages as $message): ?>
              <article class="wa-message wa-message-<?= htmlspecialchars((string) $message['direction']) ?>">
                <p><?= nl2br(htmlspecialchars((string) $message['text'])) ?></p>
                <footer>
                  <span><?= htmlspecialchars((string) $message['label']) ?></span>
                  <time><?= htmlspecialchars(whatsapp_page_time_label((string) $message['at'])) ?></time>
                </footer>
              </article>
            <?php endforeach; ?>
          </div>

          <?php if ($requiresTemplate): ?>
            <form class="wa-composer wa-template-composer" method="post" action="send-chat-message.php">
              <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
              <input type="hidden" name="lead_id" value="<?= htmlspecialchars((string) ($activeLead['id'] ?? '')) ?>" />
              <input type="hidden" name="provider_filter" value="<?= htmlspecialchars($providerFilter) ?>" />
              <input type="hidden" name="message_mode" value="template" />
              <?php if (count($sendableProviders) <= 1): ?>
                <input type="hidden" name="send_provider" value="<?= htmlspecialchars($sendProvider) ?>" />
              <?php endif; ?>
              <div class="wa-template-fields <?= count($sendableProviders) > 1 ? 'with-provider' : '' ?>">
                <?php if (count($sendableProviders) > 1): ?>
                  <label class="wa-send-provider">
                    API
                    <select name="send_provider" data-wa-send-provider>
                      <?php foreach ($sendableProviders as $sendableProvider => $sendableProviderLabel): ?>
                        <option value="<?= htmlspecialchars((string) $sendableProvider) ?>" <?= (string) $sendableProvider === $sendProvider ? 'selected' : '' ?>>
                          <?= htmlspecialchars(whatsapp_page_provider_label((string) $sendableProvider)) ?>
                        </option>
                      <?php endforeach; ?>
                    </select>
                  </label>
                <?php endif; ?>
                <label>
                  Template
                  <select name="template_id" required <?= $availableTemplates === [] ? 'disabled' : '' ?>>
                    <?php if ($availableTemplates === []): ?>
                      <option value="">Nenhum template aprovado disponível</option>
                    <?php endif; ?>
                    <?php foreach ($availableTemplates as $template): ?>
                      <?php if (is_array($template)): ?>
                        <?php
                          $templateName = (string) ($template['name'] ?? $template['id'] ?? '');
                          $templateValue = $sendProvider === 'meta_cloud'
                              ? $templateName
                              : (string) ($template['id'] ?? $template['name'] ?? '');
                          $templateLanguage = (string) ($template['language'] ?? $template['metaLanguage'] ?? 'pt_BR');
                          $templateBody = whatsapp_page_short_text(whatsapp_page_template_body_text($template), 70);
                        ?>
                        <?php if ($templateValue !== ''): ?>
                          <option value="<?= htmlspecialchars($templateValue) ?>">
                            <?= htmlspecialchars($templateName . ' · ' . $templateLanguage . ($templateBody !== '' ? ' · ' . $templateBody : '')) ?>
                          </option>
                        <?php endif; ?>
                      <?php endif; ?>
                    <?php endforeach; ?>
                  </select>
                </label>
                <label>
                  Idioma
                  <input type="text" name="template_language" value="<?= htmlspecialchars($defaultTemplateLanguage) ?>" autocomplete="off" />
                </label>
                <label class="wa-template-variables">
                  Variáveis
                  <textarea name="template_variables" rows="3"><?= htmlspecialchars($templateVariablesDefault) ?></textarea>
                </label>
              </div>
              <button type="submit" title="Enviar template" <?= $availableTemplates === [] ? 'disabled' : '' ?>>Enviar</button>
            </form>
          <?php else: ?>
            <form class="wa-composer <?= count($sendableProviders) > 1 ? 'wa-composer-with-provider' : '' ?>" method="post" action="send-chat-message.php">
              <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
              <input type="hidden" name="lead_id" value="<?= htmlspecialchars((string) ($activeLead['id'] ?? '')) ?>" />
              <input type="hidden" name="provider_filter" value="<?= htmlspecialchars($providerFilter) ?>" />
              <input type="hidden" name="message_mode" value="text" />
              <?php if (count($sendableProviders) > 1): ?>
                <label class="wa-send-provider">
                  API
                  <select name="send_provider" data-wa-send-provider>
                    <?php foreach ($sendableProviders as $sendableProvider => $sendableProviderLabel): ?>
                      <option value="<?= htmlspecialchars((string) $sendableProvider) ?>" <?= (string) $sendableProvider === $sendProvider ? 'selected' : '' ?>>
                        <?= htmlspecialchars(whatsapp_page_provider_label((string) $sendableProvider)) ?>
                      </option>
                    <?php endforeach; ?>
                  </select>
                </label>
              <?php else: ?>
                <input type="hidden" name="send_provider" value="<?= htmlspecialchars($sendProvider) ?>" />
              <?php endif; ?>
              <div class="wa-emoji-wrap">
                <button type="button" class="wa-emoji-toggle" title="Inserir emoji" aria-label="Inserir emoji" aria-expanded="false" data-wa-emoji-toggle>☺</button>
                <div class="wa-emoji-picker" hidden data-wa-emoji-picker>
                  <?php foreach (['😀', '😊', '😍', '🙏', '👍', '👏', '🚀', '✅', '🔥', '💬', '📌', '❤️'] as $emoji): ?>
                    <button type="button" data-wa-emoji="<?= htmlspecialchars($emoji) ?>"><?= htmlspecialchars($emoji) ?></button>
                  <?php endforeach; ?>
                </div>
              </div>
              <textarea name="message" rows="1" maxlength="2000" placeholder="Digite uma mensagem" required></textarea>
              <button type="submit" title="Enviar mensagem">Enviar</button>
            </form>
          <?php endif; ?>
        <?php endif; ?>
      </section>

      <aside class="wa-lead-panel" aria-label="Informações e recursos do lead">
        <?php if (!is_array($activeLead)): ?>
          <section class="wa-lead-panel-empty">
            <h2>Lead</h2>
            <p>Selecione uma conversa para visualizar os dados comerciais.</p>
          </section>
        <?php else: ?>
          <?php $activeLeadTags = crm_decode_lead_tags($activeLead); ?>
          <?php $activeLeadAnswers = crm_decode_lead_form_answers($activeLead); ?>
          <?php $activeLeadReturnUrl = 'whatsapp.php?provider=' . rawurlencode($providerFilter) . '&lead=' . rawurlencode((string) ($activeLead['id'] ?? '')) . $sendProviderLinkParam; ?>
          <section class="wa-lead-profile">
            <span class="wa-avatar large"><?= htmlspecialchars(strtoupper(substr(trim((string) ($activeLead['name'] ?? 'C')) ?: 'C', 0, 1))) ?></span>
            <div>
              <p class="eyebrow">Lead em atendimento</p>
              <h2><?= htmlspecialchars((string) ($activeLead['name'] ?? 'Contato WhatsApp')) ?></h2>
              <span class="wa-provider-badge <?= htmlspecialchars(whatsapp_page_provider_badge_class($activeProvider)) ?>">
                <?= htmlspecialchars(whatsapp_page_provider_label($activeProvider)) ?>
              </span>
            </div>
          </section>

          <section class="wa-lead-block">
            <h3>Informações</h3>
            <dl class="wa-lead-details">
              <div>
                <dt>WhatsApp</dt>
                <dd><?= htmlspecialchars(crm_normalize_lead_whatsapp((string) ($activeLead['whatsapp'] ?? ''))) ?></dd>
              </div>
              <div>
                <dt>Empresa</dt>
                <dd><?= htmlspecialchars(trim((string) ($activeLead['company'] ?? '')) !== '' ? (string) $activeLead['company'] : 'Não informada') ?></dd>
              </div>
              <div>
                <dt>Origem</dt>
                <dd><?= htmlspecialchars(whatsapp_page_origin_summary($activeLead)) ?></dd>
              </div>
              <div>
                <dt>Recebido em</dt>
                <dd><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) ($activeLead['created_at'] ?? 'now')))) ?></dd>
              </div>
              <div>
                <dt>Status WhatsApp</dt>
                <dd><?= htmlspecialchars(whatsapp_page_whatsapp_status($activeLead)) ?></dd>
              </div>
            </dl>
          </section>

          <section class="wa-lead-block">
            <h3>Qualificação</h3>
            <?php if (($activeLead['lead_score'] ?? null) !== null && (string) ($activeLead['lead_score'] ?? '') !== ''): ?>
              <div class="score-summary score-<?= htmlspecialchars((string) ($activeLead['lead_temperature'] ?? '')) ?>">
                <strong><?= (int) $activeLead['lead_score'] ?><small>/100</small></strong>
                <span>Lead <?= htmlspecialchars((string) ($activeLead['lead_temperature'] ?? '')) ?></span>
              </div>
            <?php endif; ?>
            <dl class="wa-lead-details">
              <?php if (count($activeLeadAnswers) > 0): ?>
                <?php foreach (array_slice($activeLeadAnswers, 0, 4) as $answer): ?>
                  <div>
                    <dt><?= htmlspecialchars((string) ($answer['question'] ?? 'Pergunta')) ?></dt>
                    <dd><?= htmlspecialchars((string) ($answer['answer'] ?? 'Não informado')) ?></dd>
                  </div>
                <?php endforeach; ?>
              <?php else: ?>
                <div>
                  <dt>Site ou landing page</dt>
                  <dd><?= htmlspecialchars(whatsapp_page_lead_answer($activeLead, 'segment')) ?></dd>
                </div>
                <div>
                  <dt>Controle dos leads</dt>
                  <dd><?= htmlspecialchars(whatsapp_page_lead_answer($activeLead, 'advertises')) ?></dd>
                </div>
                <div>
                  <dt>Maior necessidade</dt>
                  <dd><?= htmlspecialchars(whatsapp_page_lead_answer($activeLead, 'message')) ?></dd>
                </div>
              <?php endif; ?>
            </dl>
          </section>

          <section class="wa-lead-block">
            <h3>Tags e observações</h3>
            <?php if (count($activeLeadTags) > 0): ?>
              <div class="wa-lead-tags">
                <?php foreach ($activeLeadTags as $tag): ?>
                  <span><?= htmlspecialchars($tag) ?></span>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
            <form class="wa-side-form" method="post" action="update.php">
              <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
              <input type="hidden" name="id" value="<?= htmlspecialchars((string) ($activeLead['id'] ?? '')) ?>" />
              <input type="hidden" name="status" value="<?= htmlspecialchars((string) ($activeLead['status'] ?? 'novo')) ?>" />
              <input type="hidden" name="redirect_to" value="<?= htmlspecialchars($activeLeadReturnUrl) ?>" />
              <label>
                Tags
                <input type="text" name="tags" value="<?= htmlspecialchars(implode(', ', $activeLeadTags)) ?>" placeholder="quente, proposta, retorno" />
              </label>
              <label>
                Observações comerciais
                <textarea name="notes" rows="4" placeholder="Resumo, objeções, próximos passos..."><?= htmlspecialchars((string) ($activeLead['notes'] ?? '')) ?></textarea>
              </label>
              <button type="submit">Salvar</button>
            </form>
          </section>

          <section class="wa-lead-block">
            <h3>Follow-up</h3>
            <form class="wa-side-form" method="post" action="assign-followup.php">
              <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
              <input type="hidden" name="lead_id" value="<?= htmlspecialchars((string) ($activeLead['id'] ?? '')) ?>" />
              <input type="hidden" name="redirect_to" value="<?= htmlspecialchars($activeLeadReturnUrl) ?>" />
              <label>
                Fluxo de follow-up
                <select name="flow_id" required>
                  <option value="">Selecione</option>
                  <?php foreach ($followupFlows as $flow): ?>
                    <option value="<?= (int) $flow['id'] ?>" <?= ((int) ($activeLead['followup_flow_id'] ?? 0) === (int) $flow['id']) ? 'selected' : '' ?>>
                      <?= htmlspecialchars((string) $flow['name']) ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </label>
              <button type="submit">Aplicar</button>
            </form>
          </section>

          <section class="wa-lead-block">
            <h3>Agendamento</h3>
            <?php if (!$googleCalendarConnected): ?>
              <p class="wa-side-note">Google Agenda ainda não conectado.</p>
              <a class="secondary-action" href="settings.php">Configurar agenda</a>
            <?php else: ?>
              <form class="wa-side-form" method="post" action="schedule-lead.php">
                <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                <input type="hidden" name="lead_id" value="<?= htmlspecialchars((string) ($activeLead['id'] ?? '')) ?>" />
                <input type="hidden" name="redirect_to" value="<?= htmlspecialchars($activeLeadReturnUrl) ?>" />
                <label>
                  Título
                  <input type="text" name="title" value="<?= htmlspecialchars('Reunião com ' . (string) ($activeLead['name'] ?? 'lead')) ?>" />
                </label>
                <label>
                  Data
                  <input type="date" name="event_date" value="<?= htmlspecialchars(date('Y-m-d')) ?>" required />
                </label>
                <label>
                  Horário
                  <input type="time" name="event_time" value="<?= htmlspecialchars(date('H:i', strtotime('+1 hour'))) ?>" required />
                </label>
                <label>
                  Duração
                  <select name="duration_minutes">
                    <option value="30">30 minutos</option>
                    <option value="45">45 minutos</option>
                    <option value="60" selected>1 hora</option>
                    <option value="90">1h30</option>
                  </select>
                </label>
                <label>
                  E-mail do convidado
                  <input type="email" name="attendee_email" placeholder="cliente@email.com" autocomplete="email" />
                </label>
                <label>
                  Observações
                  <textarea name="notes" rows="3" placeholder="Assunto da reunião, proposta, próximos passos..."></textarea>
                </label>
                <label class="wa-checkbox-field">
                  <input type="checkbox" name="send_updates" value="1" checked />
                  Enviar convite pelo Google Agenda
                </label>
                <button type="submit">Agendar</button>
              </form>
            <?php endif; ?>
          </section>

          <section class="wa-lead-actions">
            <a class="secondary-action" href="index.php?q=<?= urlencode((string) ($activeLead['whatsapp'] ?? '')) ?>">Abrir no kanban</a>
            <a class="secondary-action" href="settings.php">Configurar WhatsApp</a>
          </section>
        <?php endif; ?>
      </aside>
    </main>
    <script>
      const scrollMessageSurfaceToBottom = (surface) => {
        surface.scrollTop = surface.scrollHeight;
      };

      document.querySelectorAll(".wa-message-surface").forEach(scrollMessageSurfaceToBottom);

      const searchInput = document.querySelector("[data-wa-search]");
      const applyChatSearch = () => {
        if (!searchInput) {
          return;
        }

        const query = searchInput.value.trim().toLocaleLowerCase("pt-BR");

        document.querySelectorAll("[data-wa-chat]").forEach((chat) => {
          chat.hidden = query !== "" && !chat.dataset.search.includes(query);
        });
      };

      if (searchInput) {
        searchInput.addEventListener("input", applyChatSearch);
      }

      document.querySelectorAll("[data-wa-send-provider]").forEach((select) => {
        select.addEventListener("change", () => {
          const url = new URL(window.location.href);

          url.searchParams.set("send_provider", select.value);
          window.location.href = url.toString();
        });
      });

      document.querySelectorAll(".wa-composer").forEach((form) => {
        const textarea = form.querySelector("textarea[name='message']");

        if (textarea) {
          textarea.addEventListener("keydown", (event) => {
            if (event.key !== "Enter" || event.shiftKey || event.isComposing) {
              return;
            }

            event.preventDefault();

            if (textarea.value.trim() !== "" && form.reportValidity()) {
              form.requestSubmit();
            }
          });
        }

        form.addEventListener("submit", () => {
          const button = form.querySelector("button[type='submit']");

          if (button) {
            button.disabled = true;
            button.textContent = "Enviando";
          }
        });
      });

      document.querySelectorAll("[data-wa-emoji-toggle]").forEach((toggle) => {
        const wrap = toggle.closest(".wa-emoji-wrap");
        const picker = wrap ? wrap.querySelector("[data-wa-emoji-picker]") : null;
        const form = toggle.closest("form");
        const textarea = form ? form.querySelector("textarea[name='message']") : null;

        if (!picker || !textarea) {
          return;
        }

        toggle.addEventListener("click", (event) => {
          event.stopPropagation();
          const isOpen = !picker.hidden;

          document.querySelectorAll("[data-wa-emoji-picker]").forEach((otherPicker) => {
            otherPicker.hidden = true;
          });
          document.querySelectorAll("[data-wa-emoji-toggle]").forEach((otherToggle) => {
            otherToggle.setAttribute("aria-expanded", "false");
          });

          picker.hidden = isOpen;
          toggle.setAttribute("aria-expanded", String(!isOpen));
        });

        picker.querySelectorAll("[data-wa-emoji]").forEach((emojiButton) => {
          emojiButton.addEventListener("click", (event) => {
            event.stopPropagation();
            const emoji = emojiButton.dataset.waEmoji || emojiButton.textContent || "";
            const start = textarea.selectionStart || 0;
            const end = textarea.selectionEnd || 0;
            const before = textarea.value.slice(0, start);
            const after = textarea.value.slice(end);

            textarea.value = before + emoji + after;
            textarea.focus();
            textarea.selectionStart = textarea.selectionEnd = start + emoji.length;
          });
        });
      });

      document.addEventListener("click", () => {
        document.querySelectorAll("[data-wa-emoji-picker]").forEach((picker) => {
          picker.hidden = true;
        });
        document.querySelectorAll("[data-wa-emoji-toggle]").forEach((toggle) => {
          toggle.setAttribute("aria-expanded", "false");
        });
      });

      const activeThread = document.querySelector(".wa-thread .wa-message-surface");

      if (activeThread) {
        let refreshInProgress = false;

        const refreshWhatsappThread = async () => {
          if (refreshInProgress || document.hidden) {
            return;
          }

          refreshInProgress = true;

          try {
            const url = new URL(window.location.href);
            url.searchParams.set("auto_refresh", String(Date.now()));

            const response = await fetch(url.toString(), {
              headers: { "X-Requested-With": "fetch" },
              cache: "no-store",
            });

            if (!response.ok) {
              return;
            }

            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, "text/html");
            const nextSurface = doc.querySelector(".wa-thread .wa-message-surface");
            const currentSurface = document.querySelector(".wa-thread .wa-message-surface");

            if (nextSurface && currentSurface && nextSurface.innerHTML !== currentSurface.innerHTML) {
              const distanceFromBottom = currentSurface.scrollHeight - currentSurface.scrollTop - currentSurface.clientHeight;
              currentSurface.innerHTML = nextSurface.innerHTML;

              if (distanceFromBottom < 120) {
                scrollMessageSurfaceToBottom(currentSurface);
              }
            }

            const nextChatList = doc.querySelector(".wa-chat-list");
            const currentChatList = document.querySelector(".wa-chat-list");

            if (nextChatList && currentChatList && nextChatList.innerHTML !== currentChatList.innerHTML) {
              currentChatList.innerHTML = nextChatList.innerHTML;
              applyChatSearch();
            }

            const nextHeaderSummary = doc.querySelector(".wa-thread-header p");
            const currentHeaderSummary = document.querySelector(".wa-thread-header p");

            if (nextHeaderSummary && currentHeaderSummary) {
              currentHeaderSummary.textContent = nextHeaderSummary.textContent;
            }
          } finally {
            refreshInProgress = false;
          }
        };

        setInterval(refreshWhatsappThread, 3000);
      }
    </script>
  </body>
</html>
