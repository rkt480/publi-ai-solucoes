<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/lib/agent-worker.php';

$db = crm_db();
if ((int) $db->query("SELECT GET_LOCK(CONCAT('crm_agent_', LEFT(SHA2(DATABASE(), 256), 32)), 0)")->fetchColumn() !== 1) {
    exit;
}

try {
    $startedAt = time();
    do {
        crm_reset_settings_cache();
        $settings = crm_agent_settings();
        if (!$settings['enabled']) {
            break;
        }
        // Both types of work get a turn even when the message queue stays busy.
        $messageProcessed = crm_agent_process_inbox($settings);
        $summaryProcessed = crm_agent_process_idle_summary($settings);
    } while (($messageProcessed || $summaryProcessed) && time() - $startedAt < 45);
} finally {
    $db->query("SELECT RELEASE_LOCK(CONCAT('crm_agent_', LEFT(SHA2(DATABASE(), 256), 32)))");
}
