<?php
// ── CRM Controller ────────────────────────────────

// ── Products ──────────────────────────────────────
function crm_products_list(): void {
    require_admin();
    $db = getDB();
    echo json_encode($db->query("
        SELECT p.*,
          c.name AS category_name,
          (SELECT GROUP_CONCAT(pc.category_id) FROM product_categories pc WHERE pc.product_id=p.id) AS extra_category_ids,
          (SELECT COUNT(*) FROM product_images pi2 WHERE pi2.product_id=p.id) AS image_count,
          (SELECT COUNT(*) FROM product_variants pv WHERE pv.product_id=p.id) AS variant_count,
          COALESCE((SELECT AVG(r.rating) FROM reviews r WHERE r.product_id=p.id),0) AS avg_rating,
          COALESCE((SELECT SUM(oi.quantity) FROM order_items oi WHERE oi.product_id=p.id),0) AS total_sold,
          (SELECT image_url FROM product_images pi3
           WHERE pi3.product_id=p.id AND pi3.variant_id IS NULL
           ORDER BY pi3.sort_order LIMIT 1) AS primary_image
        FROM products p
        LEFT JOIN categories c ON c.id=p.category_id
        ORDER BY p.created_at DESC
    ")->fetchAll());
}

function crm_products_create(): void {
    require_admin();
    $b  = body();
    $db = getDB();
    try {
        $db->prepare("
            INSERT INTO products (name,slug,description,category_id,bridal_collection,base_price,discount_pct,
              material,weight_grams,is_bestseller,is_new_launch,is_trending,stock)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)
        ")->execute([
            $b['name'], $b['slug'], $b['description'] ?? null, $b['category_id'],
            !empty($b['bridal_collection']) ? $b['bridal_collection'] : null,
            $b['base_price'], $b['discount_pct'] ?? 0,
            $b['material'] ?? null, $b['weight_grams'] ?? null,
            $b['is_bestseller'] ? 1 : 0, $b['is_new_launch'] ? 1 : 0,
            $b['is_trending'] ? 1 : 0,
            $b['stock'] ?? 0,
        ]);
        $newId = (int)$db->lastInsertId();
        // Sync multi-categories
        if (!empty($b['extra_category_ids']) && is_array($b['extra_category_ids'])) {
            $db->prepare('DELETE FROM product_categories WHERE product_id=?')->execute([$newId]);
            foreach ($b['extra_category_ids'] as $cid) {
                try { $db->prepare('INSERT IGNORE INTO product_categories (product_id,category_id) VALUES (?,?)')->execute([$newId,(int)$cid]); } catch(Exception $e){}
            }
        }
        http_response_code(201);
        echo json_encode(['id' => $newId, 'message' => 'Product created']);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') { http_response_code(409); echo json_encode(['message' => 'Slug already exists']); }
        else { http_response_code(500); echo json_encode(['message' => 'Server error']); }
    }
}

function crm_products_update(int $id): void {
    require_admin();
    $b  = body();
    $db = getDB();
    $db->prepare("
        UPDATE products SET name=?,slug=?,description=?,category_id=?,bridal_collection=?,base_price=?,discount_pct=?,
          material=?,weight_grams=?,is_bestseller=?,is_new_launch=?,is_trending=?,stock=?
        WHERE id=?
    ")->execute([
        $b['name'], $b['slug'], $b['description'] ?? null, $b['category_id'],
        !empty($b['bridal_collection']) ? $b['bridal_collection'] : null,
        $b['base_price'], $b['discount_pct'] ?? 0,
        $b['material'] ?? null, $b['weight_grams'] ?? null,
        $b['is_bestseller'] ? 1 : 0, $b['is_new_launch'] ? 1 : 0,
        $b['is_trending'] ? 1 : 0,
        $b['stock'] ?? 0, $id,
    ]);
    // Sync multi-categories
    if (isset($b['extra_category_ids']) && is_array($b['extra_category_ids'])) {
        $db->prepare('DELETE FROM product_categories WHERE product_id=?')->execute([$id]);
        foreach ($b['extra_category_ids'] as $cid) {
            try { $db->prepare('INSERT IGNORE INTO product_categories (product_id,category_id) VALUES (?,?)')->execute([$id,(int)$cid]); } catch(Exception $e){}
        }
    }
    echo json_encode(['message' => 'Product updated']);
}

function crm_products_delete(int $id): void {
    require_admin();
    $db = getDB();
    $db->prepare('DELETE FROM products WHERE id=?')->execute([$id]);
    echo json_encode(['message' => 'Product deleted']);
}

// ── Images ────────────────────────────────────────
function crm_images_get(int $productId): void {
    require_admin();
    $db = getDB();
    $st = $db->prepare('SELECT * FROM product_images WHERE product_id=? ORDER BY variant_id, sort_order');
    $st->execute([$productId]);
    echo json_encode($st->fetchAll());
}

function crm_images_add(int $productId): void {
    require_admin();
    $b  = body();
    $db = getDB();
    $db->prepare('INSERT INTO product_images (product_id,variant_id,image_url,sort_order) VALUES (?,?,?,?)')
       ->execute([$productId, $b['variant_id'] ?? null, $b['image_url'], $b['sort_order'] ?? 1]);
    http_response_code(201);
    echo json_encode(['id' => (int)$db->lastInsertId(), 'message' => 'Image added']);
}

function crm_images_delete(int $id): void {
    require_admin();
    $db = getDB();
    $db->prepare('DELETE FROM product_images WHERE id=?')->execute([$id]);
    echo json_encode(['message' => 'Image deleted']);
}

// ── Variants ──────────────────────────────────────
function crm_variants_get(int $productId): void {
    require_admin();
    $db = getDB();
    $st = $db->prepare('SELECT * FROM product_variants WHERE product_id=?');
    $st->execute([$productId]);
    echo json_encode($st->fetchAll());
}

function crm_variants_add(int $productId): void {
    require_admin();
    $b  = body();
    $db = getDB();
    $db->prepare('INSERT INTO product_variants (product_id,colour_name,colour_hex,stock,extra_price) VALUES (?,?,?,?,?)')
       ->execute([$productId, $b['colour_name'], $b['colour_hex'] ?? null, $b['stock'] ?? 0, $b['extra_price'] ?? 0]);
    http_response_code(201);
    echo json_encode(['id' => (int)$db->lastInsertId(), 'message' => 'Variant added']);
}

function crm_variants_update(int $id): void {
    require_admin();
    $b  = body();
    $db = getDB();
    $db->prepare('UPDATE product_variants SET colour_name=?,colour_hex=?,stock=?,extra_price=? WHERE id=?')
       ->execute([$b['colour_name'], $b['colour_hex'] ?? null, $b['stock'] ?? 0, $b['extra_price'] ?? 0, $id]);
    echo json_encode(['message' => 'Variant updated']);
}

function crm_variants_delete(int $id): void {
    require_admin();
    $db = getDB();
    $db->prepare('DELETE FROM product_variants WHERE id=?')->execute([$id]);
    echo json_encode(['message' => 'Variant deleted']);
}

// ── Orders ────────────────────────────────────────
function crm_orders_list(): void {
    require_admin();
    $db = getDB();
    echo json_encode($db->query("
        SELECT o.*, u.username, u.email, a.city, a.state, a.pincode
        FROM orders o
        JOIN users u ON u.id=o.user_id
        LEFT JOIN addresses a ON a.id=o.address_id
        ORDER BY o.placed_at DESC
        LIMIT 200
    ")->fetchAll());
}

function crm_orders_update_status(int $id): void {
    require_admin();
    $status = body()['status'] ?? '';
    $db     = getDB();
    $db->prepare('UPDATE orders SET status=? WHERE id=?')->execute([$status, $id]);
    $db->prepare('INSERT INTO tracking_events (order_id, event_title, location) VALUES (?,?,?)')->execute([$id, "Order $status", 'SN Jewel Fulfilment Centre']);
    $db->prepare('UPDATE delivery_tracking SET status=?, updated_at=NOW() WHERE order_id=?')->execute([$status, $id]);
    echo json_encode(['message' => 'Status updated']);
}

// ── Analytics ─────────────────────────────────────
function crm_analytics_overview(): void {
    require_admin();
    $db = getDB();

    $ord  = $db->query('SELECT COUNT(*) AS v FROM orders')->fetch()['v'];
    $rev  = $db->query("SELECT COALESCE(SUM(total),0) AS v FROM orders WHERE payment_status='paid'")->fetch()['v'];
    $usr  = $db->query('SELECT COUNT(*) AS v FROM users')->fetch()['v'];
    $prd  = $db->query('SELECT COUNT(*) AS v FROM products')->fetch()['v'];
    $pend = $db->query("SELECT COUNT(*) AS v FROM orders WHERE status='pending'")->fetch()['v'];
    $avg  = $db->query("SELECT COALESCE(AVG(total),0) AS v FROM orders WHERE payment_status='paid'")->fetch()['v'];

    $revenueByDay = $db->query("
        SELECT DATE_FORMAT(placed_at,'%d %b') AS day,
               COALESCE(SUM(total),0) AS revenue, COUNT(*) AS orders
        FROM orders
        WHERE placed_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(placed_at) ORDER BY DATE(placed_at) ASC
    ")->fetchAll();

    $revenueByMonth = $db->query("
        SELECT DATE_FORMAT(placed_at,'%b %Y') AS month,
               COALESCE(SUM(total),0) AS revenue, COUNT(*) AS orders
        FROM orders
        WHERE placed_at >= DATE_SUB(NOW(), INTERVAL 6 MONTH)
        GROUP BY YEAR(placed_at), MONTH(placed_at)
        ORDER BY YEAR(placed_at), MONTH(placed_at)
    ")->fetchAll();

    echo json_encode([
        'total_orders'   => (int)$ord,
        'total_revenue'  => (float)$rev,
        'total_users'    => (int)$usr,
        'total_products' => (int)$prd,
        'pending_orders' => (int)$pend,
        'avg_order'      => number_format((float)$avg, 2),
        'revenueByDay'   => $revenueByDay,
        'revenueByMonth' => $revenueByMonth,
    ]);
}

function crm_analytics_products(): void {
    require_admin();
    $db = getDB();
    $topSold  = $db->query("
        SELECT p.id, p.name, p.base_price,
               COALESCE(SUM(oi.quantity),0) AS units_sold,
               COALESCE(SUM(oi.quantity * oi.unit_price),0) AS revenue,
               COALESCE(AVG(r.rating),0) AS avg_rating
        FROM products p
        LEFT JOIN order_items oi ON oi.product_id=p.id
        LEFT JOIN reviews r ON r.product_id=p.id
        GROUP BY p.id ORDER BY units_sold DESC LIMIT 10
    ")->fetchAll();
    $lowStock = $db->query('SELECT id, name, stock FROM products WHERE stock < 5 ORDER BY stock ASC')->fetchAll();
    $byCat    = $db->query("
        SELECT c.name AS category, COUNT(DISTINCT p.id) AS products,
               COALESCE(SUM(oi.quantity),0) AS units_sold
        FROM categories c
        LEFT JOIN products p ON p.category_id=c.id
        LEFT JOIN order_items oi ON oi.product_id=p.id
        GROUP BY c.id ORDER BY units_sold DESC
    ")->fetchAll();
    echo json_encode(compact('topSold', 'lowStock', 'byCat'));
}

function crm_analytics_orders(): void {
    require_admin();
    $db = getDB();
    try { $byCity = $db->query("
        SELECT a.city, a.state, COUNT(o.id) AS order_count, COALESCE(SUM(o.total),0) AS revenue
        FROM orders o JOIN addresses a ON a.id=o.address_id
        GROUP BY a.city, a.state ORDER BY order_count DESC LIMIT 15
    ")->fetchAll(); } catch (Exception $e) { $byCity = []; }
    $byPayment = $db->query("SELECT payment_method, COUNT(*) AS count, COALESCE(SUM(total),0) AS revenue FROM orders GROUP BY payment_method")->fetchAll();
    $byStatus  = $db->query("SELECT status, COUNT(*) AS count FROM orders GROUP BY status")->fetchAll();
    $recent    = $db->query("
        SELECT o.id, o.total, o.status, o.payment_method, o.placed_at,
               u.username, u.email, a.city, a.state
        FROM orders o JOIN users u ON u.id=o.user_id LEFT JOIN addresses a ON a.id=o.address_id
        ORDER BY o.placed_at DESC LIMIT 20
    ")->fetchAll();
    echo json_encode(compact('byCity','byPayment','byStatus','recent'));
}

function crm_analytics_customers(): void {
    require_admin();
    $db = getDB();
    $topCustomers = $db->query("
        SELECT u.id, u.username, u.email, u.created_at,
               COUNT(o.id) AS total_orders, COALESCE(SUM(o.total),0) AS total_spent
        FROM users u LEFT JOIN orders o ON o.user_id=u.id AND o.payment_status='paid'
        GROUP BY u.id ORDER BY total_spent DESC LIMIT 20
    ")->fetchAll();
    $newUsers = $db->query("
        SELECT DATE(created_at) AS day, COUNT(*) AS signups
        FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY DATE(created_at) ORDER BY day ASC
    ")->fetchAll();
    echo json_encode(compact('topCustomers', 'newUsers'));
}

// ── CRM: Categories ───────────────────────────────
function crm_categories_list(): void {
    require_admin();
    $db = getDB();
    echo json_encode($db->query("
        SELECT c.*, COUNT(p.id) AS product_count
        FROM categories c
        LEFT JOIN products p ON p.category_id = c.id
        GROUP BY c.id
        ORDER BY c.name ASC
    ")->fetchAll());
}

function crm_categories_create(): void {
    require_admin();
    $b  = body();
    if (empty($b['name'])) { http_response_code(400); echo json_encode(['message' => 'Name required']); return; }
    $slug = $b['slug'] ?? strtolower(preg_replace('/[^a-z0-9]+/i', '-', trim($b['name'])));
    $db = getDB();
    try {
        $db->prepare("INSERT INTO categories (name, slug, image_url, description) VALUES (?,?,?,?)")
           ->execute([$b['name'], $slug, $b['image_url'] ?? null, $b['description'] ?? null]);
        http_response_code(201);
        echo json_encode(['id' => (int)$db->lastInsertId(), 'slug' => $slug, 'message' => 'Category created']);
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') { http_response_code(409); echo json_encode(['message' => 'Slug already exists']); }
        else { http_response_code(500); echo json_encode(['message' => 'Server error']); }
    }
}

function crm_categories_update(int $id): void {
    require_admin();
    $b  = body();
    $db = getDB();
    $db->prepare("UPDATE categories SET name=?, slug=?, image_url=?, description=? WHERE id=?")
       ->execute([$b['name'], $b['slug'], $b['image_url'] ?? null, $b['description'] ?? null, $id]);
    echo json_encode(['message' => 'Category updated']);
}

function crm_categories_delete(int $id): void {
    require_admin();
    $db = getDB();
    $count = $db->prepare("SELECT COUNT(*) FROM products WHERE category_id=?");
    $count->execute([$id]);
    if ((int)$count->fetchColumn() > 0) {
        http_response_code(400);
        echo json_encode(['message' => 'Cannot delete category with existing products. Reassign or delete products first.']);
        return;
    }
    $db->prepare("DELETE FROM categories WHERE id=?")->execute([$id]);
    echo json_encode(['message' => 'Category deleted']);
}
