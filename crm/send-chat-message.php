<?php

declare(strict_types=1);

require_once __DIR__ . '/lib/auth.php';
require_once __DIR__ . '/lib/storage.php';
require_once __DIR__ . '/lib/whatsapp.php';
require_once __DIR__ . '/lib/agent.php';
require_once __DIR__ . '/lib/whatsapp-templates.php';

crm_require_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: whatsapp.php');
    exit;
}

crm_require_valid_csrf();

$leadId = trim((string) ($_POST['lead_id'] ?? ''));
$message = trim((string) ($_POST['message'] ?? ''));
$replyToMessageId = trim((string) ($_POST['reply_to_message_id'] ?? ''));
$providerFilter = trim((string) ($_POST['provider_filter'] ?? 'all'));
$currentUser = crm_current_user();
$senderName = crm_user_label($currentUser);

if ($senderName === 'Sem vendedor') {
    $senderName = 'Usuário do CRM';
}

if (!in_array($providerFilter, ['all', 'btzap', 'meta_cloud', 'pilot_status'], true)) {
    $providerFilter = 'all';
}

$redirect = 'whatsapp.php?provider=' . rawurlencode($providerFilter);

if ($leadId !== '') {
    $redirect .= '&lead=' . rawurlencode($leadId);
}

$media = $_FILES['media'] ?? null;
$hasMedia = is_array($media) && (int) ($media['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

if ($message === '' && !$hasMedia) {
    header('Location: ' . $redirect . '&send_error=' . rawurlencode('Digite uma mensagem ou selecione uma imagem, áudio, vídeo ou documento.'));
    exit;
}

$lead = crm_find_lead($leadId);

if ($lead === null) {
    header('Location: whatsapp.php?send_error=' . rawurlencode('Contato não encontrado.'));
    exit;
}

if ($replyToMessageId !== '') {
    $replyIdIsValid = crm_lead_has_whatsapp_message_id($lead, $replyToMessageId);
    if (!$replyIdIsValid) {
        header('Location: ' . $redirect . '&send_error=' . rawurlencode('Não foi possível responder à mensagem selecionada. Selecione uma mensagem válida da conversa.'));
        exit;
    }
}

if (!crm_whatsapp_is_in_24h_window($lead)) {
    header('Location: ' . $redirect . '&send_error=' . rawurlencode('A janela de 24 horas está encerrada. Envie um template aprovado pela Meta.'));
    exit;
}

$number = crm_normalize_lead_whatsapp((string) ($lead['whatsapp'] ?? ''));

if ($number === '') {
    header('Location: ' . $redirect . '&send_error=' . rawurlencode('Este contato não tem WhatsApp válido.'));
    exit;
}

$messageWithSender = '*' . $senderName . ', disse:*' . ($message !== '' ? "\n" . $message : '');
$providerLabel = crm_whatsapp_provider_label();
$mediaType = '';
$mimeType = '';
$mediaPath = '';
$fileName = '';

if ($hasMedia) {
    $uploadError = (int) ($media['error'] ?? UPLOAD_ERR_NO_FILE);

    if (in_array($uploadError, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
        header('Location: ' . $redirect . '&send_error=' . rawurlencode('A Hostinger recusou o arquivo por exceder o limite de upload do servidor. Aumente upload_max_filesize e post_max_size para permitir vídeos maiores como documento.'));
        exit;
    }

    if ($uploadError !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($media['tmp_name'] ?? ''))) {
        header('Location: ' . $redirect . '&send_error=' . rawurlencode('Não foi possível ler o arquivo selecionado.'));
        exit;
    }

    $fileSize = (int) ($media['size'] ?? 0);

    if ($fileSize < 1) {
        header('Location: ' . $redirect . '&send_error=' . rawurlencode('O arquivo deve ter entre 1 byte e 16 MB.'));
        exit;
    }

    $fileInfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = $fileInfo !== false ? (string) finfo_file($fileInfo, (string) $media['tmp_name']) : '';

    if ($fileInfo !== false) {
        finfo_close($fileInfo);
    }

    $fileName = preg_replace('/[^A-Za-z0-9._-]+/', '_', basename((string) ($media['name'] ?? ''))) ?? '';
    $fileName = trim($fileName, '._-') ?: 'documento';
    $imageTypes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    $audioTypes = ['audio/aac', 'audio/amr', 'audio/m4a', 'audio/x-m4a', 'audio/mp4', 'audio/mpeg', 'audio/ogg', 'audio/opus', 'audio/webm', 'audio/wav', 'audio/x-wav'];
    // Keep the native video message path limited to formats supported by the
    // WhatsApp provider. Other video containers are still accepted, but are
    // sent as documents so the file is not silently discarded downstream.
    $videoTypes = ['video/mp4', 'video/3gpp', 'video/quicktime'];
    $videoDocumentExtensions = [
        '3g2',
        'avi',
        'flv',
        'm2ts',
        'mkv',
        'mpe',
        'mpeg',
        'mpg',
        'mts',
        'ogv',
        'ts',
        'vob',
        'webm',
        'wmv',
    ];
    $audioMimeByExtension = [
        'aac' => 'audio/aac',
        'amr' => 'audio/amr',
        'm4a' => 'audio/mp4',
        'mp3' => 'audio/mpeg',
        'ogg' => 'audio/ogg',
        'opus' => 'audio/opus',
        'wav' => 'audio/wav',
        'webm' => 'audio/webm',
    ];
    $videoMimeByExtension = [
        'mp4' => 'video/mp4',
        'm4v' => 'video/mp4',
        '3gp' => 'video/3gpp',
        '3g2' => 'video/3gpp',
        'mov' => 'video/quicktime',
        'webm' => 'video/webm',
        'avi' => 'video/x-msvideo',
        'flv' => 'video/x-flv',
        'm2ts' => 'video/mp2t',
        'mkv' => 'video/x-matroska',
        'mpe' => 'video/mpeg',
        'mpeg' => 'video/mpeg',
        'mpg' => 'video/mpeg',
        'mts' => 'video/mp2t',
        'ogv' => 'video/ogg',
        'ts' => 'video/mp2t',
        'vob' => 'video/mpeg',
        'wmv' => 'video/x-ms-wmv',
    ];
    $documentTypes = [
        'application/pdf',
        'application/msword',
        'application/rtf',
        'application/vnd.ms-excel',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'application/vnd.oasis.opendocument.text',
        'application/vnd.oasis.opendocument.spreadsheet',
        'text/csv',
        'text/plain',
    ];

    // Browser recordings sometimes arrive as application/octet-stream or
    // video/mp4 despite their File object being correctly marked as audio.
    // Accept this only for a known audio extension and a matching upload MIME.
    $uploadMimeType = strtolower(trim(explode(';', (string) ($media['type'] ?? ''))[0]));
    $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
    $isBrowserAudioUpload = str_starts_with($uploadMimeType, 'audio/')
        || ($uploadMimeType === 'video/webm' && str_starts_with(strtolower(pathinfo($fileName, PATHINFO_FILENAME)), 'audio-whatsapp'));
    $isBrowserVideoUpload = str_starts_with($uploadMimeType, 'video/');

    if (!in_array($mimeType, $audioTypes, true) && $isBrowserAudioUpload && isset($audioMimeByExtension[$extension])) {
        $mimeType = $audioMimeByExtension[$extension];
    }

    if (
        !in_array($mimeType, $videoTypes, true)
        && isset($videoMimeByExtension[$extension])
        && ($isBrowserVideoUpload || in_array($extension, $videoDocumentExtensions, true))
    ) {
        $mimeType = $videoMimeByExtension[$extension];
    }

    $isVideoDocument = in_array($extension, $videoDocumentExtensions, true);

    if (in_array($mimeType, $imageTypes, true)) {
        $mediaType = 'image';
    } elseif (in_array($mimeType, $audioTypes, true)) {
        $mediaType = 'audio';
    } elseif (in_array($mimeType, $videoTypes, true) && !$isVideoDocument) {
        $mediaType = 'video';
    } elseif ($isVideoDocument || str_starts_with($mimeType, 'video/')) {
        $mediaType = 'document';
    } elseif (in_array($mimeType, $documentTypes, true)) {
        $mediaType = 'document';
    } else {
        header('Location: ' . $redirect . '&send_error=' . rawurlencode('Envie uma imagem, áudio, vídeo MP4/3GP/MOV ou documento compatível. O Pilot Status converte vídeos MOV para MP4 automaticamente.'));
        exit;
    }

    $isVideoFile = $mediaType === 'video'
        || $isVideoDocument
        || str_starts_with($mimeType, 'video/');
    $maxFileSize = $isVideoFile ? 16 * 1024 * 1024 : 100 * 1024 * 1024;

    if ($fileSize > $maxFileSize) {
        $limitLabel = $isVideoFile ? '16 MB' : '100 MB';
        $message = $isVideoFile
            ? 'O vídeo excede o limite de 16 MB do WhatsApp. Reduza a duração ou a qualidade do vídeo e tente novamente.'
            : 'O arquivo excede o limite de ' . $limitLabel . '.';
        header('Location: ' . $redirect . '&send_error=' . rawurlencode($message));
        exit;
    }

    $mediaPath = (string) $media['tmp_name'];
}

crm_agent_control($lead, 'pause');
$result = $hasMedia
    ? crm_whatsapp_send_media($number, $mediaPath, $mimeType, $mediaType, $messageWithSender, $fileName, $replyToMessageId)
    : crm_whatsapp_send_text($number, $messageWithSender, $replyToMessageId);

if (($result['ok'] ?? false) === true) {
    crm_agent_control($lead, 'human_sent');
    $sentMessageIds = crm_whatsapp_response_message_ids($result);
    $sentCorrelationIds = crm_whatsapp_response_correlation_ids($result);
    $replyIdentifiers = array_values(array_unique(array_merge($sentMessageIds, $sentCorrelationIds)));
    $sentMessageId = $sentMessageIds[0] ?? '';
    $pilotStatusMessageId = crm_whatsapp_provider() === 'pilot_status' ? $sentMessageId : '';
    $pilotStatusQueued = crm_whatsapp_provider() === 'pilot_status';
    $storedMedia = $hasMedia
        ? pilot_status_store_crm_media_file($mediaPath, $mimeType, $fileName)
        : [];
    $mediaForHistory = ($storedMedia['ok'] ?? false) === true
        ? [
            'url' => (string) ($storedMedia['url'] ?? ''),
            'type' => $mediaType,
            'mime_type' => (string) ($storedMedia['mime_type'] ?? $mimeType),
            'filename' => (string) ($storedMedia['filename'] ?? $fileName),
            'caption' => $message,
        ]
        : null;

    if ($hasMedia && $mediaForHistory === null) {
        error_log('Não foi possível preservar a mídia enviada no histórico do CRM: ' . (string) ($storedMedia['error'] ?? 'erro desconhecido.'));
    }

    if (is_array($mediaForHistory)) {
        if ($sentMessageId !== '') {
            $mediaForHistory['crm_message_id'] = $sentMessageId;
        }

        if (count($replyIdentifiers) > 1 || ($sentMessageId === '' && $replyIdentifiers !== [])) {
            $mediaForHistory['crm_message_id_aliases'] = $replyIdentifiers;
        }
    }

    $sentDescription = !$hasMedia
        ? $messageWithSender
        : ($mediaForHistory !== null
            ? '[crm_media]' . json_encode($mediaForHistory, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                . ($message !== '' ? "\n" . $message : '')
            : ucfirst($mediaType) . ($mediaType === 'audio' ? ' enviada' : ' enviada com legenda') . ":\n" . $messageWithSender);
    $sentDescription .= $pilotStatusQueued
        ? "\nStatus inicial: aceito pela Pilot Status; aguardando confirmação de entrega."
        : "\nStatus: aceito pela API.";

    if ($pilotStatusMessageId !== '') {
        $sentDescription .= "\nPilot Status ID: " . $pilotStatusMessageId;
    }

    if ($sentMessageId !== '') {
        $sentDescription .= "\nCRM message ID: " . $sentMessageId;
    }
    if (count($replyIdentifiers) > 1 || ($sentMessageId === '' && $replyIdentifiers !== [])) {
        $sentDescription .= "\nCRM message aliases: " . json_encode($replyIdentifiers, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
    if ($replyToMessageId !== '') {
        $sentDescription .= crm_whatsapp_reply_context_note(['id' => $replyToMessageId]);
    }
    crm_append_lead_note(
        $leadId,
        ($hasMedia ? 'Mídia enviada via ' : 'Mensagem enviada via ') . $providerLabel . ' em ' . date('d/m/Y H:i:s') . ":\n" . $sentDescription
    );
    crm_update_whatsapp_status($leadId, $pilotStatusQueued ? 'aguardando' : 'enviado');

    if ((string) ($lead['first_contact_at'] ?? '') === '') {
        crm_record_lead_timeline_event(
            $leadId,
            'first_contact',
            'Atendimento iniciado',
            'Primeiro contato enviado pelo WhatsApp.'
        );
    }

    crm_record_lead_timeline_event(
        $leadId,
        $hasMedia ? 'whatsapp_media_sent' : 'whatsapp_message_sent',
        $hasMedia ? 'Mídia enviada pelo WhatsApp' : 'Mensagem enviada pelo WhatsApp',
        'Envio realizado via ' . $providerLabel . '.'
    );
    header('Location: ' . $redirect . '&sent=1');
    exit;
}

$error = 'Falha ao enviar via ' . $providerLabel . ': ' . (string) ($result['error'] ?? 'Erro desconhecido.');
crm_append_lead_note(
    $leadId,
    'Falha ao enviar via ' . $providerLabel . ' em ' . date('d/m/Y H:i:s') . ":\n" . $error
);
crm_record_lead_timeline_event(
    $leadId,
    'whatsapp_message_failed',
    'Falha ao enviar mensagem pelo WhatsApp',
    'Tentativa via ' . $providerLabel . '. ' . $error
);

header('Location: ' . $redirect . '&send_error=' . rawurlencode($error));
exit;
