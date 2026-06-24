<?php
// ── Upload Controller ─────────────────────────────

function _upload_dir(): string {
    $dir = __DIR__ . '/../uploads/products';
    if (!is_dir($dir)) mkdir($dir, 0755, true);
    return $dir;
}

function _public_url(string $filename): string {
    return rtrim(SITE_URL, '/') . '/uploads/products/' . $filename;
}

function _handle_file(array $file): string {
    $allowed = ['jpg','jpeg','png','webp','gif'];
    $ext     = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed)) throw new Exception('Only image files are allowed');
    if ($file['size'] > 10 * 1024 * 1024) throw new Exception('File too large (max 10MB)');

    $filename = time() . '-' . rand(100000, 999999) . '.' . $ext;
    $dest     = _upload_dir() . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $dest)) throw new Exception('Upload failed');
    return $filename;
}

// POST /api/upload/image
function upload_single(): void {
    require_admin();
    if (empty($_FILES['image'])) { http_response_code(400); echo json_encode(['message' => 'No file uploaded']); return; }

    try {
        $filename   = _handle_file($_FILES['image']);
        $url        = _public_url($filename);
        $product_id = $_POST['product_id'] ?? null;
        $variant_id = $_POST['variant_id'] ?? null;

        if ($product_id) {
            $db = getDB();
            // Auto-increment sort_order
            $st = $db->prepare('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM product_images WHERE product_id = ?');
            $st->execute([$product_id]);
            $sort_order = (int)$st->fetchColumn();
            $db->prepare('INSERT INTO product_images (product_id, variant_id, image_url, sort_order) VALUES (?,?,?,?)')
               ->execute([$product_id, $variant_id ?: null, $url, $sort_order]);
        } else {
            $sort_order = 1;
        }

        echo json_encode(['url' => $url, 'filename' => $filename, 'message' => 'Image uploaded successfully']);
    } catch (Exception $e) {
        http_response_code(500); echo json_encode(['message' => $e->getMessage()]);
    }
}

// POST /api/upload/images
function upload_multiple(): void {
    require_admin();
    if (empty($_FILES['images'])) { http_response_code(400); echo json_encode(['message' => 'No files uploaded']); return; }

    try {
        $urls = [];
        // Normalize $_FILES['images'] to array of single files
        $files = $_FILES['images'];
        $count = count($files['name']);
        for ($i = 0; $i < $count; $i++) {
            $single = [
                'name'     => $files['name'][$i],
                'tmp_name' => $files['tmp_name'][$i],
                'size'     => $files['size'][$i],
                'error'    => $files['error'][$i],
            ];
            $filename = _handle_file($single);
            $urls[]   = _public_url($filename);
        }
        echo json_encode(['urls' => $urls, 'message' => count($urls) . ' images uploaded']);
    } catch (Exception $e) {
        http_response_code(500); echo json_encode(['message' => $e->getMessage()]);
    }
}
