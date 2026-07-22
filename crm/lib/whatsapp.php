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
        'crm' => 'CRM',
        default => 'BTZap',
    };
}

function crm_whatsapp_sendable_provider(string $provider): string
{
    $provider = trim($provider);

    return in_array($provider, ['btzap', 'meta_cloud', 'pilot_status'], true) ? $provider : crm_whatsapp_provider();
}

function crm_whatsapp_provider_for_lead(array $lead): string
{
    $source = strtolower(implode(' ', [
        (string) ($lead['utm_source'] ?? ''),
        (string) ($lead['page'] ?? ''),
        (string) ($lead['landing_path'] ?? ''),
        (string) ($lead['notes'] ?? ''),
    ]));

    if (str_contains($source, 'meta_whatsapp') || str_contains($source, 'meta cloud')) {
        return 'meta_cloud';
    }

    if (str_contains($source, 'pilot_status') || str_contains($source, 'pilot status') || str_contains($source, 'pilot-status')) {
        return 'pilot_status';
    }

    if (str_contains($source, 'btzap')) {
        return 'btzap';
    }

    return 'crm';
}

function crm_whatsapp_send_provider_for_lead(array $lead, ?string $preferredProvider = null): string
{
    if ($preferredProvider !== null && in_array($preferredProvider, ['btzap', 'meta_cloud', 'pilot_status'], true)) {
        return $preferredProvider;
    }

    $leadProvider = crm_whatsapp_provider_for_lead($lead);

    if (in_array($leadProvider, ['btzap', 'meta_cloud', 'pilot_status'], true)) {
        return $leadProvider;
    }

    return crm_whatsapp_provider();
}

function crm_whatsapp_configured_send_providers(): array
{
    $providers = [];

    if (crm_meta_whatsapp_is_configured()) {
        $providers['meta_cloud'] = crm_whatsapp_provider_label('meta_cloud');
    }

    if (crm_pilot_status_is_configured()) {
        $providers['pilot_status'] = crm_whatsapp_provider_label('pilot_status');
    }

    if (btzap_is_configured()) {
        $providers['btzap'] = crm_whatsapp_provider_label('btzap');
    }

    return $providers;
}

function crm_whatsapp_send_text_via(string $provider, string $number, string $text, bool $usePresence = true): array
{
    $provider = crm_whatsapp_sendable_provider($provider);

    if ($provider === 'meta_cloud') {
        return meta_whatsapp_send_text($number, $text);
    }

    if ($provider === 'pilot_status') {
        return pilot_status_send_text($number, $text);
    }

    if (!btzap_is_configured()) {
        return ['ok' => false, 'error' => 'BTZap ainda não configurado.'];
    }

    return btzap_send_text(btzap_normalize_phone($number), $text, $usePresence);
}

function crm_whatsapp_send_text(string $number, string $text, bool $usePresence = true): array
{
    return crm_whatsapp_send_text_via(crm_whatsapp_provider(), $number, $text, $usePresence);
}

function crm_whatsapp_send_template_via(string $provider, string $number, string $templateId, string $language = 'pt_BR', array $variables = []): array
{
    $provider = crm_whatsapp_sendable_provider($provider);

    if ($provider === 'meta_cloud') {
        return meta_whatsapp_send_template($number, $templateId, $language, $variables);
    }

    if ($provider === 'pilot_status') {
        return pilot_status_send_template($number, $templateId, $variables);
    }

    return ['ok' => false, 'error' => 'Templates só estão disponíveis para Meta Cloud API ou Pilot Status.'];
}

function crm_whatsapp_send_template(string $number, string $templateId, string $language = 'pt_BR', array $variables = []): array
{
    return crm_whatsapp_send_template_via(crm_whatsapp_provider(), $number, $templateId, $language, $variables);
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
