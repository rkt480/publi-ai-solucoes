<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/storage.php';

crm_require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    crm_require_valid_csrf();

    $name = trim((string) ($_POST['name'] ?? ''));

    if ($name !== '') {
        crm_create_lead([
            'name' => $name,
            'whatsapp' => $_POST['whatsapp'] ?? '',
            'company' => $_POST['company'] ?? '',
            'segment' => $_POST['segment'] ?? '',
            'advertises' => 'manual',
            'message' => $_POST['message'] ?? '',
            'status' => $_POST['status'] ?? 'novo',
            'tags' => $_POST['tags'] ?? '',
            'page' => 'Cadastro manual no CRM',
        ]);
    }
}

header('Location: index.php');
exit;
