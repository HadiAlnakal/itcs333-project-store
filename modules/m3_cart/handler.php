<?php
declare(strict_types=1);

/**
 * ITCS333 Project starter — m3_cart handler (module under construction).
 * Implement the endpoints in contracts/ for your module.
 * The routing context is in $GLOBALS['__route'] ('area', 'rest', 'uri').
 * Use db() from src/db.php and the helpers in src/http.php.
 */

function m3_parse_qty($v): ?int
{
    $q = filter_var($v, FILTER_VALIDATE_INT);
    return ($q !== false && $q >= 1) ? $q : null;
}

function m3_format_line(array $r): array
{
    $qty = (int) $r['qty'];
    $price = (float) $r['unit_price'];
    return [
        'id'         => (int) $r['id'],
        'product_id' => (int) $r['product_id'],
        'qty'        => $qty,
        'unit_price' => $price,
        'subtotal'   => round($qty * $price, 2),
    ];
}

function m3_get_line(PDO $pdo, int $id, int $userId): ?array
{
    $st = $pdo->prepare(
        'SELECT ci.id, ci.product_id, ci.qty, p.price AS unit_price
         FROM cart_items ci
         JOIN products p ON p.id = ci.product_id
         WHERE ci.id = ? AND ci.user_id = ?'
    );
    $st->execute([$id, $userId]);
    $row = $st->fetch();
    return $row ? m3_format_line($row) : null;
}


if (empty($_SESSION['user_id'])) {
    send_error(401, 'AUTH_REQUIRED');
}
$userId = (int) $_SESSION['user_id'];


$pdo    = db();
$method = http_method();
$rest   = trim($GLOBALS['__route']['rest'] ?? '', '/');
$hasId  = ($rest !== '');
$lineId = $hasId ? param_id($rest) : null;

if ($method === 'GET' && !$hasId) {
    $st = $pdo->prepare(
        'SELECT ci.id, ci.product_id, ci.qty, p.price AS unit_price
         FROM cart_items ci
         JOIN products p ON p.id = ci.product_id
         WHERE ci.user_id = ?
         ORDER BY ci.id'
    );
    $st->execute([$userId]);
    $lines = array_map('m3_format_line', $st->fetchAll());
    $total = round(array_sum(array_column($lines, 'subtotal')), 2);
    send_json(200, ['data' => $lines, 'total' => $total]);
}

if ($method === 'POST' && !$hasId) {
    $body = json_body();

    $qty = m3_parse_qty($body['qty'] ?? null);
    if ($qty === null) {
        send_error(422, 'VALIDATION', ['fields' => ['qty' => 'must be >= 1']]);
    }

    $productId = param_id(isset($body['product_id']) ? (string) $body['product_id'] : null);
    $product = null;
    if ($productId !== null) {
        $st = $pdo->prepare('SELECT id FROM products WHERE id = ?');
        $st->execute([$productId]);
        $product = $st->fetch();
    }
    if (!$product) {
        send_error(404, 'PRODUCT_NOT_FOUND');
    }

    $st = $pdo->prepare('SELECT id, qty FROM cart_items WHERE user_id = ? AND product_id = ?');
    $st->execute([$userId, $productId]);
    $existing = $st->fetch();

    if ($existing) {
        $id = (int) $existing['id'];
        $st = $pdo->prepare('UPDATE cart_items SET qty = ? WHERE id = ?');
        $st->execute([(int) $existing['qty'] + $qty, $id]);
    } else {
        $id = db_insert_and_get_id($pdo, 'cart_items', [
            'user_id'    => $userId,
            'product_id' => $productId,
            'qty'        => $qty,
        ]);
    }
    send_json(201, m3_get_line($pdo, $id, $userId));
}

if ($method === 'PATCH' && $hasId) {
    if ($lineId === null || m3_get_line($pdo, $lineId, $userId) === null) {
        send_error(404, 'NOT_FOUND');
    }
    $qty = m3_parse_qty(json_body()['qty'] ?? null);
    if ($qty === null) {
        send_error(422, 'VALIDATION', ['fields' => ['qty' => 'must be >= 1']]);
    }
    $st = $pdo->prepare('UPDATE cart_items SET qty = ? WHERE id = ? AND user_id = ?');
    $st->execute([$qty, $lineId, $userId]);
    send_json(200, m3_get_line($pdo, $lineId, $userId));
}

if ($method === 'DELETE' && $hasId) {
    if ($lineId === null || m3_get_line($pdo, $lineId, $userId) === null) {
        send_error(404, 'NOT_FOUND');
    }
    $st = $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND user_id = ?');
    $st->execute([$lineId, $userId]);
    send_json(200, ['deleted' => true]);
}

send_error(404, 'NOT_FOUND');