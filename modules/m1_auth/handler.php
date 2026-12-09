<?php
declare(strict_types=1);

/**
 * ITCS333 Project starter — m1_auth handler (module under construction).
 * Implement the endpoints in contracts/ for your module.
 * The routing context is in $GLOBALS['__route'] ('area', 'rest', 'uri').
 * Use db() from src/db.php and the helpers in src/http.php.
 */

$rest = $GLOBALS['__route']['rest'] ?? '';

<?php
declare(strict_types=1);

/**
 * m1_auth handler — Campus Marketplace authentication & session management.
 */

$pdo    = db();
$method = http_method();
$rest   = trim($GLOBALS['__route']['rest'] ?? '', '/');

function m1_current_session_user(PDO $pdo): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $userId = (int) $_SESSION['user_id'];
    $stmt = $pdo->prepare('SELECT id, username, is_admin FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    return [
        'id'       => (int) $row['id'],
        'username' => (string) $row['username'],
        'is_admin' => (int) $row['is_admin'],
    ];
}

if ($method === 'POST' && $rest === 'register') {
    $body = json_body();
    $username = trim((string) ($body['username'] ?? ''));
    $password = (string) ($body['password'] ?? '');
    $isAdminRaw = $body['is_admin'] ?? 0;

    $fields = [];
    if ($username === '') {
        $fields['username'] = 'required';
    } elseif (strlen($username) > 50) {
        $fields['username'] = 'must be at most 50 characters';
    }

    if ($password === '') {
        $fields['password'] = 'required';
    }

    if ($fields !== []) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
    $stmt->execute([$username]);
    if ($stmt->fetch() !== false) {
        send_error(409, 'USERNAME_TAKEN');
    }

    $isAdmin = ((int) $isAdminRaw === 1 || $isAdminRaw === true) ? 1 : 0;
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $id = db_insert_and_get_id($pdo, 'users', [
        'username'      => $username,
        'password_hash' => $passwordHash,
        'is_admin'      => $isAdmin,
    ]);

    send_json(201, [
        'id'       => $id,
        'username' => $username,
        'is_admin' => $isAdmin,
    ]);
}

if ($method === 'POST' && $rest === 'login') {
    $body = json_body();
    $username = trim((string) ($body['username'] ?? ''));
    $password = (string) ($body['password'] ?? '');

    if ($username === '' || $password === '') {
        send_error(401, 'INVALID_CREDENTIALS');
    }

    $stmt = $pdo->prepare('SELECT id, username, password_hash, is_admin FROM users WHERE username = ?');
    $stmt->execute([$username]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        send_error(401, 'INVALID_CREDENTIALS');
    }

    session_regenerate_id(true);
    $_SESSION['user_id']  = (int) $user['id'];
    $_SESSION['username'] = (string) $user['username'];
    $_SESSION['is_admin'] = (int) $user['is_admin'];

    $token = bin2hex(random_bytes(16));

    send_json(200, [
        'id'       => (int) $user['id'],
        'username' => (string) $user['username'],
        'is_admin' => (int) $user['is_admin'],
        'token'    => $token,
    ]);
}

if ($method === 'POST' && $rest === 'logout') {
    $_SESSION = [];

    if (session_status() === PHP_SESSION_ACTIVE) {
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires'  => time() - 42000,
                    'path'     => $params['path'] ?: '/',
                    'domain'   => $params['domain'] ?: '',
                    'secure'   => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                    'samesite' => $params['samesite'] ?: 'Lax',
                ]
            );
        }
        session_destroy();
    }

    send_json(200, ['ok' => true]);
}

if ($method === 'GET' && $rest === 'me') {
    $user = m1_current_session_user($pdo);
    if ($user === null) {
        send_error(401, 'AUTH_REQUIRED');
    }

    send_json(200, $user);
}

send_error(404, 'NOT_FOUND');


send_error(501, 'NOT_IMPLEMENTED', ['module' => 'm1_auth', 'rest' => $rest]);
