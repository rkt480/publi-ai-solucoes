<?php

declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

// Em produção, prefira as variáveis PUBLI_AI_* do ambiente para não manter
// senhas, hashes ou tokens diretamente no arquivo de configuração.

return [
    'admin_user' => 'admin',
    'admin_password_hash' => 'cole-aqui-o-hash-gerado-com-password_hash',
    'test_users' => [
        // 'meta_reviewer' => 'hash-gerado-com-password_hash',
    ],
    'app_url' => '',
    'company_name' => 'Publi AI Soluções',
    'auto_migrate' => false,
    // Required to encrypt secrets saved from the CRM settings screen.
    'settings_encryption_key' => '',
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'database' => 'publi_ai_crm',
        'user' => 'root',
        'password' => '',
        'charset' => 'utf8mb4',
    ],
    'meta_whatsapp' => [
        'access_token' => '',
        'verify_token' => '',
        'app_secret' => '',
    ],
    'btzap' => [
        'enabled' => false,
        'base_url' => 'https://server.btzap.com.br',
        'token' => 'COLE_SEU_TOKEN_AQUI',
        'incoming_webhook_secret' => 'COLE_UM_SEGREDO_FORTE_AQUI',
        'typing_presence' => true,
        'typing_delay' => 30000,
        'delay' => 1200,
        'internal_notification_number' => '55DDDNUMERO',
        'public_whatsapp_number' => '55DDDNUMERO',
        'internal_notification_message' => "Novo lead recebido:\n\nData/Hora: {{created_at_br}}\nNome: {{name}}\nWhatsApp: {{whatsapp}}\nEmpresa: {{company}}\nSite/Landing: {{segment}}\nControle dos leads: {{advertises}}\nNecessidade: {{message}}",
        'lead_message' => "Olá, {{name}}! Recebemos seu cadastro para demonstração da estrutura de landing page com CRM.\n\nEm breve vamos entrar em contato.",
    ],
    'pilot_status' => [
        'base_url' => 'https://pilotstatus.com.br/v1',
        'api_key' => '',
        'webhook_secret' => '',
        'internal_notification_message' => '',
    ],
];
