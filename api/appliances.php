<?php
// api to add, update, or delete appliances in mysql

declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

require_method(['GET', 'POST', 'PUT', 'DELETE']);

function friendly_priority_label(int $tier): string
{
    return match ($tier) {
        1 => 'Must Stay On',
        2 => 'Important',
        default => 'Can Pause',
    };
}

function appliances_has_room_column(PDO $pdo): bool
{
    static $hasRoom = null;
    if ($hasRoom !== null) {
        return $hasRoom;
    }
    try {
        $stmt = $pdo->query("SHOW COLUMNS FROM appliances LIKE 'room'");
        $hasRoom = ($stmt !== false && $stmt->fetch() !== false);
    } catch (PDOException) {
        $hasRoom = false;
    }
    return $hasRoom;
}

$dbErr = null;
$pdo   = try_get_db_connection($dbErr);
if (!$pdo instanceof PDO) {
    json_response([
        'ok'         => false,
        'error_code' => 'DB_UNREACHABLE',
        'error'      => 'Unable to connect to MySQL database.',
        'setup_hint' => 'Start MySQL in XAMPP and import sql/schema.sql.',
    ], 503);
}

$method  = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$hasRoom = appliances_has_room_column($pdo);

if ($method === 'GET') {
    $presetId = clamp_int($_GET['preset_id'] ?? 1, 1, 1000000, 1);

    try {
        $roomCol = $hasRoom ? 'room' : 'category AS room';
        $stmt = $pdo->prepare(
            "SELECT id, preset_id, name, {$roomCol}, category, wattage_w,
                    priority_tier, is_deferrable, default_on, notes
             FROM appliances
             WHERE preset_id = :preset_id
             ORDER BY priority_tier ASC, id ASC"
        );
        $stmt->execute([':preset_id' => $presetId]);

        $items = [];
        foreach ($stmt->fetchAll() as $row) {
            $tier  = (int) $row['priority_tier'];
            $watts = (int) $row['wattage_w'];
            $defOn = ((int) $row['default_on']) === 1;

            $items[] = [
                'id'            => (int) $row['id'],
                'preset_id'     => (int) $row['preset_id'],
                'name'          => (string) $row['name'],
                'room'          => (string) ($row['room'] ?: 'General'),
                'category'      => (string) ($row['category'] ?: 'General'),
                'wattage_w'     => $watts,
                'watts'         => $watts,
                'priority_tier' => $tier,
                'tier_label'    => friendly_priority_label($tier),
                'is_deferrable' => ((int) $row['is_deferrable']) === 1,
                'default_on'    => $defOn,
                'user_enabled'  => $defOn,
                'notes'         => (string) ($row['notes'] ?? ''),
            ];
        }

        json_response([
            'ok'         => true,
            'preset_id'  => $presetId,
            'count'      => count($items),
            'appliances' => $items,
        ], 200);
    } catch (PDOException $e) {
        handle_db_exception($e, 'appliances_list');
    }
}

$payload = read_json_body(32768);
require_csrf_token($payload);

$defaultAction = match ($method) {
    'PUT'    => 'update',
    'DELETE' => 'delete',
    default  => 'create',
};

$action = validate_enum(
    $payload['action'] ?? $defaultAction,
    ['create', 'update', 'delete', 'toggle'],
    $defaultAction
);

try {
    if ($action === 'create') {
        $presetId     = clamp_int($payload['preset_id'] ?? 1, 1, 1000000, 1);
        $name         = sanitize_string($payload['name'] ?? '', 120, '');
        $room         = sanitize_string($payload['room'] ?? 'Living Room', 60, 'General');
        $category     = sanitize_string($payload['category'] ?? $room, 60, 'General');
        $wattageW     = clamp_int($payload['wattage_w'] ?? ($payload['watts'] ?? 0), 1, 100000, 0);
        $priorityTier = clamp_int($payload['priority_tier'] ?? 3, 1, 3, 3);
        $isDeferrable = $priorityTier === 3 ? 1 : (validate_bool($payload['is_deferrable'] ?? false, false) ? 1 : 0);
        $defaultOn    = validate_bool($payload['default_on'] ?? true, true) ? 1 : 0;
        $notes        = sanitize_string($payload['notes'] ?? '', 255, '');

        if ($name === '') {
            json_response(['ok' => false, 'error' => 'Please enter an appliance name.'], 400);
        }
        if ($wattageW < 1) {
            json_response(['ok' => false, 'error' => 'Wattage must be at least 1 W.'], 400);
        }

        $check = $pdo->prepare('SELECT id FROM site_presets WHERE id = :id LIMIT 1');
        $check->execute([':id' => $presetId]);
        if ($check->fetchColumn() === false) {
            json_response(['ok' => false, 'error' => 'Selected site preset does not exist.'], 404);
        }

        if ($hasRoom) {
            $stmt = $pdo->prepare(
                'INSERT INTO appliances
                    (preset_id, name, room, category, wattage_w, priority_tier, is_deferrable, default_on, notes)
                 VALUES
                    (:preset_id, :name, :room, :category, :wattage_w, :priority_tier, :is_deferrable, :default_on, :notes)'
            );
            $stmt->execute([
                ':preset_id'     => $presetId,
                ':name'          => $name,
                ':room'          => $room,
                ':category'      => $category,
                ':wattage_w'     => $wattageW,
                ':priority_tier' => $priorityTier,
                ':is_deferrable' => $isDeferrable,
                ':default_on'    => $defaultOn,
                ':notes'         => $notes !== '' ? $notes : null,
            ]);
        } else {
            $stmt = $pdo->prepare(
                'INSERT INTO appliances
                    (preset_id, name, category, wattage_w, priority_tier, is_deferrable, default_on, notes)
                 VALUES
                    (:preset_id, :name, :category, :wattage_w, :priority_tier, :is_deferrable, :default_on, :notes)'
            );
            $stmt->execute([
                ':preset_id'     => $presetId,
                ':name'          => $name,
                ':category'      => $room,
                ':wattage_w'     => $wattageW,
                ':priority_tier' => $priorityTier,
                ':is_deferrable' => $isDeferrable,
                ':default_on'    => $defaultOn,
                ':notes'         => $notes !== '' ? $notes : null,
            ]);
        }

        $newId = (int) $pdo->lastInsertId();
        json_response([
            'ok'        => true,
            'action'    => 'create',
            'message'   => sprintf('Added "%s" (%d W).', $name, $wattageW),
            'appliance' => [
                'id'            => $newId,
                'preset_id'     => $presetId,
                'name'          => $name,
                'room'          => $room,
                'category'      => $category,
                'wattage_w'     => $wattageW,
                'watts'         => $wattageW,
                'priority_tier' => $priorityTier,
                'tier_label'    => friendly_priority_label($priorityTier),
                'is_deferrable' => $isDeferrable === 1,
                'default_on'    => $defaultOn === 1,
                'user_enabled'  => $defaultOn === 1,
                'notes'         => $notes,
            ],
        ], 201);
    }

    if ($action === 'update') {
        $id           = clamp_int($payload['id'] ?? 0, 1, 100000000, 0);
        $name         = sanitize_string($payload['name'] ?? '', 120, '');
        $room         = sanitize_string($payload['room'] ?? 'General', 60, 'General');
        $wattageW     = clamp_int($payload['wattage_w'] ?? ($payload['watts'] ?? 0), 1, 100000, 0);
        $priorityTier = clamp_int($payload['priority_tier'] ?? 3, 1, 3, 3);
        $defaultOn    = validate_bool($payload['default_on'] ?? true, true) ? 1 : 0;
        $notes        = sanitize_string($payload['notes'] ?? '', 255, '');

        if ($id < 1 || $name === '' || $wattageW < 1) {
            json_response(['ok' => false, 'error' => 'Valid appliance ID, name, and wattage are required.'], 400);
        }

        if ($hasRoom) {
            $stmt = $pdo->prepare(
                'UPDATE appliances
                 SET name = :name, room = :room, wattage_w = :wattage_w,
                     priority_tier = :priority_tier, default_on = :default_on, notes = :notes
                 WHERE id = :id'
            );
            $stmt->execute([
                ':id'            => $id,
                ':name'          => $name,
                ':room'          => $room,
                ':wattage_w'     => $wattageW,
                ':priority_tier' => $priorityTier,
                ':default_on'    => $defaultOn,
                ':notes'         => $notes !== '' ? $notes : null,
            ]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE appliances
                 SET name = :name, category = :room, wattage_w = :wattage_w,
                     priority_tier = :priority_tier, default_on = :default_on, notes = :notes
                 WHERE id = :id'
            );
            $stmt->execute([
                ':id'            => $id,
                ':name'          => $name,
                ':room'          => $room,
                ':wattage_w'     => $wattageW,
                ':priority_tier' => $priorityTier,
                ':default_on'    => $defaultOn,
                ':notes'         => $notes !== '' ? $notes : null,
            ]);
        }

        json_response([
            'ok'      => true,
            'action'  => 'update',
            'id'      => $id,
            'message' => sprintf('Updated "%s".', $name),
        ], 200);
    }

    if ($action === 'toggle') {
        $id        = clamp_int($payload['id'] ?? 0, 1, 100000000, 0);
        $defaultOn = validate_bool($payload['default_on'] ?? ($payload['user_enabled'] ?? false), false) ? 1 : 0;

        if ($id < 1) {
            json_response(['ok' => false, 'error' => 'Valid appliance ID is required.'], 400);
        }

        $stmt = $pdo->prepare('UPDATE appliances SET default_on = :default_on WHERE id = :id');
        $stmt->execute([':default_on' => $defaultOn, ':id' => $id]);

        json_response([
            'ok'         => true,
            'action'     => 'toggle',
            'id'         => $id,
            'default_on' => $defaultOn === 1,
        ], 200);
    }

    if ($action === 'delete') {
        $id = clamp_int($payload['id'] ?? ($_GET['id'] ?? 0), 1, 100000000, 0);
        if ($id < 1) {
            json_response(['ok' => false, 'error' => 'Valid appliance ID is required.'], 400);
        }

        $stmt = $pdo->prepare('DELETE FROM appliances WHERE id = :id');
        $stmt->execute([':id' => $id]);

        if ($stmt->rowCount() === 0) {
            json_response(['ok' => false, 'error' => 'Appliance not found.'], 404);
        }

        json_response([
            'ok'      => true,
            'action'  => 'delete',
            'id'      => $id,
            'message' => 'Appliance removed.',
        ], 200);
    }
} catch (PDOException $e) {
    handle_db_exception($e, 'appliances_' . $action);
}
