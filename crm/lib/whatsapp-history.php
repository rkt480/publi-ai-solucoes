<?php

declare(strict_types=1);

function crm_whatsapp_history_blocks(string $notes): array
{
    $recordStart = '(?:Resposta automática fora do horário enviada via|Observação do CRM em|'
        . 'Mensagem recebida pelo provedor anterior|Mensagem recebida pela Meta Cloud API|'
        . 'Mensagem recebida pela Pilot Status|Mídia recebida pela Pilot Status|'
        . 'Mídia enviada (?:via|pelo)|Mensagem enviada (?:via|pelo)|Template .+ enviado via|'
        . 'Falha ao enviar via|Falha no envio|Pilot Status evento:|WhatsApp confirmou|CRM initial message ID:|'
        . 'Agendamento criado no Google Agenda|Follow-up cancelado automaticamente|Lead redistribuído automaticamente)';
    $blocks = [];

    // Linhas em branco no corpo de uma mensagem fazem parte da conversa.
    // Observações antigas sem cabeçalho continuam usando a separação original.
    foreach (preg_split('/(?=^' . $recordStart . ')/mu', trim($notes)) ?: [] as $group) {
        $group = trim($group);
        if ($group === '') {
            continue;
        }

        if (preg_match('/^' . $recordStart . '/u', $group) === 1) {
            $blocks[] = $group;
            continue;
        }

        foreach (preg_split('/(?:\R){2,}/u', $group) ?: [] as $note) {
            if (trim($note) !== '') {
                $blocks[] = trim($note);
            }
        }
    }

    return $blocks;
}
