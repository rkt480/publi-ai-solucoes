<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/settings.php';
require_once __DIR__ . '/lib/whatsapp.php';

crm_require_login();

$saved = ($_GET['saved'] ?? '') === '1';
$googleConnected = ($_GET['google_connected'] ?? '') === '1';
$googleError = (string) ($_GET['google_error'] ?? '');
$error = '';
$successMessage = '';
$metaPhoneNumbers = [];
$metaPhoneNumbersQueried = false;
$pilotStatusWebhooks = [];
$pilotStatusWebhookLogs = [];
$pilotStatusWebhooksQueried = false;
$settings = crm_read_settings();
$whatsappNumber = (string) ($settings['whatsapp_number'] ?? '');
$whatsappProvider = crm_whatsapp_provider();
$notificationEmail = crm_notification_email();
$metaSettings = crm_meta_capi_settings();
$metaPixelId = $metaSettings['pixel_id'];
$metaAccessToken = $metaSettings['access_token'];
$metaTestEventCode = $metaSettings['test_event_code'];
$metaWhatsAppSettings = crm_meta_whatsapp_settings();
$pilotStatusSettings = crm_pilot_status_settings();
$googleTagManagerId = crm_google_tag_manager_id();
$googleCalendarSettings = crm_google_calendar_settings();
$metaWhatsAppConfigured = crm_meta_whatsapp_is_configured();
$pilotStatusConfigured = crm_pilot_status_is_configured();
$whatsappConfigured = $whatsappNumber !== ''
    && ($whatsappProvider !== 'meta_cloud' || $metaWhatsAppConfigured)
    && ($whatsappProvider !== 'pilot_status' || $pilotStatusConfigured);
$emailConfigured = $notificationEmail !== '';
$metaConfigured = $metaPixelId !== '' && $metaAccessToken !== '';
$gtmConfigured = $googleTagManagerId !== '';
$googleCalendarConfigured = crm_google_calendar_is_configured();
$googleCalendarConnected = crm_google_calendar_is_connected();
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$host = (string) ($_SERVER['HTTP_HOST'] ?? '');
$scriptDir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/crm/settings.php'))), '/');
$metaWhatsAppWebhookUrl = $host !== '' ? ($https ? 'https://' : 'http://') . $host . $scriptDir . '/api/meta-whatsapp-webhook.php' : '';
$pilotStatusWebhookUrl = $host !== '' ? ($https ? 'https://' : 'http://') . $host . $scriptDir . '/api/pilot-status-webhook.php' : '';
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

    if ($settingsSection === 'whatsapp_register') {
        $registerPin = (string) ($_POST['meta_whatsapp_register_pin'] ?? '');
        $registerResult = meta_whatsapp_register_phone($registerPin);

        if (($registerResult['ok'] ?? false) === true) {
            $successMessage = 'Número registrado na Meta Cloud API com sucesso.';
        } else {
            $error = 'Falha ao registrar número na Meta Cloud API: ' . (string) ($registerResult['error'] ?? 'Erro desconhecido.');
        }
    }

    if ($settingsSection === 'whatsapp_list_numbers') {
        $listResult = meta_whatsapp_list_phone_numbers();
        $metaPhoneNumbersQueried = true;

        if (($listResult['ok'] ?? false) === true) {
            $response = $listResult['response'] ?? [];
            $data = is_array($response) ? ($response['data'] ?? []) : [];
            $metaPhoneNumbers = is_array($data) ? $data : [];
            $successMessage = $metaPhoneNumbers === []
                ? 'Consulta concluída, mas a Meta não retornou nenhum número nessa WABA.'
                : 'Consulta de números concluída.';
        } else {
            $error = 'Falha ao consultar números da WABA: ' . (string) ($listResult['error'] ?? 'Erro desconhecido.');
        }
    }

    if ($settingsSection === 'pilot_status_register_webhook') {
        if ($pilotStatusWebhookUrl === '') {
            $error = 'Não foi possível montar a URL pública do webhook da Pilot Status.';
        } else {
            $webhookResult = pilot_status_ensure_webhook($pilotStatusWebhookUrl);

            if (($webhookResult['ok'] ?? false) === true) {
                $response = $webhookResult['response'] ?? [];
                $webhookId = is_array($response) ? (string) ($response['id'] ?? '') : '';
                $updatedCount = is_array($response) && is_array($response['updated'] ?? null) ? count($response['updated']) : 0;
                $successMessage = $updatedCount > 0
                    ? 'Webhook da Pilot Status atualizado com assinatura de todos os eventos (*).'
                    : 'Webhook da Pilot Status registrado com assinatura de todos os eventos (*).';

                if ($webhookId !== '') {
                    $successMessage .= ' ID: ' . $webhookId . '.';
                } elseif ($updatedCount > 0) {
                    $successMessage .= ' Webhooks atualizados: ' . $updatedCount . '.';
                }
            } else {
                $error = 'Falha ao registrar webhook na Pilot Status: ' . (string) ($webhookResult['error'] ?? 'Erro desconhecido.');
            }
        }
    }

    if ($settingsSection === 'pilot_status_list_webhooks') {
        $pilotStatusWebhooksQueried = true;
        $webhooksResult = pilot_status_list_webhooks();

        if (($webhooksResult['ok'] ?? false) === true) {
            $response = $webhooksResult['response'] ?? [];

            if (is_array($response)) {
                $pilotStatusWebhooks = array_is_list($response)
                    ? $response
                    : (is_array($response['data'] ?? null) ? $response['data'] : []);
            }

            $successMessage = $pilotStatusWebhooks === []
                ? 'Consulta concluída, mas a Pilot Status não retornou webhooks para esta chave.'
                : 'Consulta de webhooks da Pilot Status concluída.';

            foreach ($pilotStatusWebhooks as $webhook) {
                if (!is_array($webhook) || trim((string) ($webhook['id'] ?? '')) === '') {
                    continue;
                }

                $webhookId = (string) $webhook['id'];
                $logsResult = pilot_status_webhook_logs($webhookId);
                $logsResponse = $logsResult['response'] ?? [];

                if (($logsResult['ok'] ?? false) === true && is_array($logsResponse)) {
                    $pilotStatusWebhookLogs[$webhookId] = array_is_list($logsResponse)
                        ? $logsResponse
                        : (is_array($logsResponse['data'] ?? null) ? $logsResponse['data'] : []);
                } else {
                    $pilotStatusWebhookLogs[$webhookId] = [[
                        'event' => 'logs.error',
                        'status' => 'FAILED',
                        'statusCode' => '',
                        'response' => (string) ($logsResult['error'] ?? 'Não foi possível consultar logs.'),
                    ]];
                }
            }
        } else {
            $error = 'Falha ao consultar webhooks da Pilot Status: ' . (string) ($webhooksResult['error'] ?? 'Erro desconhecido.');
        }
    }

    if ($settingsSection === 'whatsapp_test') {
        $testNumber = crm_whatsapp_number();

        if ($testNumber === '') {
            $error = 'Informe o número que recebe a notificação interna antes de testar.';
        } else {
            $providerLabel = crm_whatsapp_provider_label();
            $testMessage = 'Teste do Publi CRM via ' . $providerLabel . ' em ' . date('d/m/Y H:i') . '.';
            $testResult = crm_whatsapp_send_text($testNumber, $testMessage);

            if (($testResult['ok'] ?? false) === true) {
                $messageId = '';
                $response = $testResult['response'] ?? [];

                if (is_array($response)) {
                    $messageId = (string) ($response['messages'][0]['id'] ?? $response['messageId'] ?? $response['id'] ?? '');
                }

                $successMessage = 'Teste enviado para ' . $testNumber . ' via ' . $providerLabel . '.';

                if ($messageId !== '') {
                    $successMessage .= ' ID: ' . $messageId . '.';
                }
            } else {
                $error = 'Falha no teste via ' . $providerLabel . ': ' . (string) ($testResult['error'] ?? 'Erro desconhecido.');
            }
        }
    }

    if ($settingsSection === 'whatsapp') {
        $settings['whatsapp_number'] = crm_normalize_whatsapp_number((string) ($_POST['whatsapp_number'] ?? ''));
        $provider = (string) ($_POST['whatsapp_provider'] ?? 'btzap');
        $settings['whatsapp_provider'] = in_array($provider, ['btzap', 'meta_cloud', 'pilot_status'], true) ? $provider : 'btzap';
        $settings['meta_whatsapp_graph_version'] = crm_normalize_meta_graph_version((string) ($_POST['meta_whatsapp_graph_version'] ?? '20.0'));
        $settings['meta_whatsapp_phone_number_id'] = preg_replace('/\D+/', '', (string) ($_POST['meta_whatsapp_phone_number_id'] ?? '')) ?? '';
        $settings['meta_whatsapp_business_account_id'] = preg_replace('/\D+/', '', (string) ($_POST['meta_whatsapp_business_account_id'] ?? '')) ?? '';
        $settings['meta_whatsapp_verify_token'] = trim((string) ($_POST['meta_whatsapp_verify_token'] ?? ''));
        $settings['meta_whatsapp_coex_enabled'] = (($_POST['meta_whatsapp_coex_enabled'] ?? '') === '1');
        $settings['pilot_status_base_url'] = crm_normalize_pilot_status_base_url((string) ($_POST['pilot_status_base_url'] ?? 'https://pilotstatus.com.br'));
        $settings['pilot_status_webhook_secret'] = trim((string) ($_POST['pilot_status_webhook_secret'] ?? ''));

        $metaWhatsAppAccessToken = trim((string) ($_POST['meta_whatsapp_access_token'] ?? ''));
        $metaWhatsAppAppSecret = trim((string) ($_POST['meta_whatsapp_app_secret'] ?? ''));
        $pilotStatusApiKey = trim((string) ($_POST['pilot_status_api_key'] ?? ''));

        if ($metaWhatsAppAccessToken !== '') {
            $settings['meta_whatsapp_access_token'] = $metaWhatsAppAccessToken;
        }

        if ($metaWhatsAppAppSecret !== '') {
            $settings['meta_whatsapp_app_secret'] = $metaWhatsAppAppSecret;
        }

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

    if ($settingsSection === 'meta') {
        $settings['meta_pixel_id'] = preg_replace('/\D+/', '', (string) ($_POST['meta_pixel_id'] ?? '')) ?? '';
        $settings['meta_access_token'] = trim((string) ($_POST['meta_access_token'] ?? ''));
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

    if ($error === '' && !in_array($settingsSection, ['whatsapp_test', 'whatsapp_register', 'whatsapp_list_numbers', 'pilot_status_register_webhook', 'pilot_status_list_webhooks'], true)) {
        crm_write_settings($settings);
        header('Location: settings.php?saved=1');
        exit;
    }
}
?>
<!doctype html>
<html lang="pt-BR">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>Configurações | CRM</title>
    <link rel="stylesheet" href="./assets/crm.css?v=20260717-sidebar-axis-centered" />
  </head>
  <body class="settings-page">
    <div class="app-shell">
      <aside class="sidebar" aria-label="Navegação do CRM">
        <a class="brand" href="index.php" aria-label="Início">
          <span class="brand-mark">P</span>
          <span>Publi CRM</span>
        </a>
        <nav class="sidebar-tabs" aria-label="Atalhos do CRM">
          <a href="whatsapp.php" title="Conversas do WhatsApp" aria-label="Conversas do WhatsApp">
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <path d="M7.4 14.8H6.2a4 4 0 0 1-4-4V7.2a4 4 0 0 1 4-4h7.1a4 4 0 0 1 4 4v.6" />
              <path d="M10.7 8.2h6.2a4 4 0 0 1 4 4v2.7a4 4 0 0 1-4 4h-2.5L11 21v-2.1h-.3a4 4 0 0 1-4-4v-2.7a4 4 0 0 1 4-4Z" />
            </svg>
          </a>
        </nav>
        <a class="sidebar-exit" href="logout.php" title="Sair">Sair</a>
      </aside>

      <div class="workspace">
        <header class="topbar">
          <nav class="topbar-nav" aria-label="Áreas do CRM">
            <a href="index.php">Leads</a>
            <a href="forms.php">Formulários</a>
            <a href="followups.php">Follow-up</a>
            <a href="meta-templates.php">Modelos WhatsApp</a>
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

        <?php if ($successMessage !== ''): ?>
          <div class="alert success"><?= htmlspecialchars($successMessage) ?></div>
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
                <p class="integration-description">Escolha se o CRM envia mensagens pela API não oficial atual, pela Meta Cloud API direta ou pela Pilot Status, que pode operar números oficiais e não oficiais.</p>

                <form class="flow-form" method="post">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="whatsapp" />
                  <label>
                    Provedor de envio
                    <select name="whatsapp_provider">
                      <option value="btzap" <?= $whatsappProvider === 'btzap' ? 'selected' : '' ?>>BTZap / API não oficial</option>
                      <option value="meta_cloud" <?= $whatsappProvider === 'meta_cloud' ? 'selected' : '' ?>>Meta Cloud API / número oficial</option>
                      <option value="pilot_status" <?= $whatsappProvider === 'pilot_status' ? 'selected' : '' ?>>Pilot Status / oficial ou não oficial</option>
                    </select>
                  </label>
                  <label>
                    Número que recebe notificação interna
                    <input type="tel" name="whatsapp_number" value="<?= htmlspecialchars($whatsappNumber) ?>" placeholder="Ex: 5511999999999" />
                  </label>

                  <div class="settings-subgroup">
                    <div>
                      <p class="integration-kicker">Meta Cloud API</p>
                      <h3>Número oficial</h3>
                    </div>
                    <label>
                      Graph API version
                      <input type="text" name="meta_whatsapp_graph_version" value="<?= htmlspecialchars($metaWhatsAppSettings['graph_version']) ?>" placeholder="20.0" autocomplete="off" />
                    </label>
                    <label>
                      Phone Number ID
                      <input type="text" name="meta_whatsapp_phone_number_id" value="<?= htmlspecialchars($metaWhatsAppSettings['phone_number_id']) ?>" placeholder="Ex: 123456789012345" inputmode="numeric" autocomplete="off" />
                    </label>
                    <label>
                      WhatsApp Business Account ID
                      <input type="text" name="meta_whatsapp_business_account_id" value="<?= htmlspecialchars($metaWhatsAppSettings['business_account_id']) ?>" placeholder="Ex: 123456789012345" inputmode="numeric" autocomplete="off" />
                    </label>
                    <label>
                      Access Token
                      <input type="password" name="meta_whatsapp_access_token" value="" placeholder="<?= $metaWhatsAppSettings['access_token'] !== '' ? 'Token salvo. Preencha só para trocar.' : 'Cole o token permanente ou temporário' ?>" autocomplete="off" />
                    </label>
                    <label>
                      Verify Token do webhook
                      <input type="text" name="meta_whatsapp_verify_token" value="<?= htmlspecialchars($metaWhatsAppSettings['verify_token']) ?>" placeholder="Crie um segredo para validar o webhook" autocomplete="off" />
                    </label>
                    <label>
                      App Secret
                      <input type="password" name="meta_whatsapp_app_secret" value="" placeholder="<?= $metaWhatsAppSettings['app_secret'] !== '' ? 'App Secret salvo. Preencha só para trocar.' : 'Opcional para validar X-Hub-Signature-256' ?>" autocomplete="off" />
                    </label>
                    <label class="checkbox-field">
                      <input type="checkbox" name="meta_whatsapp_coex_enabled" value="1" <?= $metaWhatsAppSettings['coex_enabled'] ? 'checked' : '' ?> />
                      <span>COEX ativo neste número</span>
                    </label>
                    <?php if ($metaWhatsAppWebhookUrl !== ''): ?>
                      <label>
                        URL do webhook oficial
                        <input type="url" value="<?= htmlspecialchars($metaWhatsAppWebhookUrl) ?>" readonly />
                      </label>
                    <?php endif; ?>
                  </div>

                  <div class="settings-subgroup">
                    <div>
                      <p class="integration-kicker">Pilot Status</p>
                      <h3>API oficial ou não oficial</h3>
                    </div>
                    <label>
                      Base URL
                      <input type="url" name="pilot_status_base_url" value="<?= htmlspecialchars($pilotStatusSettings['base_url']) ?>" placeholder="https://pilotstatus.com.br" autocomplete="off" />
                    </label>
                    <label>
                      API key
                      <input type="password" name="pilot_status_api_key" value="" placeholder="<?= $pilotStatusSettings['api_key'] !== '' ? 'API key salva. Preencha só para trocar.' : 'Cole a chave ps_ vinculada ao número' ?>" autocomplete="off" />
                    </label>
                    <label>
                      Segredo do webhook
                      <input type="text" name="pilot_status_webhook_secret" value="<?= htmlspecialchars($pilotStatusSettings['webhook_secret']) ?>" placeholder="Opcional: use para validar chamadas recebidas" autocomplete="off" />
                    </label>
                    <?php if ($pilotStatusWebhookUrl !== ''): ?>
                      <label>
                        URL do webhook Pilot Status
                        <input type="url" value="<?= htmlspecialchars($pilotStatusWebhookUrl) ?>" readonly />
                      </label>
                    <?php endif; ?>
                  </div>

                  <button class="integration-save" type="submit">
                    <span aria-hidden="true">✓</span>
                    Salvar configurações
                  </button>
                </form>

                <form class="integration-test-form" method="post">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="pilot_status_register_webhook" />
                  <button class="integration-test" type="submit">
                    Registrar webhook na Pilot Status
                  </button>
                </form>

                <form class="integration-test-form" method="post">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="pilot_status_list_webhooks" />
                  <button class="integration-test" type="submit">
                    Consultar webhooks da Pilot Status
                  </button>
                </form>

                <?php if ($pilotStatusWebhooks !== []): ?>
                  <div class="settings-subgroup">
                    <div>
                      <p class="integration-kicker">Pilot Status</p>
                      <h3>Webhooks cadastrados</h3>
                    </div>
                    <?php foreach ($pilotStatusWebhooks as $webhook): ?>
                      <?php if (is_array($webhook)): ?>
                        <?php
                          $events = $webhook['events'] ?? [];
                          $eventsText = is_array($events) ? implode(', ', array_map('strval', $events)) : (string) $events;
                          $url = (string) ($webhook['url'] ?? '');
                          $webhookId = (string) ($webhook['id'] ?? '');
                          $deliveryLogs = $pilotStatusWebhookLogs[$webhookId] ?? [];
                        ?>
                        <div class="integration-description">
                          <strong><?= htmlspecialchars((string) ($webhook['name'] ?? $webhook['id'] ?? 'Webhook')) ?></strong><br />
                          URL: <code><?= htmlspecialchars($url) ?></code><br />
                          Eventos: <?= htmlspecialchars($eventsText !== '' ? $eventsText : '-') ?><br />
                          Status: <?= !array_key_exists('active', $webhook) || (bool) $webhook['active'] ? 'Ativo' : 'Pausado' ?><br />
                          ID: <code><?= htmlspecialchars((string) ($webhook['id'] ?? '-')) ?></code>
                          <?php if ($deliveryLogs !== []): ?>
                            <br /><br /><strong>Últimas entregas</strong><br />
                            <?php foreach (array_slice($deliveryLogs, 0, 5) as $deliveryLog): ?>
                              <?php if (is_array($deliveryLog)): ?>
                                Evento: <?= htmlspecialchars((string) ($deliveryLog['event'] ?? '-')) ?> ·
                                Resultado: <?= htmlspecialchars((string) ($deliveryLog['status'] ?? '-')) ?> ·
                                HTTP: <?= htmlspecialchars((string) ($deliveryLog['statusCode'] ?? '-')) ?><br />
                                <?php if (!empty($deliveryLog['response'])): ?>
                                  Resposta: <code><?= htmlspecialchars(substr((string) $deliveryLog['response'], 0, 180)) ?></code><br />
                                <?php endif; ?>
                              <?php endif; ?>
                            <?php endforeach; ?>
                          <?php else: ?>
                            <br /><br /><strong>Últimas entregas</strong><br />
                            Nenhuma entrega registrada para este webhook.
                          <?php endif; ?>
                        </div>
                      <?php endif; ?>
                    <?php endforeach; ?>
                  </div>
                <?php elseif ($pilotStatusWebhooksQueried): ?>
                  <div class="settings-subgroup">
                    <div>
                      <p class="integration-kicker">Pilot Status</p>
                      <h3>Nenhum webhook encontrado</h3>
                    </div>
                    <p class="integration-description">
                      Registre o webhook da Pilot Status nesta tela ou cadastre manualmente a URL exibida acima com os eventos message.received e message.reply.
                    </p>
                  </div>
                <?php endif; ?>

                <form class="integration-test-form" method="post">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="whatsapp_test" />
                  <button class="integration-test" type="submit">
                    Enviar teste para <?= htmlspecialchars(crm_whatsapp_number() !== '' ? crm_whatsapp_number() : 'número interno') ?>
                  </button>
                </form>

                <form class="integration-test-form" method="post">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="whatsapp_register" />
                  <label>
                    PIN de 6 dígitos para registrar o número na Cloud API
                    <input type="text" name="meta_whatsapp_register_pin" placeholder="Ex: 240719" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="off" />
                  </label>
                  <button class="integration-test" type="submit">
                    Registrar número na Meta Cloud API
                  </button>
                </form>

                <form class="integration-test-form" method="post">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="settings_section" value="whatsapp_list_numbers" />
                  <button class="integration-test" type="submit">
                    Consultar números da WABA pela Meta
                  </button>
                </form>

                <?php if ($metaPhoneNumbers !== []): ?>
                  <div class="settings-subgroup">
                    <div>
                      <p class="integration-kicker">Meta Cloud API</p>
                      <h3>Números encontrados na WABA</h3>
                    </div>
                    <?php foreach ($metaPhoneNumbers as $phoneNumber): ?>
                      <?php if (is_array($phoneNumber)): ?>
                        <div class="integration-description">
                          <strong><?= htmlspecialchars((string) ($phoneNumber['display_phone_number'] ?? 'Número sem nome')) ?></strong><br />
                          Phone Number ID: <code><?= htmlspecialchars((string) ($phoneNumber['id'] ?? '')) ?></code><br />
                          Nome: <?= htmlspecialchars((string) ($phoneNumber['verified_name'] ?? '-')) ?><br />
                          Status: <?= htmlspecialchars((string) ($phoneNumber['code_verification_status'] ?? '-')) ?><br />
                          Qualidade: <?= htmlspecialchars((string) ($phoneNumber['quality_rating'] ?? '-')) ?><br />
                          Plataforma: <?= htmlspecialchars((string) ($phoneNumber['platform_type'] ?? '-')) ?>
                        </div>
                      <?php endif; ?>
                    <?php endforeach; ?>
                  </div>
                <?php elseif ($metaPhoneNumbersQueried): ?>
                  <div class="settings-subgroup">
                    <div>
                      <p class="integration-kicker">Meta Cloud API</p>
                      <h3>Nenhum número encontrado</h3>
                    </div>
                    <p class="integration-description">
                      A Meta aceitou a consulta, mas não retornou nenhum número para esta WABA. Confirme se o WhatsApp Business Account ID está correto ou adicione o número novamente na Meta para gerar um novo Phone Number ID.
                    </p>
                  </div>
                <?php endif; ?>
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
                    <input type="password" name="meta_access_token" value="<?= htmlspecialchars($metaAccessToken) ?>" placeholder="Cole o token da API de Conversões" autocomplete="off" />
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
        </main>
      </div>
    </div>
  </body>
</html>
