<?php

declare(strict_types=1);

require_once __DIR__ . '/agent-openai.php';
require_once __DIR__ . '/agent-demo-catalog.php';
require_once __DIR__ . '/push.php';

/** @return array{input: array, basis: array} */
function crm_agent_context(array $state, array $history, array $messageIds): array
{
    $messages = [];
    $basis = [];
    $attachments = [];
    foreach ($history as $lead) {
        $notes = (string) $lead['notes'];
        $basis[$lead['id']] = ['length' => strlen($notes), 'hash' => hash('sha256', (string) $lead['message'] . "\0" . $notes)];
        array_push($messages, ...crm_openai_coach_conversation_messages($lead));
        preg_match_all('/^\[crm_media\]([^\r\n]+)/m', $notes, $matches);
        foreach ($matches[1] as $json) {
            $media = json_decode($json, true);
            if (!is_array($media) || !in_array($media['crm_message_id'] ?? null, $messageIds, true)) {
                continue;
            }
            $attachments[] = $media;
        }
    }

    usort($messages, static fn(array $a, array $b): int => strcmp((string) $a['at'], (string) $b['at']));
    $lines = [];
    foreach (array_slice($messages, -150) as $message) {
        $speaker = $message['direction'];
        if ($speaker === 'cliente' && in_array($message['message_id'], $messageIds, true)) {
            $speaker = 'cliente (mensagem nova)';
        }
        $lines[] = $speaker . ': ' . mb_substr((string) $message['text'], 0, 2000);
    }
    $previous = crm_agent_summary_is_current($state, $history) ? (string) $state['summary'] : '';
    $input = [[
        'type' => 'input_text',
        'text' => "Resumo anterior: " . $previous . "\nHistórico recente:\n" . mb_substr(implode("\n", $lines), -30000),
    ]];
    foreach (array_slice($attachments, -3) as $attachment) {
        if (trim((string) ($attachment['caption'] ?? '')) !== '') {
            $input[] = ['type' => 'input_text', 'text' => 'Legenda do cliente: ' . mb_substr((string) $attachment['caption'], 0, 2000)];
        }
        $input[] = crm_agent_attachment_input($attachment)
            ?? ['type' => 'input_text', 'text' => '[Anexo do cliente indisponível ou ilegível]'];
    }

    return ['input' => $input, 'basis' => $basis];
}

function crm_agent_finish_jobs(PDO $db, array $job, string $status): void
{
    $query = $db->prepare(
        "UPDATE crm_agent_inbox SET status = :status WHERE conversation_id = :conversation AND id <= :id
         AND status IN ('pending', 'processing', 'held', 'sending')"
    );
    $query->execute(['status' => $status, 'conversation' => $job['conversation_id'], 'id' => $job['id']]);
}

function crm_agent_handoff_locked(PDO $db, array $job, array $lead, string $reason): void
{
    $stmt = $db->prepare(
        "UPDATE crm_agent_conversations SET mode = 'handoff', revision = revision + 1,
            handoff_reason = :reason, updated_at = UTC_TIMESTAMP() WHERE id = :id"
    );
    $stmt->execute(['reason' => mb_substr($reason, 0, 255), 'id' => $job['conversation_id']]);
    crm_agent_finish_jobs($db, $job, 'held');
    $stmt = $db->prepare("UPDATE crm_agent_inbox SET status = 'held' WHERE conversation_id = :id AND status IN ('pending', 'processing')");
    $stmt->execute(['id' => $job['conversation_id']]);
    crm_record_lead_timeline_event($lead['id'], 'agent_handoff', 'IA encaminhou para atendimento humano', $reason, 'Agente IA');
}

function crm_agent_notify_handoff(array $lead, string $reason): void
{
    $userId = (int) ($lead['assigned_user_id'] ?? 0);
    if ($userId <= 0) {
        return;
    }

    try {
        crm_push_send_to_user($userId, [
            'title' => 'Conversa encaminhada pela IA',
            'body' => $reason,
            'url' => './whatsapp.php?lead=' . rawurlencode($lead['id']),
            'tag' => 'agent-handoff-' . $lead['id'],
        ]);
    } catch (Throwable $error) {
        error_log('Agente CRM: não foi possível enviar o aviso de transferência.');
    }
}

function crm_agent_demo_text_blocks(string $text): array
{
    if (mb_strlen($text) <= 240) {
        return [$text];
    }

    $blocks = [];
    foreach (preg_split('/\R\s*\R/u', $text) ?: [$text] as $paragraph) {
        $block = '';
        foreach (preg_split('/(?<=[.!?…])\h+/u', trim($paragraph)) ?: [$paragraph] as $sentence) {
            if ($block !== '' && mb_strlen($block . ' ' . $sentence) > 240) {
                $blocks[] = $block;
                $block = '';
            }
            $block = $block === '' ? $sentence : $block . ' ' . $sentence;
        }
        if ($block !== '') {
            $blocks[] = $block;
        }
    }

    return $blocks;
}

function crm_agent_demo_after_photos(string $nextStep): string
{
    return match ($nextStep) {
        'outras_opcoes' => 'Quer que eu te mostre outra opção pra comparar?',
        'visita' => 'Quer marcar uma visita pra conhecer esse imóvel de perto?',
        default => 'Esse imóvel tem o que você está buscando?',
    };
}

/** Execute only a validated model decision. A prior durable "sending" marker prevents a crash from resending. */
function crm_agent_dispatch(array $job, array $lead, array $decision, array $basis, ?string $voicePath = null, array $photoPaths = []): void
{
    $db = crm_db();
    $reply = (string) $decision['reply'];
    $followup = (string) ($decision['followup_question'] ?? '');
    if ($photoPaths !== []) {
        $reply = crm_agent_demo_after_photos($decision['after_photos'] ?? 'perfil');
        $followup = '';
    }
    $texts = !empty($decision['demo_text']) ? crm_agent_demo_text_blocks($reply) : [$reply];
    $phone = crm_normalize_lead_whatsapp((string) $lead['whatsapp']);
    $notify = '';
    $db->beginTransaction();
    try {
        $state = crm_agent_lock_conversation($db, $phone);
        $latest = $db->prepare("SELECT id, status FROM crm_agent_inbox WHERE conversation_id = :id AND status IN ('pending','processing','sending') ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $latest->execute(['id' => $state['id']]);
        $queued = $latest->fetch();
        crm_reset_settings_cache();
        $settings = crm_agent_settings();
        if (!$settings['enabled'] || (int) $state['id'] !== (int) $job['conversation_id'] || $state['mode'] !== 'agent'
            || (int) $state['revision'] !== (int) $job['conversation_revision'] || (int) ($queued['id'] ?? 0) !== (int) $job['id']) {
            $db->commit();
            return;
        }

        $freshLead = crm_find_lead($lead['id'], false);
        if ($freshLead === null || crm_normalize_lead_whatsapp((string) $freshLead['whatsapp']) !== $phone) {
            crm_agent_finish_jobs($db, $job, 'cancelled');
            $db->commit();
            return;
        }
        if (is_array($basis) && $basis !== [] && !crm_agent_summary_is_current(['summary_basis' => json_encode($basis)], crm_agent_history($phone))) {
            $db->rollBack();
            return;
        }

        $reason = trim((string) $decision['reason']);
        if ($decision['action'] === 'transferir' || ($reply !== '' && !crm_whatsapp_is_in_24h_window($freshLead))) {
            $notify = $decision['action'] === 'transferir' ? ($reason ?: 'Atendimento humano solicitado.') : 'A janela do WhatsApp encerrou com resposta pendente.';
            crm_agent_handoff_locked($db, $job, $freshLead, $notify);
        } elseif ($reply !== '') {
            $mark = $db->prepare("UPDATE crm_agent_inbox SET status = 'sending', outbound_hash = :hash,
                available_at = TIMESTAMPADD(MINUTE, 3, UTC_TIMESTAMP()) WHERE id = :id");
            $mark->execute(['hash' => hash('sha256', $voicePath === null ? trim($texts[0]) : 'Áudio enviado pelo WhatsApp Business App.'), 'id' => $job['id']]);
            $db->commit();

            // Reacquire the conversation lock and check for human intervention after persisting the intent.
            $db->beginTransaction();
            $state = crm_agent_lock_conversation($db, $phone);
            crm_reset_settings_cache();
            if ($state['mode'] !== 'agent' || (int) $state['revision'] !== (int) $job['conversation_revision'] || !crm_agent_settings()['enabled']) {
                $cancel = $db->prepare("UPDATE crm_agent_inbox SET status = 'held', outbound_hash = NULL WHERE id = :id AND status = 'sending'");
                $cancel->execute(['id' => $job['id']]);
                $db->commit();
                return;
            }

            $latest->execute(['id' => $state['id']]);
            if ((int) ($latest->fetch()['id'] ?? 0) !== (int) $job['id']) {
                $defer = $db->prepare("UPDATE crm_agent_inbox SET status = 'pending', outbound_hash = NULL WHERE id = :id AND status = 'sending'");
                $defer->execute(['id' => $job['id']]);
                $db->commit();
                return;
            }

            $ids = [];
            $sent = 0;
            if ($followup !== '') {
                $texts[] = $followup;
            }
            $outbound = $voicePath !== null
                ? [$voicePath]
                : array_merge($photoPaths, array_fill(0, count($texts), null));
            foreach ($outbound as $key => $path) {
                $isPhoto = is_string($key);
                $caption = $isPhoto ? '' : $texts[$key];
                $mime = $isPhoto ? mime_content_type($path) : 'audio/mpeg';
                $name = $isPhoto ? ($mime === 'image/png' ? 'imovel.png' : 'imovel.jpg') : 'resposta.mp3';
                $type = $isPhoto ? 'image' : 'audio';

                $result = $path === null
                    ? pilot_status_send_text($phone, $caption)
                    : pilot_status_send_media($phone, $path, $mime, $type, '', $name);
                if (($result['ok'] ?? false) !== true) {
                    if ($sent === 0 && preg_match('/^Pilot Status HTTP 429\b/', (string) ($result['error'] ?? '')) === 1 && (int) $job['attempts'] < 3) {
                        $retry = $db->prepare("UPDATE crm_agent_inbox SET status = 'pending', outbound_hash = NULL, available_at = TIMESTAMPADD(SECOND, 45, UTC_TIMESTAMP()) WHERE id = :id");
                        $retry->execute(['id' => $job['id']]);
                        $db->commit();
                        return;
                    }
                    $notify = $sent > 0
                        ? 'Envio parcial pela IA. Confira quais mensagens chegaram antes de reenviar.'
                        : 'Envio da IA não confirmado pelo Pilot Status. Verifique a conversa antes de responder.';
                    break;
                }

                $messageIds = array_values(array_unique(array_merge(crm_whatsapp_response_message_ids($result), crm_whatsapp_response_correlation_ids($result))));
                $ids = array_values(array_unique(array_merge($ids, $messageIds)));
                $description = $caption !== '' ? $caption : 'Imagem enviada';
                if ($path !== null) {
                    $stored = pilot_status_store_crm_media_file($path, $mime, $name);
                    if (($stored['ok'] ?? false) === true) {
                        $description = '[crm_media]' . json_encode([
                            'url' => $stored['url'], 'type' => $type, 'mime_type' => $mime,
                            'caption' => $caption, 'crm_message_id' => $messageIds[0] ?? '', 'crm_message_id_aliases' => $messageIds,
                        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                            . ($caption !== '' ? "\n" . $caption : '');
                    }
                }
                $note = 'Mensagem enviada via Pilot Status em ' . date('d/m/Y H:i:s') . ":\n" . $description
                    . "\nStatus inicial: aceito pela Pilot Status; aguardando confirmação de entrega."
                    . ($isPhoto ? "\nCRM property photo: " . $key : '')
                    . (isset($messageIds[0]) ? "\nCRM message ID: " . $messageIds[0] . "\nCRM message aliases: " . json_encode($messageIds, JSON_THROW_ON_ERROR) : '');
                crm_append_lead_note($lead['id'], $note, false);
                $sent++;
            }
            if ($sent > 0) {
                crm_update_whatsapp_status($lead['id'], 'aguardando');
                $outbound = $db->prepare('UPDATE crm_agent_inbox SET outbound_ids = :ids WHERE id = :id');
                $outbound->execute(['ids' => $ids === [] ? null : json_encode($ids, JSON_THROW_ON_ERROR), 'id' => $job['id']]);
            }
            if ($notify !== '') {
                crm_agent_finish_jobs($db, $job, 'uncertain');
                crm_agent_handoff_locked($db, $job, $freshLead, $notify);
            } else {
                crm_agent_finish_jobs($db, $job, 'done');
            }
        } else {
            crm_agent_finish_jobs($db, $job, 'done');
        }

        $column = (string) $decision['column'];
        $movedTo = '';
        if ($notify === '' && $freshLead['status'] === $lead['status'] && $column !== $freshLead['status'] && isset($settings['columns'][$column])
            && crm_move_lead($lead['id'], $column, [], true)) {
            $movedTo = $column;
        }

        $summary = trim((string) $decision['summary']);
        if ($summary !== '') {
            $stmt = $db->prepare("UPDATE crm_agent_conversations SET summary = :summary, summary_basis = :basis,
                summary_at = UTC_TIMESTAMP(), summary_due_at = CASE WHEN mode = 'agent' THEN TIMESTAMPADD(MINUTE, :minutes, UTC_TIMESTAMP()) ELSE NULL END WHERE id = :id");
            $stmt->execute([
                'summary' => $summary, 'basis' => json_encode($basis, JSON_THROW_ON_ERROR),
                'minutes' => $settings['summary_idle_minutes'], 'id' => $state['id'],
            ]);
        }
        $db->commit();
        if ($movedTo !== '') {
            // Existing follow-up rules can enroll the lead. The sender defers delivery while IA owns the conversation.
            if ($movedTo === 'followup') {
                crm_trigger_automatic_followup($lead['id'], (string) $freshLead['status'], $movedTo, false);
            }
        }
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }

    if ($notify !== '') {
        crm_agent_notify_handoff($lead, $notify);
    }
}

function crm_agent_retry(array $job, array $lead): void
{
    $db = crm_db();
    $phone = crm_normalize_lead_whatsapp((string) $lead['whatsapp']);
    $db->beginTransaction();
    try {
        $state = crm_agent_lock_conversation($db, $phone);
        $find = $db->prepare('SELECT status, outbound_ids FROM crm_agent_inbox WHERE id = :id FOR UPDATE');
        $find->execute(['id' => $job['id']]);
        $current = $find->fetch();
        $status = $current['status'] ?? '';
        if ($state['mode'] !== 'agent' || (int) $state['revision'] !== (int) $job['conversation_revision']
            || !in_array($status, ['processing', 'sending'], true)) {
            $db->commit();
            return;
        }
        if ($status === 'processing' && (int) $job['attempts'] < 3) {
            $retry = $db->prepare("UPDATE crm_agent_inbox SET status = 'pending', available_at = TIMESTAMPADD(SECOND, :delay, UTC_TIMESTAMP()) WHERE id = :id");
            $retry->execute(['id' => $job['id'], 'delay' => (int) $job['attempts'] * 30]);
            $db->commit();
            return;
        }
        $confirmed = $status === 'sending' && !empty($current['outbound_ids']);
        $reason = $status === 'sending'
            ? 'Não foi possível confirmar o envio da IA. Verifique o histórico antes de responder.'
            : 'A IA não conseguiu concluir o atendimento após novas tentativas.';
        if ($confirmed) {
            crm_agent_finish_jobs($db, $job, 'done');
        } else {
            if ($status === 'sending') {
                crm_agent_finish_jobs($db, $job, 'uncertain');
            }
            crm_agent_handoff_locked($db, $job, $lead, $reason);
            if (empty($state['summary_due_at'])) {
                $schedule = $db->prepare('UPDATE crm_agent_conversations SET summary_due_at = UTC_TIMESTAMP() WHERE id = :id');
                $schedule->execute(['id' => $state['id']]);
            }
        }
        $db->commit();
        if (!$confirmed) {
            crm_agent_notify_handoff($lead, $reason);
        }
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function crm_agent_process_inbox(array $settings, ?int $conversationId = null): bool
{
    $db = crm_db();
    $conversationFilter = $conversationId === null ? '' : ' AND c.id = :conversation_id';
    $select = $db->prepare(
        "SELECT q.*, c.contact_phone, c.summary, c.summary_basis
         FROM crm_agent_inbox q JOIN crm_agent_conversations c ON c.id = q.conversation_id
         WHERE c.mode = 'agent' AND q.conversation_revision = c.revision
           AND q.status IN ('pending','processing','sending') AND q.available_at <= UTC_TIMESTAMP()
           AND (q.status = 'sending' OR NOT EXISTS (
               SELECT 1 FROM crm_agent_inbox sending WHERE sending.conversation_id = q.conversation_id AND sending.status = 'sending'
           ))
           AND (q.status = 'sending' OR NOT EXISTS (
               SELECT 1 FROM crm_agent_inbox newer
               WHERE newer.conversation_id = q.conversation_id AND newer.id > q.id
                 AND newer.status IN ('pending','processing','sending')
           ))
         " . $conversationFilter . "
         ORDER BY q.status = 'sending' DESC, q.available_at, q.id LIMIT 1"
    );
    $select->execute($conversationId === null ? [] : ['conversation_id' => $conversationId]);
    $job = $select->fetch();
    if (!is_array($job)) {
        return false;
    }
    $lead = crm_find_lead($job['lead_id'], false);
    if ($lead === null || crm_normalize_lead_whatsapp((string) $lead['whatsapp']) !== $job['contact_phone']) {
        crm_agent_finish_jobs($db, $job, 'cancelled');
        return true;
    }
    if ($job['status'] === 'sending' || (int) $job['attempts'] >= 3) {
        crm_agent_retry($job, $lead);
        return true;
    }

    $claim = $db->prepare(
        "UPDATE crm_agent_inbox SET status = 'processing', attempts = attempts + 1,
            available_at = TIMESTAMPADD(MINUTE, 6, UTC_TIMESTAMP())
         WHERE id = :id AND conversation_revision = :revision AND status IN ('pending','processing')
           AND available_at <= UTC_TIMESTAMP()"
    );
    $claim->execute(['id' => $job['id'], 'revision' => $job['conversation_revision']]);
    if ($claim->rowCount() !== 1) {
        return true;
    }
    $job['attempts']++;
    $voice = null;
    $photos = [];
    try {
        $ids = $db->prepare("SELECT message_id FROM crm_agent_inbox WHERE conversation_id = :id
            AND id <= :job AND status IN ('pending','processing') ORDER BY id DESC LIMIT 25");
        $ids->execute(['id' => $job['conversation_id'], 'job' => $job['id']]);
        $history = crm_agent_history($job['contact_phone']);
        $context = crm_agent_context($job, $history, $ids->fetchAll(PDO::FETCH_COLUMN));
        $catalogSettings = crm_read_settings();
        $catalog = crm_agent_demo_catalog($catalogSettings);
        $demo = crm_agent_demo_catalog_url($catalogSettings) !== '';
        $decision = crm_agent_model_decision($settings, $context['input'], false, $catalog, $demo);
        if ($decision['property_photo'] !== '' && crm_whatsapp_is_in_24h_window($lead)) {
            $property = $catalog[$decision['property_photo']];
            $selection = $decision['photo_selection'];
            $sent = [];
            if ($selection === 'galeria') {
                foreach ($history as $entry) {
                    preg_match_all('/^CRM property photo: ([a-f0-9]{64})$/m', (string) $entry['notes'], $matches);
                    $sent += array_fill_keys($matches[1], true);
                }
            }
            $photos = crm_agent_demo_photos($property, $selection, $sent);
            if ($photos === []) {
                $remaining = crm_agent_demo_photo_items($property, $selection, $sent);
                $decision['reply'] = $remaining === []
                    ? 'Não tenho outras fotos desse imóvel para te mandar por aqui.'
                    : 'Não consegui anexar mais fotos agora.';
                $decision['followup_question'] = '';
                $link = trim((string) ($property['anuncio'] ?? ''));
                if ($link !== '') {
                    $decision['reply'] .= "\n\nVocê pode ver o anúncio aqui:\n" . $link;
                }
            }
        }
        if ($photos === [] && $decision['format'] === 'audio' && $decision['reply'] !== '' && crm_whatsapp_is_in_24h_window($lead)) {
            $bytes = crm_agent_audio_request('speech', [
                'model' => 'gpt-4o-mini-tts', 'voice' => 'alloy', 'input' => $decision['reply'], 'response_format' => 'mp3',
            ], false);
            $voice = tempnam(sys_get_temp_dir(), 'crm-agent-voice-');
            if ($voice === false || file_put_contents($voice, $bytes) === false) {
                $voice = is_string($voice) ? $voice : null;
                throw new RuntimeException('Não foi possível preparar a resposta em áudio.');
            }
        }
        crm_agent_dispatch($job, $lead, $decision, $context['basis'], $voice, $photos);
    } catch (Throwable $error) {
        error_log('Agente CRM: falha ao processar a fila #' . (int) $job['id'] . ' (' . get_class($error) . ').');
        crm_agent_retry($job, $lead);
    } finally {
        if ($voice !== null) {
            unlink($voice);
        }
        foreach ($photos as $photo) {
            unlink($photo);
        }
    }

    return true;
}

function crm_agent_process_idle_summary(array $settings): bool
{
    $db = crm_db();
    $state = $db->query('SELECT * FROM crm_agent_conversations
        WHERE summary_due_at <= UTC_TIMESTAMP() AND lead_id IS NOT NULL ORDER BY summary_due_at LIMIT 1')->fetch();
    if (!is_array($state)) {
        return false;
    }
    $update = $db->prepare(
        'UPDATE crm_agent_conversations SET summary = :summary, summary_basis = :basis, summary_at = UTC_TIMESTAMP(), summary_due_at = NULL
         WHERE id = :id AND revision = :revision AND summary_due_at = :due AND last_inbound_at <=> :inbound'
    );
    try {
        $history = crm_agent_history($state['contact_phone']);
        $context = crm_agent_context($state, $history, []);
        $summary = $history === [] ? '' : crm_agent_model_decision($settings, $context['input'], true)['summary'];
        $update->execute([
            'summary' => $summary, 'basis' => json_encode($context['basis'], JSON_THROW_ON_ERROR),
            'id' => $state['id'], 'revision' => $state['revision'], 'due' => $state['summary_due_at'], 'inbound' => $state['last_inbound_at'],
        ]);
    } catch (Throwable $error) {
        $delay = $db->prepare('UPDATE crm_agent_conversations SET summary_due_at = TIMESTAMPADD(MINUTE, 5, UTC_TIMESTAMP()) WHERE id = :id AND summary_due_at = :due');
        $delay->execute(['id' => $state['id'], 'due' => $state['summary_due_at']]);
        error_log('Agente CRM: a atualização do resumo será tentada novamente.');
    }

    return true;
}

/** Webhook invocations only process the conversation that just received a message. */
function crm_agent_run_worker(?int $conversationId = null): void
{
    $db = crm_db();
    if ((int) $db->query("SELECT GET_LOCK(CONCAT('crm_agent_', LEFT(SHA2(DATABASE(), 256), 32)), 0)")->fetchColumn() !== 1) {
        return;
    }

    try {
        $startedAt = time();
        do {
            crm_reset_settings_cache();
            $settings = crm_agent_settings();
            if (!$settings['enabled']) {
                break;
            }
            if ($conversationId !== null) {
                crm_agent_process_inbox($settings, $conversationId);
                return;
            }
            // Both types of work get a turn even when the message queue stays busy.
            $messageProcessed = crm_agent_process_inbox($settings);
            $summaryProcessed = crm_agent_process_idle_summary($settings);
        } while (($messageProcessed || $summaryProcessed) && time() - $startedAt < 45);
    } finally {
        $db->query("SELECT RELEASE_LOCK(CONCAT('crm_agent_', LEFT(SHA2(DATABASE(), 256), 32)))");
    }
}
