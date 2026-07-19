<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/meta-whatsapp.php';

crm_require_login();

$error = '';
$successMessage = '';
$defaultName = 'publi_crm_atendimento_' . date('Ymd_Hi');
$templateName = $defaultName;
$templateCategory = 'UTILITY';
$templateLanguage = 'pt_BR';
$templateBody = 'Olá! Recebemos seu contato pelo Publi CRM. Podemos continuar seu atendimento por aqui?';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    crm_require_valid_csrf();
    $templateName = (string) ($_POST['template_name'] ?? $defaultName);
    $templateCategory = (string) ($_POST['template_category'] ?? 'UTILITY');
    $templateLanguage = (string) ($_POST['template_language'] ?? 'pt_BR');
    $templateBody = (string) ($_POST['template_body'] ?? '');

    $createResult = meta_whatsapp_create_template($templateName, $templateCategory, $templateLanguage, $templateBody);

    if (($createResult['ok'] ?? false) === true) {
        $createdName = meta_whatsapp_template_name($templateName);
        $successMessage = 'Modelo "' . $createdName . '" enviado para a Meta.';
        $templateName = 'publi_crm_atendimento_' . date('Ymd_Hi');
        $templateCategory = 'UTILITY';
        $templateLanguage = 'pt_BR';
        $templateBody = 'Olá! Recebemos seu contato pelo Publi CRM. Podemos continuar seu atendimento por aqui?';
    } else {
        $error = 'Falha ao criar modelo: ' . (string) ($createResult['error'] ?? 'Erro desconhecido.');
    }
}

$templates = [];
$listResult = meta_whatsapp_list_templates();

if (($listResult['ok'] ?? false) === true) {
    $response = $listResult['response'] ?? [];
    $data = is_array($response) ? ($response['data'] ?? []) : [];
    $templates = is_array($data) ? $data : [];
} elseif ($error === '') {
    $error = 'Falha ao listar modelos: ' . (string) ($listResult['error'] ?? 'Erro desconhecido.');
}

function meta_templates_component_text(array $template): string
{
    $components = $template['components'] ?? [];

    if (!is_array($components)) {
        return '';
    }

    foreach ($components as $component) {
        if (!is_array($component)) {
            continue;
        }

        if (strtoupper((string) ($component['type'] ?? '')) === 'BODY') {
            return trim((string) ($component['text'] ?? ''));
        }
    }

    return '';
}

function meta_templates_status_label(string $status): string
{
    return match (strtoupper($status)) {
        'APPROVED' => 'Aprovado',
        'PENDING' => 'Em análise',
        'REJECTED' => 'Rejeitado',
        'PAUSED' => 'Pausado',
        default => $status !== '' ? $status : 'Sem status',
    };
}
?>
<!doctype html>
<html lang="pt-BR">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="<?= htmlspecialchars(crm_csrf_token()) ?>" />
    <title>Modelos Meta | CRM</title>
    <link rel="stylesheet" href="./assets/crm.css?v=20260719-meta-templates" />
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
            <a class="active" href="meta-templates.php">Modelos Meta</a>
            <a href="settings.php">Configurações</a>
          </nav>
        </header>

        <header class="app-header">
          <div>
            <p class="eyebrow">Meta Cloud API</p>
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
            <h2>Criar modelo na Meta</h2>
            <p>Crie um modelo simples para demonstrar o gerenciamento de templates da WABA.</p>

            <form class="flow-form" method="post">
              <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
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
                    <option value="AUTHENTICATION" <?= $templateCategory === 'AUTHENTICATION' ? 'selected' : '' ?>>Authentication</option>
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

              <button type="submit">Criar modelo na Meta</button>
            </form>
          </section>

          <section class="automation-card">
            <h2>Modelos encontrados na WABA</h2>

            <div class="flow-list">
              <?php if ($templates === []): ?>
                <article class="flow-step">
                  <strong>Nenhum modelo retornado pela Meta.</strong>
                  <p>Crie um modelo novo para testar a permissão de gerenciamento.</p>
                </article>
              <?php endif; ?>

              <?php foreach ($templates as $template): ?>
                <?php if (is_array($template)): ?>
                  <?php
                    $status = (string) ($template['status'] ?? '');
                    $body = meta_templates_component_text($template);
                  ?>
                  <article class="flow-step">
                    <div class="flow-step-header">
                      <strong><?= htmlspecialchars((string) ($template['name'] ?? 'modelo_sem_nome')) ?></strong>
                      <span class="integration-status <?= strtoupper($status) === 'APPROVED' ? 'is-active' : '' ?>">
                        <?= htmlspecialchars(meta_templates_status_label($status)) ?>
                      </span>
                    </div>
                    <p>
                      Categoria: <?= htmlspecialchars((string) ($template['category'] ?? '-')) ?> ·
                      Idioma: <?= htmlspecialchars((string) ($template['language'] ?? '-')) ?>
                    </p>
                    <?php if ($body !== ''): ?>
                      <p><?= htmlspecialchars($body) ?></p>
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
