<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/storage.php';
require_once __DIR__ . '/lib/settings.php';

crm_require_login();

$config = crm_config();
$leads = crm_read_leads();
$followupFlows = crm_read_followup_flows(true);
$googleCalendarConnected = crm_google_calendar_is_connected();
$scheduled = ($_GET['scheduled'] ?? '') === '1';
$calendarError = (string) ($_GET['calendar_error'] ?? '');
$calendarErrorMessages = [
    'not_connected' => 'Conecte o Google Agenda nas configurações antes de criar agendamentos.',
    'lead_not_found' => 'Lead não encontrado para criar agendamento.',
    'invalid_datetime' => 'Informe uma data e horário válidos para o agendamento.',
    'invalid_email' => 'Informe um e-mail de convidado válido.',
    'create_failed' => 'Não foi possível criar o evento no Google Agenda.',
];
$statusLabels = [
    'novo' => 'Novo',
    'contatado' => 'Contatado',
    'followup' => 'Follow-up',
    'proposta' => 'Proposta enviada',
    'fechado' => 'Fechado',
    'perdido' => 'Perdido',
];
$leadsByStatus = array_fill_keys(array_keys($statusLabels), []);

foreach ($leads as $lead) {
    $status = (string) ($lead['status'] ?? 'novo');

    if (!isset($leadsByStatus[$status])) {
        $status = 'novo';
    }

    $leadsByStatus[$status][] = $lead;
}

function lead_origin_summary(array $lead): string
{
    $source = trim((string) ($lead['utm_source'] ?? ''));
    $medium = trim((string) ($lead['utm_medium'] ?? ''));
    $campaign = trim((string) ($lead['utm_campaign'] ?? ''));

    if ($source !== '' || $medium !== '' || $campaign !== '') {
        $parts = array_filter([$source, $medium, $campaign], fn(string $part): bool => $part !== '');
        return implode(' / ', $parts);
    }

    $referrer = trim((string) ($lead['referrer'] ?? ''));

    if ($referrer !== '') {
        $host = parse_url($referrer, PHP_URL_HOST);
        return is_string($host) && $host !== '' ? $host : 'Site externo';
    }

    return 'Direto ou sem UTM';
}

function lead_answer(array $lead, string $field): string
{
    $answer = trim((string) ($lead[$field] ?? ''));

    return $answer !== '' ? $answer : 'Não informado';
}

function lead_whatsapp_status_label(array $lead): string
{
    $status = (string) ($lead['whatsapp_status'] ?? 'pendente');
    $labels = [
        'pendente' => 'Aguardando notificação interna',
        'notifica_enviada' => 'Notificação interna enviada',
        'notifica_falhou' => 'Notificação interna falhou',
        'notifica_sem_numero' => 'Número interno não configurado',
        'nao_configurado' => 'BTZap não configurado',
        'falhou' => 'Falhou',
        'enviado' => 'Mensagem enviada',
    ];

    return $labels[$status] ?? $status;
}
?>
<!doctype html>
<html lang="pt-BR">
  <head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <meta name="csrf-token" content="<?= htmlspecialchars(crm_csrf_token()) ?>" />
    <title>CRM de Leads | <?= htmlspecialchars((string) $config['company_name']) ?></title>
    <link rel="stylesheet" href="./assets/crm.css?v=20260704-calendar" />
  </head>
  <body>
    <div class="app-shell">
      <aside class="sidebar" aria-label="Navegação do CRM">
        <a class="brand" href="index.php" aria-label="Início">
          <span class="brand-mark">P</span>
          <span>Publi CRM</span>
        </a>
        <a class="sidebar-exit" href="logout.php" title="Sair">Sair</a>
      </aside>

      <div class="workspace">
        <header class="topbar">
          <nav class="topbar-nav" aria-label="Áreas do CRM">
            <a class="active" href="index.php">Leads</a>
            <a href="followups.php">Follow-up</a>
            <a href="settings.php">Configurações</a>
          </nav>
        </header>

        <header class="app-header">
          <div>
            <p class="eyebrow">CRM privado</p>
            <h1>Leads da landing page</h1>
          </div>
          <nav>
            <a href="followups.php">Criar fluxo</a>
            <a href="export.php">Exportar CSV</a>
          </nav>
        </header>

    <main class="dashboard">
      <?php if ($scheduled): ?>
        <div class="alert success">Agendamento criado no Google Agenda.</div>
      <?php endif; ?>

      <?php if ($calendarError !== ''): ?>
        <div class="alert"><?= htmlspecialchars($calendarErrorMessages[$calendarError] ?? 'Erro ao criar agendamento.') ?></div>
      <?php endif; ?>

      <section class="metrics">
        <article>
          <span>Total</span>
          <strong><?= count($leads) ?></strong>
        </article>
        <article>
          <span>Novos</span>
          <strong><?= count(array_filter($leads, fn(array $lead): bool => ($lead['status'] ?? '') === 'novo')) ?></strong>
        </article>
        <article>
          <span>Em contato</span>
          <strong><?= count(array_filter($leads, fn(array $lead): bool => in_array(($lead['status'] ?? ''), ['contatado', 'proposta'], true))) ?></strong>
        </article>
        <article>
          <span>Fechados</span>
          <strong><?= count(array_filter($leads, fn(array $lead): bool => ($lead['status'] ?? '') === 'fechado')) ?></strong>
        </article>
      </section>

      <?php if (count($leads) === 0): ?>
        <section class="empty-state">
          <h2>Nenhum lead recebido ainda</h2>
          <p>Quando alguém preencher o formulário da landing page, o cadastro aparecerá aqui.</p>
        </section>
      <?php else: ?>
        <section class="kanban-board" aria-label="Funil comercial em Kanban">
          <?php foreach ($statusLabels as $status => $label): ?>
            <section class="kanban-column" data-status="<?= htmlspecialchars($status) ?>">
              <header class="kanban-column-header">
                <div>
                  <span class="status status-<?= htmlspecialchars($status) ?>"><?= htmlspecialchars($label) ?></span>
                  <strong><?= count($leadsByStatus[$status]) ?></strong>
                </div>
              </header>

              <div class="kanban-dropzone" data-status="<?= htmlspecialchars($status) ?>">
                <?php foreach ($leadsByStatus[$status] as $lead): ?>
                  <article
                    class="lead-card kanban-card"
                    draggable="true"
                    data-lead-id="<?= htmlspecialchars((string) ($lead['id'] ?? '')) ?>"
                  >
                    <div class="lead-main">
                      <div>
                        <h2><?= htmlspecialchars((string) ($lead['name'] ?? 'Sem nome')) ?></h2>
                        <p><?= htmlspecialchars((string) ($lead['company'] ?? '')) ?> · <?= htmlspecialchars(lead_answer($lead, 'message')) ?></p>
                      </div>
                    </div>

                    <p class="message source-preview">Fonte: <?= htmlspecialchars(lead_origin_summary($lead)) ?></p>

                    <div class="lead-actions">
                      <button class="details-toggle" type="button" data-toggle-details>Detalhes</button>
                      <form method="post" action="delete.php" onsubmit="return confirm('Excluir este lead?');">
                        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                        <input type="hidden" name="id" value="<?= htmlspecialchars((string) ($lead['id'] ?? '')) ?>" />
                        <button type="submit" class="danger">Excluir</button>
                      </form>
                    </div>

                    <div
                      class="lead-details-panel"
                      hidden
                      role="dialog"
                      aria-modal="true"
                      aria-label="Detalhes do lead"
                      data-modal-lead-id="<?= htmlspecialchars((string) ($lead['id'] ?? '')) ?>"
                    >
                      <div class="lead-modal-card">
                        <header class="lead-modal-header">
                          <div>
                            <p class="eyebrow">Detalhes do lead</p>
                            <h2><?= htmlspecialchars((string) ($lead['name'] ?? 'Sem nome')) ?> | <?= htmlspecialchars((string) ($lead['company'] ?? 'Empresa não informada')) ?></h2>
                            <span><?= htmlspecialchars(lead_answer($lead, 'message')) ?> · <?= htmlspecialchars(lead_origin_summary($lead)) ?></span>
                          </div>
                          <button class="modal-close details-toggle" type="button" data-toggle-details>×</button>
                        </header>

                        <div class="lead-modal-body">
                          <aside class="lead-modal-tabs" aria-label="Seções do lead">
                            <button class="active" type="button" data-lead-tab="dados">Dados do lead</button>
                            <button type="button" data-lead-tab="qualificacao">Qualificação</button>
                            <button type="button" data-lead-tab="origem">Origem e UTM</button>
                            <button type="button" data-lead-tab="observacoes">Observações</button>
                            <button type="button" data-lead-tab="followup">Follow-up</button>
                            <button type="button" data-lead-tab="agenda">Agenda</button>
                          </aside>

                          <section class="lead-modal-content">
                            <div class="lead-tab-panel active" data-lead-panel="dados">
                              <h3>Contato</h3>
                              <dl class="lead-details">
                        <div>
                          <dt>WhatsApp</dt>
                          <dd><?= htmlspecialchars((string) ($lead['whatsapp'] ?? '')) ?></dd>
                        </div>
                        <div>
                          <dt>Recebido em</dt>
                          <dd><?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) ($lead['created_at'] ?? 'now')))) ?></dd>
                        </div>
                        <div>
                          <dt>Status WhatsApp</dt>
                          <dd>
                            <?= htmlspecialchars(lead_whatsapp_status_label($lead)) ?>
                            <?php if (!empty($lead['whatsapp_sent_at'])): ?>
                              em <?= htmlspecialchars(date('d/m/Y H:i', strtotime((string) $lead['whatsapp_sent_at']))) ?>
                            <?php endif; ?>
                          </dd>
                        </div>
                              </dl>
                            </div>

                            <div class="lead-tab-panel" data-lead-panel="qualificacao" hidden>
                              <h3>Respostas do lead</h3>
                              <dl class="lead-details">
                        <div>
                          <dt>Site ou landing page</dt>
                          <dd><?= htmlspecialchars(lead_answer($lead, 'segment')) ?></dd>
                        </div>
                        <div>
                          <dt>Controle dos leads</dt>
                          <dd><?= htmlspecialchars(lead_answer($lead, 'advertises')) ?></dd>
                        </div>
                        <div class="field-wide">
                          <dt>Maior necessidade hoje</dt>
                          <dd><?= htmlspecialchars(lead_answer($lead, 'message')) ?></dd>
                        </div>
                      </dl>
                            </div>

                            <div class="lead-tab-panel" data-lead-panel="origem" hidden>
                              <h3>Origem e UTM</h3>
                              <dl class="lead-details">
                        <div>
                          <dt>Origem do lead</dt>
                          <dd><?= htmlspecialchars(lead_origin_summary($lead)) ?></dd>
                        </div>
                        <div>
                          <dt>UTM source</dt>
                          <dd><?= htmlspecialchars(trim((string) ($lead['utm_source'] ?? '')) !== '' ? (string) $lead['utm_source'] : 'Sem UTM') ?></dd>
                        </div>
                        <div>
                          <dt>UTM medium</dt>
                          <dd><?= htmlspecialchars(trim((string) ($lead['utm_medium'] ?? '')) !== '' ? (string) $lead['utm_medium'] : 'Sem UTM') ?></dd>
                        </div>
                        <div>
                          <dt>UTM campaign</dt>
                          <dd><?= htmlspecialchars(trim((string) ($lead['utm_campaign'] ?? '')) !== '' ? (string) $lead['utm_campaign'] : 'Sem UTM') ?></dd>
                        </div>
                        <div>
                          <dt>UTM content / term</dt>
                          <dd>
                            <?= htmlspecialchars((string) ($lead['utm_content'] ?? '')) ?>
                            <?= trim((string) ($lead['utm_term'] ?? '')) !== '' ? ' / ' . htmlspecialchars((string) $lead['utm_term']) : '' ?>
                            <?= trim((string) ($lead['utm_content'] ?? '')) === '' && trim((string) ($lead['utm_term'] ?? '')) === '' ? 'Sem UTM' : '' ?>
                          </dd>
                        </div>
                        <div class="field-wide">
                          <dt>Página/referrer</dt>
                          <dd>
                            <?= htmlspecialchars(trim((string) ($lead['landing_path'] ?? '')) !== '' ? (string) $lead['landing_path'] : (string) ($lead['page'] ?? '')) ?>
                            <?= trim((string) ($lead['referrer'] ?? '')) !== '' ? ' | Ref: ' . htmlspecialchars((string) $lead['referrer']) : '' ?>
                          </dd>
                        </div>
                      </dl>
                            </div>

                      <?php if (!empty($lead['whatsapp_error'])): ?>
                        <p class="message error-message"><?= htmlspecialchars((string) $lead['whatsapp_error']) ?></p>
                      <?php endif; ?>

                            <div class="lead-tab-panel" data-lead-panel="observacoes" hidden>
                              <h3>Observações comerciais</h3>
                      <form class="update-form" method="post" action="update.php">
                        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                        <input type="hidden" name="id" value="<?= htmlspecialchars((string) ($lead['id'] ?? '')) ?>" />
                        <input type="hidden" name="status" value="<?= htmlspecialchars($status) ?>" />
                        <label>
                          Observações comerciais
                          <textarea name="notes" rows="3" placeholder="Ex: pediu orçamento, retornar amanhã, perfil bom..."><?= htmlspecialchars((string) ($lead['notes'] ?? '')) ?></textarea>
                        </label>
                        <button type="submit">Salvar observação</button>
                      </form>
                            </div>

                            <div class="lead-tab-panel" data-lead-panel="followup" hidden>
                              <h3>Fluxo de follow-up</h3>
                      <form class="update-form" method="post" action="assign-followup.php">
                        <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                        <input type="hidden" name="lead_id" value="<?= htmlspecialchars((string) ($lead['id'] ?? '')) ?>" />
                        <label>
                          Fluxo de follow-up
                          <select name="flow_id" required>
                            <option value="">Selecione um fluxo</option>
                            <?php foreach ($followupFlows as $flow): ?>
                              <option value="<?= (int) $flow['id'] ?>" <?= ((int) ($lead['followup_flow_id'] ?? 0) === (int) $flow['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars((string) $flow['name']) ?>
                              </option>
                            <?php endforeach; ?>
                          </select>
                        </label>
                        <button type="submit">Aplicar follow-up</button>
                      </form>
                            </div>

                            <div class="lead-tab-panel" data-lead-panel="agenda" hidden>
                              <h3>Agendamento</h3>
                              <?php if (!$googleCalendarConnected): ?>
                                <p class="message error-message">Google Agenda ainda não conectado. Vá em Configurações para conectar antes de criar agendamentos.</p>
                              <?php else: ?>
                                <form class="update-form schedule-form" method="post" action="schedule-lead.php">
                                  <input type="hidden" name="_csrf_token" value="<?= htmlspecialchars(crm_csrf_token()) ?>" />
                                  <input type="hidden" name="lead_id" value="<?= htmlspecialchars((string) ($lead['id'] ?? '')) ?>" />
                                  <label class="field-wide">
                                    Título
                                    <input type="text" name="title" value="<?= htmlspecialchars('Reunião com ' . (string) ($lead['name'] ?? 'lead')) ?>" />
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
                                      <option value="120">2 horas</option>
                                    </select>
                                  </label>
                                  <label>
                                    E-mail do convidado
                                    <input type="email" name="attendee_email" placeholder="cliente@email.com" autocomplete="email" />
                                  </label>
                                  <label class="field-wide">
                                    Observações
                                    <textarea name="notes" rows="3" placeholder="Assunto da reunião, proposta, próximos passos..."></textarea>
                                  </label>
                                  <label class="checkbox-field field-wide">
                                    <input type="checkbox" name="send_updates" value="1" checked />
                                    Enviar convite/notificação pelo Google Agenda
                                  </label>
                                  <button type="submit">Criar agendamento</button>
                                </form>
                              <?php endif; ?>
                            </div>
                          </section>
                        </div>
                      </div>
                    </div>
                  </article>
                <?php endforeach; ?>
              </div>
            </section>
          <?php endforeach; ?>
        </section>
      <?php endif; ?>
    </main>
      </div>
    </div>
    <script src="./assets/crm.js?v=20260702-kanban-scroll"></script>
  </body>
</html>
