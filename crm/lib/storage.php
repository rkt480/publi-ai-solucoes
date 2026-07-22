<?php

declare(strict_types=1);

function crm_db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $config = require dirname(__DIR__) . '/config.php';
    $db = $config['db'];
    $dsn = sprintf(
        'mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $db['host'],
        $db['port'],
        $db['database'],
        $db['charset']
    );

    $pdo = new PDO($dsn, (string) $db['user'], (string) $db['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    crm_ensure_crm_schema($pdo);

    return $pdo;
}

function crm_table_exists(PDO $pdo, string $table): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.TABLES
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table_name'
    );
    $stmt->execute(['table_name' => $table]);

    return (int) $stmt->fetchColumn() > 0;
}

function crm_column_exists(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = :table_name
          AND COLUMN_NAME = :column_name'
    );
    $stmt->execute([
        'table_name' => $table,
        'column_name' => $column,
    ]);

    return (int) $stmt->fetchColumn() > 0;
}

function crm_column_character_length(PDO $pdo, string $table, string $column): int
{
    $stmt = $pdo->prepare(
        'SELECT COALESCE(CHARACTER_MAXIMUM_LENGTH, 0)
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table_name AND COLUMN_NAME = :column_name
         LIMIT 1'
    );
    $stmt->execute(['table_name' => $table, 'column_name' => $column]);
    return (int) $stmt->fetchColumn();
}

function crm_ensure_crm_schema(PDO $pdo): void
{
    static $checked = false;

    if ($checked) {
        return;
    }

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS kanban_columns (
            status VARCHAR(80) PRIMARY KEY,
            label VARCHAR(120) NOT NULL,
            position INT NOT NULL DEFAULT 0,
            is_system TINYINT(1) NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS lead_forms (
            id VARCHAR(32) PRIMARY KEY,
            slug VARCHAR(100) NOT NULL UNIQUE,
            name VARCHAR(160) NOT NULL,
            draft_config LONGTEXT NOT NULL,
            published_config LONGTEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT "draft",
            published_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );

    crm_seed_default_kanban_columns($pdo);

    if (crm_table_exists($pdo, 'leads')) {
        crm_ensure_lead_columns($pdo);
        crm_ensure_flexible_lead_status($pdo);
    }

    $checked = true;
}

function crm_ensure_lead_columns(PDO $pdo): void
{
    $columns = [
        'utm_source' => 'VARCHAR(120) NULL AFTER page',
        'utm_medium' => 'VARCHAR(120) NULL AFTER utm_source',
        'utm_campaign' => 'VARCHAR(180) NULL AFTER utm_medium',
        'utm_content' => 'VARCHAR(180) NULL AFTER utm_campaign',
        'utm_term' => 'VARCHAR(180) NULL AFTER utm_content',
        'referrer' => 'TEXT NULL AFTER utm_term',
        'landing_path' => 'TEXT NULL AFTER referrer',
        'tags' => 'TEXT NULL AFTER notes',
        'kanban_position' => 'INT NOT NULL DEFAULT 0 AFTER status',
        'form_id' => 'VARCHAR(32) NULL AFTER landing_path',
        'form_answers' => 'LONGTEXT NULL AFTER form_id',
        'lead_score' => 'INT NULL AFTER form_answers',
        'lead_temperature' => 'VARCHAR(20) NULL AFTER lead_score',
        'score_reasons' => 'TEXT NULL AFTER lead_temperature',
    ];

    foreach ($columns as $column => $definition) {
        if (!crm_column_exists($pdo, 'leads', $column)) {
            $pdo->exec(sprintf('ALTER TABLE leads ADD COLUMN %s %s', $column, $definition));
        }
    }

    foreach (['segment', 'advertises'] as $column) {
        if (crm_column_character_length($pdo, 'leads', $column) < 180) {
            $pdo->exec(sprintf('ALTER TABLE leads MODIFY COLUMN %s VARCHAR(180) NULL', $column));
        }
    }
}

function crm_ensure_flexible_lead_status(PDO $pdo): void
{
    $stmt = $pdo->prepare(
        'SELECT DATA_TYPE
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = "leads"
          AND COLUMN_NAME = "status"
        LIMIT 1'
    );
    $stmt->execute();

    if ((string) $stmt->fetchColumn() !== 'varchar') {
        $pdo->exec('ALTER TABLE leads MODIFY COLUMN status VARCHAR(80) NOT NULL DEFAULT "novo"');
    }
}

function crm_default_kanban_columns(): array
{
    return [
        ['status' => 'novo', 'label' => 'Novo', 'position' => 10],
        ['status' => 'contatado', 'label' => 'Contatado', 'position' => 20],
        ['status' => 'followup', 'label' => 'Follow-up', 'position' => 30],
        ['status' => 'proposta', 'label' => 'Proposta enviada', 'position' => 40],
        ['status' => 'fechado', 'label' => 'Fechado', 'position' => 50],
        ['status' => 'perdido', 'label' => 'Perdido', 'position' => 60],
    ];
}

function crm_seed_default_kanban_columns(PDO $pdo): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO kanban_columns (status, label, position, is_system, active, created_at, updated_at)
        VALUES (:status, :label, :position, 1, 1, :created_at, :updated_at)
        ON DUPLICATE KEY UPDATE
            label = IF(label = "", VALUES(label), label),
            position = IF(position = 0, VALUES(position), position),
            active = 1,
            updated_at = VALUES(updated_at)'
    );

    foreach (crm_default_kanban_columns() as $column) {
        $stmt->execute([
            'status' => $column['status'],
            'label' => $column['label'],
            'position' => $column['position'],
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
    }
}

function crm_read_kanban_columns(bool $onlyActive = true): array
{
    $sql = 'SELECT * FROM kanban_columns';

    if ($onlyActive) {
        $sql .= ' WHERE active = 1';
    }

    $sql .= ' ORDER BY position ASC, created_at ASC';

    return crm_db()->query($sql)->fetchAll();
}

function crm_kanban_status_exists(string $status): bool
{
    $stmt = crm_db()->prepare('SELECT COUNT(*) FROM kanban_columns WHERE status = :status AND active = 1');
    $stmt->execute(['status' => $status]);

    return (int) $stmt->fetchColumn() > 0;
}

function crm_slugify_status(string $label): string
{
    $label = trim($label);
    $ascii = function_exists('iconv') ? (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $label) : $label;
    $slug = strtolower((string) preg_replace('/[^a-zA-Z0-9]+/', '-', $ascii));
    $slug = trim($slug, '-');

    return $slug !== '' ? substr($slug, 0, 56) : 'coluna';
}

function crm_create_kanban_column(string $label): ?string
{
    $label = trim($label);

    if ($label === '') {
        return null;
    }

    $baseStatus = crm_slugify_status($label);
    $status = $baseStatus;
    $suffix = 2;

    $exists = crm_db()->prepare('SELECT COUNT(*) FROM kanban_columns WHERE status = :status');

    while (true) {
        $exists->execute(['status' => $status]);

        if ((int) $exists->fetchColumn() === 0) {
            break;
        }

        $status = substr($baseStatus, 0, 52) . '-' . $suffix;
        $suffix++;
    }

    $position = (int) crm_db()->query('SELECT COALESCE(MAX(position), 0) + 10 FROM kanban_columns')->fetchColumn();
    $stmt = crm_db()->prepare(
        'INSERT INTO kanban_columns (status, label, position, is_system, active, created_at, updated_at)
        VALUES (:status, :label, :position, 0, 1, :created_at, :updated_at)'
    );
    $stmt->execute([
        'status' => $status,
        'label' => $label,
        'position' => $position,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);

    return $status;
}

function crm_update_kanban_columns(array $columns, array $removeStatuses = []): void
{
    $db = crm_db();
    $update = $db->prepare(
        'UPDATE kanban_columns
        SET label = :label,
            position = :position,
            updated_at = :updated_at
        WHERE status = :status'
    );
    $position = 10;

    foreach ($columns as $column) {
        $status = trim((string) ($column['status'] ?? ''));
        $label = trim((string) ($column['label'] ?? ''));

        if ($status === '' || $label === '') {
            continue;
        }

        $update->execute([
            'status' => $status,
            'label' => $label,
            'position' => $position,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        $position += 10;
    }

    foreach ($removeStatuses as $status) {
        crm_archive_kanban_column((string) $status);
    }
}

function crm_archive_kanban_column(string $status): bool
{
    $status = trim($status);

    if ($status === '' || $status === 'novo') {
        return false;
    }

    $stmt = crm_db()->prepare('SELECT is_system FROM kanban_columns WHERE status = :status LIMIT 1');
    $stmt->execute(['status' => $status]);
    $column = $stmt->fetch();

    if (!is_array($column) || (int) ($column['is_system'] ?? 0) === 1) {
        return false;
    }

    $moveLeads = crm_db()->prepare('UPDATE leads SET status = "novo", updated_at = :updated_at WHERE status = :status');
    $moveLeads->execute([
        'status' => $status,
        'updated_at' => date('Y-m-d H:i:s'),
    ]);

    $archive = crm_db()->prepare('UPDATE kanban_columns SET active = 0, updated_at = :updated_at WHERE status = :status');
    $archive->execute([
        'status' => $status,
        'updated_at' => date('Y-m-d H:i:s'),
    ]);

    return $archive->rowCount() > 0;
}

function crm_decode_lead_tags(array $lead): array
{
    $raw = trim((string) ($lead['tags'] ?? ''));

    if ($raw === '') {
        return [];
    }

    $decoded = json_decode($raw, true);

    if (is_array($decoded)) {
        return array_values(array_filter(array_map('strval', $decoded), static fn(string $tag): bool => trim($tag) !== ''));
    }

    return crm_parse_tags($raw);
}

function crm_parse_tags(string $tags): array
{
    $parts = preg_split('/[,;\n]+/', $tags) ?: [];
    $normalized = [];

    foreach ($parts as $part) {
        $tag = trim((string) $part);

        if ($tag === '') {
            continue;
        }

        $key = function_exists('mb_strtolower') ? mb_strtolower($tag, 'UTF-8') : strtolower($tag);
        $normalized[$key] = substr($tag, 0, 40);
    }

    return array_values($normalized);
}

function crm_encode_tags(string $tags): string
{
    return json_encode(crm_parse_tags($tags), JSON_UNESCAPED_UNICODE) ?: '[]';
}

function crm_read_available_tags(array $leads): array
{
    $tags = [];

    foreach ($leads as $lead) {
        foreach (crm_decode_lead_tags($lead) as $tag) {
            $key = function_exists('mb_strtolower') ? mb_strtolower($tag, 'UTF-8') : strtolower($tag);
            $tags[$key] = $tag;
        }
    }

    natcasesort($tags);

    return array_values($tags);
}

function crm_read_leads(): array
{
    $stmt = crm_db()->query('SELECT * FROM leads ORDER BY status ASC, kanban_position ASC, created_at DESC');
    return $stmt->fetchAll();
}

function crm_normalize_lead_whatsapp(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?? '';

    if ($digits === '') {
        return '';
    }

    if (str_starts_with($digits, '55')) {
        return $digits;
    }

    return '55' . $digits;
}

function crm_whatsapp_number_variants(string $phone): array
{
    $normalized = crm_normalize_lead_whatsapp($phone);

    if ($normalized === '') {
        return [];
    }

    $variants = [$normalized => true];

    if (preg_match('/^55([1-9]{2})9([9][0-9]{7})$/', $normalized, $match) === 1) {
        $variants['55' . $match[1] . $match[2]] = true;
    }

    if (preg_match('/^55([1-9]{2})([9][0-9]{7})$/', $normalized, $match) === 1) {
        $variants['55' . $match[1] . '9' . $match[2]] = true;
    }

    return array_keys($variants);
}

function crm_whatsapp_numbers_match(string $left, string $right): bool
{
    $leftVariants = crm_whatsapp_number_variants($left);
    $rightVariants = crm_whatsapp_number_variants($right);

    if ($leftVariants === [] || $rightVariants === []) {
        return false;
    }

    return array_intersect($leftVariants, $rightVariants) !== [];
}

function crm_find_lead_by_whatsapp(string $whatsapp): ?array
{
    $variants = crm_whatsapp_number_variants($whatsapp);

    if ($variants === []) {
        return null;
    }

    $stmt = crm_db()->query('SELECT * FROM leads ORDER BY created_at DESC');

    foreach ($stmt->fetchAll() as $lead) {
        if (array_intersect(crm_whatsapp_number_variants((string) ($lead['whatsapp'] ?? '')), $variants) !== []) {
            return $lead;
        }
    }

    return null;
}

function crm_create_lead(array $payload): array
{
    $lead = [
        'id' => bin2hex(random_bytes(8)),
        'name' => trim((string) ($payload['name'] ?? '')),
        'whatsapp' => crm_normalize_lead_whatsapp((string) ($payload['whatsapp'] ?? '')),
        'company' => trim((string) ($payload['company'] ?? '')),
        'segment' => trim((string) ($payload['segment'] ?? '')),
        'advertises' => trim((string) ($payload['advertises'] ?? '')),
        'message' => trim((string) ($payload['message'] ?? '')),
        'page' => trim((string) ($payload['page'] ?? '')),
        'utm_source' => trim((string) ($payload['utm_source'] ?? '')),
        'utm_medium' => trim((string) ($payload['utm_medium'] ?? '')),
        'utm_campaign' => trim((string) ($payload['utm_campaign'] ?? '')),
        'utm_content' => trim((string) ($payload['utm_content'] ?? '')),
        'utm_term' => trim((string) ($payload['utm_term'] ?? '')),
        'referrer' => trim((string) ($payload['referrer'] ?? '')),
        'landing_path' => trim((string) ($payload['landing_path'] ?? '')),
        'form_id' => trim((string) ($payload['form_id'] ?? '')) ?: null,
        'form_answers' => json_encode($payload['form_answers'] ?? [], JSON_UNESCAPED_UNICODE) ?: '[]',
        'lead_score' => isset($payload['lead_score']) ? max(0, min(100, (int) $payload['lead_score'])) : null,
        'lead_temperature' => trim((string) ($payload['lead_temperature'] ?? '')) ?: null,
        'score_reasons' => json_encode($payload['score_reasons'] ?? [], JSON_UNESCAPED_UNICODE) ?: '[]',
        'status' => crm_kanban_status_exists(trim((string) ($payload['status'] ?? '')))
            ? trim((string) ($payload['status'] ?? ''))
            : 'novo',
        'notes' => '',
        'tags' => crm_encode_tags((string) ($payload['tags'] ?? '')),
        'whatsapp_status' => 'pendente',
        'whatsapp_sent_at' => null,
        'whatsapp_error' => null,
        'followup_flow_id' => null,
        'followup_started_at' => null,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ];

    $stmt = crm_db()->prepare(
        'INSERT INTO leads
        (id, name, whatsapp, company, segment, advertises, message, page, utm_source, utm_medium, utm_campaign, utm_content, utm_term, referrer, landing_path, form_id, form_answers, lead_score, lead_temperature, score_reasons, status, notes, tags, whatsapp_status, whatsapp_sent_at, whatsapp_error, followup_flow_id, followup_started_at, created_at, updated_at)
        VALUES
        (:id, :name, :whatsapp, :company, :segment, :advertises, :message, :page, :utm_source, :utm_medium, :utm_campaign, :utm_content, :utm_term, :referrer, :landing_path, :form_id, :form_answers, :lead_score, :lead_temperature, :score_reasons, :status, :notes, :tags, :whatsapp_status, :whatsapp_sent_at, :whatsapp_error, :followup_flow_id, :followup_started_at, :created_at, :updated_at)'
    );
    $stmt->execute($lead);

    return $lead;
}

function crm_create_lead_once(array $payload): array
{
    $existingLead = crm_find_lead_by_whatsapp((string) ($payload['whatsapp'] ?? ''));

    if ($existingLead !== null) {
        return [
            'lead' => $existingLead,
            'created' => false,
        ];
    }

    return [
        'lead' => crm_create_lead($payload),
        'created' => true,
    ];
}

function crm_append_lead_note(string $id, string $note): bool
{
    $note = trim($note);

    if ($note === '') {
        return false;
    }

    $lead = crm_find_lead($id);

    if ($lead === null) {
        return false;
    }

    $existingNotes = trim((string) ($lead['notes'] ?? ''));
    $notes = $existingNotes === '' ? $note : $existingNotes . "\n\n" . $note;

    $stmt = crm_db()->prepare(
        'UPDATE leads SET notes = :notes, updated_at = :updated_at WHERE id = :id'
    );
    $stmt->execute([
        'id' => $id,
        'notes' => $notes,
        'updated_at' => date('Y-m-d H:i:s'),
    ]);

    return $stmt->rowCount() > 0;
}

function crm_update_lead(string $id, array $updates): bool
{
    $status = trim((string) ($updates['status'] ?? 'novo'));

    if (!crm_kanban_status_exists($status)) {
        $status = 'novo';
    }

    $fields = [
        'status = :status',
        'updated_at = :updated_at',
    ];
    $params = [
        'id' => $id,
        'status' => $status,
        'updated_at' => date('Y-m-d H:i:s'),
    ];

    if (array_key_exists('notes', $updates)) {
        $fields[] = 'notes = :notes';
        $params['notes'] = trim((string) ($updates['notes'] ?? ''));
    }

    if (array_key_exists('name', $updates)) {
        $name = trim((string) ($updates['name'] ?? ''));

        if ($name !== '') {
            $fields[] = 'name = :name';
            $params['name'] = $name;
        }
    }

    if (array_key_exists('whatsapp', $updates)) {
        $fields[] = 'whatsapp = :whatsapp';
        $params['whatsapp'] = crm_normalize_lead_whatsapp((string) ($updates['whatsapp'] ?? ''));
    }

    if (array_key_exists('tags', $updates)) {
        $fields[] = 'tags = :tags';
        $params['tags'] = crm_encode_tags((string) ($updates['tags'] ?? ''));
    }

    $stmt = crm_db()->prepare('UPDATE leads SET ' . implode(', ', $fields) . ' WHERE id = :id');
    $stmt->execute($params);

    return $stmt->rowCount() > 0;
}

function crm_move_lead(string $id, string $status, array $orders): bool
{
    if (!crm_kanban_status_exists($status)) {
        return false;
    }

    $pdo = crm_db();
    $pdo->beginTransaction();

    try {
        $find = $pdo->prepare('SELECT id FROM leads WHERE id = :id FOR UPDATE');
        $find->execute(['id' => $id]);

        if ($find->fetchColumn() === false) {
            $pdo->rollBack();
            return false;
        }

        $updateLead = $pdo->prepare(
            'UPDATE leads SET status = :status, updated_at = :updated_at WHERE id = :id'
        );
        $updateLead->execute([
            'id' => $id,
            'status' => $status,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $updatePosition = $pdo->prepare(
            'UPDATE leads
            SET kanban_position = :position
            WHERE id = :id AND status = :status'
        );

        foreach ($orders as $orderStatus => $leadIds) {
            $orderStatus = trim((string) $orderStatus);

            if (!is_array($leadIds) || !crm_kanban_status_exists($orderStatus)) {
                continue;
            }

            $position = 10;

            foreach (array_unique(array_map('strval', $leadIds)) as $orderedLeadId) {
                $updatePosition->execute([
                    'id' => trim($orderedLeadId),
                    'status' => $orderStatus,
                    'position' => $position,
                ]);
                $position += 10;
            }
        }

        $pdo->commit();
        return true;
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $error;
    }
}

function crm_read_followup_flows(bool $onlyActive = false): array
{
    $sql = 'SELECT * FROM followup_flows';

    if ($onlyActive) {
        $sql .= ' WHERE active = 1';
    }

    $sql .= ' ORDER BY created_at DESC';

    return crm_db()->query($sql)->fetchAll();
}

function crm_find_followup_flow(int $id): ?array
{
    $stmt = crm_db()->prepare('SELECT * FROM followup_flows WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $flow = $stmt->fetch();

    return is_array($flow) ? $flow : null;
}

function crm_read_followup_steps(int $flowId): array
{
    $stmt = crm_db()->prepare('SELECT * FROM followup_steps WHERE flow_id = :flow_id ORDER BY step_order ASC');
    $stmt->execute(['flow_id' => $flowId]);

    return $stmt->fetchAll();
}

function crm_create_followup_flow(string $name, string $description, array $steps): int
{
    $db = crm_db();
    $db->beginTransaction();

    try {
        $stmt = $db->prepare(
            'INSERT INTO followup_flows (name, description, active, created_at, updated_at)
            VALUES (:name, :description, 1, :created_at, :updated_at)'
        );
        $stmt->execute([
            'name' => $name,
            'description' => $description,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $flowId = (int) $db->lastInsertId();
        crm_replace_followup_steps($flowId, $steps);
        $db->commit();

        return $flowId;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function crm_update_followup_flow(int $id, string $name, string $description, array $steps): bool
{
    $db = crm_db();
    $db->beginTransaction();

    try {
        $stmt = $db->prepare(
            'UPDATE followup_flows
            SET name = :name, description = :description, updated_at = :updated_at
            WHERE id = :id'
        );
        $stmt->execute([
            'id' => $id,
            'name' => $name,
            'description' => $description,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        crm_replace_followup_steps($id, $steps);
        crm_reschedule_followup_flow($id);
        $db->commit();

        return true;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function crm_replace_followup_steps(int $flowId, array $steps): void
{
    $db = crm_db();
    $delete = $db->prepare('DELETE FROM followup_steps WHERE flow_id = :flow_id');
    $delete->execute(['flow_id' => $flowId]);

    $insert = $db->prepare(
        'INSERT INTO followup_steps (flow_id, step_order, delay_minutes, message, created_at)
        VALUES (:flow_id, :step_order, :delay_minutes, :message, :created_at)'
    );

    $order = 1;

    foreach ($steps as $step) {
        $message = trim((string) ($step['message'] ?? ''));

        if ($message === '') {
            continue;
        }

        $insert->execute([
            'flow_id' => $flowId,
            'step_order' => $order,
            'delay_minutes' => max(0, (int) ($step['delay_minutes'] ?? 0)),
            'message' => $message,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
        $order++;
    }
}

function crm_reschedule_followup_flow(int $flowId): void
{
    $db = crm_db();
    $leads = $db->prepare(
        'SELECT id FROM leads WHERE status = "followup" AND followup_flow_id = :flow_id'
    );
    $leads->execute(['flow_id' => $flowId]);
    $activeLeads = $leads->fetchAll();

    if (count($activeLeads) === 0) {
        return;
    }

    $steps = crm_read_followup_steps($flowId);
    $insert = $db->prepare(
        'INSERT INTO followup_queue (lead_id, flow_id, step_id, step_order, scheduled_at, status, created_at)
        VALUES (:lead_id, :flow_id, :step_id, :step_order, :scheduled_at, "pendente", :created_at)'
    );
    $alreadyHandled = $db->prepare(
        'SELECT COUNT(*) FROM followup_queue
        WHERE lead_id = :lead_id
          AND flow_id = :flow_id
          AND step_order = :step_order
          AND status IN ("pendente", "enviado")'
    );
    $alreadySent = $db->prepare(
        'SELECT COUNT(*) FROM followup_step_history
        WHERE lead_id = :lead_id
          AND flow_id = :flow_id
          AND step_order = :step_order
          AND status = "enviado"'
    );

    foreach ($activeLeads as $lead) {
        $elapsedMinutes = 0;

        foreach ($steps as $step) {
            $elapsedMinutes += max(0, (int) $step['delay_minutes']);

            $alreadySent->execute([
                'lead_id' => $lead['id'],
                'flow_id' => $flowId,
                'step_order' => $step['step_order'],
            ]);

            if ((int) $alreadySent->fetchColumn() > 0) {
                continue;
            }

            $alreadyHandled->execute([
                'lead_id' => $lead['id'],
                'flow_id' => $flowId,
                'step_order' => $step['step_order'],
            ]);

            if ((int) $alreadyHandled->fetchColumn() > 0) {
                continue;
            }

            $insert->execute([
                'lead_id' => $lead['id'],
                'flow_id' => $flowId,
                'step_id' => $step['id'],
                'step_order' => $step['step_order'],
                'scheduled_at' => date('Y-m-d H:i:s', time() + ($elapsedMinutes * 60)),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }
    }
}

function crm_delete_followup_flow(int $id): bool
{
    $stmt = crm_db()->prepare('DELETE FROM followup_flows WHERE id = :id');
    $stmt->execute(['id' => $id]);

    return $stmt->rowCount() > 0;
}

function crm_assign_followup_flow(string $leadId, int $flowId): bool
{
    $flow = crm_find_followup_flow($flowId);

    if ($flow === null) {
        return false;
    }

    $db = crm_db();
    $db->beginTransaction();

    try {
        $update = $db->prepare(
            'UPDATE leads
            SET status = "followup",
                followup_flow_id = :flow_id,
                followup_started_at = :started_at,
                updated_at = :updated_at
            WHERE id = :id'
        );
        $update->execute([
            'id' => $leadId,
            'flow_id' => $flowId,
            'started_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $clear = $db->prepare('DELETE FROM followup_queue WHERE lead_id = :lead_id AND status = "pendente"');
        $clear->execute(['lead_id' => $leadId]);

        $steps = crm_read_followup_steps($flowId);
        $insert = $db->prepare(
            'INSERT INTO followup_queue (lead_id, flow_id, step_id, step_order, scheduled_at, status, created_at)
            VALUES (:lead_id, :flow_id, :step_id, :step_order, :scheduled_at, "pendente", :created_at)'
        );

        $elapsedMinutes = 0;

        foreach ($steps as $step) {
            $elapsedMinutes += max(0, (int) $step['delay_minutes']);
            $scheduledAt = date('Y-m-d H:i:s', time() + ($elapsedMinutes * 60));

            $insert->execute([
                'lead_id' => $leadId,
                'flow_id' => $flowId,
                'step_id' => $step['id'],
                'step_order' => $step['step_order'],
                'scheduled_at' => $scheduledAt,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        $db->commit();
        return $update->rowCount() > 0;
    } catch (Throwable $error) {
        $db->rollBack();
        throw $error;
    }
}

function crm_read_due_followups(int $limit = 20): array
{
    $stmt = crm_db()->prepare(
        'SELECT q.*, s.message, l.name, l.whatsapp, l.company, l.segment
        FROM followup_queue q
        JOIN followup_steps s ON s.id = q.step_id
        JOIN leads l ON l.id = q.lead_id
        WHERE q.status = "pendente"
          AND q.scheduled_at <= :now_due
          AND NOT EXISTS (
            SELECT 1
            FROM followup_queue q2
            WHERE q2.lead_id = q.lead_id
              AND q2.flow_id = q.flow_id
              AND q2.status = "pendente"
              AND q2.scheduled_at <= :now_previous
              AND q2.step_order < q.step_order
          )
          AND NOT EXISTS (
            SELECT 1
            FROM followup_step_history h
            WHERE h.lead_id = q.lead_id
              AND h.flow_id = q.flow_id
              AND h.status = "enviado"
              AND h.sent_at >= :recent_sent_at
          )
        ORDER BY q.scheduled_at ASC
        LIMIT ' . max(1, $limit)
    );
    $now = time();
    $stmt->execute([
        'now_due' => date('Y-m-d H:i:s', $now),
        'now_previous' => date('Y-m-d H:i:s', $now),
        'recent_sent_at' => date('Y-m-d H:i:s', $now - 55),
    ]);

    return $stmt->fetchAll();
}

function crm_update_followup_queue_item(int $id, string $status, ?string $error = null): bool
{
    $itemStmt = crm_db()->prepare('SELECT * FROM followup_queue WHERE id = :id LIMIT 1');
    $itemStmt->execute(['id' => $id]);
    $item = $itemStmt->fetch();

    $stmt = crm_db()->prepare(
        'UPDATE followup_queue
        SET status = :status,
            sent_at = :sent_at,
            error = :error
        WHERE id = :id'
    );
    $stmt->execute([
        'id' => $id,
        'status' => $status,
        'sent_at' => $status === 'enviado' ? date('Y-m-d H:i:s') : null,
        'error' => $error,
    ]);

    if (is_array($item) && in_array($status, ['enviado', 'falhou'], true)) {
        crm_record_followup_step_history($item, $status, $error);
    }

    return $stmt->rowCount() > 0;
}

function crm_record_followup_step_history(array $queueItem, string $status, ?string $error = null): void
{
    $stmt = crm_db()->prepare(
        'INSERT INTO followup_step_history
        (lead_id, flow_id, step_order, status, sent_at, error, created_at, updated_at)
        VALUES
        (:lead_id, :flow_id, :step_order, :status, :sent_at, :error, :created_at, :updated_at)
        ON DUPLICATE KEY UPDATE
            status = VALUES(status),
            sent_at = VALUES(sent_at),
            error = VALUES(error),
            updated_at = VALUES(updated_at)'
    );
    $stmt->execute([
        'lead_id' => $queueItem['lead_id'],
        'flow_id' => $queueItem['flow_id'],
        'step_order' => $queueItem['step_order'],
        'status' => $status,
        'sent_at' => $status === 'enviado' ? date('Y-m-d H:i:s') : null,
        'error' => $error,
        'created_at' => date('Y-m-d H:i:s'),
        'updated_at' => date('Y-m-d H:i:s'),
    ]);
}

function crm_delete_lead(string $id): bool
{
    $stmt = crm_db()->prepare('DELETE FROM leads WHERE id = :id');
    $stmt->execute(['id' => $id]);

    return $stmt->rowCount() > 0;
}

function crm_find_lead(string $id): ?array
{
    $stmt = crm_db()->prepare('SELECT * FROM leads WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $lead = $stmt->fetch();

    return is_array($lead) ? $lead : null;
}

function crm_update_whatsapp_status(string $id, string $status, ?string $error = null): bool
{
    $stmt = crm_db()->prepare(
        'UPDATE leads
        SET whatsapp_status = :status,
            whatsapp_sent_at = :sent_at,
            whatsapp_error = :error,
            updated_at = :updated_at
        WHERE id = :id'
    );
    $stmt->execute([
        'id' => $id,
        'status' => $status,
        'sent_at' => in_array($status, ['enviado', 'notifica_enviada'], true) ? date('Y-m-d H:i:s') : null,
        'error' => $error,
        'updated_at' => date('Y-m-d H:i:s'),
    ]);

    return $stmt->rowCount() > 0;
}
