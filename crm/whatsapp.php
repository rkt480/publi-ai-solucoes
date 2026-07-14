<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/storage.php';
require_once __DIR__ . '/lib/settings.php';
require_once __DIR__ . '/lib/whatsapp.php';

crm_require_login();

$leads = crm_read_leads();
$provider = crm_whatsapp_provider();
$providerLabel = crm_whatsapp_provider_label($provider);
$metaConfigured = crm_meta_whatsapp_is_configured();
$btzapConfigured = btzap_is_configured();
$sent = ($_GET['sent'] ?? '') === '1';
$sendError = trim((string) ($_GET['send_error'] ?? ''));
$providerFilter = trim((string) ($_GET['provider'] ?? 'all'));

if (!in_array($providerFilter, ['all', 'meta_cloud', 'btzap'], true)) {
    $providerFilter = 'all';
}

$requestedLeadId = trim((string) ($_GET['lead'] ?? ''));
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$host = (string) ($_SERVER['HTTP_HOST'] ?? '');
$scriptDir = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/crm/whatsapp.php'))), '/');
$baseUrl = $host !== '' ? ($https ? 'https://' : 'http://') . $host . $scriptDir : '';
$metaWebhookUrl = $baseUrl !== '' ? $baseUrl . '/api/meta-whatsapp-webhook.php' : 'api/meta-whatsapp-webhook.php';
$btzapWebhookUrl = $baseUrl !== '' ? $baseUrl . '/api/btzap-webhook.php' : 'api/btzap-webhook.php';

function whatsapp_page_provider_for_lead(array $lead): string
{
    $source = strtolower(implode(' ', [
        (string) ($lead['utm_source'] ?? ''),
        (string) ($lead['page'] ?? ''),
        (string) ($lead['landing_path'] ?? ''),
        (string) ($lead['notes'] ?? ''),
    ]));

    if (str_contains($source, 'meta_whatsapp') || str_contains($source, 'meta cloud')) {
        return 'meta_cloud';
    }

    if (str_contains($source, 'btzap')) {
        return 'btzap';
    }

    return 'crm';
}

function whatsapp_page_provider_label(string $provider): string
{
    return match ($provider) {
        'meta_cloud' => 'API oficial',
        'btzap' => 'API não oficial',
        default => 'CRM',
    };
}

function whatsapp_page_provider_badge_class(string $provider): string
{
    return match ($provider) {
        'meta_cloud' => 'is-official',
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

            if (preg_match('/^Mensagem enviada via (.+) em ([0-9]{2}\/[0-9]{2}\/[0-9]{4} [0-9]{2}:[0-9]{2}):\n(.+)$/s', $block, $match) === 1) {
                $sentProviderLabel = strtolower((string) $match[1]);
                $messages[] = [
                    'direction' => 'outgoing',
                    'provider' => str_contains($sentProviderLabel, 'meta') ? 'meta_cloud' : 'btzap',
                    'at' => whatsapp_page_parse_br_datetime((string) $match[2]),
                    'text' => trim((string) $match[3]),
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

$conversations = [];
$providerCounts = [
    'all' => 0,
    'meta_cloud' => 0,
    'btzap' => 0,
];

foreach ($leads as $lead) {
    $whatsapp = crm_normalize_lead_whatsapp((string) ($lead['whatsapp'] ?? ''));

    if ($whatsapp === '') {
        continue;
    }

    $leadProvider = whatsapp_page_provider_for_lead($lead);

    if (isset($providerCounts[$leadProvider])) {
        $providerCounts[$leadProvider]++;
    }

    $providerCounts['all']++;

    if ($providerFilter !== 'all' && $leadProvider !== $providerFilter) {
        continue;
    }

    $messages = whatsapp_page_messages_for_lead($lead);
    $lastMessage = end($messages);
    $lastAt = is_array($lastMessage) ? (string) $lastMessage['at'] : (string) ($lead['updated_at'] ?? $lead['created_at'] ?? date('Y-m-d H:i:s'));
    $preview = is_array($lastMessage) ? (string) $lastMessage['text'] : 'Sem mensagens registradas ainda.';

    $conversations[] = [
        'lead' => $lead,
        'provider' => $leadProvider,
        'messages' => $messages,
        'last_at' => $lastAt,
        'preview' => $preview,
    ];
}

usort($conversations, static fn(array $a, array $b): int => strtotime((string) $b['last_at']) <=> strtotime((string) $a['last_at']));

$activeConversation = $conversations[0] ?? null;

if ($requestedLeadId !== '') {
    foreach ($conversations as $conversation) {
        if ((string) ($conversation['lead']['id'] ?? '') === $requestedLeadId) {
            $activeConversation = $conversation;
            break;
        }
    }
}

$activeLead = is_array($activeConversation) ? $activeConversation['lead'] : null;
$activeMessages = is_array($activeConversation) ? $activeConversation['messages'] : [];
$activeProvider = is_array($activeConversation) ? (string) $activeConversation['provider'] : $provider;
?>
<!doctype html>
<html lang="pt-BR">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="<?= htmlspecialchars(crm_csrf_token()) ?>" />
    <title>WhatsApp | Publi CRM</title>
    <link rel="stylesheet" href="./assets/crm.css?v=20260714-whatsapp-sidebar" />
  </head>
  <body class="whatsapp-page">
    <div class="app-shell">
      <aside class="sidebar" aria-label="Navegação do CRM">
        <a class="brand" href="index.php" aria-label="Início">
          <span class="brand-mark">P</span>
          <span>Publi CRM</span>
        </a>
        <nav class="sidebar-tabs" aria-label="Atalhos do CRM">
          <a class="active" href="whatsapp.php" title="Conversas do WhatsApp">Whats</a>
        </nav>
        <a class="sidebar-exit" href="logout.php" title="Sair">Sair</a>
      </aside>

      <div class="workspace">
        <header class="topbar">
          <nav class="topbar-nav" aria-label="Áreas do CRM">
            <a href="index.php">Leads</a>
            <a href="forms.php">Formulários</a>
            <a class="active" href="whatsapp.php">WhatsApp</a>
            <a href="followups.php">Follow-up</a>
            <a href="settings.php">Configurações</a>
          </nav>
        </header>

        <header class="app-header">
          <div>
            <p class="eyebrow">Atendimento conectado</p>
            <h1>Conversas do WhatsApp</h1>
          </div>
          <nav>
            <a href="settings.php">Configurar APIs</a>
          </nav>
        </header>

        <main class="dashboard whatsapp-dashboard">
          <?php if ($sent): ?>
            <div class="alert success">Mensagem enviada e registrada na conversa.</div>
          <?php endif; ?>

          <?php if ($sendError !== ''): ?>
            <div class="alert"><?= htmlspecialchars($sendError) ?></div>
          <?php endif; ?>

          <section class="whatsapp-console" aria-label="Conversas do WhatsApp">
            <aside class="wa-inbox" aria-label="Lista de conversas">
              <header class="wa-inbox-header">
                <div>
                  <p class="eyebrow">Inbox</p>
                  <h2>Conversas</h2>
                </div>
                <span><?= count($conversations) ?></span>
              </header>

              <nav class="wa-provider-tabs" aria-label="Filtro por API">
                <a class="<?= $providerFilter === 'all' ? 'active' : '' ?>" href="whatsapp.php">Todas <strong><?= (int) $providerCounts['all'] ?></strong></a>
                <a class="<?= $providerFilter === 'meta_cloud' ? 'active' : '' ?>" href="whatsapp.php?provider=meta_cloud">Oficial <strong><?= (int) $providerCounts['meta_cloud'] ?></strong></a>
                <a class="<?= $providerFilter === 'btzap' ? 'active' : '' ?>" href="whatsapp.php?provider=btzap">Não oficial <strong><?= (int) $providerCounts['btzap'] ?></strong></a>
              </nav>

              <div class="wa-chat-list">
                <?php if (count($conversations) === 0): ?>
                  <div class="wa-empty-list">
                    <strong>Nenhuma conversa</strong>
                    <span>As mensagens recebidas pelos webhooks da Meta ou BTZap aparecem aqui.</span>
                  </div>
                <?php endif; ?>

                <?php foreach ($conversations as $conversation): ?>
                  <?php $lead = $conversation['lead']; ?>
                  <?php $leadId = (string) ($lead['id'] ?? ''); ?>
                  <?php $isActive = is_array($activeLead) && (string) ($activeLead['id'] ?? '') === $leadId; ?>
                  <a
                    class="wa-chat-item <?= $isActive ? 'active' : '' ?>"
                    href="whatsapp.php?provider=<?= htmlspecialchars($providerFilter) ?>&lead=<?= htmlspecialchars($leadId) ?>"
                  >
                    <span class="wa-avatar"><?= htmlspecialchars(strtoupper(substr(trim((string) ($lead['name'] ?? 'C')) ?: 'C', 0, 1))) ?></span>
                    <span class="wa-chat-summary">
                      <strong><?= htmlspecialchars((string) ($lead['name'] ?? 'Contato WhatsApp')) ?></strong>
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
                  <p>Quando um lead tiver WhatsApp ou uma mensagem chegar pelo webhook, a conversa pode ser aberta aqui.</p>
                </div>
              <?php else: ?>
                <header class="wa-thread-header">
                  <span class="wa-avatar large"><?= htmlspecialchars(strtoupper(substr(trim((string) ($activeLead['name'] ?? 'C')) ?: 'C', 0, 1))) ?></span>
                  <div>
                    <h2><?= htmlspecialchars((string) ($activeLead['name'] ?? 'Contato WhatsApp')) ?></h2>
                    <p><?= htmlspecialchars(crm_normalize_lead_whatsapp((string) ($activeLead['whatsapp'] ?? ''))) ?></p>
                  </div>
                  <span class="wa-provider-badge <?= htmlspecialchars(whatsapp_page_provider_badge_class($activeProvider)) ?>">
                    <?= htmlspecialchars(whatsapp_page_provider_label($activeProvider)) ?>
                  </span>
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

                <form class="wa-composer" method="post" action="send-chat-message.php">
                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                  <input type="hidden" name="lead_id" value="<?= htmlspecialchars((string) ($activeLead['id'] ?? '')) ?>" />
                  <input type="hidden" name="provider_filter" value="<?= htmlspecialchars($providerFilter) ?>" />
                  <textarea name="message" rows="2" maxlength="2000" placeholder="Digite uma mensagem" required></textarea>
                  <button type="submit" title="Enviar mensagem">Enviar</button>
                </form>
              <?php endif; ?>
            </section>

            <aside class="wa-context" aria-label="Status das integrações">
              <section>
                <p class="eyebrow">Provedor ativo</p>
                <h2><?= htmlspecialchars($providerLabel) ?></h2>
                <span class="wa-provider-badge <?= htmlspecialchars(whatsapp_page_provider_badge_class($provider)) ?>">
                  <?= $provider === 'meta_cloud' ? 'Número oficial' : 'API não oficial' ?>
                </span>
              </section>

              <section>
                <h3>Status das APIs</h3>
                <dl class="wa-api-status">
                  <div>
                    <dt>Meta Cloud API</dt>
                    <dd><?= $metaConfigured ? 'Configurada' : 'Pendente' ?></dd>
                  </div>
                  <div>
                    <dt>BTZap</dt>
                    <dd><?= $btzapConfigured ? 'Configurada' : 'Pendente' ?></dd>
                  </div>
                </dl>
              </section>

              <section>
                <h3>Webhooks de entrada</h3>
                <label>
                  API oficial
                  <input type="text" readonly value="<?= htmlspecialchars($metaWebhookUrl) ?>" />
                </label>
                <label>
                  API não oficial
                  <input type="text" readonly value="<?= htmlspecialchars($btzapWebhookUrl) ?>" />
                </label>
              </section>

              <?php if (is_array($activeLead)): ?>
                <section>
                  <h3>Dados do contato</h3>
                  <dl class="wa-api-status">
                    <div>
                      <dt>Empresa</dt>
                      <dd><?= htmlspecialchars(trim((string) ($activeLead['company'] ?? '')) !== '' ? (string) $activeLead['company'] : 'Não informada') ?></dd>
                    </div>
                    <div>
                      <dt>Origem</dt>
                      <dd><?= htmlspecialchars(trim((string) ($activeLead['utm_source'] ?? '')) !== '' ? (string) $activeLead['utm_source'] : (string) ($activeLead['page'] ?? 'CRM')) ?></dd>
                    </div>
                  </dl>
                  <a class="secondary-action" href="index.php?q=<?= urlencode((string) ($activeLead['whatsapp'] ?? '')) ?>">Abrir no kanban</a>
                </section>
              <?php endif; ?>
            </aside>
          </section>
        </main>
      </div>
    </div>
  </body>
</html>
