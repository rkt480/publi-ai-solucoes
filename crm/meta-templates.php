<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';

crm_require_login();

$provider = trim((string) ($_GET['provider'] ?? ''));
$query = in_array($provider, ['meta_cloud', 'pilot_status'], true)
    ? '?provider=' . rawurlencode($provider)
    : '';

header('Location: whatsapp-templates.php' . $query, true, 302);
exit;
