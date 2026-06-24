<?php
// ── Auth Controller ───────────────────────────────

function auth_register(): void {
    $b = body();
    $username = trim($b['username'] ?? '');
    $email    = trim($b['email']    ?? '');
    $password = $b['password'] ?? '';

    if (!$username || !$email || !$password) {
        http_response_code(400);
        echo json_encode(['message' => 'All fields required']); return;
    }

    $db = getDB();
    $st = $db->prepare('SELECT id FROM users WHERE email = ?');
    $st->execute([$email]);
    if ($st->fetch()) {
        http_response_code(409);
        echo json_encode(['message' => 'Email already in use']); return;
    }

    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $st = $db->prepare('INSERT INTO users (username, email, password_hash) VALUES (?,?,?)');
    $st->execute([$username, $email, $hash]);
    $id   = (int)$db->lastInsertId();
    $user = ['id' => $id, 'email' => $email, 'username' => $username];

    http_response_code(201);
    echo json_encode(['token' => jwt_sign($user), 'user' => $user]);
}

function auth_login(): void {
    $b        = body();
    $email    = trim($b['email']    ?? '');
    $password = $b['password'] ?? '';

    if (!$email || !$password) {
        http_response_code(400);
        echo json_encode(['message' => 'Email and password required']); return;
    }

    $db = getDB();
    $st = $db->prepare('SELECT * FROM users WHERE email = ?');
    $st->execute([$email]);
    $user = $st->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        http_response_code(401);
        echo json_encode(['message' => 'Invalid credentials']); return;
    }

    $payload = ['id' => $user['id'], 'email' => $user['email'], 'username' => $user['username']];
    echo json_encode(['token' => jwt_sign($payload), 'user' => $payload]);
}

function auth_me(): void {
    $u  = require_auth();
    $db = getDB();
    $st = $db->prepare('SELECT id, username, email, phone, avatar_url, created_at FROM users WHERE id = ?');
    $st->execute([$u['id']]);
    $row = $st->fetch();
    if (!$row) { http_response_code(404); echo json_encode(['message' => 'User not found']); return; }
    echo json_encode($row);
}

function auth_update_profile(): void {
    $u  = require_auth();
    $b  = body();
    $db = getDB();
    $db->prepare('UPDATE users SET username=?, phone=? WHERE id=?')
       ->execute([$b['username'] ?? null, $b['phone'] ?? null, $u['id']]);
    echo json_encode(['message' => 'Profile updated']);
}
