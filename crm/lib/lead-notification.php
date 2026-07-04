<?php

declare(strict_types=1);

function crm_render_lead_notification(array $lead, string $template = ''): string
{
    $message = $template;

    if ($message === '') {
        $message = "Novo lead recebido:\n\nNome: {{name}}\nWhatsApp: {{whatsapp}}\nEmpresa: {{company}}\nSite/Landing: {{segment}}\nControle dos leads: {{advertises}}\nNecessidade: {{message}}";
    }

    $replacements = [
        '{{name}}' => (string) ($lead['name'] ?? ''),
        '{{whatsapp}}' => (string) ($lead['whatsapp'] ?? ''),
        '{{company}}' => (string) ($lead['company'] ?? ''),
        '{{segment}}' => (string) ($lead['segment'] ?? ''),
        '{{advertises}}' => (string) ($lead['advertises'] ?? ''),
        '{{message}}' => (string) ($lead['message'] ?? ''),
    ];

    return strtr($message, $replacements);
}
