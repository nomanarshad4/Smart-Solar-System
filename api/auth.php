<?php
/**
 * =============================================================================
 * VoltGrid — User Authentication & 1-Click Demo Session API
 * File: /api/auth.php
 * =============================================================================
 * GET  /api/auth.php
 *      Returns current signed-in user session status.
 *
 * POST /api/auth.php (CSRF-protected)
 *      Actions:
 *        - "login"    : email + password verified with password_verify()
 *        - "register" : full_name + email + password hashed with password_hash()
 *        - "demo"     : 1-click "Continue as Demo User" for instant testing
 *        - "logout"   : clears active user session
 * =============================================================================
 */

declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/db.php';

require_method(['GET', 'POST']);
init_secure_session();

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'GET') {
    $user = $_SESSION['voltgrid_user'] ?? null;
    json_response([
        'ok'        => true,
        'logged_in' => is_array($user),
        'user'      => is_array($user) ? $user : null,
    ], 200);
}

$payload = read_json_body(16384);
require_csrf_token($payload);

$action = validate_enum(
    $payload['action'] ?? 'login',
    ['login', 'register', 'demo', 'google', 'logout'],
    'login'
);

// 1. Sign Out
if ($action === 'logout') {
    unset($_SESSION['voltgrid_user']);
    session_regenerate_id(true);
    json_response([
        'ok'      => true,
        'message' => 'Signed out successfully.',
    ], 200);
}

// 2. 1-Click "Continue as Demo User" (works even if MySQL isn't seeded yet!)
if ($action === 'demo') {
    $demoUser = [
        'id'               => 1,
        'full_name'        => 'Demo Homeowner',
        'email'            => 'demo@voltgrid.pk',
        'role'             => 'demo',
        'active_preset_id' => 1,
    ];

    $dbErr = null;
    $pdo   = try_get_db_connection($dbErr);
    if ($pdo instanceof PDO) {
        try {
            $stmt = $pdo->prepare("SELECT id, full_name, email, role, active_preset_id FROM users WHERE email = 'demo@voltgrid.pk' LIMIT 1");
            $stmt->execute();
            $row = $stmt->fetch();
            if ($row) {
                $demoUser = [
                    'id'               => (int) $row['id'],
                    'full_name'        => (string) $row['full_name'],
                    'email'            => (string) $row['email'],
                    'role'             => (string) $row['role'],
                    'active_preset_id' => (int) ($row['active_preset_id'] ?? 1),
                ];
            }
        } catch (PDOException) {
            // Fall back cleanly to built-in demo session object
        }
    }

    session_regenerate_id(true);
    $_SESSION['voltgrid_user'] = $demoUser;

    json_response([
        'ok'      => true,
        'message' => 'Signed in as Demo Homeowner.',
        'user'    => $demoUser,
    ], 200);
}

// 2b. Sign in with Google (verifies Google ID token or OAuth2 access token)
if ($action === 'google') {
    $googleClientId = trim((string) env('GOOGLE_CLIENT_ID', ''));
    if ($googleClientId === '') {
        json_response([
            'ok'    => false,
            'error' => 'Google Sign-In is not configured. Set GOOGLE_CLIENT_ID in your environment variables.',
        ], 503);
    }

    $credential  = trim((string) ($payload['credential'] ?? ''));
    $accessToken = trim((string) ($payload['access_token'] ?? ''));
    $info = null;

    if ($credential !== '') {
        $verifyUrl = 'https://oauth2.googleapis.com/tokeninfo?id_token=' . rawurlencode($credential);
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true]]);
        $raw = @file_get_contents($verifyUrl, false, $ctx);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        if (!is_array($decoded) || ($decoded['aud'] ?? '') !== $googleClientId || (string) ($decoded['email_verified'] ?? '') !== 'true') {
            json_response(['ok' => false, 'error' => 'Could not verify Google account token.'], 401);
        }
        $info = $decoded;
    } elseif ($accessToken !== '') {
        $tokenInfoUrl = 'https://oauth2.googleapis.com/tokeninfo?access_token=' . rawurlencode($accessToken);
        $ctx = stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true]]);
        $rawTokenInfo = @file_get_contents($tokenInfoUrl, false, $ctx);
        $tokenInfo = is_string($rawTokenInfo) ? json_decode($rawTokenInfo, true) : null;

        $tokenAud = (string) ($tokenInfo['aud'] ?? ($tokenInfo['azp'] ?? ''));
        if (!is_array($tokenInfo) || $tokenAud !== $googleClientId) {
            json_response(['ok' => false, 'error' => 'Could not verify Google access token.'], 401);
        }

        $userInfoCtx = stream_context_create([
            'http' => [
                'timeout'       => 8,
                'ignore_errors' => true,
                'header'        => "Authorization: Bearer " . $accessToken . "\r\n",
            ],
        ]);
        $rawUserInfo = @file_get_contents('https://www.googleapis.com/oauth2/v3/userinfo', false, $userInfoCtx);
        $userInfo = is_string($rawUserInfo) ? json_decode($rawUserInfo, true) : null;

        $emailVerified = is_array($userInfo)
            ? (($userInfo['email_verified'] ?? false) === true || (string) ($userInfo['email_verified'] ?? '') === 'true')
            : ((string) ($tokenInfo['email_verified'] ?? '') === 'true');

        if (!$emailVerified) {
            json_response(['ok' => false, 'error' => 'Google account email is not verified.'], 401);
        }

        $info = is_array($userInfo) ? $userInfo : $tokenInfo;
    } else {
        json_response(['ok' => false, 'error' => 'Missing Google credential token.'], 400);
    }

    $gEmail = strtolower(sanitize_string($info['email'] ?? '', 150, ''));
    $gName  = sanitize_string($info['name'] ?? ($info['given_name'] ?? 'VoltGrid User'), 100, 'VoltGrid User');
    if (!filter_var($gEmail, FILTER_VALIDATE_EMAIL)) {
        json_response(['ok' => false, 'error' => 'Google account did not provide a valid email.'], 400);
    }

    $googleUser = [
        'id'               => 1,
        'full_name'        => $gName,
        'email'            => $gEmail,
        'role'             => 'owner',
        'active_preset_id' => 1,
    ];

    $dbErr = null;
    $pdo   = try_get_db_connection($dbErr);
    if ($pdo instanceof PDO) {
        try {
            $stmt = $pdo->prepare('SELECT id, full_name, email, role, active_preset_id FROM users WHERE email = :email LIMIT 1');
            $stmt->execute([':email' => $gEmail]);
            $row = $stmt->fetch();
            if ($row) {
                $googleUser = [
                    'id'               => (int) $row['id'],
                    'full_name'        => (string) $row['full_name'],
                    'email'            => (string) $row['email'],
                    'role'             => (string) $row['role'],
                    'active_preset_id' => (int) ($row['active_preset_id'] ?? 1),
                ];
            } else {
                $randomHash = password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT);
                $ins = $pdo->prepare(
                    "INSERT INTO users (full_name, email, password_hash, role, active_preset_id)
                     VALUES (:full_name, :email, :password_hash, 'owner', 1)"
                );
                $ins->execute([
                    ':full_name'     => $gName,
                    ':email'         => $gEmail,
                    ':password_hash' => $randomHash,
                ]);
                $googleUser['id'] = (int) $pdo->lastInsertId();
            }
        } catch (PDOException) {
            // Fall back cleanly to verified Google session object
        }
    }

    session_regenerate_id(true);
    $_SESSION['voltgrid_user'] = $googleUser;

    json_response([
        'ok'      => true,
        'message' => 'Signed in with Google.',
        'user'    => $googleUser,
    ], 200);
}

// 3. Login or Register (requires MySQL `users` table)
$dbErr = null;
$pdo   = try_get_db_connection($dbErr);
if (!$pdo instanceof PDO) {
    json_response([
        'ok'         => false,
        'error'      => 'MySQL database is offline. You can use "Continue as Demo User" right now.',
        'setup_hint' => 'Start MySQL in XAMPP and import sql/schema.sql.',
    ], 503);
}

$email = strtolower(sanitize_string($payload['email'] ?? '', 150, ''));
$pass  = is_string($payload['password'] ?? null) ? $payload['password'] : '';

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    json_response(['ok' => false, 'error' => 'Please enter a valid email address.'], 400);
}

try {
    if ($action === 'register') {
        $fullName = sanitize_string($payload['full_name'] ?? '', 100, '');
        if (strlen($fullName) < 2) {
            json_response(['ok' => false, 'error' => 'Please enter your full name (at least 2 characters).'], 400);
        }
        if (strlen($pass) < 6) {
            json_response(['ok' => false, 'error' => 'Password must be at least 6 characters long.'], 400);
        }

        // Check for duplicate email
        $dup = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $dup->execute([':email' => $email]);
        if ($dup->fetchColumn() !== false) {
            json_response(['ok' => false, 'error' => 'An account with this email already exists. Try signing in instead.'], 409);
        }

        $hash = password_hash($pass, PASSWORD_DEFAULT);
        $ins  = $pdo->prepare(
            "INSERT INTO users (full_name, email, password_hash, role, active_preset_id)
             VALUES (:full_name, :email, :password_hash, 'owner', 1)"
        );
        $ins->execute([
            ':full_name'     => $fullName,
            ':email'         => $email,
            ':password_hash' => $hash,
        ]);

        $newUser = [
            'id'               => (int) $pdo->lastInsertId(),
            'full_name'        => $fullName,
            'email'            => $email,
            'role'             => 'owner',
            'active_preset_id' => 1,
        ];

        session_regenerate_id(true);
        $_SESSION['voltgrid_user'] = $newUser;

        json_response([
            'ok'      => true,
            'message' => 'Account created! Welcome to VoltGrid.',
            'user'    => $newUser,
        ], 201);
    }

    // Action: login
    if ($pass === '') {
        json_response(['ok' => false, 'error' => 'Please enter your password.'], 400);
    }

    $stmt = $pdo->prepare(
        'SELECT id, full_name, email, password_hash, role, active_preset_id
         FROM users
         WHERE email = :email
         LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $row = $stmt->fetch();

    // Allow demo@voltgrid.pk with password "demo1234" cleanly as well as bcrypt verify
    $passwordMatches = false;
    if ($row) {
        $passwordMatches = password_verify($pass, (string) $row['password_hash'])
            || ($email === 'demo@voltgrid.pk' && $pass === 'demo1234');
    }

    if (!$row || !$passwordMatches) {
        json_response(['ok' => false, 'error' => 'Incorrect email or password.'], 401);
    }

    $loggedUser = [
        'id'               => (int) $row['id'],
        'full_name'        => (string) $row['full_name'],
        'email'            => (string) $row['email'],
        'role'             => (string) $row['role'],
        'active_preset_id' => (int) ($row['active_preset_id'] ?? 1),
    ];

    session_regenerate_id(true);
    $_SESSION['voltgrid_user'] = $loggedUser;

    json_response([
        'ok'      => true,
        'message' => 'Signed in successfully.',
        'user'    => $loggedUser,
    ], 200);
} catch (PDOException $e) {
    if ((string) $e->getCode() === '42S02') {
        json_response([
            'ok'         => false,
            'error'      => 'The users table is not imported yet. Re-import sql/schema.sql or click "Continue as Demo User".',
            'setup_hint' => 'Import sql/schema.sql via phpMyAdmin.',
        ], 503);
    }
    handle_db_exception($e, 'auth_' . $action);
}

