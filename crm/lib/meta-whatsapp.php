<?php

declare(strict_types=1);

function meta_whatsapp_message_text(array $message, bool $appOriginated = false): string
{
    $rawType = strtolower(trim((string) ($message['type'] ?? $message['messageType'] ?? $message['message_type'] ?? '')));
    $type = match ($rawType) {
        'conversation', 'extendedtextmessage', 'textmessage' => 'text',
        'imagemessage' => 'image',
        'videomessage' => 'video',
        'audiomessage' => 'audio',
        'documentmessage' => 'document',
        'stickermessage' => 'sticker',
        default => $rawType,
    };
    $text = '';

    if ($type === 'text') {
        $text = trim((string) (
            $message['text']['body']
            ?? $message['conversation']
            ?? $message['extendedTextMessage']['text']
            ?? $message['message']['text']['body']
            ?? $message['message']['conversation']
            ?? $message['message']['extendedTextMessage']['text']
            ?? ''
        ));
    } elseif (isset($message['button']['text'])) {
        $text = trim((string) $message['button']['text']);
    } elseif (isset($message['interactive']['button_reply']['title'])) {
        $text = trim((string) $message['interactive']['button_reply']['title']);
    } elseif (isset($message['interactive']['list_reply']['title'])) {
        $text = trim((string) $message['interactive']['list_reply']['title']);
    } elseif (isset($message[$rawType]['caption'])) {
        $text = trim((string) $message[$rawType]['caption']);
    } elseif (isset($message[$type]['caption'])) {
        $text = trim((string) $message[$type]['caption']);
    }

    if ($text !== '') {
        return $text;
    }

    if (!$appOriginated) {
        return '';
    }

    return match ($type) {
        'image' => 'Imagem enviada pelo WhatsApp Business App.',
        'audio' => 'Áudio enviado pelo WhatsApp Business App.',
        'video' => 'Vídeo enviado pelo WhatsApp Business App.',
        'document' => 'Documento enviado pelo WhatsApp Business App.',
        'sticker' => 'Sticker enviado pelo WhatsApp Business App.',
        default => '',
    };
}

/**
 * Normalizes the WhatsApp reply context carried by an incoming message.
 * WhatsApp normally sends only the ID of the quoted message, while some
 * providers also include a copy of its text or media type.
 *
 * @return array<string, string>
 */
function meta_whatsapp_normalize_reply_context(mixed $context): array
{
    if (is_string($context)) {
        $decoded = json_decode(trim($context), true);
        $context = is_array($decoded) ? $decoded : null;
    }

    if (!is_array($context)) {
        return [];
    }

    $quotedMessage = [];
    $quotedText = '';

    foreach (['quotedMessage', 'quoted_message', 'quotedMsg', 'quoted_msg', 'quotedMessageInfo', 'quoted_message_info', 'quoted', 'replyToMessage', 'reply_to_message', 'message'] as $key) {
        $candidate = $context[$key] ?? null;

        if (is_string($candidate)) {
            $decoded = json_decode(trim($candidate), true);
            $candidate = is_array($decoded) ? $decoded : $candidate;
        }

        if (is_array($candidate)) {
            $quotedMessage = $candidate;
            break;
        }

        if (is_scalar($candidate) && trim((string) $candidate) !== '') {
            $quotedText = trim((string) $candidate);
            break;
        }
    }

    $id = '';

    foreach (['quotedMessageId', 'quoted_message_id', 'quotedMsgId', 'quoted_msg_id', 'quotedId', 'quoted_id', 'replyToMessageId', 'reply_to_message_id', 'replyToId', 'reply_to_id', 'stanzaId', 'stanza_id', 'stanzaID', 'messageId', 'message_id', 'id'] as $key) {
        if (is_scalar($context[$key] ?? null) && trim((string) $context[$key]) !== '') {
            $id = trim((string) $context[$key]);
            break;
        }
    }

    $correlationId = '';

    foreach (['correlationId', 'correlation_id', 'replyCorrelationId', 'reply_correlation_id'] as $key) {
        if (is_scalar($context[$key] ?? null) && trim((string) $context[$key]) !== '') {
            $correlationId = trim((string) $context[$key]);
            break;
        }
    }

    if ($id === '' && $quotedMessage !== []) {
        foreach (['id', 'messageId', 'message_id', 'stanzaId', 'stanza_id'] as $key) {
            if (is_scalar($quotedMessage[$key] ?? null) && trim((string) $quotedMessage[$key]) !== '') {
                $id = trim((string) $quotedMessage[$key]);
                break;
            }
        }

        if ($id === '' && is_array($quotedMessage['key'] ?? null)) {
            foreach (['id', 'messageId', 'message_id'] as $key) {
                if (is_scalar($quotedMessage['key'][$key] ?? null) && trim((string) $quotedMessage['key'][$key]) !== '') {
                    $id = trim((string) $quotedMessage['key'][$key]);
                    break;
                }
            }
        }
    }

    $type = strtolower(trim((string) (
        $quotedMessage['type']
        ?? $quotedMessage['messageType']
        ?? $quotedMessage['message_type']
        ?? $context['quotedMessageType']
        ?? $context['quoted_message_type']
        ?? $context['type']
        ?? $context['messageType']
        ?? ''
    )));

    $type = match ($type) {
        'conversation', 'extendedtextmessage', 'textmessage' => 'text',
        'imagemessage' => 'image',
        'videomessage' => 'video',
        'audiomessage' => 'audio',
        'documentmessage' => 'document',
        'stickermessage' => 'sticker',
        default => $type,
    };

    if ($type === '' && $quotedMessage !== []) {
        foreach ([
            'image' => ['image', 'imageMessage'],
            'video' => ['video', 'videoMessage'],
            'audio' => ['audio', 'audioMessage'],
            'document' => ['document', 'documentMessage'],
            'sticker' => ['sticker', 'stickerMessage'],
            'text' => ['text', 'conversation'],
        ] as $mediaType => $keys) {
            foreach ($keys as $key) {
                if (array_key_exists($key, $quotedMessage)) {
                    $type = $mediaType;
                    break 2;
                }
            }
        }
    }

    if ($type === '' && $quotedText !== '') {
        $type = 'text';
    }

    $text = $quotedText;

    foreach ($text === '' ? [
        ['text', 'body'],
        ['conversation'],
        ['body'],
        ['caption'],
        ['content', 'text'],
        ['content', 'body'],
    ] : [] as $path) {
        $value = $quotedMessage !== [] ? $quotedMessage : $context;

        foreach ($path as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                $value = null;
                break;
            }

            $value = $value[$segment];
        }

        if (is_scalar($value) && trim((string) $value) !== '') {
            $text = trim((string) $value);
            break;
        }
    }

    if ($text === '' && $quotedMessage !== []) {
        $text = meta_whatsapp_message_text($quotedMessage);
    }

    $quotedContainer = $quotedMessage !== [] ? $quotedMessage : $context;
    $quotedMedia = $type !== '' && is_array($quotedContainer[$type] ?? null)
        ? $quotedContainer[$type]
        : ($type !== '' && is_array($quotedContainer[$type . 'Message'] ?? null) ? $quotedContainer[$type . 'Message'] : []);

    if ($text === '' && $quotedMedia !== []) {
        $text = trim((string) ($quotedMedia['caption'] ?? $quotedMedia['body'] ?? ''));
    }

    $mediaUrl = '';

    foreach (['url', 'link', 'mediaUrl', 'media_url'] as $key) {
        if (is_scalar($quotedContainer[$key] ?? null) && trim((string) $quotedContainer[$key]) !== '') {
            $mediaUrl = trim((string) $quotedContainer[$key]);
            break;
        }
    }

    if ($mediaUrl === '' && $quotedMedia !== []) {
        foreach (['url', 'link', 'mediaUrl', 'media_url'] as $key) {
            if (is_scalar($quotedMedia[$key] ?? null) && trim((string) $quotedMedia[$key]) !== '') {
                $mediaUrl = trim((string) $quotedMedia[$key]);
                break;
            }
        }
    }

    $result = [];

    if ($id !== '') {
        $result['id'] = $id;
    }

    if ($correlationId !== '') {
        $result['correlation_id'] = $correlationId;
    }

    if ($text !== '') {
        $result['text'] = $text;
    }

    if ($type !== '') {
        $result['type'] = $type;
    }

    if ($mediaUrl !== '') {
        $result['url'] = $mediaUrl;
    }

    return $result;
}

function meta_whatsapp_extract_reply_context(array $message): array
{
    $find = static function (mixed $value, int $depth = 0) use (&$find): array {
        if ($depth > 7 || !is_array($value)) {
            return [];
        }

        foreach (['context', 'contextInfo', 'context_info', 'messageContextInfo', 'message_context_info', 'quotedMessage', 'quoted_message', 'quotedMsg', 'quoted_msg', 'quotedMessageInfo', 'quoted_message_info', 'quoted', 'replyTo', 'reply_to', 'replyToMessage', 'reply_to_message'] as $key) {
            $candidate = $value[$key] ?? null;

            if (!is_array($candidate) && !is_string($candidate)) {
                continue;
            }

            $context = meta_whatsapp_normalize_reply_context($candidate);

            if ($context !== []) {
                return $context;
            }
        }

        foreach (['quotedMessageId', 'quoted_message_id', 'quotedMsgId', 'quoted_msg_id', 'quotedId', 'quoted_id', 'replyToMessageId', 'reply_to_message_id', 'replyToId', 'reply_to_id', 'stanzaId', 'stanza_id', 'stanzaID'] as $key) {
            if (is_scalar($value[$key] ?? null) && trim((string) $value[$key]) !== '') {
                $context = meta_whatsapp_normalize_reply_context($value);

                if ($context !== []) {
                    return $context;
                }
            }
        }

        foreach ($value as $child) {
            if (!is_array($child)) {
                continue;
            }

            $context = $find($child, $depth + 1);

            if ($context !== []) {
                return $context;
            }
        }

        return [];
    };

    $context = $find($message);

    $findCorrelationId = static function (mixed $value, int $depth = 0) use (&$findCorrelationId): string {
        if ($depth > 7 || !is_array($value)) {
            return '';
        }

        foreach (['correlationId', 'correlation_id', 'replyCorrelationId', 'reply_correlation_id'] as $key) {
            if (is_scalar($value[$key] ?? null) && trim((string) $value[$key]) !== '') {
                return trim((string) $value[$key]);
            }
        }

        foreach ($value as $child) {
            if (!is_array($child)) {
                continue;
            }

            $correlationId = $findCorrelationId($child, $depth + 1);

            if ($correlationId !== '') {
                return $correlationId;
            }
        }

        return '';
    };

    $correlationId = $findCorrelationId($message);

    if ($correlationId !== '') {
        $context['correlation_id'] = $correlationId;
    }

    return $context;
}

/**
 * Extracts the messages mirrored by WhatsApp Coexistence when the business
 * sends them from the WhatsApp Business App. These arrive in a different
 * webhook field from customer messages, with `from` set to the business
 * number and `to` set to the customer number.
 *
 * @return list<array<string, mixed>>
 */
