<?php
// ── Banners Controller ────────────────────────────

function banners_public(): void {
    $db = getDB();
    echo json_encode($db->query('SELECT * FROM banners WHERE is_active=1 ORDER BY sort_order ASC')->fetchAll());
}

function crm_banners_list(): void {
    require_admin();
    $db = getDB();
    echo json_encode($db->query('SELECT * FROM banners ORDER BY sort_order ASC')->fetchAll());
}

function crm_banners_create(): void {
    require_admin();
    $b  = body();
    $db = getDB();
    $db->prepare("
        INSERT INTO banners (icon, heading, body, bg_color, text_color, is_active, sort_order)
        VALUES (?,?,?,?,?,?,?)
    ")->execute([
        $b['icon'] ?? '🎁', $b['heading'], $b['body'] ?? null,
        $b['bg_color'] ?? '#1A1200', $b['text_color'] ?? '#FAF7F2',
        !empty($b['is_active']) ? 1 : 0, $b['sort_order'] ?? 1,
    ]);
    http_response_code(201);
    echo json_encode(['id' => (int)$db->lastInsertId(), 'message' => 'Banner created']);
}

function crm_banners_update(int $id): void {
    require_admin();
    $b  = body();
    $db = getDB();
    $db->prepare("
        UPDATE banners SET icon=?,heading=?,body=?,bg_color=?,text_color=?,is_active=?,sort_order=? WHERE id=?
    ")->execute([
        $b['icon'] ?? '🎁', $b['heading'], $b['body'] ?? null,
        $b['bg_color'] ?? '#1A1200', $b['text_color'] ?? '#FAF7F2',
        !empty($b['is_active']) ? 1 : 0, $b['sort_order'] ?? 1, $id,
    ]);
    echo json_encode(['message' => 'Banner updated']);
}

function crm_banners_delete(int $id): void {
    require_admin();
    $db = getDB();
    $db->prepare('DELETE FROM banners WHERE id=?')->execute([$id]);
    echo json_encode(['message' => 'Banner deleted']);
}
