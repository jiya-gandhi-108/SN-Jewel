<?php
// ── Orders Controller ─────────────────────────────

// ── Razorpay helper (pure PHP, no SDK) ────────────
function razorpay_create_order(int $amount_paise): array {
    $url = 'https://api.razorpay.com/v1/orders';
    $payload = json_encode([
        'amount'   => $amount_paise,
        'currency' => 'INR',
        'receipt'  => 'rcpt_' . time(),
    ]);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_USERPWD        => RAZORPAY_KEY_ID . ':' . RAZORPAY_KEY_SECRET,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    ]);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code !== 200) throw new Exception('Razorpay order creation failed');
    return json_decode($resp, true);
}

function verify_razorpay_signature(string $order_id, string $payment_id, string $signature): bool {
    $body     = $order_id . '|' . $payment_id;
    $expected = hash_hmac('sha256', $body, RAZORPAY_KEY_SECRET);
    return hash_equals($expected, $signature);
}

// POST /api/orders/create-razorpay-order
function orders_create_razorpay(): void {
    require_auth();
    $b = body();
    try {
        $order = razorpay_create_order((int)$b['amount']);
        echo json_encode($order);
    } catch (Exception $e) {
        http_response_code(500); echo json_encode(['message' => $e->getMessage()]);
    }
}

// POST /api/orders/verify-payment
function orders_verify_payment(): void {
    require_auth();
    $b = body();
    if (!verify_razorpay_signature($b['razorpay_order_id'], $b['razorpay_payment_id'], $b['razorpay_signature'])) {
        http_response_code(400); echo json_encode(['message' => 'Payment verification failed']); return;
    }
    echo json_encode(['verified' => true]);
}

// POST /api/orders
function orders_place(): void {
    $u  = require_auth();
    $b  = body();

    // Verify online payment signature
    if (($b['payment_method'] ?? '') !== 'cod' && !empty($b['razorpay_payment_id'])) {
        if (!verify_razorpay_signature($b['razorpay_order_id'], $b['razorpay_payment_id'], $b['razorpay_signature'])) {
            http_response_code(400); echo json_encode(['message' => 'Payment verification failed']); return;
        }
    }

    $db = getDB();
    try {
        $db->beginTransaction();

        $db->prepare("
            INSERT INTO orders
              (user_id, address_id, payment_method, payment_status,
               razorpay_order_id, razorpay_payment_id,
               subtotal, discount, shipping, tax, total, status)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
        ")->execute([
            $u['id'],
            $b['address_id'],
            $b['payment_method'],
            $b['payment_method'] === 'cod' ? 'pending' : 'paid',
            $b['razorpay_order_id']  ?? null,
            $b['razorpay_payment_id'] ?? null,
            $b['subtotal'], $b['discount'] ?? 0, $b['shipping'] ?? 0, $b['tax'] ?? 0, $b['total'],
            $b['payment_method'] === 'cod' ? 'pending' : 'processing',
        ]);
        $orderId = (int)$db->lastInsertId();

        foreach ($b['items'] as $item) {
            $db->prepare("
                INSERT INTO order_items (order_id, product_id, variant_id, name_snap, image_snap, colour_snap, quantity, unit_price)
                VALUES (?,?,?,?,?,?,?,?)
            ")->execute([
                $orderId, $item['product_id'], $item['variant_id'] ?? null,
                $item['name_snap'], $item['image_snap'], $item['colour_snap'],
                $item['quantity'], $item['unit_price'],
            ]);
        }

        $db->prepare("INSERT INTO delivery_tracking (order_id, status) VALUES (?, 'Order Placed')")->execute([$orderId]);
        $db->prepare("INSERT INTO tracking_events (order_id, event_title, location) VALUES (?,?,?)")->execute([$orderId, 'Order Placed', 'SN Jewel Warehouse']);
        $db->prepare('DELETE FROM cart_items WHERE user_id=?')->execute([$u['id']]);

        $db->commit();
        http_response_code(201);
        echo json_encode(['orderId' => $orderId, 'message' => 'Order placed successfully']);
    } catch (Exception $e) {
        $db->rollBack();
        http_response_code(500); echo json_encode(['message' => 'Order placement failed']);
    }
}

// GET /api/orders
function orders_list(): void {
    $u  = require_auth();
    $db = getDB();
    $st = $db->prepare("
        SELECT o.*, a.line1, a.city, a.state, a.pincode
        FROM orders o
        LEFT JOIN addresses a ON a.id = o.address_id
        WHERE o.user_id = ?
        ORDER BY o.placed_at DESC
    ");
    $st->execute([$u['id']]);
    $orders = $st->fetchAll();

    if ($orders) {
        $ids = array_column($orders, 'id');
        $in  = implode(',', array_fill(0, count($ids), '?'));
        $st2 = $db->prepare("SELECT * FROM order_items WHERE order_id IN ($in)");
        $st2->execute($ids); $items = $st2->fetchAll();
        foreach ($orders as &$o) {
            $o['items'] = array_values(array_filter($items, fn($i) => $i['order_id'] == $o['id']));
        }
    }
    echo json_encode($orders);
}

// GET /api/orders/:id
function orders_get(int $id): void {
    $u  = require_auth();
    $db = getDB();
    $st = $db->prepare("
        SELECT o.*, a.full_name, a.line1, a.line2, a.city, a.state, a.pincode, a.country
        FROM orders o
        LEFT JOIN addresses a ON a.id = o.address_id
        WHERE o.id = ? AND o.user_id = ?
    ");
    $st->execute([$id, $u['id']]);
    $order = $st->fetch();
    if (!$order) { http_response_code(404); echo json_encode(['message' => 'Order not found']); return; }

    $items    = $db->prepare('SELECT * FROM order_items WHERE order_id=?');       $items->execute([$order['id']]);
    $tracking = $db->prepare('SELECT * FROM delivery_tracking WHERE order_id=?'); $tracking->execute([$order['id']]);
    $events   = $db->prepare('SELECT * FROM tracking_events WHERE order_id=? ORDER BY happened_at ASC'); $events->execute([$order['id']]);

    echo json_encode([
        'order'    => $order,
        'items'    => $items->fetchAll(),
        'tracking' => $tracking->fetch() ?: null,
        'events'   => $events->fetchAll(),
    ]);
}

// GET /api/addresses
function addresses_list(): void {
    $u  = require_auth();
    $db = getDB();
    $st = $db->prepare('SELECT * FROM addresses WHERE user_id = ? ORDER BY is_default DESC, id DESC');
    $st->execute([$u['id']]);
    echo json_encode($st->fetchAll());
}

// POST /api/addresses
function addresses_save(): void {
    $u  = require_auth();
    $b  = body();
    $db = getDB();
    $db->prepare("
        INSERT INTO addresses (user_id, full_name, line1, line2, city, state, pincode, country, is_default)
        VALUES (?,?,?,?,?,?,?,?,1)
    ")->execute([$u['id'], $b['full_name'], $b['line1'], $b['line2'] ?? null, $b['city'], $b['state'], $b['pincode'], $b['country'] ?? 'India']);
    echo json_encode(['address_id' => (int)$db->lastInsertId()]);
}

// PUT /api/addresses/:id
function addresses_update(int $id): void {
    $u  = require_auth();
    $b  = body();
    $db = getDB();
    if (!empty($b['is_default'])) {
        $db->prepare('UPDATE addresses SET is_default=0 WHERE user_id=?')->execute([$u['id']]);
    }
    $db->prepare("
        UPDATE addresses SET full_name=?,line1=?,line2=?,city=?,state=?,pincode=?,country=?,is_default=?
        WHERE id=? AND user_id=?
    ")->execute([$b['full_name'],$b['line1'],$b['line2']??null,$b['city'],$b['state'],$b['pincode'],$b['country']??'India',!empty($b['is_default'])?1:0,$id,$u['id']]);
    echo json_encode(['message' => 'Address updated']);
}

// DELETE /api/addresses/:id
function addresses_delete(int $id): void {
    $u  = require_auth();
    $db = getDB();
    $db->prepare('DELETE FROM addresses WHERE id=? AND user_id=?')->execute([$id, $u['id']]);
    echo json_encode(['message' => 'Address deleted']);
}
