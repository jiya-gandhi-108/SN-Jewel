<?php
// ── Cart Controller ───────────────────────────────

function cart_get(): void {
    $u  = require_auth();
    $db = getDB();
    $st = $db->prepare("
        SELECT ci.id, ci.quantity,
               p.id AS product_id, p.name, p.slug,
               ROUND(p.base_price*(1-p.discount_pct/100),2) AS unit_price,
               pv.id AS variant_id, pv.colour_name, pv.colour_hex, pv.extra_price,
               COALESCE(
                 (SELECT image_url FROM product_images pi2
                  WHERE pi2.product_id=p.id AND pi2.variant_id=ci.variant_id
                  ORDER BY pi2.sort_order LIMIT 1),
                 (SELECT image_url FROM product_images pi3
                  WHERE pi3.product_id=p.id AND pi3.variant_id IS NULL
                  ORDER BY pi3.sort_order LIMIT 1)
               ) AS image
        FROM cart_items ci
        JOIN products p ON p.id = ci.product_id
        LEFT JOIN product_variants pv ON pv.id = ci.variant_id
        WHERE ci.user_id = ?
    ");
    $st->execute([$u['id']]);
    echo json_encode($st->fetchAll());
}

function cart_add(): void {
    $u  = require_auth();
    $b  = body();
    $db = getDB();
    $db->prepare("
        INSERT INTO cart_items (user_id, product_id, variant_id, quantity) VALUES (?,?,?,?)
        ON DUPLICATE KEY UPDATE quantity = quantity + ?
    ")->execute([$u['id'], $b['product_id'], $b['variant_id'] ?? null, $b['quantity'] ?? 1, $b['quantity'] ?? 1]);
    echo json_encode(['message' => 'Added to cart']);
}

function cart_update(int $id): void {
    $u        = require_auth();
    $quantity = (int)(body()['quantity'] ?? 0);
    if ($quantity < 1) { cart_remove($id); return; }
    $db = getDB();
    $db->prepare('UPDATE cart_items SET quantity=? WHERE id=? AND user_id=?')->execute([$quantity, $id, $u['id']]);
    echo json_encode(['message' => 'Cart updated']);
}

function cart_remove(int $id): void {
    $u  = require_auth();
    $db = getDB();
    $db->prepare('DELETE FROM cart_items WHERE id=? AND user_id=?')->execute([$id, $u['id']]);
    echo json_encode(['message' => 'Removed from cart']);
}

function cart_clear(): void {
    $u  = require_auth();
    $db = getDB();
    $db->prepare('DELETE FROM cart_items WHERE user_id=?')->execute([$u['id']]);
    echo json_encode(['message' => 'Cart cleared']);
}
