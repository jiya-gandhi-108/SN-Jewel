<?php
// ── Reviews Controller ────────────────────────────

function reviews_get(int $productId): void {
    $db = getDB();
    $st = $db->prepare("
        SELECT r.*, u.username, u.avatar_url
        FROM reviews r
        JOIN users u ON u.id = r.user_id
        WHERE r.product_id = ?
        ORDER BY r.created_at DESC
    ");
    $st->execute([$productId]);
    echo json_encode($st->fetchAll());
}

function reviews_add(int $productId): void {
    $u      = require_auth();
    $b      = body();
    $rating = (int)($b['rating'] ?? 0);
    if (!$rating) { http_response_code(400); echo json_encode(['message' => 'Rating required']); return; }

    $db = getDB();
    $db->prepare("
        INSERT INTO reviews (product_id, user_id, rating, title, body)
        VALUES (?,?,?,?,?)
        ON DUPLICATE KEY UPDATE rating=VALUES(rating), title=VALUES(title), body=VALUES(body)
    ")->execute([$productId, $u['id'], $rating, $b['title'] ?? null, $b['body'] ?? null]);

    http_response_code(201);
    echo json_encode(['message' => 'Review saved']);
}
