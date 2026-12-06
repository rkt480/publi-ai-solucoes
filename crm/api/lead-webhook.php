<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/lib/lead-webhook-diagnostics.php';

$GLOBALS['lead_webhook_request_id'] = bin2hex(random_bytes(8));
$GLOBALS['lead_webhook_responded'] = false;
crm_lead_webhook_record_attempt((string) $GLOBALS['lead_webhook_request_id'], 'received');
register_shutdown_function(static function (): void {
    if (($GLOBALS['lead_webhook_responded'] ?? false) !== true) {
        crm_lead_webhook_record_attempt((string) ($GLOBALS['lead_webhook_request_id'] ?? ''), 'interrupted', 0, 'Execução interrompida antes da resposta');
    }
});

require_once dirname(__DIR__) . '/lib/storage.php';
require_once dirname(__DIR__) . '/lib/email.php';
require_once dirname(__DIR__) . '/lib/meta-capi.php';
require_once dirname(__DIR__) . '/lib/security.php';

header('Content-Type: application/json; charset=utf-8');
crm_send_security_headers();

function lead_webhook_request_id(): string
{
    return (string) ($GLOBALS['lead_webhook_request_id'] ?? '');
}

function lead_webhook_respond(int $status, array $body): void
{
    header('X-CRM-Webhook-Request-ID: ' . lead_webhook_request_id());

    $result = is_scalar($body['error'] ?? null)
        ? (string) $body['error']
        : (($body['created'] ?? null) === true ? 'Lead criado' : 'Requisição aceita sem novo lead');
    crm_lead_webhook_record_attempt(lead_webhook_request_id(), 'response', $status, $result);
    $GLOBALS['lead_webhook_responded'] = true;

    if ($status >= 400) {
        $message = is_scalar($body['error'] ?? null) ? (string) $body['error'] : 'Webhook rejected.';
        error_log(sprintf(
            '[CRM lead webhook] request_id=%s status=%d message=%s',
            lead_webhook_request_id(),
            $status,
            substr(preg_replace('/[\r\n]+/', ' ', $message) ?: 'Webhook rejected.', 0, 180)
        ));
    }

    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function lead_webhook_respond_before_side_effects(array $body): void
{
    $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) {
        $json = '{"ok":true}';
    }

    crm_lead_webhook_record_attempt(
        lead_webhook_request_id(),
        'response',
        200,
        ($body['created'] ?? false)
            ? 'Lead criado'
            : (($body['reactivated'] ?? false)
                ? 'Contato reativado na coluna Novo'
                : (($body['duplicate_reason'] ?? '') === 'rd_conversion'
                    ? 'Conversão do RD já recebida'
                    : 'Cadastro recente da landing page já recebido'))
    );
    $GLOBALS['lead_webhook_responded'] = true;

    http_response_code(200);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('X-CRM-Webhook-Request-ID: ' . lead_webhook_request_id());
    header('Connection: close');

    $compression = strtolower(trim((string) ini_get('zlib.output_compression')));
    if ($compression === '' || in_array($compression, ['0', 'off'], true)) {
        header('Content-Length: ' . strlen($json));
    }

    echo $json;
    ignore_user_abort(true);

    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
        return;
    }

    while (ob_get_level() > 0) {
        if (!@ob_end_flush()) {
            break;
        }
    }

    flush();
}

function lead_webhook_normalize_key(string $key): string
{
    if (function_exists('iconv')) {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $key);
        if (is_string($ascii)) {
            $key = $ascii;
        }
    }

    return strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '', $key));
}

function lead_webhook_scalar(mixed $value): string
{
    if (is_scalar($value)) {
        return trim((string) $value);
    }

    if (is_array($value)) {
        $parts = [];

        foreach ($value as $item) {
            if (is_scalar($item)) {
                $parts[] = trim((string) $item);
            }
        }

        return trim(implode(', ', array_filter($parts, static fn(string $part): bool => $part !== '')));
    }

    return '';
}

function lead_webhook_truncate(string $value, int $maxLength): string
{
    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength, 'UTF-8');
    }

    if (function_exists('iconv_substr')) {
        $truncated = iconv_substr($value, 0, $maxLength, 'UTF-8');
        if (is_string($truncated)) {
            return $truncated;
        }
    }

    return substr($value, 0, $maxLength);
}

function lead_webhook_response_answers(mixed $answers): array
{
    if (!is_array($answers)) {
        return [];
    }

    $normalized = [];

    foreach ($answers as $key => $answer) {
        if (count($normalized) >= 50) {
            break;
        }

        if (is_array($answer)) {
            $question = lead_webhook_scalar($answer['question'] ?? $answer['label'] ?? (is_string($key) ? $key : ''));
            $value = lead_webhook_scalar($answer['value'] ?? $answer['answer'] ?? '');
            $questionId = lead_webhook_scalar($answer['question_id'] ?? $answer['id'] ?? (is_string($key) ? $key : ''));
        } else {
            $question = is_string($key) ? $key : 'Resposta ' . ((int) $key + 1);
            $questionId = is_string($key) ? $key : 'answer_' . (int) $key;
            $value = lead_webhook_scalar($answer);
        }

        if ($value === '') {
            continue;
        }

        if (in_array(lead_webhook_normalize_key($questionId), ['email', 'mail', 'correioeletronico'], true)) {
            $question = 'E-mail';
        }

        $normalized[] = [
            'question_id' => lead_webhook_truncate($questionId, 120),
            'question' => lead_webhook_truncate($question !== '' ? $question : $questionId, 220),
            'value' => lead_webhook_truncate($value, 1000),
            'answer' => lead_webhook_truncate($value, 1000),
        ];
    }

    return $normalized;
}

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    header('Allow: POST');
    lead_webhook_respond(405, ['ok' => false, 'error' => 'Método não permitido. Use POST.']);
}

$settings = crm_read_settings();
$expectedToken = trim((string) ($settings['lead_webhook_token'] ?? ''));
$receivedTokenValue = $_SERVER['HTTP_X_CRM_WEBHOOK_TOKEN'] ?? $_GET['token'] ?? '';
$receivedToken = is_scalar($receivedTokenValue) ? trim((string) $receivedTokenValue) : '';

if ($expectedToken === '') {
    lead_webhook_respond(503, ['ok' => false, 'error' => 'Webhook ainda não configurado no CRM.']);
}

if ($receivedToken === '' || !hash_equals($expectedToken, $receivedToken)) {
    lead_webhook_respond(401, ['ok' => false, 'error' => 'Credencial do webhook inválida.']);
}

$tokenIdentity = hash('sha256', $expectedToken);
if (crm_throttle_is_limited('lead-webhook', $tokenIdentity, 120, 600)) {
    lead_webhook_respond(429, ['ok' => false, 'error' => 'Muitas tentativas. Tente novamente em alguns minutos.']);
}
crm_throttle_record('lead-webhook', $tokenIdentity, 600);

$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);

if ($contentLength > 256 * 1024) {
    lead_webhook_respond(413, ['ok' => false, 'error' => 'A requisição excede o tamanho permitido.']);
}

$rawBody = file_get_contents('php://input', false, null, 0, 256 * 1024 + 1) ?: '';

if (strlen($rawBody) > 256 * 1024) {
    lead_webhook_respond(413, ['ok' => false, 'error' => 'A requisição excede o tamanho permitido.']);
}

$contentType = strtolower(trim(explode(';', (string) ($_SERVER['CONTENT_TYPE'] ?? ''))[0]));

if ($contentType === 'application/json' || $contentType === 'application/ld+json') {
    $payload = json_decode($rawBody !== '' ? $rawBody : '{}', true);

    if (!is_array($payload)) {
        lead_webhook_respond(400, ['ok' => false, 'error' => 'JSON inválido.']);
    }
} else {
    $payload = $_POST;

    if ($payload === [] && $rawBody !== '' && $contentType === 'application/x-www-form-urlencoded') {
        parse_str($rawBody, $payload);
    }

    if (!is_array($payload)) {
        lead_webhook_respond(400, ['ok' => false, 'error' => 'Formato de dados inválido.']);
    }
}

if ($payload === []) {
    lead_webhook_respond(200, [
        'ok' => true,
        'accepted' => true,
        'created' => false,
        'message' => 'Endpoint disponível; nenhum lead foi criado.',
    ]);
}

if (is_array($payload['data'] ?? null)) {
    $payload += $payload['data'];
}

$rdEventType = strtoupper(lead_webhook_scalar($payload['event_type'] ?? ''));
$rdEntityType = strtoupper(lead_webhook_scalar($payload['entity_type'] ?? ''));
$rdLegacyLead = is_array($payload['leads'][0] ?? null) ? $payload['leads'][0] : null;
$isRdStationWebhook = $rdLegacyLead !== null
    || is_array($payload['contact'] ?? null)
    || ($rdEntityType === 'CONTACT'
        && in_array($rdEventType, ['WEBHOOK.CONVERTED', 'WEBHOOK.MARKED_OPPORTUNITY'], true));

$rdEventKey = '';
$rdContactKey = '';
if ($isRdStationWebhook) {
    $rdContact = $rdLegacyLead ?? (is_array($payload['contact'] ?? null) ? $payload['contact'] : []);
    $rdIdentity = lead_webhook_scalar($rdContact['uuid'] ?? $rdContact['id'] ?? $rdContact['email'] ?? '');
    $rdContactKey = $rdIdentity !== '' ? hash('sha256', strtolower($rdIdentity)) : '';
    $rdOccurrence = lead_webhook_scalar(
        $rdLegacyLead['last_conversion']['created_at']
        ?? $payload['event_timestamp']
        ?? ''
    );
    $rdConversionCount = lead_webhook_scalar(
        $rdLegacyLead['last_conversion']['cumulative_sum']
        ?? $rdLegacyLead['number_conversions']
        ?? ''
    );
    $rdIdentifier = lead_webhook_scalar(
        $rdLegacyLead['last_conversion']['content']['identificador']
        ?? $payload['event_identifier']
        ?? ''
    );

    // O horário de envio (timestamp) muda em tentativas repetidas. A data da
    // conversão identifica o mesmo evento nas duas versões do webhook do RD.
    $rdEventId = lead_webhook_scalar($payload['event_id'] ?? '');
    $rdEventKey = hash('sha256', json_encode([
        'version' => $rdLegacyLead !== null ? 'rd-v1' : 'rd-v2',
        'contact' => $rdIdentity,
        'event' => $rdEventType,
        'identifier' => $rdIdentifier,
        'occurred_at' => $rdOccurrence,
        'event_id' => $rdOccurrence === '' && $rdConversionCount === '' ? $rdEventId : '',
        'conversion_count' => $rdConversionCount,
        'fallback' => $rdOccurrence === '' && $rdConversionCount === '' && $rdEventId === '' ? hash('sha256', $rawBody) : '',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: $rawBody);
}

if (trim(lead_webhook_scalar($payload['website'] ?? '')) !== '') {
    lead_webhook_respond(200, ['ok' => true, 'created' => false]);
}

$rdOrigin = '';
$rdEventIdentifier = '';
if ($isRdStationWebhook && is_array($payload['contact'] ?? null)) {
    $rdOrigin = lead_webhook_scalar($payload['contact']['funnel']['origin'] ?? '');
}
if ($isRdStationWebhook) {
    $rdEventIdentifier = lead_webhook_scalar($payload['event_identifier'] ?? '');
}

// A tela clássica de Webhooks do RD Marketing envia {"leads":[{...}]}.
// O lead e os campos da última conversão precisam ser abertos antes do mapa.
if ($rdLegacyLead !== null) {
    $rdOrigin = lead_webhook_scalar(
        $rdLegacyLead['last_conversion']['source']
        ?? $rdLegacyLead['first_conversion']['source']
        ?? ''
    );
    $rdEventIdentifier = lead_webhook_scalar(
        $rdLegacyLead['last_conversion']['content']['identificador']
        ?? $rdLegacyLead['first_conversion']['content']['identificador']
        ?? ''
    );
    $payload = array_merge($payload, $rdLegacyLead);

    foreach (['last_conversion', 'first_conversion'] as $conversionKey) {
        $conversionFields = $rdLegacyLead[$conversionKey]['content'] ?? null;
        if (!is_array($conversionFields)) {
            continue;
        }

        foreach ($conversionFields as $key => $value) {
            if (is_string($key) && (!array_key_exists($key, $payload) || lead_webhook_scalar($payload[$key]) === '')) {
                $payload[$key] = $value;
            }
        }
    }

    $conversionOrigin = $rdLegacyLead['last_conversion']['conversion_origin']
        ?? $rdLegacyLead['first_conversion']['conversion_origin']
        ?? null;
    if (is_array($conversionOrigin)) {
        foreach (['source' => 'utm_source', 'medium' => 'utm_medium', 'campaign' => 'utm_campaign'] as $originKey => $utmKey) {
            if (trim(lead_webhook_scalar($payload[$utmKey] ?? '')) === '') {
                $payload[$utmKey] = lead_webhook_scalar($conversionOrigin[$originKey] ?? '');
            }
        }
    }

    $rdCustomFields = $rdLegacyLead['custom_fields'] ?? [];
    foreach ((is_array($rdCustomFields) ? $rdCustomFields : []) as $key => $value) {
        if (is_string($key) && (!array_key_exists($key, $payload) || lead_webhook_scalar($payload[$key]) === '')) {
            $payload[$key] = $value;
        }
    }

    if ($rdEventIdentifier !== '' && trim(lead_webhook_scalar($payload['page'] ?? '')) === '') {
        $payload['page'] = $rdEventIdentifier;
    }
}

foreach (['CRM Publi AI Soluções |', 'CRM Publi AI |', 'publi_ai_crm_', 'publiai_crm_'] as $ownEventPrefix) {
    if ($isRdStationWebhook && strncasecmp($rdEventIdentifier, $ownEventPrefix, strlen($ownEventPrefix)) === 0) {
        lead_webhook_respond(200, ['ok' => true, 'created' => false, 'ignored' => 'crm_callback']);
    }
}

for ($wrapperDepth = 0; $wrapperDepth < 3; $wrapperDepth++) {
    foreach (['data', 'lead', 'contact', 'fields'] as $wrapperKey) {
        $nestedPayload = $payload[$wrapperKey] ?? null;
        if (is_array($nestedPayload)) {
            $isList = $nestedPayload === []
                || array_keys($nestedPayload) === range(0, count($nestedPayload) - 1);

            if ($wrapperKey === 'fields' && $isList) {
                $mappedFields = [];
                foreach ($nestedPayload as $field) {
                    if (!is_array($field)) {
                        continue;
                    }

                    $fieldName = lead_webhook_scalar($field['name'] ?? $field['id'] ?? $field['key'] ?? $field['label'] ?? '');
                    if ($fieldName === '') {
                        continue;
                    }

                    $mappedFields[$fieldName] = $field['value'] ?? $field['answer'] ?? $field['selected'] ?? '';
                }
                $nestedPayload = $mappedFields;
            }

            $payload = array_merge($payload, $nestedPayload);
        }
    }
}

$values = [];
$normalizedPayload = [];
foreach ($payload as $key => $value) {
    if (is_string($key)) {
        $normalizedPayload[lead_webhook_normalize_key($key)] = $value;
    }
}

$fieldAliases = [
    'name' => ['name', 'nome', 'fullname', 'nomecompleto', 'leadname'],
    'whatsapp' => ['whatsapp', 'phone', 'telefone', 'celular', 'mobile', 'mobilephone', 'personalphone', 'mobilenumber', 'cellphone', 'cell', 'fone', 'phonenumber', 'telefonewhatsapp', 'whatsappnumber'],
    'company' => ['company', 'empresa', 'companyname', 'nomeempresa'],
    'cpf' => ['cpf', 'document'],
    'segment' => ['segment', 'segmento', 'industry', 'ramo'],
    'advertises' => ['advertises', 'advertising', 'comocontrolaosleads', 'comovocedivulga', 'divulgacao'],
    'message' => ['message', 'mensagem', 'necessidade', 'observacao', 'observacoes', 'notes', 'description'],
    'page' => ['page', 'pagina', 'landingpage', 'sourcepage'],
    'utm_source' => ['utmsource', 'trafficsource'],
    'utm_medium' => ['utmmedium', 'trafficmedium'],
    'utm_campaign' => ['utmcampaign', 'trafficcampaign'],
    'utm_content' => ['utmcontent', 'trafficcontent'],
    'utm_term' => ['utmterm', 'trafficterm'],
    'referrer' => ['referrer', 'referer'],
    'landing_path' => ['landingpath', 'pathname', 'pageurl'],
    'tags' => ['tags', 'etiquetas'],
];

foreach ($fieldAliases as $target => $aliases) {
    foreach ($aliases as $alias) {
        if (array_key_exists($alias, $normalizedPayload)) {
            $candidate = lead_webhook_scalar($normalizedPayload[$alias]);
            if ($candidate === '') {
                continue;
            }

            $values[$target] = $candidate;
            break;
        }
    }
}

if (trim((string) ($values['name'] ?? '')) === '') {
    $firstName = lead_webhook_scalar($normalizedPayload['firstname'] ?? '');
    $lastName = lead_webhook_scalar($normalizedPayload['lastname'] ?? '');
    $values['name'] = trim($firstName . ' ' . $lastName);
}

if ($isRdStationWebhook) {
    $rdEmail = lead_webhook_scalar($normalizedPayload['email'] ?? $normalizedPayload['emaillead'] ?? '');

    if (trim((string) ($values['name'] ?? '')) === '' && $rdEmail !== '') {
        $emailSeparator = strpos($rdEmail, '@');
        $values['name'] = $emailSeparator === false ? '' : trim(substr($rdEmail, 0, $emailSeparator));
    }

    // O RD pode enviar contatos sem celular. O CRM aceita o campo vazio e
    // preserva o e-mail como resposta do formulário.
    if (trim((string) ($values['name'] ?? '')) === ''
        && (trim((string) ($values['whatsapp'] ?? '')) !== '' || $rdEmail !== '')) {
        $values['name'] = 'Lead RD Station';
    }

    // A ação "Verificar" do RD pode enviar um evento de validação sem dados
    // de contato. Responder 2xx confirma a URL sem criar um card vazio.
    if (trim((string) ($values['name'] ?? '')) === ''
        && trim((string) ($values['whatsapp'] ?? '')) === ''
        && $rdEmail === '') {
        lead_webhook_respond(200, [
            'ok' => true,
            'accepted' => true,
            'created' => false,
            'message' => 'Validação recebida; nenhum lead foi criado.',
        ]);
    }
} elseif (trim((string) ($values['name'] ?? '')) === '' || trim((string) ($values['whatsapp'] ?? '')) === '') {
    lead_webhook_respond(422, ['ok' => false, 'error' => 'Informe os campos obrigatórios: name (ou nome) e whatsapp (ou telefone).']);
}

$lengthLimits = [
    'name' => 160,
    'whatsapp' => 40,
    'cpf' => 14,
    'company' => 180,
    'segment' => 180,
    'advertises' => 180,
    'message' => 10000,
    'page' => 2000,
    'utm_source' => 120,
    'utm_medium' => 120,
    'utm_campaign' => 180,
    'utm_content' => 180,
    'utm_term' => 180,
    'referrer' => 2000,
    'landing_path' => 2000,
    'tags' => 1000,
];

$leadPayload = [
    'name' => lead_webhook_truncate(trim((string) $values['name']), $lengthLimits['name']),
    'whatsapp' => lead_webhook_truncate(trim((string) $values['whatsapp']), $lengthLimits['whatsapp']),
    'page' => lead_webhook_truncate(trim((string) ($values['page'] ?? '')) ?: 'Landing page (webhook)', $lengthLimits['page']),
    'tags' => lead_webhook_truncate((string) ($values['tags'] ?? ''), $lengthLimits['tags']),
];

foreach (['cpf', 'company', 'segment', 'advertises', 'message', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'referrer', 'landing_path'] as $field) {
    $leadPayload[$field] = lead_webhook_truncate((string) ($values[$field] ?? ''), $lengthLimits[$field]);
}

$customAnswers = lead_webhook_response_answers($payload['answers'] ?? $payload['form_answers'] ?? []);
if ($isRdStationWebhook) {
    $customAnswers = array_values(array_filter(
        $customAnswers,
        static fn(array $answer): bool => !crm_is_technical_lead_answer(
            (string) ($answer['question_id'] ?? $answer['question'] ?? ''),
            (string) ($answer['answer'] ?? $answer['value'] ?? '')
        )
    ));
}
if ($rdOrigin !== '' && count($customAnswers) < 50) {
    $customAnswers[] = [
        'question_id' => 'rd_origin',
        'question' => 'Origem (RD Station)',
        'value' => lead_webhook_truncate($rdOrigin, 1000),
        'answer' => lead_webhook_truncate($rdOrigin, 1000),
    ];
}
if ($rdEventIdentifier !== '' && count($customAnswers) < 50) {
    $customAnswers[] = [
        'question_id' => 'rd_event_identifier',
        'question' => 'Evento de conversão (RD Station)',
        'value' => lead_webhook_truncate($rdEventIdentifier, 1000),
        'answer' => lead_webhook_truncate($rdEventIdentifier, 1000),
    ];
}
$recognizedAliases = [];
foreach ($fieldAliases as $aliases) {
    foreach ($aliases as $alias) {
        $recognizedAliases[$alias] = true;
    }
}
$recognizedAliases['firstname'] = true;
$recognizedAliases['lastname'] = true;
$reservedKeys = array_fill_keys([
    'website', 'data', 'lead', 'leads', 'contact', 'fields', 'answers', 'formanswers', 'formid', 'id',
    'event', 'eventid', 'eventtype', 'entitytype', 'eventidentifier', 'timestamp', 'eventtimestamp',
    'funnel', 'company', 'legalbases', 'token', 'csrf', 'csrftoken', 'password', 'authorization',
    'headers', 'createdat', 'updatedat', 'firstconversion', 'lastconversion', 'customfields',
    'publicurl', 'user', 'numberconversions', 'opportunity', 'fitscore', 'leadstage',
], true);

foreach ($payload as $key => $value) {
    if (!is_string($key)) {
        continue;
    }

    $normalizedKey = lead_webhook_normalize_key($key);
    if ($normalizedKey === '' || isset($recognizedAliases[$normalizedKey]) || isset($reservedKeys[$normalizedKey])) {
        continue;
    }

    $answerValue = lead_webhook_scalar($value);
    if ($answerValue === '' || count($customAnswers) >= 50) {
        continue;
    }

    if ($isRdStationWebhook && crm_is_technical_lead_answer($key, $answerValue)) {
        continue;
    }

    $displayQuestion = in_array($normalizedKey, ['email', 'emaillead', 'mail', 'correioeletronico'], true) ? 'E-mail' : $key;

    $customAnswers[] = [
        'question_id' => lead_webhook_truncate($normalizedKey, 120),
        'question' => lead_webhook_truncate($displayQuestion, 220),
        'value' => lead_webhook_truncate($answerValue, 1000),
        'answer' => lead_webhook_truncate($answerValue, 1000),
    ];
}

$leadPayload['form_answers'] = $customAnswers;
$leadPayload['form_id'] = '';
$landingSubmissionHash = hash('sha256', json_encode(
    $leadPayload,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
) ?: $rawBody);

try {
    $leadResult = $isRdStationWebhook
        ? crm_create_rd_webhook_lead_once($leadPayload, $rdEventKey, $rdContactKey)
        : crm_receive_landing_webhook_lead_once($leadPayload, $landingSubmissionHash);
    $lead = $leadResult['lead'];
} catch (Throwable $error) {
    error_log(sprintf(
        '[CRM lead webhook] request_id=%s save failed: %s',
        lead_webhook_request_id(),
        get_class($error)
    ));
    lead_webhook_respond(500, ['ok' => false, 'error' => 'Não foi possível salvar o lead no CRM.']);
}

lead_webhook_respond_before_side_effects([
    'ok' => true,
    'lead_id' => (string) ($lead['id'] ?? ''),
    'created' => (bool) ($leadResult['created'] ?? false),
    'reactivated' => (bool) ($leadResult['reactivated'] ?? false),
    'duplicate_reason' => (string) ($leadResult['duplicate_reason'] ?? ''),
]);

if (($leadResult['created'] ?? false) === true || ($leadResult['reactivated'] ?? false) === true) {
    try {
        crm_notify_created_lead_push($lead);
    } catch (Throwable $error) {
        error_log('Erro push Lead ' . (string) $lead['id'] . ': ' . $error->getMessage());
    }

    if (($leadResult['created'] ?? false) === true) {
        try {
            $metaResult = meta_capi_send_lead_created($lead, $leadPayload);
            if (($metaResult['ok'] ?? false) !== true && ($metaResult['skipped'] ?? false) !== true) {
                error_log('Erro Meta CAPI Lead ' . (string) $lead['id'] . ': ' . (string) ($metaResult['error'] ?? 'Erro desconhecido.'));
            }
        } catch (Throwable $error) {
            error_log('Erro Meta CAPI Lead ' . (string) $lead['id'] . ': ' . $error->getMessage());
        }
    }

    try {
        $emailResult = crm_send_lead_email_notification($lead);
        if (($emailResult['ok'] ?? false) !== true && ($emailResult['skipped'] ?? false) !== true) {
            error_log('Erro e-mail Lead ' . (string) $lead['id'] . ': ' . (string) ($emailResult['error'] ?? 'Erro desconhecido.'));
        }
    } catch (Throwable $error) {
        error_log('Erro e-mail Lead ' . (string) $lead['id'] . ': ' . $error->getMessage());
    }
}
