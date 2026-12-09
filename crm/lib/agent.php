<?php

declare(strict_types=1);

require_once __DIR__ . '/storage.php';

require_once __DIR__ . '/agent-demo-catalog.php';

function crm_agent_batch_seconds(array $settings): int
{
    return crm_agent_demo_catalog_url($settings) === '' ? 3 : 10;
}

function crm_agent_settings(?array $settings = null): array
{
    $settings ??= crm_read_settings();
    $agent = is_array($settings['whatsapp_agent'] ?? null) ? $settings['whatsapp_agent'] : [];

    return [
        'batch_seconds' => crm_agent_batch_seconds($settings),
        'enabled' => ($agent['enabled'] ?? false) === true,
        'name' => trim((string) ($agent['name'] ?? '')) ?: 'Assistente IA',
        'instructions' => (string) ($agent['instructions'] ?? ''),
        'model' => trim((string) ($agent['model'] ?? '')) ?: 'gpt-4.1-mini',
        'media_host' => (string) ($agent['media_host'] ?? ''),
        'summary_idle_minutes' => max(1, (int) ($agent['summary_idle_minutes'] ?? 30)),
        'columns' => is_array($agent['columns'] ?? null) ? $agent['columns'] : [],
    ];
}

function crm_agent_state(string $number): ?array
{
    $stmt = crm_db()->prepare("SELECT * FROM crm_agent_conversations WHERE account_key = 'pilot_status' AND contact_phone = :phone");
    $stmt->execute(['phone' => crm_normalize_lead_whatsapp($number)]);
    $state = $stmt->fetch();

    return is_array($state) ? $state : null;
}

function crm_agent_owns_conversation(string $number): bool
{
    if (!crm_agent_settings()['enabled']) {
        return false;
    }

    return (crm_agent_state($number)['mode'] ?? '') === 'agent';
}

/** Must be called inside a transaction. The upsert locks the conversation row. */
function crm_agent_lock_conversation(PDO $db, string $phone): array
{
    $stmt = $db->prepare(
        "INSERT INTO crm_agent_conversations (account_key, contact_phone, created_at, updated_at)
         VALUES ('pilot_status', :phone, UTC_TIMESTAMP(), UTC_TIMESTAMP())
         ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)"
    );
    $stmt->execute(['phone' => $phone]);
    $stmt = $db->prepare('SELECT * FROM crm_agent_conversations WHERE id = :id FOR UPDATE');
    $stmt->execute(['id' => $db->lastInsertId()]);

    return $stmt->fetch();
}

/** Store a reference to the message already persisted in the lead history. */
function crm_agent_enqueue_pilot_message(array $lead, array $incoming): ?int
{
    $settings = crm_agent_settings();
    if (!$settings['enabled'] || !empty($incoming['historical']) || !empty($incoming['from_me'])) {
        return null;
    }

    $messageId = trim((string) ($incoming['id'] ?? ''));
    $phone = crm_normalize_lead_whatsapp((string) ($incoming['number'] ?? ''));
    $leadId = (string) ($lead['id'] ?? '');
    if ($messageId === '' || strlen($messageId) > 255 || preg_match('/[\x00-\x1F\x7F]/', $messageId) === 1
        || $phone === '' || strlen($phone) > 40 || $leadId === '') {
        return null;
    }

    $db = crm_db();
    $db->beginTransaction();
    try {
        $state = crm_agent_lock_conversation($db, $phone);
        $exists = $db->prepare('SELECT id FROM crm_agent_inbox WHERE conversation_id = :id AND message_id = :message');
        $exists->execute(['id' => $state['id'], 'message' => $messageId]);
        $inserted = $exists->fetchColumn() === false;
        if ($inserted) {
            $enqueue = $db->prepare(
                'INSERT INTO crm_agent_inbox
                    (conversation_id, lead_id, message_id, conversation_revision, status, available_at, created_at)
                 VALUES (:id, :lead, :message, :revision, :status, TIMESTAMPADD(SECOND, :delay, UTC_TIMESTAMP()), UTC_TIMESTAMP())'
            );
            $enqueue->execute([
                'id' => $state['id'], 'lead' => $leadId, 'message' => $messageId,
                'delay' => $settings['batch_seconds'], 'revision' => $state['revision'], 'status' => $state['mode'] === 'agent' ? 'pending' : 'held',
            ]);
            $update = $db->prepare(
                'UPDATE crm_agent_conversations SET lead_id = :lead, last_inbound_at = UTC_TIMESTAMP(),
                    updated_at = UTC_TIMESTAMP(),
                    summary_due_at = CASE WHEN mode = "agent" THEN TIMESTAMPADD(MINUTE, :minutes, UTC_TIMESTAMP()) ELSE summary_due_at END
                 WHERE id = :id'
            );
            $update->execute(['lead' => $leadId, 'minutes' => $settings['summary_idle_minutes'], 'id' => $state['id']]);
        }
        $db->commit();
        return $inserted && $state['mode'] === 'agent' ? (int) $state['id'] : null;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function crm_agent_control(array $lead, string $action): void
{
    $phone = crm_normalize_lead_whatsapp((string) ($lead['whatsapp'] ?? ''));
    if ($phone === '' || !in_array($action, ['pause', 'resume', 'human_sent'], true)) {
        return;
    }
    if (!crm_agent_settings()['enabled'] && crm_agent_state($phone) === null) {
        return;
    }

    $db = crm_db();
    $db->beginTransaction();
    try {
        $state = crm_agent_lock_conversation($db, $phone);
        if ($action === 'resume' || $state['mode'] !== 'paused') {
            $update = $db->prepare(
                'UPDATE crm_agent_conversations SET mode = :mode, revision = revision + 1,
                    updated_at = UTC_TIMESTAMP(), handoff_reason = NULL, lead_id = :lead
                 WHERE id = :id'
            );
            $update->execute(['mode' => $action === 'resume' ? 'agent' : 'paused', 'lead' => $lead['id'], 'id' => $state['id']]);
        }
        $jobStatus = match ($action) {
            'resume' => 'pending',
            'human_sent' => 'cancelled',
            default => 'held',
        };
        $jobs = $db->prepare(
            "UPDATE crm_agent_inbox SET status = :status, conversation_revision = (
                    SELECT revision FROM crm_agent_conversations WHERE id = :state_id
                ), available_at = UTC_TIMESTAMP()
             WHERE conversation_id = :id AND status IN ('pending', 'processing', 'held')"
        );
        $jobs->execute(['status' => $jobStatus, 'state_id' => $state['id'], 'id' => $state['id']]);
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function crm_agent_is_outbound_echo(array $lead, string $messageId, string $text): bool
{
    $state = crm_agent_state((string) $lead['whatsapp']);
    if ($state === null) {
        return false;
    }
    $stmt = crm_db()->prepare(
        'SELECT id, status, outbound_ids, outbound_hash FROM crm_agent_inbox
         WHERE conversation_id = :id AND outbound_hash IS NOT NULL
         AND available_at >= TIMESTAMPADD(MINUTE, -2, UTC_TIMESTAMP())
         ORDER BY id DESC LIMIT 25'
    );
    $stmt->execute(['id' => $state['id']]);
    $hash = hash('sha256', trim($text));
    foreach ($stmt as $row) {
        if ($messageId !== '' && in_array($messageId, json_decode((string) $row['outbound_ids'], true) ?: [], true)) {
            return true;
        }
        if (hash_equals((string) $row['outbound_hash'], $hash)) {
            if ($row['status'] === 'sending' && $messageId !== '') {
                $confirm = crm_db()->prepare(
                    "UPDATE crm_agent_inbox SET outbound_ids = COALESCE(outbound_ids, :ids)
                     WHERE id = :id AND status = 'sending'"
                );
                $confirm->execute(['ids' => json_encode([$messageId], JSON_THROW_ON_ERROR), 'id' => $row['id']]);
            }
            return true;
        }
    }

    return false;
}

/** Return the current history and a reference that invalidates summaries after edits or deletions. */
function crm_agent_history(string $phone): array
{
    $numbers = crm_whatsapp_number_variants($phone);
    if ($numbers === []) {
        return [];
    }
    $placeholders = implode(', ', array_fill(0, count($numbers), '?'));
    $stmt = crm_db()->prepare("SELECT id, whatsapp, message, notes, assigned_user_id, created_at, updated_at FROM leads WHERE whatsapp IN ($placeholders) ORDER BY created_at, id");
    $stmt->execute($numbers);

    return $stmt->fetchAll();
}

function crm_agent_summary_is_current(array $state, array $history): bool
{
    $basis = json_decode((string) ($state['summary_basis'] ?? ''), true);
    if (!is_array($basis) || $basis === []) {
        return false;
    }
    foreach ($history as $lead) {
        $id = (string) $lead['id'];
        if (!isset($basis[$id])) {
            continue;
        }
        $source = (string) $lead['notes'];
        $length = (int) $basis[$id]['length'];
        if (strlen($source) < $length || !hash_equals($basis[$id]['hash'], hash('sha256', (string) $lead['message'] . "\0" . substr($source, 0, $length)))) {
            return false;
        }
        unset($basis[$id]);
    }

    return $basis === [];
}

/** State metadata for visible leads. Summaries are loaded separately for the open conversation. */
function crm_agent_modes(array $leads): array
{
    $phones = array_values(array_unique(array_filter(array_map(
        static fn(array $lead): string => crm_normalize_lead_whatsapp((string) ($lead['whatsapp'] ?? '')),
        $leads
    ))));
    $modes = [];
    foreach (array_chunk($phones, 200) as $batch) {
        $placeholders = implode(', ', array_fill(0, count($batch), '?'));
        $stmt = crm_db()->prepare(
            "SELECT contact_phone, mode FROM crm_agent_conversations
             WHERE account_key = 'pilot_status' AND contact_phone IN ($placeholders)"
        );
        $stmt->execute($batch);
        $modes += $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    return $modes;
}

function crm_agent_conversation_signature(array $lead): string
{
    require_once __DIR__ . '/whatsapp-events.php';
    $state = crm_agent_state((string) ($lead['whatsapp'] ?? ''));

    return hash('sha256', crm_whatsapp_incoming_signature($lead) . '|' . json_encode([
        $state['mode'] ?? '', $state['revision'] ?? 0, $state['summary'] ?? '',
        $state['handoff_reason'] ?? '', crm_agent_settings()['enabled'],
    ], JSON_INVALID_UTF8_SUBSTITUTE));
}

function crm_agent_unassigned_handoffs(): array
{
    if (!crm_current_user_can_manage_sales()) {
        return [];
    }

    return crm_db()->query(
        "SELECT leads.id, leads.name, agent.handoff_reason
         FROM crm_agent_conversations agent
         JOIN leads ON leads.id = agent.lead_id
         WHERE agent.account_key = 'pilot_status' AND agent.mode = 'handoff'
           AND (leads.assigned_user_id IS NULL OR leads.assigned_user_id = 0)
         ORDER BY agent.updated_at, agent.id"
    )->fetchAll();
}
