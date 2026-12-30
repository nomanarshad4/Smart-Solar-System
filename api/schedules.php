<?php
// api to save, turn on/off, or delete smart rules

declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

require_method(['GET', 'POST']);

$dbErr = null;
$pdo   = try_get_db_connection($dbErr);
if (!$pdo instanceof PDO) {
    json_response([
        'ok'         => false,
        'error_code' => 'DB_UNREACHABLE',
        'error'      => 'Unable to connect to MySQL database.',
        'setup_hint' => 'Start MySQL in XAMPP and import the updated sql/schema.sql.',
        'rules'      => [],
    ], 503);
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    $presetId = clamp_int($_GET['preset_id'] ?? 1, 1, 1000000, 1);

    try {
        $stmt = $pdo->prepare(
            'SELECT id, preset_id, name, rule_type, trigger_condition,
                    threshold_value, start_hour, end_hour, is_enabled, created_at
             FROM automation_rules
             WHERE preset_id = :preset_id
             ORDER BY id ASC'
        );
        $stmt->execute([':preset_id' => $presetId]);

        $rules = [];
        foreach ($stmt->fetchAll() as $row) {
            $rules[] = [
                'id'                => (int) $row['id'],
                'preset_id'         => (int) $row['preset_id'],
                'name'              => (string) $row['name'],
                'rule_type'         => (string) $row['rule_type'],
                'trigger_condition' => (string) $row['trigger_condition'],
                'threshold_value'   => $row['threshold_value'] !== null ? round((float) $row['threshold_value'], 2) : null,
                'start_hour'        => $row['start_hour'] !== null ? (int) $row['start_hour'] : null,
                'end_hour'          => $row['end_hour'] !== null ? (int) $row['end_hour'] : null,
                'is_enabled'        => ((int) $row['is_enabled']) === 1,
                'created_at'        => (string) $row['created_at'],
            ];
        }

        json_response([
            'ok'        => true,
            'preset_id' => $presetId,
            'count'     => count($rules),
            'rules'     => $rules,
        ], 200);
    } catch (PDOException $e) {
        if ((string) $e->getCode() === '42S02') {
            json_response([
                'ok'         => false,
                'error_code' => 'SCHEMA_OUTDATED',
                'error'      => 'The automation_rules table has not been created yet.',
                'setup_hint' => 'Re-import sql/schema.sql in phpMyAdmin to create the automation_rules and users tables.',
                'rules'      => [],
            ], 503);
        }
        handle_db_exception($e, 'schedules_list');
    }
}

$payload = read_json_body(32768);
require_csrf_token($payload);

$action = validate_enum($payload['action'] ?? 'create', ['create', 'toggle', 'delete'], 'create');

try {
    if ($action === 'create') {
        $presetId  = clamp_int($payload['preset_id'] ?? 1, 1, 1000000, 1);
        $name      = sanitize_string($payload['name'] ?? '', 160, '');
        $ruleType  = validate_enum(
            $payload['rule_type'] ?? 'custom_schedule',
            ['peak_pause', 'battery_reserve', 'solar_alert', 'custom_schedule'],
            'custom_schedule'
        );
        $trigger   = sanitize_string($payload['trigger_condition'] ?? '', 180, '');
        $threshold = isset($payload['threshold_value']) && $payload['threshold_value'] !== ''
            ? clamp_float($payload['threshold_value'], 0.0, 1000.0, 0.0)
            : null;
        $startHour = isset($payload['start_hour']) && $payload['start_hour'] !== ''
            ? clamp_int($payload['start_hour'], 0, 23, 18)
            : null;
        $endHour   = isset($payload['end_hour']) && $payload['end_hour'] !== ''
            ? clamp_int($payload['end_hour'], 0, 23, 22)
            : null;
        $isEnabled = validate_bool($payload['is_enabled'] ?? true, true) ? 1 : 0;

        if ($name === '') {
            json_response(['ok' => false, 'error' => 'Please enter a clear rule description.'], 400);
        }

        if ($trigger === '') {
            $trigger = match ($ruleType) {
                'peak_pause'      => sprintf('During Peak Hours (%02d:00 - %02d:00)', $startHour ?? 18, $endHour ?? 22),
                'battery_reserve' => sprintf('When Home Battery drops to %.0f%%', $threshold ?? 20),
                'solar_alert'     => sprintf('When Solar Panels drop below %.2f kW', $threshold ?? 1.5),
                default           => ($startHour !== null && $endHour !== null)
                    ? sprintf('Daily schedule (%02d:00 - %02d:00)', $startHour, $endHour)
                    : 'Runs automatically when conditions match',
            };
        }

        $stmt = $pdo->prepare(
            'INSERT INTO automation_rules
                (preset_id, name, rule_type, trigger_condition, threshold_value, start_hour, end_hour, is_enabled)
             VALUES
                (:preset_id, :name, :rule_type, :trigger_condition, :threshold_value, :start_hour, :end_hour, :is_enabled)'
        );
        $stmt->execute([
            ':preset_id'         => $presetId,
            ':name'              => $name,
            ':rule_type'         => $ruleType,
            ':trigger_condition' => $trigger,
            ':threshold_value'   => $threshold,
            ':start_hour'        => $startHour,
            ':end_hour'          => $endHour,
            ':is_enabled'        => $isEnabled,
        ]);

        if ($ruleType === 'battery_reserve' && $isEnabled === 1 && $threshold !== null) {
            $safeFloor = clamp_int($threshold, 5, 80, 20);
            $sync = $pdo->prepare('UPDATE site_presets SET min_reserve_soc = :floor WHERE id = :pid');
            $sync->execute([':floor' => $safeFloor, ':pid' => $presetId]);
        }

        json_response([
            'ok'      => true,
            'action'  => 'create',
            'id'      => (int) $pdo->lastInsertId(),
            'message' => 'Smart rule saved.',
        ], 201);
    }

    if ($action === 'toggle') {
        $id        = clamp_int($payload['id'] ?? 0, 1, 100000000, 0);
        $isEnabled = validate_bool($payload['is_enabled'] ?? false, false) ? 1 : 0;

        if ($id < 1) {
            json_response(['ok' => false, 'error' => 'Valid rule ID is required.'], 400);
        }

        $stmt = $pdo->prepare('UPDATE automation_rules SET is_enabled = :enabled WHERE id = :id');
        $stmt->execute([':enabled' => $isEnabled, ':id' => $id]);

        json_response([
            'ok'         => true,
            'action'     => 'toggle',
            'id'         => $id,
            'is_enabled' => $isEnabled === 1,
        ], 200);
    }

    if ($action === 'delete') {
        $id = clamp_int($payload['id'] ?? 0, 1, 100000000, 0);
        if ($id < 1) {
            json_response(['ok' => false, 'error' => 'Valid rule ID is required.'], 400);
        }

        $stmt = $pdo->prepare('DELETE FROM automation_rules WHERE id = :id');
        $stmt->execute([':id' => $id]);

        json_response([
            'ok'      => true,
            'action'  => 'delete',
            'id'      => $id,
            'message' => 'Rule deleted.',
        ], 200);
    }
} catch (PDOException $e) {
    handle_db_exception($e, 'schedules_' . $action);
}
