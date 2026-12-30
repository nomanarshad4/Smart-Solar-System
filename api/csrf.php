<?php
// api that gives a security token for forms

declare(strict_types=1);

require_once __DIR__ . '/security.php';

require_method('GET');

json_response([
    'ok'         => true,
    'csrf_token' => get_csrf_token(),
], 200);
