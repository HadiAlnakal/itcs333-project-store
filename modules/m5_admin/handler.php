<?php
declare(strict_types=1);

/**
 * m5_admin: product CRUD and the sales report, admins only.
 * Endpoints are in contracts/admin.md
 */

$pdo    = db();
$method = http_method();
$rest   = trim($GLOBALS['__route']['rest'] ?? '', '/');

// stops the request unless an admin is logged in, returns the admin id
function m5_require_admin(PDO $pdo): int
{
    if (empty($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }

    $stmt = $pdo->prepare('SELECT is_admin FROM users WHERE id = ?');
    $stmt->execute([(int) $_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user || (int) $user['is_admin'] !== 1) {
        send_error(403, 'FORBIDDEN');
    }

    return (int) $_SESSION['user_id'];
}

function m5_get_product(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT id, category_id, name, price, stock FROM products WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    return [
        'id'          => (int) $row['id'],
        'category_id' => (int) $row['category_id'],
        'name'        => (string) $row['name'],
        'price'       => (float) $row['price'],
        'stock'       => (int) $row['stock'],
    ];
}

// returns the bad fields, an empty array means the body is fine
function m5_check_product(PDO $pdo, array $body): array
{
    $fields = [];

    $name = trim((string) ($body['name'] ?? ''));
    if ($name === '') {
        $fields['name'] = 'required';
    } elseif (strlen($name) > 100) {
        $fields['name'] = 'must be at most 100 characters';
    }

    if (!isset($body['price']) || !is_numeric($body['price']) || (float) $body['price'] < 0) {
        $fields['price'] = 'must be >= 0';
    }

    if (isset($body['stock']) && (!is_numeric($body['stock']) || (int) $body['stock'] < 0)) {
        $fields['stock'] = 'must be >= 0';
    }

    if (!isset($body['category_id']) || !is_numeric($body['category_id'])) {
        $fields['category_id'] = 'required';
    } else {
        // products.category_id is a foreign key, a wrong id would crash the insert
        $stmt = $pdo->prepare('SELECT id FROM categories WHERE id = ?');
        $stmt->execute([(int) $body['category_id']]);
        if ($stmt->fetch() === false) {
            $fields['category_id'] = 'unknown category';
        }
    }

    return $fields;
}

function m5_log(PDO $pdo, int $adminId, string $action): void
{
    db_insert_and_get_id($pdo, 'admin_log', [
        'admin_id'   => $adminId,
        'action'     => $action,
        'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ]);
}

if ($method === 'POST' && $rest === 'products') {
    $adminId = m5_require_admin($pdo);
    $body = json_body();

    $fields = m5_check_product($pdo, $body);
    if ($fields !== []) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

    $id = db_insert_and_get_id($pdo, 'products', [
        'category_id' => (int) $body['category_id'],
        'name'        => trim((string) $body['name']),
        'price'       => (float) $body['price'],
        'stock'       => (int) ($body['stock'] ?? 0),
    ]);
    m5_log($pdo, $adminId, 'created product ' . $id);

    send_json(201, m5_get_product($pdo, $id));
}

$parts = explode('/', $rest);

if (($method === 'PUT' || $method === 'DELETE') && count($parts) === 2 && $parts[0] === 'products') {
    $adminId = m5_require_admin($pdo);

    $id = param_id($parts[1]);
    if ($id === null || m5_get_product($pdo, $id) === null) {
        send_error(404, 'NOT_FOUND');
    }

    if ($method === 'PUT') {
        $body = json_body();

        $fields = m5_check_product($pdo, $body);
        if ($fields !== []) {
            send_error(422, 'VALIDATION', ['fields' => $fields]);
        }

        $stmt = $pdo->prepare('UPDATE products SET category_id = ?, name = ?, price = ?, stock = ? WHERE id = ?');
        $stmt->execute([
            (int) $body['category_id'],
            trim((string) $body['name']),
            (float) $body['price'],
            (int) ($body['stock'] ?? 0),
            $id,
        ]);
        m5_log($pdo, $adminId, 'updated product ' . $id);

        send_json(200, m5_get_product($pdo, $id));
    }

    try {
        $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
        $stmt->execute([$id]);
    } catch (PDOException $e) {
        // a cart line or an old order still points at this product
        send_error(409, 'PRODUCT_IN_USE');
    }
    m5_log($pdo, $adminId, 'deleted product ' . $id);

    send_json(200, ['deleted' => true]);
}

if ($method === 'GET' && $rest === 'reports/sales') {
    m5_require_admin($pdo);

    $stmt = $pdo->prepare('SELECT order_id, user_id, total, created_at FROM v_sales ORDER BY order_id');
    $stmt->execute();

    $data = [];
    $revenue = 0.0;
    foreach ($stmt->fetchAll() as $row) {
        $data[] = [
            'order_id'   => (int) $row['order_id'],
            'user_id'    => (int) $row['user_id'],
            'total'      => (float) $row['total'],
            'created_at' => (string) $row['created_at'],
        ];
        $revenue += (float) $row['total'];
    }

    send_json(200, ['data' => $data, 'revenue' => round($revenue, 2)]);
}

send_error(404, 'NOT_FOUND');
