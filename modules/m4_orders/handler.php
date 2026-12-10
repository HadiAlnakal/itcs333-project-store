<?php
declare(strict_types=1);

/**
 * ITCS333 Project starter — m4_orders handler (module under construction).
 * Implement the endpoints in contracts/ for your module.
 * The routing context is in $GLOBALS['__route'] ('area', 'rest', 'uri').
 * Use db() from src/db.php and the helpers in src/http.php.
 */

$rest = $GLOBALS['__route']['rest'] ?? '';

<?php
declare(strict_types=1);

/**
 * m4_orders handler — Campus Marketplace checkout & order history.
 */

if (empty($_SESSION['user_id'])) {
    send_error(401, 'AUTH_REQUIRED');
}

$pdo    = db();
$method = http_method();
$rest   = trim($GLOBALS['__route']['rest'] ?? '', '/');
$userId = (int) $_SESSION['user_id'];

function m4_is_admin(PDO $pdo, int $userId): bool
{
    if (!empty($_SESSION['is_admin']) && (int) $_SESSION['is_admin'] === 1) {
        return true;
    }

    $stmt = $pdo->prepare('SELECT is_admin FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();

    return $row !== false && (int) $row['is_admin'] === 1;
}

function m4_fetch_order_items(PDO $pdo, int $orderId): array
{
    $stmt = $pdo->prepare(
        'SELECT product_id, qty, unit_price
         FROM order_items
         WHERE order_id = ?
         ORDER BY id'
    );
    $stmt->execute([$orderId]);
    $rows = $stmt->fetchAll();

    $items = [];
    foreach ($rows as $r) {
        $items[] = [
            'product_id' => (int) $r['product_id'],
            'qty'        => (int) $r['qty'],
            'unit_price' => (float) $r['unit_price'],
        ];
    }

    return $items;
}

if ($method === 'POST' && $rest === '') {
    $stmt = $pdo->prepare(
        'SELECT ci.id AS cart_item_id, ci.product_id, ci.qty, p.name, p.price, p.stock
         FROM cart_items ci
         JOIN products p ON p.id = ci.product_id
         WHERE ci.user_id = ?
         ORDER BY ci.id'
    );
    $stmt->execute([$userId]);
    $cartRows = $stmt->fetchAll();

    if ($cartRows === []) {
        send_error(400, 'CART_EMPTY');
    }

    foreach ($cartRows as $row) {
        $qty   = (int) $row['qty'];
        $stock = (int) $row['stock'];
        if ($qty > $stock) {
            send_error(409, 'INSUFFICIENT_STOCK', [
                'product_id' => (int) $row['product_id'],
            ]);
        }
    }

    $total = 0.0;
    $itemsPayload = [];
    foreach ($cartRows as $row) {
        $qty       = (int) $row['qty'];
        $unitPrice = (float) $row['price'];
        $lineTotal = round($qty * $unitPrice, 2);
        $total     = round($total + $lineTotal, 2);

        $itemsPayload[] = [
            'product_id' => (int) $row['product_id'],
            'qty'        => $qty,
            'unit_price' => $unitPrice,
        ];
    }

    $createdAt = gmdate('Y-m-d\TH:i:s\Z');

    try {
        $pdo->beginTransaction();

        $orderId = db_insert_and_get_id($pdo, 'orders', [
            'user_id'    => $userId,
            'total'      => $total,
            'created_at' => $createdAt,
        ]);

        $insertItem = $pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, qty, unit_price)
             VALUES (?, ?, ?, ?)'
        );
        $updateStock = $pdo->prepare(
            'UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?'
        );

        foreach ($cartRows as $row) {
            $productId = (int) $row['product_id'];
            $qty       = (int) $row['qty'];
            $unitPrice = (float) $row['price'];

            $updateStock->execute([$qty, $productId, $qty]);
            if ($updateStock->rowCount() === 0) {
                $pdo->rollBack();
                send_error(409, 'INSUFFICIENT_STOCK', [
                    'product_id' => $productId,
                ]);
            }

            $insertItem->execute([$orderId, $productId, $qty, $unitPrice]);
        }

        $clearCart = $pdo->prepare('DELETE FROM cart_items WHERE user_id = ?');
        $clearCart->execute([$userId]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    send_json(201, [
        'id'         => $orderId,
        'user_id'    => $userId,
        'total'      => $total,
        'created_at' => $createdAt,
        'items'      => $itemsPayload,
    ]);
}

if ($method === 'GET' && $rest === '') {
    $stmt = $pdo->prepare(
        'SELECT id, total, created_at
         FROM orders
         WHERE user_id = ?
         ORDER BY id DESC'
    );
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();

    $orders = [];
    foreach ($rows as $r) {
        $orders[] = [
            'id'         => (int) $r['id'],
            'total'      => (float) $r['total'],
            'created_at' => (string) $r['created_at'],
        ];
    }

    send_json(200, ['data' => $orders]);
}

if ($method === 'GET' && $rest !== '') {
    $parts = explode('/', $rest);
    if (count($parts) !== 1) {
        send_error(404, 'NOT_FOUND');
    }

    $orderId = param_id($parts[0]);
    if ($orderId === null) {
        send_error(404, 'NOT_FOUND');
    }

    $stmt = $pdo->prepare(
        'SELECT id, user_id, total, created_at
         FROM orders
         WHERE id = ?'
    );
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();

    if (!$order) {
        send_error(404, 'NOT_FOUND');
    }

    $ownerId = (int) $order['user_id'];
    if ($ownerId !== $userId && !m4_is_admin($pdo, $userId)) {
        send_error(403, 'FORBIDDEN');
    }

    send_json(200, [
        'id'         => (int) $order['id'],
        'user_id'    => $ownerId,
        'total'      => (float) $order['total'],
        'created_at' => (string) $order['created_at'],
        'items'      => m4_fetch_order_items($pdo, $orderId),
    ]);
}

send_error(404, 'NOT_FOUND');



send_error(501, 'NOT_IMPLEMENTED', ['module' => 'm4_orders', 'rest' => $rest]);
