<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/agent.php';

crm_require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
crm_require_valid_csrf();
if (crm_current_user_is_agency()) {
    http_response_code(403);
    exit;
}

$lead = crm_find_lead((string) ($_POST['lead_id'] ?? ''));
$action = (string) ($_POST['action'] ?? '');
if ($lead === null || crm_normalize_lead_whatsapp((string) $lead['whatsapp']) === '' || !in_array($action, ['pause', 'resume', 'claim'], true)) {
    http_response_code(404);
    exit;
}

if ($action === 'claim') {
    $userId = crm_validate_assignable_user_id((int) ($_POST['seller_id'] ?? 0));
    if (!crm_current_user_can_manage_sales() || $userId === null) {
        http_response_code(403);
        exit;
    }
    $db = crm_db();
    $db->beginTransaction();
    try {
        $state = crm_agent_lock_conversation($db, crm_normalize_lead_whatsapp((string) $lead['whatsapp']));
        $row = $db->prepare('SELECT assigned_user_id FROM leads WHERE id = :id FOR UPDATE');
        $row->execute(['id' => $lead['id']]);
        $assignee = $row->fetchColumn();
        if ($state['mode'] !== 'handoff' || $state['lead_id'] !== $lead['id'] || $assignee === false || (int) $assignee > 0) {
            $db->rollBack();
            http_response_code(409);
            exit('A conversa já foi assumida ou saiu da fila.');
        }
        crm_assign_lead_to_user($lead['id'], $userId, 'agent_handoff_claim', 'Atendimento assumido pela fila da equipe.');
        $mark = $db->prepare("UPDATE crm_agent_conversations SET mode = 'paused', revision = revision + 1 WHERE id = :id");
        $mark->execute(['id' => $state['id']]);
        $db->commit();
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
} elseif ($action !== 'resume' || crm_agent_settings()['enabled']) {
    crm_agent_control($lead, $action);
}

header('Location: whatsapp.php?lead=' . rawurlencode($lead['id']));
