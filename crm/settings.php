<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/settings.php';
require_once __DIR__ . '/lib/whatsapp.php';
require_once __DIR__ . '/lib/push.php';
require_once __DIR__ . '/lib/openai-coach.php';
require_once __DIR__ . '/lib/lead-webhook-diagnostics.php';
require_once __DIR__ . '/lib/agent.php';
require_once __DIR__ . '/lib/agent-demo-catalog.php';

crm_require_admin();

$saved = ($_GET['saved'] ?? '') === '1';
$googleConnected = ($_GET['google_connected'] ?? '') === '1';
$googleError = (string) ($_GET['google_error'] ?? '');
$error = '';
$settings = crm_read_settings();
$agent = crm_agent_settings($settings);
$agentColumns = crm_read_kanban_columns();
$agentSimulation = null;
$openAiApiKeyConfigured = trim((string) ($settings['openai_api_key'] ?? '')) !== '';
$openAiCoachPrompt = crm_openai_coach_prompt();
$openAiCoachModel = crm_openai_coach_model();
$openAiCoachDocuments = crm_openai_coach_documents();
$notificationEmail = crm_notification_email();
$metaSettings = crm_meta_capi_settings();
$metaPixelId = $metaSettings['pixel_id'];
$metaAccessToken = $metaSettings['access_token'];
$metaAccessTokenConfigured = $metaAccessToken !== '';
$metaTestEventCode = $metaSettings['test_event_code'];
$whatsappAfterHoursSettings = crm_whatsapp_after_hours_settings();
$pilotStatusSettings = crm_pilot_status_settings();
$googleTagManagerId = crm_google_tag_manager_id();
$googleCalendarSettings = crm_google_calendar_settings();
$whatsappConfigured = crm_pilot_status_is_configured();
$emailConfigured = $notificationEmail !== '';
$pushConfigured = crm_push_is_configured();
$metaConfigured = $metaPixelId !== '' && $metaAccessToken !== '';
$pilotStatusWebhookSecretConfigured = $pilotStatusSettings['webhook_secret'] !== '';
$gtmConfigured = $googleTagManagerId !== '';
$googleCalendarConfigured = crm_google_calendar_is_configured();
$googleCalendarConnected = crm_google_calendar_is_connected();
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$host = (string) ($_SERVER['HTTP_HOST'] ?? '');
$scriptDir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/crm/settings.php'))), '/');
$pilotStatusWebhookUrl = $host !== '' ? ($https ? 'https://' : 'http://') . $host . $scriptDir . '/api/pilot-status-webhook.php' : '';
$leadWebhookToken = trim((string) ($settings['lead_webhook_token'] ?? ''));
$leadWebhookAttempts = crm_lead_webhook_recent_attempts();
$leadWebhookDiagnosticsWritable = is_writable(__DIR__ . '/data');
$leadWebhookUrl = '';
$configuredAppUrl = trim((string) (crm_config()['app_url'] ?? ''));
$configuredAppUrlParts = $configuredAppUrl !== '' ? parse_url($configuredAppUrl) : false;

if (
    is_array($configuredAppUrlParts)
    && in_array(strtolower((string) ($configuredAppUrlParts['scheme'] ?? '')), ['http', 'https'], true)
    && trim((string) ($configuredAppUrlParts['host'] ?? '')) !== ''
) {
    $leadWebhookBaseUrl = rtrim($configuredAppUrl, '/');
} elseif ($host !== '' && preg_match('/\\A[a-z0-9.:-]+\\z/i', $host) === 1) {
    $forwardedProtocol = strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')));
    $scheme = $https || $forwardedProtocol === 'https' ? 'https' : 'http';
    $leadWebhookBaseUrl = $scheme . '://' . $host . $scriptDir;
} else {
    $leadWebhookBaseUrl = '';
}

if ($leadWebhookToken !== '' && $leadWebhookBaseUrl !== '') {
    $leadWebhookUrl = $leadWebhookBaseUrl . '/api/lead-webhook.php?token=' . rawurlencode($leadWebhookToken);
}
$catalogUrl = crm_agent_demo_catalog_url($settings);
$catalogModeExplicit = ($_GET['webhook'] ?? '') === 'get';
$catalogMode = $catalogModeExplicit || $catalogUrl !== '';
$catalogExample = preg_replace('#/crm$#D', '', $leadWebhookBaseUrl) . '/demo-imoveis/consulta.php';

$googleCalendarErrorMessages = [
    'missing_config' => 'Informe o Client ID e o Client Secret antes de conectar o Google Agenda.',
    'invalid_state' => 'A conexão com o Google expirou. Tente conectar novamente.',
    'denied' => 'A conexão com o Google Agenda foi cancelada.',
    'missing_code' => 'O Google não retornou o código de autorização.',
    'token' => 'Não foi possível concluir a conexão com o Google Agenda.',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    crm_require_valid_csrf();
    $settingsSection = (string) ($_POST['settings_section'] ?? '');

    if ($settingsSection === 'whatsapp') {
        $businessStartTime = crm_normalize_whatsapp_business_time(
            (string) ($_POST['whatsapp_business_start_time'] ?? '08:00'),
            '08:00:00'
        );
        $businessEndTime = crm_normalize_whatsapp_business_time(
            (string) ($_POST['whatsapp_business_end_time'] ?? '18:00'),
            '18:00:00'
        );

        if ($businessStartTime >= $businessEndTime) {
            $error = 'O início do horário comercial deve ser anterior ao fim.';
        }

        $settings['whatsapp_after_hours_enabled'] = (($_POST['whatsapp_after_hours_enabled'] ?? '') === '1');
        $settings['whatsapp_business_start_time'] = $businessStartTime;
        $settings['whatsapp_business_end_time'] = $businessEndTime;
        $settings['whatsapp_business_saturday_enabled'] = (($_POST['whatsapp_business_saturday_enabled'] ?? '') === '1');
        $settings['whatsapp_business_sunday_enabled'] = (($_POST['whatsapp_business_sunday_enabled'] ?? '') === '1');
        $settings['whatsapp_after_hours_message'] = trim((string) ($_POST['whatsapp_after_hours_message'] ?? ''));
        $settings['pilot_status_base_url'] = crm_normalize_url_base((string) ($_POST['pilot_status_base_url'] ?? ''), 'https://pilotstatus.com.br/v1');
        $pilotStatusWebhookSecret = trim((string) ($_POST['pilot_status_webhook_secret'] ?? ''));

        if ($pilotStatusWebhookSecret !== '') {
            $settings['pilot_status_webhook_secret'] = $pilotStatusWebhookSecret;
        }

        $pilotStatusApiKey = trim((string) ($_POST['pilot_status_api_key'] ?? ''));
        if ($pilotStatusApiKey !== '') {
            $settings['pilot_status_api_key'] = $pilotStatusApiKey;
        }
    }

    if ($settingsSection === 'email') {
        $rawEmail = trim((string) ($_POST['notification_email'] ?? ''));
        $normalizedEmail = crm_normalize_notification_email($rawEmail);

        if ($rawEmail !== '' && $normalizedEmail === '') {
            $error = 'Informe um e-mail válido para receber as notificações.';
        } else {
            $settings['notification_email'] = $normalizedEmail;
        }
    }

    if ($settingsSection === 'lead_webhook') {
        $action = (string) ($_POST['webhook_action'] ?? 'generate');

        if ($action === 'generate' || $action === 'rotate') {
            try {
                $settings['lead_webhook_token'] = bin2hex(random_bytes(32));
            } catch (Throwable $tokenError) {
                $error = 'Não foi possível gerar o link do webhook. Tente novamente.';
            }
        }
    }

    if ($settingsSection === 'demo_catalog') {
        $catalogModeExplicit = true;
        $catalogMode = true;
        $catalogUrl = trim(is_string($_POST['demo_catalog_url'] ?? null) ? $_POST['demo_catalog_url'] : '');
        if ($catalogUrl !== '' && !crm_agent_demo_catalog_url_is_valid($catalogUrl)) {
            $error = 'Informe a URL HTTPS completa do endpoint demo-imoveis/consulta.php. No XAMPP local, use http://localhost.';
        } else {
            $settings['demo_catalog_url'] = $catalogUrl;
        }
    }

    if ($settingsSection === 'push') {
        $subject = trim((string) ($_POST['push_vapid_subject'] ?? ''));

        if ($subject === '') {
            $subject = crm_push_default_subject();
        }

        if (!str_starts_with($subject, 'mailto:') && !str_starts_with($subject, 'https://')) {
            $error = 'O assunto VAPID deve começar com mailto: ou https://.';
        } else {
            try {
                $keys = crm_push_generate_keys();
                if ($pushConfigured) {
                    crm_push_clear_subscriptions();
                }
                $settings['push_vapid_public_key'] = $keys['public_key'];
                $settings['push_vapid_private_key'] = $keys['private_key'];
                $settings['push_vapid_subject'] = $subject;
            } catch (Throwable $pushError) {
                $error = $pushError->getMessage();
            }
        }
    }

    if ($settingsSection === 'meta') {
        $settings['meta_pixel_id'] = preg_replace('/\D+/', '', (string) ($_POST['meta_pixel_id'] ?? '')) ?? '';
        $metaAccessTokenInput = trim((string) ($_POST['meta_access_token'] ?? ''));

        if ($metaAccessTokenInput !== '') {
            $settings['meta_access_token'] = $metaAccessTokenInput;
        }

        $settings['meta_test_event_code'] = trim((string) ($_POST['meta_test_event_code'] ?? ''));
    }

    if ($settingsSection === 'gtm') {
        $settings['google_tag_manager_id'] = crm_normalize_gtm_id((string) ($_POST['google_tag_manager_id'] ?? ''));
    }

    if ($settingsSection === 'google_calendar') {
        $settings['google_calendar_client_id'] = trim((string) ($_POST['google_calendar_client_id'] ?? ''));
        $settings['google_calendar_redirect_uri'] = trim((string) ($_POST['google_calendar_redirect_uri'] ?? ''));
        $settings['google_calendar_id'] = trim((string) ($_POST['google_calendar_id'] ?? 'primary')) ?: 'primary';

        $clientSecret = trim((string) ($_POST['google_calendar_client_secret'] ?? ''));

        if ($clientSecret !== '') {
            $settings['google_calendar_client_secret'] = $clientSecret;
        }
    }

    if ($settingsSection === 'whatsapp_agent') {
        $name = trim(is_string($_POST['agent_name'] ?? null) ? $_POST['agent_name'] : '');
        $instructions = trim(is_string($_POST['agent_instructions'] ?? null) ? $_POST['agent_instructions'] : '');
        $idleMinutes = filter_var($_POST['agent_summary_idle_minutes'] ?? null, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $model = trim(is_string($_POST['agent_model'] ?? null) ? $_POST['agent_model'] : '');
        $mediaHost = strtolower(trim(is_string($_POST['agent_media_host'] ?? null) ? $_POST['agent_media_host'] : ''));
        if ($mediaHost !== '' && (strlen($mediaHost) > 253 || !filter_var($mediaHost, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            || !str_contains($mediaHost, '.') || filter_var($mediaHost, FILTER_VALIDATE_IP))) {
            $error = 'Informe apenas o domínio HTTPS de mídia fornecido pelo Pilot Status.';
        }
        $enabled = ($_POST['agent_enabled'] ?? '') === '1';
        if (preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._-]{0,99}$/D', $model) !== 1) {
            $error = 'Informe um identificador de modelo OpenAI válido.';
        }
        if ($enabled && ($instructions === '' || !$openAiApiKeyConfigured || !crm_pilot_status_is_configured())) {
            $error = 'Para ativar a IA, configure as instruções, a chave da OpenAI e a API key do Pilot Status.';
        }

        $selectedColumns = is_array($_POST['agent_columns'] ?? null) ? $_POST['agent_columns'] : [];
        $criteria = is_array($_POST['agent_column_criteria'] ?? null) ? $_POST['agent_column_criteria'] : [];
        $columnRules = [];

        if ($name === '' || mb_strlen($name) > 80 || mb_strlen($instructions) > 12000 || $idleMinutes === false) {
            $error = 'Informe um nome de até 80 caracteres, instruções de até 12 mil caracteres e um prazo de pelo menos 1 minuto.';
        }

        foreach ($agentColumns as $column) {
            $status = (string) $column['status'];
            if (!in_array($status, $selectedColumns, true)) {
                continue;
            }
            $criterion = trim(is_string($criteria[$status] ?? null) ? $criteria[$status] : '');
            if ($criterion === '' || mb_strlen($criterion) > 2000) {
                $error = 'Informe um critério de até 2 mil caracteres para cada coluna liberada.';
                break;
            }
            $columnRules[$status] = $criterion;
        }

        $agent = [
            'enabled' => $enabled,
            'model' => $model,
            'media_host' => $mediaHost,
            'name' => $name,
            'instructions' => $instructions,
            'summary_idle_minutes' => $idleMinutes === false ? 30 : $idleMinutes,
            'columns' => $columnRules,
        ];
        $settings['whatsapp_agent'] = $agent;
    }

    if ($settingsSection === 'agent_simulation') {
        $scenario = trim(is_string($_POST['agent_scenario'] ?? null) ? $_POST['agent_scenario'] : '');
        $file = $_FILES['agent_attachment'] ?? null;
        if (mb_strlen($scenario) > 12000) {
            $error = 'A simulação aceita até 12 mil caracteres de texto.';
        } else {
            try {
                require_once __DIR__ . '/lib/agent-openai.php';
                $input = $scenario === '' ? [] : [['type' => 'input_text', 'text' => $scenario]];
                if (is_array($file) && (int) $file['error'] !== UPLOAD_ERR_NO_FILE) {
                    if ((int) $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                        throw new RuntimeException('Não foi possível ler o anexo de teste.');
                    }
                    $input[] = crm_agent_media_input($file['tmp_name'])
                        ?? ['type' => 'input_text', 'text' => '[Anexo do cliente indisponível ou ilegível]'];
                }
                if ($input === []) {
                    throw new RuntimeException('Informe uma mensagem ou um anexo de teste.');
                }
                $agentSimulation = crm_agent_model_decision(
                    $agent, $input, false, crm_agent_demo_catalog($settings), crm_agent_demo_catalog_url($settings) !== ''
                );
            } catch (Throwable $simulationError) {
                $error = 'Não foi possível concluir a simulação. Confira o texto, o anexo e a configuração da OpenAI.';
            }
        }
    }

    if ($settingsSection === 'openai') {
        $openAiApiKey = trim((string) ($_POST['openai_api_key'] ?? ''));

        if ($openAiApiKey !== '') {
            if (strlen($openAiApiKey) > 255) {
                $error = 'A chave da OpenAI é inválida ou excede o tamanho permitido.';
            } else {
                $settings['openai_api_key'] = $openAiApiKey;
            }
        }

        $coachPrompt = trim((string) ($_POST['openai_coach_prompt'] ?? ''));
        $coachModel = trim((string) ($_POST['openai_coach_model'] ?? 'gpt-5.6-luna'));

        if ($coachPrompt !== '') {
            $settings['openai_coach_prompt'] = $coachPrompt;
        } else {
            unset($settings['openai_coach_prompt']);
        }

        if (!in_array($coachModel, ['gpt-5.6-luna', 'gpt-5.6-terra', 'gpt-5.6-sol'], true)) {
            $coachModel = 'gpt-5.6-luna';
        }
        $settings['openai_coach_model'] = $coachModel;

        if ($error === '' && isset($_FILES['openai_coach_document']) && (int) ($_FILES['openai_coach_document']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            try {
                // Persist a newly entered API key before using it to upload a
                // document in the same form submission.
                if ($openAiApiKey !== '' && !$openAiApiKeyConfigured) {
                    crm_write_settings($settings);
                }
                $currentSettingsUser = crm_current_user();
                crm_openai_coach_upload_document(
                    $_FILES['openai_coach_document'],
                    (int) ($currentSettingsUser['id'] ?? 0)
                );
            } catch (Throwable $uploadError) {
                $error = $uploadError->getMessage();
            }
        }
    }

    if ($error === '' && $settingsSection !== 'agent_simulation') {
        crm_write_settings($settings);
        header('Location: settings.php?saved=1' . ($settingsSection === 'demo_catalog' ? '&webhook=get#integracao-webhook' : ''));
        exit;
    }
}
?>
<!doctype html>
<html lang="pt-BR">
  <!-- CRM build: 20260817-after-hours-v2 -->
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Configurações | CRM</title>
    <link rel="stylesheet" href="./assets/crm.css?v=20261206-crm-port-v1" />
  </head>
  <body class="settings-page">
    <div class="app-shell">
      <aside class="sidebar" aria-label="Navegação do CRM">
        <a class="brand" href="index.php" aria-label="Início">
          <span class="brand-mark"><img src="./assets/publiai-mark.png" alt="PUBLI AI SOLUÇÕES" /></span>
        </a>
        <nav class="sidebar-tabs" aria-label="Atalhos do CRM">
          <a class="sidebar-whatsapp" href="whatsapp.php" title="Conversas do WhatsApp" aria-label="Conversas do WhatsApp">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <path d="M7.4 14.8H6.2a4 4 0 0 1-4-4V7.2a4 4 0 0 1 4-4h7.1a4 4 0 0 1 4 4v.6" />
              <path d="M10.7 8.2h6.2a4 4 0 0 1 4 4v2.7a4 4 0 0 1-4 4h-2.5L11 21v-2.1h-.3a4 4 0 0 1-4-4v-2.7a4 4 0 0 1 4-4Z" />
            </svg>
          </a>
          <a href="dashboard.php" title="Dashboard do gestor" aria-label="Dashboard do gestor">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <path d="M4 19V5" />
              <path d="M4 19h16" />
              <path d="M8 16V9" />
              <path d="M12 16V7" />
              <path d="M16 16v-5" />
            </svg>
          </a>
          <a href="whatsapp-templates.php" title="Templates WhatsApp" aria-label="Templates WhatsApp">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 4.5h14v15H5z" /><path d="M8 8h8M8 12h8M8 16h5" /></svg>
          </a>
          <a href="commercial.php" title="Área comercial" aria-label="Área comercial">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <path d="M8 10.5a3 3 0 1 0 0-6 3 3 0 0 0 0 6Z" />
              <path d="M16 11a2.7 2.7 0 1 0 0-5.4 2.7 2.7 0 0 0 0 5.4Z" />
              <path d="M3.5 19.5v-1.2A4.5 4.5 0 0 1 8 13.8a4.5 4.5 0 0 1 4.5 4.5v1.2" />
              <path d="M13.4 14.2c.8-.5 1.7-.8 2.6-.8a4.2 4.2 0 0 1 4.2 4.2v1.9" />
            </svg>
          </a>
        </nav>
        <a class="sidebar-exit" href="logout.php" title="Sair">Sair</a>
      </aside>

      <div class="workspace">
        <header class="topbar">
          <nav class="topbar-nav" aria-label="Áreas do CRM">
            <a href="index.php">Contatos</a>
            <a href="followups.php">Follow-up</a>
            <a href="dashboard.php">Dashboard</a>
            <a href="commercial.php">Comercial</a>
            <a href="whatsapp-templates.php">Templates</a>
            <a class="active" href="settings.php">Configurações</a>
          </nav>
        </header>

        <header class="app-header">
          <div>
            <p class="eyebrow">Integrações</p>
            <h1>Configurações do CRM</h1>
          </div>
        </header>

        <?php if ($saved): ?>
          <div class="alert success">Configuração salva.</div>
        <?php endif; ?>

        <?php if ($googleConnected): ?>
          <div class="alert success">Google Agenda conectado.</div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
          <div class="alert"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($googleError !== ''): ?>
          <div class="alert"><?= htmlspecialchars($googleCalendarErrorMessages[$googleError] ?? 'Erro ao conectar o Google Agenda.') ?></div>
        <?php endif; ?>

        <main class="dashboard settings-layout">
          <section class="settings-group">
            <header class="settings-group-header">
              <div>
                <p class="eyebrow">Notificações</p>
                <h2>Notificações de leads</h2>
              </div>
            </header>

            <div class="integrations-layout">
              <section class="automation-card integration-card">
                <header class="integration-card-header">
                  <span class="integration-icon whatsapp-icon" aria-hidden="true">
                    <svg class="brand-logo" viewBox="0 0 48 48" focusable="false">
                      <circle cx="24" cy="24" r="21" fill="#25D366" />
                      <path fill="#fff" d="M34.6 29.9c-.4 1.2-2.2 2.2-3.2 2.3-.9.1-2.1.2-6.1-1.5-5.1-2.1-8.4-7.4-8.6-7.7-.2-.3-2.1-2.8-2.1-5.3s1.3-3.7 1.8-4.2c.5-.5 1.1-.6 1.5-.6h1.1c.3 0 .8-.1 1.2.9.4 1 .1.2 1.4 3.4.1.3.2.7 0 1.1-.2.4-.3.6-.6.9-.3.3-.5.6-.8.9-.2.3-.5.6-.2 1.1.3.5 1.2 2 2.6 3.2 1.8 1.6 3.3 2.1 3.8 2.4.5.3.8.2 1.1-.1.3-.4 1.2-1.4 1.6-1.9.3-.5.7-.4 1.1-.2.5.2 2.8 1.3 3.3 1.6.5.3.8.4.9.6.1.3.1 1.7-.3 2.9Z" />
                      <path fill="#fff" d="M24 7.7A16.2 16.2 0 0 0 9.9 31.9L8 39l7.3-1.9A16.2 16.2 0 1 0 24 7.7Zm0 29.4c-2.7 0-5.2-.8-7.4-2.2l-.5-.3-4.3 1.1 1.2-4.2-.3-.5A13.2 13.2 0 1 1 24 37.1Z" />
                    </svg>
                  </span>
                  <div>
                    <p class="integration-kicker">Atendimento</p>
                    <h2>WhatsApp</h2>
                  </div>
                  <span class="integration-status <?= $whatsappConfigured ? 'is-active' : '' ?>">
                    <?= $whatsappConfigured ? 'Configurado' : 'Inativo' ?>
                  </span>
                </header>
                <p class="integration-description">Configure o Pilot Status para enviar e receber mensagens no CRM.</p>

                <form class="flow-form" method="post">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="whatsapp" />
                  <div class="settings-subgroup">
                    <div>
                      <p class="integration-kicker">Automação</p>
                      <h3>Resposta fora do horário</h3>
                    </div>
                    <label class="checkbox-field">
                      <input type="checkbox" name="whatsapp_after_hours_enabled" value="1" <?= $whatsappAfterHoursSettings['enabled'] ? 'checked' : '' ?> />
                      <span>Responder automaticamente fora do horário comercial</span>
                    </label>
                    <div class="access-time-fields">
                      <label>
                        Início do atendimento
                        <input type="time" name="whatsapp_business_start_time" value="<?= htmlspecialchars(substr($whatsappAfterHoursSettings['business_start_time'], 0, 5)) ?>" required />
                      </label>
                      <label>
                        Fim do atendimento
                        <input type="time" name="whatsapp_business_end_time" value="<?= htmlspecialchars(substr($whatsappAfterHoursSettings['business_end_time'], 0, 5)) ?>" required />
                      </label>
                    </div>
                    <div class="access-weekend-fields">
                      <label class="checkbox-field">
                        <input type="checkbox" name="whatsapp_business_saturday_enabled" value="1" <?= $whatsappAfterHoursSettings['saturday_enabled'] ? 'checked' : '' ?> />
                        <span>Atender aos sábados</span>
                      </label>
                      <label class="checkbox-field">
                        <input type="checkbox" name="whatsapp_business_sunday_enabled" value="1" <?= $whatsappAfterHoursSettings['sunday_enabled'] ? 'checked' : '' ?> />
                        <span>Atender aos domingos</span>
                      </label>
                    </div>
                    <label>
                      Mensagem automática
                      <textarea name="whatsapp_after_hours_message" rows="4" maxlength="1000" required><?= htmlspecialchars($whatsappAfterHoursSettings['message']) ?></textarea>
                    </label>
                    <small class="settings-help">A mensagem é enviada somente quando o cliente iniciar ou continuar a conversa fora do horário. Ela é uma resposta de atendimento e fica separada dos templates e da fila de follow-up.</small>
                  </div>

                  <div class="settings-subgroup">
                    <div>
                      <p class="integration-kicker">Pilot Status</p>
                      <h3>API não oficial (QR Code)</h3>
                    </div>
                    <label>
                      Base URL
                      <input type="url" name="pilot_status_base_url" value="<?= htmlspecialchars($pilotStatusSettings['base_url']) ?>" placeholder="https://pilotstatus.com.br/v1" autocomplete="off" />
                    </label>
                    <label>
                      API key
                      <input type="password" name="pilot_status_api_key" value="" placeholder="<?= $pilotStatusSettings['api_key'] !== '' ? 'API key salva. Preencha só para trocar.' : 'Cole a chave ps_ do número conectado por QR Code' ?>" autocomplete="new-password" />
                    </label>
                    <label>
                      Segredo de assinatura do webhook
                      <input type="password" name="pilot_status_webhook_secret" value="" placeholder="<?= $pilotStatusWebhookSecretConfigured ? 'Segredo salvo. Preencha só para trocar.' : 'Cole o segredo exibido ao criar ou rotacionar o webhook' ?>" autocomplete="new-password" />
                    </label>
                    <?php if ($pilotStatusWebhookUrl !== ''): ?>
                      <label>
                        URL do webhook Pilot Status
                        <input type="url" value="<?= htmlspecialchars($pilotStatusWebhookUrl) ?>" readonly />
                      </label>
                      <small class="settings-help">Conecte o número por QR Code no Pilot Status, use a base <code>https://pilotstatus.com.br/v1</code> e cadastre esta URL em Webhooks. Assine <code>message.received</code>, <code>message.reply</code>, <code>message.sent</code>, <code>message.delivered</code>, <code>message.read</code> e <code>message.failed</code>. Webhooks novos usam HMAC-SHA256; a API retorna o segredo uma única vez ao criar ou rotacionar o webhook. Cole-o aqui para validar as entregas. Webhooks antigos sem segredo continuam compatíveis até a rotação. O evento <code>message.read</code> depende da confirmação de leitura do contato.</small>
                    <?php endif; ?>
                  </div>

                  <button class="integration-save" type="submit">
                    <span aria-hidden="true">✓</span>
                    Salvar configurações
                  </button>
                </form>

              </section>

              <section class="automation-card integration-card" id="integracao-webhook">
                <header class="integration-card-header">
                  <span class="integration-icon" aria-hidden="true">↗</span>
                  <div>
                    <p class="integration-kicker">Integrações</p>
                    <h2>Webhook</h2>
                  </div>
                </header>
                <div class="flow-form">
                  <label>
                    Método
                    <select data-webhook-method
                      data-preference-key="crm.webhook.method.<?= (int) (crm_current_user()['id'] ?? 0) ?>"
                      data-explicit-method="<?= $catalogModeExplicit ? 'get' : '' ?>"
                      aria-controls="webhook-post webhook-get">
                      <option value="post" <?= $catalogMode ? '' : 'selected' ?>>POST — Receber leads (RD Station e landing page)</option>
                      <option value="get" <?= $catalogMode ? 'selected' : '' ?>>GET — Consultar imóveis pela IA</option>
                    </select>
                  </label>
                </div>
                <div id="webhook-get" <?= $catalogMode ? '' : 'hidden' ?>>
                  <form class="flow-form" method="post">
                    <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                    <input type="hidden" name="settings_section" value="demo_catalog" />
                    <label>
                      URL de consulta do catálogo (GET)
                      <input type="url" name="demo_catalog_url" maxlength="500" value="<?= htmlspecialchars($catalogUrl, ENT_QUOTES, 'UTF-8') ?>" placeholder="<?= htmlspecialchars($catalogExample, ENT_QUOTES, 'UTF-8') ?>" />
                    </label>
                    <small class="settings-help">Cole o link que termina em <code>demo-imoveis/consulta.php</code>. Para desativar a consulta, salve o campo vazio.</small>
                    <button class="integration-save" type="submit">Salvar URL de consulta</button>
                  </form>
                </div>
                <div id="webhook-post" <?= $catalogMode ? 'hidden' : '' ?>>
                <p class="integration-description">Compartilhe o endpoint com o desenvolvedor da landing page. O servidor do site deve enviar cada cadastro ao CRM por uma requisição POST.</p>

                <?php if ($leadWebhookUrl !== ''): ?>
                  <div class="flow-form">
                    <label>
                      URL do webhook (POST)
                      <input type="url" data-lead-webhook-url value="<?= htmlspecialchars($leadWebhookUrl, ENT_QUOTES, 'UTF-8') ?>" readonly />
                    </label>
                    <button class="secondary-action" type="button" data-copy-lead-webhook>Copiar URL</button>
                    <button class="secondary-action" type="button" data-test-lead-webhook>Testar endpoint</button>
                    <small class="settings-help" data-test-lead-webhook-result aria-live="polite">O teste verifica a URL sem criar um lead.</small>
                    <small class="settings-help">Trate este link como uma senha. Envie-o apenas ao desenvolvedor responsável e faça a chamada pelo servidor da landing page, sem expor a URL no navegador.</small>
                    <div class="settings-subgroup">
                      <strong>Campos aceitos</strong>
                      <small class="settings-help">A mesma URL pode ser usada em várias landing pages; não precisa gerar um link por campanha. No formato direto, envie JSON com <code>name</code> e <code>whatsapp</code> (ou <code>telefone</code>/<code>celular</code>). Também aceita os dois formatos do RD Station Marketing: o atual, com <code>contact</code>, e o formato clássico da tela de integrações, com <code>leads[0]</code>, <code>custom_fields</code> e <code>last_conversion</code>. Uma nova inscrição, seja do RD ou de uma landing page, atualiza o contato com o mesmo WhatsApp, registra o retorno no histórico e move o card para Novo. Reenvios da mesma conversão do RD não repetem a movimentação; reenvios idênticos da landing page em até cinco minutos também são ignorados. Celular não é obrigatório quando o contato do RD tem e-mail. Respostas personalizadas ficam nos dados do lead. O formato clássico permite aproveitar origem, mídia e campanha em <code>conversion_origin</code>; o formato atual informa a origem em <code>contact.funnel.origin</code>. Para atribuir UTMs individuais em uma landing page própria, ela deve capturá-las e incluí-las no POST. O CRM também extrai UTMs de uma URL completa em <code>page</code> ou <code>landing_path</code>. Aceita empresa, mensagem e campos agrupados em <code>lead</code>, <code>data</code>, <code>contact</code> ou <code>fields</code>.</small>
                      <pre class="settings-help" data-lead-webhook-example><?= htmlspecialchars("{\n  \"name\": \"João da Silva\",\n  \"email\": \"joao@empresa.com.br\",\n  \"celular\": \"11999999999\",\n  \"page\": \"Landing page - Consultoria\",\n  \"landing_path\": \"/consultoria\",\n  \"answers\": {\n    \"interesse\": \"Quero uma landing page\",\n    \"prazo\": \"Nos próximos 30 dias\"\n  },\n  \"utm_source\": \"google\",\n  \"utm_medium\": \"cpc\",\n  \"utm_campaign\": \"consultoria-2026\",\n  \"utm_content\": \"video-a\",\n  \"utm_term\": \"crm\"\n}", ENT_QUOTES, 'UTF-8') ?></pre>
                    </div>
                  </div>
                <?php else: ?>
                  <p class="settings-help">Gere uma URL segura para compartilhar com o desenvolvedor. O link antigo deixa de funcionar quando você gerar outro.</p>
                <?php endif; ?>

                <form class="flow-form" method="post">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="lead_webhook" />
                  <input type="hidden" name="webhook_action" value="<?= $leadWebhookUrl !== '' ? 'rotate' : 'generate' ?>" />
                  <button class="integration-save" type="submit">
                    <span aria-hidden="true">↻</span>
                    <?= $leadWebhookUrl !== '' ? 'Gerar novo link' : 'Gerar link do webhook' ?>
                  </button>
                </form>
                <div class="settings-subgroup">
                  <strong>Últimas tentativas do webhook</strong>
                  <small class="settings-help">Depois de clicar em “Verificar” no RD Station, atualize esta página. Os horários abaixo estão em UTC. Este histórico mostra apenas método, formato e resultado; não guarda o link, token ou dados do lead.</small>
                  <?php if (!$leadWebhookDiagnosticsWritable): ?>
                    <small class="settings-help">O diretório crm/data precisa ter permissão de escrita para registrar as tentativas.</small>
                  <?php endif; ?>
                  <?php if ($leadWebhookAttempts === []): ?>
                    <small class="settings-help">Nenhuma requisição chegou ao arquivo do webhook desde a publicação deste diagnóstico.</small>
                  <?php else: ?>
                    <div class="settings-help" style="overflow-x:auto">
                      <table style="width:100%;text-align:left;border-spacing:10px 6px">
                        <thead><tr><th>Horário</th><th>ID</th><th>Etapa</th><th>HTTP</th><th>Método</th><th>Formato</th><th>Resultado</th></tr></thead>
                        <tbody>
                          <?php foreach ($leadWebhookAttempts as $attempt): ?>
                            <tr>
                              <td><?= htmlspecialchars((string) ($attempt['at'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                              <td><?= htmlspecialchars((string) ($attempt['request_id'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                              <td><?= htmlspecialchars((string) ($attempt['phase'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                              <td><?= htmlspecialchars((string) ($attempt['status'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                              <td><?= htmlspecialchars((string) ($attempt['method'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                              <td><?= htmlspecialchars((string) ($attempt['content_type'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                              <td><?= htmlspecialchars((string) ($attempt['result'] ?? ''), ENT_QUOTES, 'UTF-8') ?></td>
                            </tr>
                          <?php endforeach; ?>
                        </tbody>
                      </table>
                    </div>
                  <?php endif; ?>
                </div>
                </div>
              </section>

              <section class="automation-card integration-card">
                <header class="integration-card-header">
                  <span class="integration-icon email-icon" aria-hidden="true">
                    <svg class="brand-logo" viewBox="0 0 48 48" focusable="false">
                      <path fill="#0ea5e9" d="M8 14.5A4.5 4.5 0 0 1 12.5 10h23A4.5 4.5 0 0 1 40 14.5v19a4.5 4.5 0 0 1-4.5 4.5h-23A4.5 4.5 0 0 1 8 33.5v-19Z" />
                      <path fill="#fff" d="M12.2 15.4c.5-.7 1.5-.8 2.2-.3L24 22.4l9.6-7.3c.7-.5 1.7-.4 2.2.3.5.7.4 1.7-.3 2.2l-10.6 8a1.6 1.6 0 0 1-1.9 0l-10.6-8a1.6 1.6 0 0 1-.3-2.2Z" />
                      <path fill="#bae6fd" d="M13.1 31.4 20 24.9l2.2 1.7-7 6.6c-.6.6-1.6.6-2.2-.1-.6-.6-.6-1.6.1-2.2Zm19.7 1.8-7-6.6 2.2-1.7 6.9 6.5c.6.6.7 1.6.1 2.2-.6.6-1.6.7-2.2.1Z" />
                    </svg>
                  </span>
                  <div>
                    <p class="integration-kicker">Notificação</p>
                    <h2>E-mail</h2>
                  </div>
                  <span class="integration-status <?= $emailConfigured ? 'is-active' : '' ?>">
                    <?= $emailConfigured ? 'Configurado' : 'Inativo' ?>
                  </span>
                </header>
                <p class="integration-description">E-mail do cliente que também recebe a notificação quando um novo lead entra no CRM.</p>

                <form class="flow-form" method="post">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="email" />
                  <label>
                    E-mail para notificação
                    <input type="email" name="notification_email" value="<?= htmlspecialchars($notificationEmail) ?>" placeholder="cliente@empresa.com.br" autocomplete="email" />
                  </label>
                  <button class="integration-save" type="submit">
                    <span aria-hidden="true">✓</span>
                    Salvar configurações
                  </button>
                </form>
              </section>

              <section class="automation-card integration-card">
                <header class="integration-card-header">
                  <span class="integration-icon push-icon" aria-hidden="true">🔔</span>
                  <div>
                    <p class="integration-kicker">Aplicativo</p>
                    <h2>Alertas push</h2>
                  </div>
                  <span class="integration-status <?= $pushConfigured ? 'is-active' : '' ?>">
                    <?= $pushConfigured ? 'Configurado' : 'Automático' ?>
                  </span>
                </header>
                <p class="integration-description">As chaves técnicas são geradas automaticamente na primeira ativação. Cada vendedor só precisa permitir as notificações no próprio celular.</p>
                <small class="settings-help">O navegador ainda exige uma confirmação do vendedor para proteger a privacidade do dispositivo.</small>
              </section>
            </div>
          </section>

          <section class="settings-group">
            <header class="settings-group-header">
              <div>
                <p class="eyebrow">Agenda</p>
                <h2>Agenda e tarefas</h2>
              </div>
            </header>

            <div class="integrations-layout">
              <section class="automation-card integration-card">
                <header class="integration-card-header">
                  <span class="integration-icon calendar-icon" aria-hidden="true">
                    <svg class="brand-logo" viewBox="0 0 48 48" focusable="false">
                      <path fill="#1a73e8" d="M12 8h24a4 4 0 0 1 4 4v24a4 4 0 0 1-4 4H12a4 4 0 0 1-4-4V12a4 4 0 0 1 4-4Z" />
                      <path fill="#fff" d="M14 18h20v16H14V18Z" />
                      <path fill="#34a853" d="M14 18h20v4H14v-4Z" />
                      <path fill="#fbbc04" d="M18 25h5v5h-5v-5Z" />
                      <path fill="#ea4335" d="M25 25h5v5h-5v-5Z" />
                      <path fill="#fff" d="M16 7h3v6h-3V7Zm13 0h3v6h-3V7Z" />
                    </svg>
                  </span>
                  <div>
                    <p class="integration-kicker">Google</p>
                    <h2>Google Agenda</h2>
                  </div>
                  <span class="integration-status <?= $googleCalendarConnected ? 'is-active' : '' ?>">
                    <?= $googleCalendarConnected ? 'Conectado' : ($googleCalendarConfigured ? 'Configurado' : 'Inativo') ?>
                  </span>
                </header>
                <p class="integration-description">Conecta o CRM ao Google Agenda para criar agendamentos a partir do card do lead.</p>

                <form class="flow-form" method="post">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="google_calendar" />
                  <label>
                    Client ID
                    <input type="text" name="google_calendar_client_id" value="<?= htmlspecialchars($googleCalendarSettings['client_id']) ?>" placeholder="Cole o client_id do JSON" autocomplete="off" />
                  </label>
                  <label>
                    Client Secret
                    <input type="password" name="google_calendar_client_secret" value="" placeholder="<?= $googleCalendarSettings['client_secret'] !== '' ? 'Segredo salvo. Preencha só para trocar.' : 'Cole o client_secret do JSON' ?>" autocomplete="off" />
                  </label>
                  <label>
                    URI de redirecionamento
                    <input type="url" name="google_calendar_redirect_uri" value="<?= htmlspecialchars($googleCalendarSettings['redirect_uri']) ?>" autocomplete="off" />
                  </label>
                  <label>
                    Agenda
                    <input type="text" name="google_calendar_id" value="<?= htmlspecialchars($googleCalendarSettings['calendar_id']) ?>" placeholder="primary" autocomplete="off" />
                  </label>
                  <button class="integration-save" type="submit">
                    <span aria-hidden="true">✓</span>
                    Salvar configurações
                  </button>
                </form>

                <div class="integration-actions">
                  <?php if ($googleCalendarConfigured): ?>
                    <a class="integration-connect" href="google-calendar-connect.php">Conectar Google Agenda</a>
                  <?php endif; ?>
                  <?php if ($googleCalendarConnected): ?>
                    <form method="post" action="google-calendar-disconnect.php">
                      <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                      <button class="secondary-action" type="submit">Desconectar</button>
                    </form>
                  <?php endif; ?>
                </div>
              </section>
            </div>
          </section>

          <section class="settings-group">
            <header class="settings-group-header">
              <div>
                <p class="eyebrow">Mensuração</p>
                <h2>Rastreamento e conversões</h2>
              </div>
            </header>

            <div class="integrations-layout">
              <section class="automation-card integration-card">
                <header class="integration-card-header">
                  <span class="integration-icon meta-icon" aria-hidden="true">
                    <svg class="brand-logo" viewBox="0 0 48 48" focusable="false">
                      <path fill="#0866FF" d="M9.2 29.6c1.1-4.4 4-13.1 9.3-13.1 3 0 5 2.1 6.8 4.7 1.8-2.6 3.8-4.7 6.8-4.7 5.3 0 8.2 8.7 9.3 13.1 1.2 4.8-.5 8-4.3 8-3.5 0-6.4-4.1-9.1-8.4l-2.7-4.3-2.7 4.3c-2.7 4.3-5.6 8.4-9.1 8.4-3.8 0-5.5-3.2-4.3-8Zm5.2 2.7c1.7 0 3.9-3.2 5.9-6.3l2-3.1c-1.3-1.9-2.4-2.8-3.8-2.8-2.2 0-4.2 4.6-5.1 8.4-.6 2.4-.2 3.8 1 3.8Zm21.2 0c1.2 0 1.6-1.4 1-3.8-.9-3.8-2.9-8.4-5.1-8.4-1.4 0-2.5.9-3.8 2.8l2 3.1c2 3.1 4.2 6.3 5.9 6.3Z" />
                    </svg>
                  </span>
                  <div>
                    <p class="integration-kicker">API de conversões</p>
                    <h2>Meta Ads</h2>
                  </div>
                  <span class="integration-status <?= $metaConfigured ? 'is-active' : '' ?>">
                    <?= $metaConfigured ? 'Configurado' : 'Inativo' ?>
                  </span>
                </header>
                <p class="integration-description">Envia Lead, PropostaEnviada e Purchase pelo servidor para o mesmo Pixel.</p>

                <form class="flow-form" method="post">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="meta" />
                  <label>
                    Pixel ID
                    <input type="text" name="meta_pixel_id" value="<?= htmlspecialchars($metaPixelId) ?>" placeholder="Ex: 123456789012345" inputmode="numeric" />
                  </label>
                  <label>
                    Access Token
                    <input type="password" name="meta_access_token" value="" placeholder="<?= $metaAccessTokenConfigured ? 'Token salvo. Preencha só para trocar.' : 'Cole o token da API de Conversões' ?>" autocomplete="new-password" />
                  </label>
                  <label>
                    Código de teste
                    <input type="text" name="meta_test_event_code" value="<?= htmlspecialchars($metaTestEventCode) ?>" placeholder="Ex: TEST12345" autocomplete="off" />
                  </label>
                  <button class="integration-save" type="submit">
                    <span aria-hidden="true">✓</span>
                    Salvar configurações
                  </button>
                </form>
              </section>

              <section class="automation-card integration-card">
                <header class="integration-card-header">
                  <span class="integration-icon gtm-icon" aria-hidden="true">
                    <svg class="brand-logo" viewBox="0 0 48 48" focusable="false">
                      <path fill="#4285F4" d="M8.7 20.5 23.9 5.3c1.2-1.2 3.2-1.2 4.4 0l14.4 14.4c1.2 1.2 1.2 3.2 0 4.4L27.5 39.3c-1.2 1.2-3.2 1.2-4.4 0L8.7 24.9c-1.2-1.2-1.2-3.2 0-4.4Z" />
                      <path fill="#8AB4F8" d="M18.3 20.5 28.3 10.5 42.7 24.9 32.7 34.9 18.3 20.5Z" />
                      <path fill="#3367D6" d="M8.7 20.5 18.3 10.9 32.7 25.3 23.1 34.9 8.7 20.5Z" />
                      <path fill="#fff" d="M21.7 21.7 25.9 17.5 30.3 21.9 26.1 26.1 21.7 21.7Z" opacity=".94" />
                    </svg>
                  </span>
                  <div>
                    <p class="integration-kicker">Tags do site</p>
                    <h2>Google Tag Manager</h2>
                  </div>
                  <span class="integration-status <?= $gtmConfigured ? 'is-active' : '' ?>">
                    <?= $gtmConfigured ? 'Configurado' : 'Inativo' ?>
                  </span>
                </header>
                <p class="integration-description">Carrega o container na landing page para PageView, tags e eventos de navegação.</p>

                <form class="flow-form" method="post">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="gtm" />
                  <label>
                    Container ID
                    <input type="text" name="google_tag_manager_id" value="<?= htmlspecialchars($googleTagManagerId) ?>" placeholder="Ex: GTM-ABC1234" autocomplete="off" />
                  </label>
                  <button class="integration-save" type="submit">
                    <span aria-hidden="true">✓</span>
                    Salvar configurações
                  </button>
                </form>
              </section>
            </div>
          </section>

          <section class="settings-group">
            <header class="settings-group-header">
              <div>
                <h2>Agente de atendimento</h2>
              </div>
            </header>

            <div class="integrations-layout">
              <section class="automation-card integration-card">
                <header class="integration-card-header">
                  <div><h3>Configuração do agente</h3></div>
                  <span class="integration-status <?= $agent['enabled'] ? 'is-active' : '' ?>"><?= $agent['enabled'] ? 'Ativo' : 'Desligado' ?></span>
                </header>
                <form class="flow-form" method="post">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="whatsapp_agent" />
                  <label>
                    Nome exibido no atendimento
                    <input type="text" name="agent_name" maxlength="80" value="<?= htmlspecialchars($agent['name']) ?>" required />
                  </label>
                  <label>
                    Instruções de atendimento
                    <textarea name="agent_instructions" rows="8" maxlength="12000"><?= htmlspecialchars($agent['instructions']) ?></textarea>
                  </label>
                  <label>
                    Minutos sem mensagens para atualizar o resumo
                    <input type="number" name="agent_summary_idle_minutes" min="1" value="<?= (int) $agent['summary_idle_minutes'] ?>" required />
                  </label>

                  <label>
                    Modelo OpenAI
                    <input type="text" name="agent_model" maxlength="100" value="<?= htmlspecialchars($agent['model']) ?>" required />
                  </label>
                  <label>
                    Domínio de mídia do Pilot Status, se usado
                    <input type="text" name="agent_media_host" maxlength="253" value="<?= htmlspecialchars($agent['media_host']) ?>" placeholder="dominio-de-midia.exemplo.com" />
                  </label>
                  <label class="checkbox-field">
                    <input type="checkbox" name="agent_enabled" value="1" <?= $agent['enabled'] ? 'checked' : '' ?> />
                    <span>Ativar o atendimento automático em conversas disponíveis</span>
                  </label>
                  <small class="settings-help">Agende crm/run-agent.php no servidor e valide a simulação antes de ativar.</small>

                  <div class="settings-subgroup">
                    <h3>Colunas permitidas no Kanban</h3>
                    <?php foreach ($agentColumns as $column): ?>
                      <?php $status = (string) $column['status']; ?>
                      <label class="checkbox-field">
                        <input type="checkbox" name="agent_columns[]" value="<?= htmlspecialchars($status) ?>" <?= isset($agent['columns'][$status]) ? 'checked' : '' ?> />
                        <span>Liberar <?= htmlspecialchars((string) $column['label']) ?></span>
                      </label>
                      <label>
                        Critério para mover o lead para <?= htmlspecialchars((string) $column['label']) ?>
                        <textarea name="agent_column_criteria[<?= htmlspecialchars($status) ?>]" rows="2" maxlength="2000"><?= htmlspecialchars((string) ($agent['columns'][$status] ?? '')) ?></textarea>
                      </label>
                    <?php endforeach; ?>
                  </div>

                  <button class="integration-save" type="submit">Salvar configuração do agente</button>
                </form>
              </section>
              <section class="automation-card integration-card" id="agent-simulation">
                <h3>Simular atendimento</h3>
                <form class="flow-form" method="post" enctype="multipart/form-data" action="settings.php#agent-simulation">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="agent_simulation" />
                  <label>Mensagem ou conversa de teste<textarea name="agent_scenario" maxlength="12000" rows="5"></textarea></label>
                  <label>Anexo de teste<input type="file" name="agent_attachment" accept="audio/*,image/*,application/pdf" /></label>
                  <button class="integration-save" type="submit">Simular com as regras salvas</button>
                </form>
                <?php if ($agentSimulation !== null): ?>
                  <dl class="lead-details">
                    <div><dt>Ação</dt><dd><?= htmlspecialchars($agentSimulation['action']) ?></dd></div>
                    <div><dt>Formato</dt><dd><?= htmlspecialchars($agentSimulation['reply'] !== '' ? $agentSimulation['format'] : 'Sem resposta') ?></dd></div>
                    <div><dt>Resposta</dt><dd><?= nl2br(htmlspecialchars($agentSimulation['reply'])) ?></dd></div>
                    <div><dt>Coluna proposta</dt><dd><?= htmlspecialchars($agentSimulation['column'] === '' ? 'Sem mudança' : crm_kanban_status_label($agentSimulation['column'])) ?></dd></div>
                    <div><dt>Motivo</dt><dd><?= htmlspecialchars($agentSimulation['reason']) ?></dd></div>
                    <div><dt>Resumo</dt><dd><?= nl2br(htmlspecialchars($agentSimulation['summary'])) ?></dd></div>
                  </dl>
                <?php endif; ?>
              </section>
            </div>
          </section>

          <section class="settings-group">
            <header class="settings-group-header">
              <div>
                <p class="eyebrow">Inteligência comercial</p>
                <h2>Coach de vendas</h2>
              </div>
            </header>

            <div class="integrations-layout">
              <section class="automation-card integration-card">
                <header class="integration-card-header">
                  <span class="integration-icon" aria-hidden="true">✦</span>
                  <div>
                    <p class="integration-kicker">OpenAI API</p>
                    <h2>Chave da API</h2>
                  </div>
                  <span class="integration-status <?= $openAiApiKeyConfigured ? 'is-active' : '' ?>">
                    <?= $openAiApiKeyConfigured ? 'Configurado' : 'Inativo' ?>
                  </span>
                </header>
                <p class="integration-description">Usada somente pelo servidor para analisar conversas e gerar orientações do coach.</p>

                <form class="flow-form" method="post" enctype="multipart/form-data" autocomplete="off">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="openai" />
                  <label>
                    Secret API key
                    <input type="password" name="openai_api_key" value="" placeholder="<?= $openAiApiKeyConfigured ? 'Chave salva. Preencha só para trocar.' : 'Cole a chave sk-...' ?>" autocomplete="new-password" spellcheck="false" />
                  </label>
                  <small class="settings-help">A chave nunca é exibida no HTML nem retornada para o navegador. O servidor a salva criptografada e o campo vazio mantém a chave atual.</small>
                  <label>
                    Modelo do coach
                    <select name="openai_coach_model">
                      <option value="gpt-5.6-luna" <?= $openAiCoachModel === 'gpt-5.6-luna' ? 'selected' : '' ?>>Econômico — GPT-5.6 Luna</option>
                      <option value="gpt-5.6-terra" <?= $openAiCoachModel === 'gpt-5.6-terra' ? 'selected' : '' ?>>Intermediário — GPT-5.6 Terra</option>
                      <option value="gpt-5.6-sol" <?= $openAiCoachModel === 'gpt-5.6-sol' ? 'selected' : '' ?>>Avançado — GPT-5.6 Sol</option>
                    </select>
                  </label>
                  <label>
                    Prompt e metodologia do coach
                    <textarea name="openai_coach_prompt" rows="9" maxlength="12000" placeholder="Defina como o coach deve avaliar as negociações..." spellcheck="true"><?= htmlspecialchars($openAiCoachPrompt) ?></textarea>
                  </label>
                  <label>
                    PDF de apoio
                    <input type="file" name="openai_coach_document" accept="application/pdf,.pdf" />
                  </label>
                  <small class="settings-help">Envie materiais autorizados, como manual comercial, catálogo ou metodologia de vendas. O PDF será indexado para consultas durante a análise.</small>
                  <?php if (count($openAiCoachDocuments) > 0): ?>
                    <div class="settings-help">
                      <strong>Materiais cadastrados</strong>
                      <ul>
                        <?php foreach ($openAiCoachDocuments as $document): ?>
                          <li><?= htmlspecialchars((string) ($document['filename'] ?? 'PDF')) ?> · <?= htmlspecialchars((string) ($document['status'] ?? 'processing')) ?></li>
                        <?php endforeach; ?>
                      </ul>
                    </div>
                  <?php endif; ?>
                  <button class="integration-save" type="submit">
                    <span aria-hidden="true">✓</span>
                    Salvar chave
                  </button>
                </form>
              </section>
            </div>
          </section>
        </main>
      </div>
    </div>
    <script src="./assets/crm-navigation.js?v=20260812-fast-navigation-v3"></script>
    <script>
      const webhookMethod = document.querySelector('[data-webhook-method]');
      if (webhookMethod) {
        function showWebhookMethod(method) {
          webhookMethod.value = method;
          document.getElementById('webhook-post').hidden = method !== 'post';
          document.getElementById('webhook-get').hidden = method !== 'get';
        }

        const preferenceKey = webhookMethod.dataset.preferenceKey;
        const explicitMethod = webhookMethod.dataset.explicitMethod;
        try {
          const savedMethod = localStorage.getItem(preferenceKey);
          if (explicitMethod === 'get') {
            localStorage.setItem(preferenceKey, explicitMethod);
          } else if (savedMethod === 'get' || savedMethod === 'post') {
            showWebhookMethod(savedMethod);
          }
        } catch {
          // The server still selects the configured integration when storage is disabled.
        }

        webhookMethod.addEventListener('change', () => {
          const method = webhookMethod.value;
          showWebhookMethod(method);
          try {
            localStorage.setItem(preferenceKey, method);
          } catch {
            // Switching views works even if storage is unavailable.
          }
        });
      }

      document.querySelector('[data-copy-lead-webhook]')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        const input = document.querySelector('[data-lead-webhook-url]');
        if (!input) return;

        try {
          await navigator.clipboard.writeText(input.value);
          button.textContent = 'URL copiada';
        } catch (error) {
          input.focus();
          input.select();
          document.execCommand('copy');
          button.textContent = 'URL copiada';
        }

        window.setTimeout(() => { button.textContent = 'Copiar URL'; }, 1800);
      });

      document.querySelector('[data-test-lead-webhook]')?.addEventListener('click', async (event) => {
        const button = event.currentTarget;
        const url = document.querySelector('[data-lead-webhook-url]')?.value;
        const result = document.querySelector('[data-test-lead-webhook-result]');
        if (!url || !result) return;

        button.disabled = true;
        result.textContent = 'Enviando verificação sem dados de lead...';
        try {
          const response = await fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ event_type: 'WEBHOOK.CONVERTED', entity_type: 'CONTACT' }),
            cache: 'no-store',
          });
          const body = await response.json();
          result.textContent = `HTTP ${response.status} — ${body.message || body.error || (body.ok ? 'Endpoint respondeu.' : 'Resposta inesperada.')}`;
        } catch (error) {
          result.textContent = 'Não foi possível alcançar o endpoint pelo navegador. Confira a URL e o certificado HTTPS.';
        } finally {
          button.disabled = false;
        }
      });
    </script>
  </body>
</html>
