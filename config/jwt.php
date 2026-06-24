<?php
// ── Lightweight JWT (HS256) — no composer needed ──

function base64url_encode(string $data): string {
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}
function base64url_decode(string $data): string {
    return base64_decode(strtr($data, '-_', '+/'));
}

function jwt_sign(array $payload): string {
    $header  = base64url_encode(json_encode(['alg'=>'HS256','typ'=>'JWT']));
    $payload['exp'] = time() + JWT_EXPIRES;
    $body    = base64url_encode(json_encode($payload));
    $sig     = base64url_encode(hash_hmac('sha256', "$header.$body", JWT_SECRET, true));
    return "$header.$body.$sig";
}

function jwt_verify(string $token): ?array {
    $parts = explode('.', $token);
    if (count($parts) !== 3) return null;
    [$header, $body, $sig] = $parts;
    $expected = base64url_encode(hash_hmac('sha256', "$header.$body", JWT_SECRET, true));
    if (!hash_equals($expected, $sig)) return null;
    $payload = json_decode(base64url_decode($body), true);
    if (!$payload || $payload['exp'] < time()) return null;
    return $payload;
}

function get_auth_user(): ?array {
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!$header) return null;
    $token = str_starts_with($header, 'Bearer ') ? substr($header, 7) : $header;
    return jwt_verify($token);
}

function require_auth(): array {
    $user = get_auth_user();
    if (!$user) {
        http_response_code(401);
        echo json_encode(['message' => 'No token provided or token expired']);
        exit;
    }
    return $user;
}

function require_admin(): array {
    $user = require_auth();
    if (!in_array($user['email'], CRM_ADMIN_EMAILS)) {
        http_response_code(403);
        echo json_encode(['message' => 'Admin access required']);
        exit;
    }
    return $user;
}
