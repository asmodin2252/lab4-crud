<?php
declare(strict_types=1);

function create_order_from_build(PDO $pdo, int $buildId): int
{
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare(
            'SELECT b.user_id, bc.component_id, bc.qty, c.name, c.price, c.stock_qty
             FROM builds b
             JOIN build_components bc ON bc.build_id = b.id
             JOIN components c ON c.id = bc.component_id
             WHERE b.id = :b
             ORDER BY bc.component_id
             FOR UPDATE'
        );
        $st->execute([':b' => $buildId]);
        $items = $st->fetchAll();
        if (!$items) {
            throw new RuntimeException('У збірці немає жодної комплектуючої.');
        }

        $pdo->prepare('INSERT INTO orders (user_id, status) VALUES (:u, :s)')
            ->execute([':u' => $items[0]['user_id'], ':s' => 'new']);
        $orderId = (int) $pdo->lastInsertId();

        $insert = $pdo->prepare(
            'INSERT INTO order_items (order_id, component_id, qty, price_at_order) VALUES (:o, :c, :q, :p)'
        );
        $update = $pdo->prepare('UPDATE components SET stock_qty = stock_qty - :q WHERE id = :c');

        foreach ($items as $item) {
            if ((int) $item['stock_qty'] < (int) $item['qty']) {
                throw new RuntimeException('Недостатньо товару на складі: ' . $item['name']);
            }
            $insert->execute([':o' => $orderId, ':c' => $item['component_id'], ':q' => $item['qty'], ':p' => $item['price']]);
            $update->execute([':q' => $item['qty'], ':c' => $item['component_id']]);
        }

        $pdo->commit();
        return $orderId;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
