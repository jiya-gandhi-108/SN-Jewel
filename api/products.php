<?php
// ── Products Controller ───────────────────────────

function products_list(): void {
    $category = $_GET['category'] ?? null;
    $sort     = $_GET['sort']     ?? null;
    $search   = $_GET['search']   ?? null;
    $page     = max(1, (int)($_GET['page']  ?? 1));
    $limit    = max(1, (int)($_GET['limit'] ?? 12));
    $offset   = ($page - 1) * $limit;

    $where  = 'WHERE 1=1';
    $params = [];

    if ($category) {
        $where .= ' AND (c.slug = ? OR EXISTS (
            SELECT 1 FROM product_categories pc2
            JOIN categories c2 ON c2.id = pc2.category_id
            WHERE pc2.product_id = p.id AND c2.slug = ?
        ))';
        $params[] = $category; $params[] = $category;
    }
    
    // Bridal subcollection filter
    $bridal_collection = $_GET['bridal_collection'] ?? null;
    if ($bridal_collection && in_array($bridal_collection, ['men','women'])) {
        $where .= ' AND p.bridal_collection = ?'; $params[] = $bridal_collection;
    }
    if ($search)   { $where .= ' AND (p.name LIKE ? OR p.description LIKE ?)'; $params[] = "%$search%"; $params[] = "%$search%"; }

    $orderBy = 'ORDER BY p.created_at DESC';
    if ($sort === 'price_asc')  $orderBy = 'ORDER BY final_price ASC';
    if ($sort === 'price_desc') $orderBy = 'ORDER BY final_price DESC';
    if ($sort === 'rating')     $orderBy = 'ORDER BY avg_rating DESC';

    $sql = "
        SELECT p.id, p.name, p.slug, p.base_price, p.discount_pct,
               ROUND(p.base_price * (1 - p.discount_pct/100), 2) AS final_price,
               p.is_top_selling, p.is_new_launch, p.is_budget, p.is_trending,
               COALESCE(p.is_bestseller, p.is_top_selling, 0) AS is_bestseller,
               p.stock, c.name AS category_name, c.slug AS category_slug,
               COALESCE(AVG(r.rating),0) AS avg_rating,
               COUNT(DISTINCT r.id)      AS review_count,
               (SELECT image_url FROM product_images pi2
                WHERE pi2.product_id = p.id AND pi2.variant_id IS NULL
                ORDER BY pi2.sort_order LIMIT 1) AS primary_image
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN reviews r    ON r.product_id = p.id
        $where
        GROUP BY p.id
        $orderBy
        LIMIT ? OFFSET ?
    ";

    $db = getDB();
    $p  = array_merge($params, [$limit, $offset]);
    $st = $db->prepare($sql);
    // Bind LIMIT and OFFSET as integers explicitly (required for MariaDB)
    $paramCount = count($params);
    foreach ($params as $i => $val) {
        $st->bindValue($i + 1, $val);
    }
    $st->bindValue($paramCount + 1, $limit, PDO::PARAM_INT);
    $st->bindValue($paramCount + 2, $offset, PDO::PARAM_INT);
    $st->execute();
    $rows = $st->fetchAll();

    // Attach images
    if ($rows) {
        $ids = array_column($rows, 'id');
        $in  = implode(',', array_fill(0, count($ids), '?'));
        $st2 = $db->prepare("SELECT product_id, variant_id, image_url FROM product_images WHERE product_id IN ($in) ORDER BY sort_order");
        $st2->execute($ids);
        $imgs = $st2->fetchAll();
        foreach ($rows as &$prod) {
            $prod['images'] = array_column(
                array_filter($imgs, fn($i) => $i['product_id'] == $prod['id'] && !$i['variant_id']),
                'image_url'
            );
        }
    }

    $stCount = $db->prepare("SELECT COUNT(DISTINCT p.id) AS total FROM products p LEFT JOIN categories c ON c.id=p.category_id $where");
    $stCount->execute($params);
    $total = (int)$stCount->fetch()['total'];

    echo json_encode(['products' => $rows, 'total' => $total, 'page' => $page, 'limit' => $limit]);
}

function products_get(string $slug): void {
    $db = getDB();

    // Check if bridal_collection column exists (migration may not have run)
    try {
        $cols = $db->query("SHOW COLUMNS FROM products LIKE 'bridal_collection'")->fetchAll();
        $hasBridal = count($cols) > 0;
    } catch (Exception $e) { $hasBridal = false; }
    $bridalCol = $hasBridal ? ', p.bridal_collection' : '';

    $st = $db->prepare("
        SELECT p.*$bridalCol, c.name AS category_name, c.slug AS category_slug,
               COALESCE(AVG(r.rating),0) AS avg_rating,
               COUNT(DISTINCT r.id) AS review_count
        FROM products p
        LEFT JOIN categories c ON c.id = p.category_id
        LEFT JOIN reviews r    ON r.product_id = p.id
        WHERE p.slug = ?
        GROUP BY p.id
    ");
    $st->execute([$slug]);
    $product = $st->fetch();
    if (!$product) { http_response_code(404); echo json_encode(['message' => 'Product not found']); return; }

    $st2 = $db->prepare('SELECT * FROM product_variants WHERE product_id = ?');
    $st2->execute([$product['id']]); $variants = $st2->fetchAll();

    $st3 = $db->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY sort_order');
    $st3->execute([$product['id']]); $images = $st3->fetchAll();

    $st4 = $db->prepare("
        SELECT p2.id, p2.name, p2.slug, p2.base_price, p2.discount_pct,
               ROUND(p2.base_price*(1-p2.discount_pct/100),2) AS final_price,
               (SELECT image_url FROM product_images pi3
                WHERE pi3.product_id=p2.id AND pi3.variant_id IS NULL
                ORDER BY pi3.sort_order LIMIT 1) AS primary_image,
               COALESCE(AVG(r2.rating),0) AS avg_rating
        FROM products p2
        LEFT JOIN reviews r2 ON r2.product_id = p2.id
        WHERE p2.category_id = ? AND p2.id != ?
        GROUP BY p2.id
        LIMIT 6
    ");
    $st4->bindValue(1, $product['category_id'], PDO::PARAM_INT);
    $st4->bindValue(2, $product['id'], PDO::PARAM_INT);
    $st4->execute(); $related = $st4->fetchAll();

    // Attach all images to related products (needed for card carousel)
    if ($related) {
        $relIds = array_column($related, 'id');
        $inRel  = implode(',', array_fill(0, count($relIds), '?'));
        $stRelImgs = $db->prepare("SELECT product_id, image_url FROM product_images WHERE product_id IN ($inRel) AND variant_id IS NULL ORDER BY sort_order");
        $stRelImgs->execute($relIds);
        $relImgs = $stRelImgs->fetchAll();
        foreach ($related as &$rp) {
            $rp['images'] = array_values(array_column(
                array_filter($relImgs, function($img) use ($rp) { return $img['product_id'] == $rp['id']; }),
                'image_url'
            ));
        }
        unset($rp);
    }

    // Get extra category ids (table may not exist yet)
    try {
        $stExtra = $db->prepare('SELECT category_id FROM product_extra_categories WHERE product_id=?');
        $stExtra->execute([$product['id']]);
        $product['extra_category_ids'] = array_column($stExtra->fetchAll(), 'category_id');
    } catch (Exception $e) {
        $product['extra_category_ids'] = [];
    }

    echo json_encode(compact('product', 'variants', 'images', 'related'));
}

function products_search(): void {
    $q = $_GET['q'] ?? '';
    if (strlen($q) < 2) { echo json_encode([]); return; }
    $db = getDB();
    $st = $db->prepare("
        SELECT p.id, p.name, p.slug,
               ROUND(p.base_price*(1-p.discount_pct/100),2) AS final_price,
               (SELECT image_url FROM product_images pi2
                WHERE pi2.product_id=p.id AND pi2.variant_id IS NULL
                ORDER BY pi2.sort_order LIMIT 1) AS primary_image
        FROM products p
        WHERE p.name LIKE ? OR p.description LIKE ?
        LIMIT 8
    ");
    $st->execute(["%$q%", "%$q%"]);
    echo json_encode($st->fetchAll());
}

function categories_list(): void {
    $db = getDB();
    echo json_encode($db->query('SELECT * FROM categories')->fetchAll());
}
