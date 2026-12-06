<?php

declare(strict_types=1);

http_response_code(410);
header('Content-Type: application/json; charset=utf-8');

echo json_encode(['ok' => false, 'error' => 'O WhatsApp deste CRM usa o Pilot Status.'], JSON_UNESCAPED_UNICODE);
