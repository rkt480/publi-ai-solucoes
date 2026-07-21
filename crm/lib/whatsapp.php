<?php

declare(strict_types=1);

require_once __DIR__ . '/btzap.php';
require_once __DIR__ . '/meta-whatsapp.php';
require_once __DIR__ . '/pilot-status.php';
require_once __DIR__ . '/settings.php';

function crm_whatsapp_provider_label(?string $provider = null): string
{
    $provider = $provider ?? crm_whatsapp_provider();

    return match ($provider) {
        'meta_cloud' => 'Meta Cloud API',
        'pilot_status' => 'Pilot Status',
        default => 'BTZap',
    };
}

function crm_whatsapp_send_text(string $number, string $text, bool $usePresence = true): array
{
    if (crm_whatsapp_provider() === 'meta_cloud') {
        return meta_whatsapp_send_text($number, $text);
    }

    if (crm_whatsapp_provider() === 'pilot_status') {
        return pilot_status_send_text($number, $text);
    }

    if (!btzap_is_configured()) {
        return ['ok' => false, 'error' => 'BTZap ainda não configurado.'];
    }

    return btzap_send_text(btzap_normalize_phone($number), $text, $usePresence);
}

function crm_whatsapp_send_template(string $number, string $templateId, string $language = 'pt_BR', array $variables = []): array
{
    if (crm_whatsapp_provider() === 'meta_cloud') {
        return meta_whatsapp_send_template($number, $templateId, $language, $variables);
    }

    if (crm_whatsapp_provider() === 'pilot_status') {
        return pilot_status_send_template($number, $templateId, $variables);
    }

    return ['ok' => false, 'error' => 'Templates só estão disponíveis para Meta Cloud API ou Pilot Status.'];
}

function crm_whatsapp_send_lead_notification(array $lead): array
{
    if (crm_whatsapp_provider() === 'meta_cloud') {
        return meta_whatsapp_send_lead_notification($lead);
    }

    if (crm_whatsapp_provider() === 'pilot_status') {
        return pilot_status_send_lead_notification($lead);
    }

    return btzap_send_lead_notification($lead);
}

function crm_whatsapp_send_followup(array $queueItem): array
{
    if (crm_whatsapp_provider() === 'meta_cloud') {
        return meta_whatsapp_send_followup($queueItem);
    }

    if (crm_whatsapp_provider() === 'pilot_status') {
        return pilot_status_send_followup($queueItem);
    }

    return btzap_send_followup($queueItem);
}
