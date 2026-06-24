<?php
ini_set('display_errors', 0);
error_reporting(E_ALL);

set_exception_handler(function(Throwable $e) {
    if (!headers_sent()) {
        header('Content-Type: application/json');
        http_response_code(500);
    }
    echo json_encode(['message' => 'Server error: ' . $e->getMessage(), 'file' => basename($e->getFile()), 'line' => $e->getLine()]);
    exit;
});

// ── Bootstrap ─────────────────────────────────────
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/jwt.php';

// ── CORS Headers ──────────────────────────────────
$allowed_origins = [
    'http://localhost:3000',
    'https://snjewel.com',
    'https://www.snjewel.com',
];
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if (in_array($origin, $allowed_origins)) {
    header("Access-Control-Allow-Origin: $origin");
} else {
    header("Access-Control-Allow-Origin: https://snjewel.com");
}
header('Access-Control-Allow-Credentials: true');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200); exit;
}

// ── Parse request ─────────────────────────────────
$method = $_SERVER['REQUEST_METHOD'];

$uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri = preg_replace('#^/api#', '', $uri);
$uri = rtrim($uri, '/');
if ($uri === '') $uri = '/';

// ── Load controllers ──────────────────────────────
require_once __DIR__ . '/api/auth.php';
require_once __DIR__ . '/api/products.php';
require_once __DIR__ . '/api/cart.php';
require_once __DIR__ . '/api/orders.php';
require_once __DIR__ . '/api/reviews.php';
require_once __DIR__ . '/api/banners.php';
require_once __DIR__ . '/api/upload.php';
require_once __DIR__ . '/api/crm.php';

// ── Helper: read JSON body ─────────────────────────
function body(): array {
    static $data = null;
    if ($data === null) {
        $raw  = file_get_contents('php://input');
        $data = json_decode($raw, true) ?? [];
        $data = array_merge($data, $_POST);
    }
    return $data;
}

// ── Router ────────────────────────────────────────
function match_route(string $pattern, string $uri, array &$params): bool {
    $regex = '#^' . $pattern . '$#';
    if (preg_match($regex, $uri, $m)) {
        $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
        return true;
    }
    return false;
}

$params = [];

// ── Health check ──────────────────────────────────
if ($uri === '/' || $uri === '') {
    echo json_encode(['message' => 'SN Jewel API running ✨', 'status' => 'ok', 'php' => PHP_VERSION]); exit;
}

// ── Auth ─────────────────────────────────────────
if ($method === 'POST' && $uri === '/auth/register')  { auth_register(); exit; }
if ($method === 'POST' && $uri === '/auth/login')      { auth_login();    exit; }
if ($method === 'GET'  && $uri === '/auth/me')         { auth_me();       exit; }
if ($method === 'PUT'  && $uri === '/auth/profile')    { auth_update_profile(); exit; }

// ── Products ──────────────────────────────────────
if ($method === 'GET' && $uri === '/products/search') { products_search(); exit; }
if ($method === 'GET' && $uri === '/products')         { products_list();   exit; }
if ($method === 'GET' && match_route('/products/(?P<slug>[^/]+)', $uri, $params)) {
    products_get($params['slug']); exit;
}

// ── Categories ───────────────────────────────────
if ($method === 'GET' && $uri === '/categories') { categories_list(); exit; }

// ── Cart ─────────────────────────────────────────
if ($method === 'GET'    && $uri === '/cart') { cart_get();   exit; }
if ($method === 'POST'   && $uri === '/cart') { cart_add();   exit; }
if ($method === 'DELETE' && $uri === '/cart') { cart_clear(); exit; }
if ($method === 'PUT'    && match_route('/cart/(?P<id>\d+)', $uri, $params)) {
    cart_update((int)$params['id']); exit;
}
if ($method === 'DELETE' && match_route('/cart/(?P<id>\d+)', $uri, $params)) {
    cart_remove((int)$params['id']); exit;
}

// ── Addresses ────────────────────────────────────
if ($method === 'GET'    && $uri === '/addresses') { addresses_list(); exit; }
if ($method === 'POST'   && $uri === '/addresses') { addresses_save(); exit; }
if ($method === 'PUT'    && match_route('/addresses/(?P<id>\d+)', $uri, $params)) {
    addresses_update((int)$params['id']); exit;
}
if ($method === 'DELETE' && match_route('/addresses/(?P<id>\d+)', $uri, $params)) {
    addresses_delete((int)$params['id']); exit;
}

// ── Orders ───────────────────────────────────────
if ($method === 'POST' && $uri === '/orders/create-razorpay-order') { orders_create_razorpay(); exit; }
if ($method === 'POST' && $uri === '/orders/verify-payment')         { orders_verify_payment();  exit; }
if ($method === 'POST' && $uri === '/orders')                        { orders_place();            exit; }
if ($method === 'GET'  && $uri === '/orders')                        { orders_list();             exit; }
if ($method === 'GET'  && match_route('/orders/(?P<id>\d+)', $uri, $params)) {
    orders_get((int)$params['id']); exit;
}

// ── Reviews ──────────────────────────────────────
if ($method === 'GET'  && match_route('/reviews/(?P<productId>\d+)', $uri, $params)) {
    reviews_get((int)$params['productId']); exit;
}
if ($method === 'POST' && match_route('/reviews/(?P<productId>\d+)', $uri, $params)) {
    reviews_add((int)$params['productId']); exit;
}

// ── Banners ──────────────────────────────────────
if ($method === 'GET' && $uri === '/banners') { banners_public(); exit; }

// ── Upload ───────────────────────────────────────
if ($method === 'POST' && $uri === '/upload/image')  { upload_single();   exit; }
if ($method === 'POST' && $uri === '/upload/images') { upload_multiple(); exit; }

// ── CRM: Products ─────────────────────────────────
if ($method === 'GET'    && $uri === '/crm/products') { crm_products_list();   exit; }
if ($method === 'POST'   && $uri === '/crm/products') { crm_products_create(); exit; }
if ($method === 'PUT'    && match_route('/crm/products/(?P<id>\d+)', $uri, $params))           { crm_products_update((int)$params['id']); exit; }
if ($method === 'DELETE' && match_route('/crm/products/(?P<id>\d+)', $uri, $params))           { crm_products_delete((int)$params['id']); exit; }
if ($method === 'GET'    && match_route('/crm/products/(?P<id>\d+)/images', $uri, $params))    { crm_images_get((int)$params['id']);       exit; }
if ($method === 'POST'   && match_route('/crm/products/(?P<id>\d+)/images', $uri, $params))    { crm_images_add((int)$params['id']);       exit; }
if ($method === 'DELETE' && match_route('/crm/images/(?P<id>\d+)', $uri, $params))             { crm_images_delete((int)$params['id']);    exit; }
if ($method === 'GET'    && match_route('/crm/products/(?P<id>\d+)/variants', $uri, $params))  { crm_variants_get((int)$params['id']);     exit; }
if ($method === 'POST'   && match_route('/crm/products/(?P<id>\d+)/variants', $uri, $params))  { crm_variants_add((int)$params['id']);     exit; }
if ($method === 'PUT'    && match_route('/crm/variants/(?P<id>\d+)', $uri, $params))            { crm_variants_update((int)$params['id']); exit; }
if ($method === 'DELETE' && match_route('/crm/variants/(?P<id>\d+)', $uri, $params))            { crm_variants_delete((int)$params['id']); exit; }

// ── CRM: Orders ───────────────────────────────────
if ($method === 'GET' && $uri === '/crm/orders') { crm_orders_list(); exit; }
if ($method === 'PUT' && match_route('/crm/orders/(?P<id>\d+)/status', $uri, $params)) {
    crm_orders_update_status((int)$params['id']); exit;
}

// ── CRM: Analytics ────────────────────────────────
if ($method === 'GET' && $uri === '/crm/analytics/overview')  { crm_analytics_overview();  exit; }
if ($method === 'GET' && $uri === '/crm/analytics/products')  { crm_analytics_products();  exit; }
if ($method === 'GET' && $uri === '/crm/analytics/orders')    { crm_analytics_orders();    exit; }
if ($method === 'GET' && $uri === '/crm/analytics/customers') { crm_analytics_customers(); exit; }

// ── CRM: Categories ───────────────────────────────
if ($method === 'GET'    && $uri === '/crm/categories') { crm_categories_list();   exit; }
if ($method === 'POST'   && $uri === '/crm/categories') { crm_categories_create(); exit; }
if ($method === 'PUT'    && match_route('/crm/categories/(?P<id>\d+)', $uri, $params)) {
    crm_categories_update((int)$params['id']); exit;
}
if ($method === 'DELETE' && match_route('/crm/categories/(?P<id>\d+)', $uri, $params)) {
    crm_categories_delete((int)$params['id']); exit;
}

// ── CRM: Banners ──────────────────────────────────
if ($method === 'GET'    && $uri === '/crm/banners') { crm_banners_list();   exit; }
if ($method === 'POST'   && $uri === '/crm/banners') { crm_banners_create(); exit; }
if ($method === 'PUT'    && match_route('/crm/banners/(?P<id>\d+)', $uri, $params)) {
    crm_banners_update((int)$params['id']); exit;
}
if ($method === 'DELETE' && match_route('/crm/banners/(?P<id>\d+)', $uri, $params)) {
    crm_banners_delete((int)$params['id']); exit;
}

// ── 404 ───────────────────────────────────────────
http_response_code(404);
echo json_encode(['message' => 'Route not found', 'uri' => $uri, 'method' => $method]);
