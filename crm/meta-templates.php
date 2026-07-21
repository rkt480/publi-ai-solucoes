<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/whatsapp.php';

crm_require_login();

$error = '';
$successMessage = '';
$currentProvider = crm_whatsapp_provider();
$templateProvider = (string) ($_GET['provider'] ?? ($currentProvider === 'pilot_status' ? 'pilot_status' : 'meta_cloud'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $templateProvider = (string) ($_POST['template_provider'] ?? $templateProvider);
}

if (!in_array($templateProvider, ['meta_cloud', 'pilot_status'], true)) {
    $templateProvider = 'meta_cloud';
}

$defaultName = 'publi_crm_atendimento_' . date('Ymd_Hi');
$templateName = $defaultName;
$templateCategory = 'UTILITY';
$templateLanguage = 'pt_BR';
$templateBody = 'Olá! Recebemos seu contato pelo Publi CRM. Podemos continuar seu atendimento por aqui?';
$templateExamples = '{}';

function whatsapp_templates_category_for_provider(string $provider, string $category): string
{
    $category = strtoupper(trim($category));

    if ($provider === 'pilot_status' && $category === 'AUTHENTICATION') {
        return 'OTP';
    }

    if ($provider === 'meta_cloud' && $category === 'OTP') {
        return 'AUTHENTICATION';
    }

    return $category !== '' ? $category : 'UTILITY';
}

function whatsapp_templates_list(string $provider): array
{
    if ($provider === 'pilot_status') {
        return pilot_status_list_templates();
    }

    return meta_whatsapp_list_templates();
}

function whatsapp_templates_create(string $provider, string $name, string $category, string $language, string $body, array $examples): array
{
    $category = whatsapp_templates_category_for_provider($provider, $category);

    if ($provider === 'pilot_status') {
        return pilot_status_create_template($name, $category, $language, $body, $examples);
    }

    return meta_whatsapp_create_template($name, $category, $language, $body);
}

function whatsapp_templates_response_items(string $provider, mixed $response): array
{
    if (!is_array($response)) {
        return [];
    }

    if ($provider === 'pilot_status') {
        return array_is_list($response) ? $response : (is_array($response['data'] ?? null) ? $response['data'] : []);
    }

    return is_array($response['data'] ?? null) ? $response['data'] : [];
}

function whatsapp_templates_body_text(array $template): string
{
    $body = $template['body'] ?? null;

    if (is_string($body)) {
        $decoded = json_decode($body, true);

        if (is_array($decoded)) {
            return whatsapp_templates_body_text(['body' => $decoded]);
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

function whatsapp_templates_status(array $template): string
{
    return (string) ($template['status'] ?? $template['metaStatus'] ?? '');
}

function whatsapp_templates_status_label(string $status, ?bool $sendable = null): string
{
    if ($sendable === true && $status === '') {
        return 'Pronto';
    }

    return match (strtoupper($status)) {
        'APPROVED' => 'Aprovado',
        'PENDING' => 'Em análise',
        'REJECTED' => 'Rejeitado',
        'PAUSED' => 'Pausado',
        'DISABLED' => 'Desativado',
        default => $status !== '' ? $status : ($sendable === false ? 'Indisponível' : 'Sem status'),
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    crm_require_valid_csrf();
    $templateName = (string) ($_POST['template_name'] ?? $defaultName);
    $templateCategory = whatsapp_templates_category_for_provider($templateProvider, (string) ($_POST['template_category'] ?? 'UTILITY'));
    $templateLanguage = (string) ($_POST['template_language'] ?? 'pt_BR');
    $templateBody = (string) ($_POST['template_body'] ?? '');
    $templateExamples = trim((string) ($_POST['template_examples'] ?? '{}')) ?: '{}';
    $examples = [];

    if ($templateProvider === 'pilot_status') {
        $decodedExamples = json_decode($templateExamples, true);

        if (!is_array($decodedExamples)) {
            $error = 'Os exemplos da Pilot Status precisam estar em JSON válido.';
        } else {
            foreach ($decodedExamples as $key => $value) {
                if (is_scalar($value)) {
                    $examples[(string) $key] = (string) $value;
                }
            }
        }
    }

    if ($error === '') {
        $createResult = whatsapp_templates_create($templateProvider, $templateName, $templateCategory, $templateLanguage, $templateBody, $examples);

        if (($createResult['ok'] ?? false) === true) {
            $createdName = $templateProvider === 'pilot_status'
                ? pilot_status_template_name($templateName)
                : meta_whatsapp_template_name($templateName);
            $successMessage = 'Modelo "' . $createdName . '" enviado para ' . crm_whatsapp_provider_label($templateProvider) . '.';
            $templateName = 'publi_crm_atendimento_' . date('Ymd_Hi');
            $templateCategory = 'UTILITY';
            $templateLanguage = 'pt_BR';
            $templateBody = 'Olá! Recebemos seu contato pelo Publi CRM. Podemos continuar seu atendimento por aqui?';
            $templateExamples = '{}';
        } else {
            $error = 'Falha ao criar modelo: ' . (string) ($createResult['error'] ?? 'Erro desconhecido.');
        }
    }
}

$templates = [];
$listResult = whatsapp_templates_list($templateProvider);

if (($listResult['ok'] ?? false) === true) {
    $templates = whatsapp_templates_response_items($templateProvider, $listResult['response'] ?? []);
} elseif ($error === '') {
    $error = 'Falha ao listar modelos: ' . (string) ($listResult['error'] ?? 'Erro desconhecido.');
}
?>
<!doctype html>
<html lang="pt-BR">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="<?= htmlspecialchars(crm_csrf_token()) ?>" />
    <title>Modelos WhatsApp | CRM</title>
    <link rel="stylesheet" href="./assets/crm.css?v=20260721-whatsapp-templates" />
  </head>
  <body class="settings-page meta-templates-page">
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
            <a class="active" href="meta-templates.php">Modelos WhatsApp</a>
            <a href="settings.php">Configurações</a>
          </nav>
        </header>

        <header class="app-header">
          <div>
            <p class="eyebrow"><?= htmlspecialchars(crm_whatsapp_provider_label($templateProvider)) ?></p>
            <h1>Modelos de mensagem</h1>
          </div>
        </header>

        <?php if ($successMessage !== ''): ?>
          <div class="alert success"><?= htmlspecialchars($successMessage) ?></div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
          <div class="alert"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <main class="dashboard automation-layout">
          <section class="automation-card">
            <h2>Criar modelo</h2>
            <p>Escolha onde o template será criado. Na Meta direta ele vai para aprovação da WABA; na Pilot Status ele segue o tipo do número conectado.</p>

            <form class="flow-form" method="post">
              <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
              <label>
                Provedor
                <select name="template_provider" onchange="window.location.href='meta-templates.php?provider=' + encodeURIComponent(this.value)">
                  <option value="meta_cloud" <?= $templateProvider === 'meta_cloud' ? 'selected' : '' ?>>Meta Cloud API direta</option>
                  <option value="pilot_status" <?= $templateProvider === 'pilot_status' ? 'selected' : '' ?>>Pilot Status</option>
                </select>
              </label>

              <label>
                Nome do modelo
                <input type="text" name="template_name" value="<?= htmlspecialchars($templateName) ?>" placeholder="publi_crm_atendimento" required />
              </label>

              <div class="delay-row">
                <label>
                  Categoria
                  <select name="template_category">
                    <option value="UTILITY" <?= $templateCategory === 'UTILITY' ? 'selected' : '' ?>>Utility</option>
                    <option value="MARKETING" <?= $templateCategory === 'MARKETING' ? 'selected' : '' ?>>Marketing</option>
                    <?php if ($templateProvider === 'pilot_status'): ?>
                      <option value="OTP" <?= $templateCategory === 'OTP' ? 'selected' : '' ?>>OTP</option>
                    <?php else: ?>
                      <option value="AUTHENTICATION" <?= $templateCategory === 'AUTHENTICATION' ? 'selected' : '' ?>>Authentication</option>
                    <?php endif; ?>
                  </select>
                </label>
                <label>
                  Idioma
                  <select name="template_language">
                    <option value="pt_BR" <?= $templateLanguage === 'pt_BR' ? 'selected' : '' ?>>pt_BR</option>
                    <option value="en_US" <?= $templateLanguage === 'en_US' ? 'selected' : '' ?>>en_US</option>
                    <option value="es_ES" <?= $templateLanguage === 'es_ES' ? 'selected' : '' ?>>es_ES</option>
                  </select>
                </label>
              </div>

              <label>
                Texto do modelo
                <textarea name="template_body" rows="4" maxlength="1024" required><?= htmlspecialchars($templateBody) ?></textarea>
              </label>

              <?php if ($templateProvider === 'pilot_status'): ?>
                <label>
                  Exemplos das variáveis
                  <textarea name="template_examples" rows="3" placeholder='{"nome":"Maria"}'><?= htmlspecialchars($templateExamples) ?></textarea>
                </label>
              <?php endif; ?>

              <button type="submit">Criar modelo em <?= htmlspecialchars(crm_whatsapp_provider_label($templateProvider)) ?></button>
            </form>
          </section>

          <section class="automation-card">
            <h2>Modelos encontrados</h2>

            <div class="flow-list">
              <?php if ($templates === []): ?>
                <article class="flow-step">
                  <strong>Nenhum modelo retornado.</strong>
                  <p>Crie um modelo novo para testar a permissão de gerenciamento.</p>
                </article>
              <?php endif; ?>

              <?php foreach ($templates as $template): ?>
                <?php if (is_array($template)): ?>
                  <?php
                    $status = whatsapp_templates_status($template);
                    $sendable = array_key_exists('sendable', $template) ? (bool) $template['sendable'] : null;
                    $body = whatsapp_templates_body_text($template);
                  ?>
                  <article class="flow-step">
                    <div class="flow-step-header">
                      <strong><?= htmlspecialchars((string) ($template['name'] ?? 'modelo_sem_nome')) ?></strong>
                      <span class="integration-status <?= (strtoupper($status) === 'APPROVED' || $sendable === true) ? 'is-active' : '' ?>">
                        <?= htmlspecialchars(whatsapp_templates_status_label($status, $sendable)) ?>
                      </span>
                    </div>
                    <p>
                      Categoria: <?= htmlspecialchars((string) ($template['category'] ?? '-')) ?> ·
                      Idioma: <?= htmlspecialchars((string) ($template['language'] ?? $template['metaLanguage'] ?? '-')) ?>
                      <?php if (!empty($template['source'])): ?>
                        · Origem: <?= htmlspecialchars((string) $template['source']) ?>
                      <?php endif; ?>
                    </p>
                    <?php if ($body !== ''): ?>
                      <p><?= htmlspecialchars($body) ?></p>
                    <?php endif; ?>
                    <?php if (!empty($template['variables']) && is_array($template['variables'])): ?>
                      <p>Variáveis: <?= htmlspecialchars(implode(', ', array_map('strval', $template['variables']))) ?></p>
                    <?php endif; ?>
                    <?php if (!empty($template['rejected_reason'])): ?>
                      <p>Motivo da rejeição: <?= htmlspecialchars((string) $template['rejected_reason']) ?></p>
                    <?php endif; ?>
                  </article>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
          </section>
        </main>
      </div>
    </div>
  </body>
</html>
