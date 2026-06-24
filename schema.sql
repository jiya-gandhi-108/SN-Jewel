CREATE DATABASE IF NOT EXISTS sn_jewel CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE sn_jewel;

-- ── Users ────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(100) NOT NULL,
  email         VARCHAR(191) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  phone         VARCHAR(20),
  avatar_url    VARCHAR(500),
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- ── Addresses ────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS addresses (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  full_name   VARCHAR(200),
  line1       VARCHAR(255),
  line2       VARCHAR(255),
  city        VARCHAR(100),
  state       VARCHAR(100),
  pincode     VARCHAR(20),
  country     VARCHAR(100) DEFAULT 'India',
  is_default  TINYINT(1) DEFAULT 0,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ── Categories ───────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS categories (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(100) NOT NULL,
  slug        VARCHAR(100) NOT NULL UNIQUE,
  image_url   VARCHAR(500),
  description TEXT
);

-- ── Products ─────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS products (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  name            VARCHAR(255) NOT NULL,
  slug            VARCHAR(255) NOT NULL UNIQUE,
  description     TEXT,
  category_id     INT,
  base_price      DECIMAL(10,2) NOT NULL,
  discount_pct    DECIMAL(5,2) DEFAULT 0,
  material        VARCHAR(100),
  weight_grams    DECIMAL(8,2),
  is_top_selling  TINYINT(1) DEFAULT 0,
  is_new_launch   TINYINT(1) DEFAULT 0,
  is_budget       TINYINT(1) DEFAULT 0,
  is_trending     TINYINT(1) DEFAULT 0,
  stock           INT DEFAULT 0,
  created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
);

-- ── Product Variants (colours / finishes) ────────────────────
CREATE TABLE IF NOT EXISTS product_variants (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  product_id   INT NOT NULL,
  colour_name  VARCHAR(100) NOT NULL,
  colour_hex   VARCHAR(7),
  stock        INT DEFAULT 0,
  extra_price  DECIMAL(10,2) DEFAULT 0,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);

-- ── Product Images ───────────────────────────────────────────
CREATE TABLE IF NOT EXISTS product_images (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  product_id  INT NOT NULL,
  variant_id  INT,                 -- NULL = shared across all variants
  image_url   VARCHAR(500) NOT NULL,
  sort_order  INT DEFAULT 0,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL
);

-- ── Cart ─────────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS cart_items (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  product_id  INT NOT NULL,
  variant_id  INT,
  quantity    INT NOT NULL DEFAULT 1,
  added_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cart (user_id, product_id, variant_id),
  FOREIGN KEY (user_id)    REFERENCES users(id)            ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id)         ON DELETE CASCADE,
  FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL
);

-- ── Orders ───────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS orders (
  id                   INT AUTO_INCREMENT PRIMARY KEY,
  user_id              INT NOT NULL,
  address_id           INT,
  status               ENUM('pending','paid','processing','shipped','out_for_delivery','delivered','cancelled','refunded') DEFAULT 'pending',
  payment_method       ENUM('cod','card','upi') NOT NULL,
  payment_status       ENUM('pending','paid','failed','refunded') DEFAULT 'pending',
  razorpay_order_id    VARCHAR(100),
  razorpay_payment_id  VARCHAR(100),
  subtotal             DECIMAL(10,2) NOT NULL,
  discount             DECIMAL(10,2) DEFAULT 0,
  shipping             DECIMAL(10,2) DEFAULT 0,
  tax                  DECIMAL(10,2) DEFAULT 0,
  total                DECIMAL(10,2) NOT NULL,
  notes                TEXT,
  placed_at            TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at           TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id)    REFERENCES users(id)     ON DELETE CASCADE,
  FOREIGN KEY (address_id) REFERENCES addresses(id) ON DELETE SET NULL
);

-- ── Order Items ──────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS order_items (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  order_id    INT NOT NULL,
  product_id  INT NOT NULL,
  variant_id  INT,
  name_snap   VARCHAR(255),
  image_snap  VARCHAR(500),
  colour_snap VARCHAR(100),
  quantity    INT NOT NULL,
  unit_price  DECIMAL(10,2) NOT NULL,
  FOREIGN KEY (order_id)   REFERENCES orders(id)           ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id)         ON DELETE CASCADE,
  FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL
);

-- ── Delivery Tracking ────────────────────────────────────────
CREATE TABLE IF NOT EXISTS delivery_tracking (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  order_id    INT NOT NULL UNIQUE,
  tracking_no VARCHAR(100),
  carrier     VARCHAR(100),
  status      VARCHAR(100),
  eta         DATE,
  updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
);

-- ── Tracking Events ──────────────────────────────────────────
CREATE TABLE IF NOT EXISTS tracking_events (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  order_id    INT NOT NULL,
  event_title VARCHAR(200),
  location    VARCHAR(200),
  happened_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
);

-- ── Reviews ──────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS reviews (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  product_id  INT NOT NULL,
  user_id     INT NOT NULL,
  rating      TINYINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
  title       VARCHAR(200),
  body        TEXT,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_review (product_id, user_id),
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE
);

-- ── Wishlist ─────────────────────────────────────────────────
CREATE TABLE IF NOT EXISTS wishlist (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  product_id  INT NOT NULL,
  added_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_wish (user_id, product_id),
  FOREIGN KEY (user_id)    REFERENCES users(id)    ON DELETE CASCADE,
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);

-- ── Seed Categories ──────────────────────────────────────────
INSERT IGNORE INTO categories (name, slug, image_url) VALUES
  ('Rings',      'rings',      'https://images.unsplash.com/photo-1605100804763-247f67b3557e?w=200'),
  ('Necklaces',  'necklaces',  'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?w=200'),
  ('Earrings',   'earrings',   'https://images.unsplash.com/photo-1535632066927-ab7c9ab60908?w=200'),
  ('Bracelets',  'bracelets',  'https://images.unsplash.com/photo-1611591437281-460bfbe1220a?w=200'),
  ('Anklets',    'anklets',    'https://images.unsplash.com/photo-1630985596898-4af35abb7f99?w=200'),
  ('Pendants',   'pendants',   'https://images.unsplash.com/photo-1573408301185-9519f94815b1?w=200'),
  ('Bangles',    'bangles',    'https://images.unsplash.com/photo-1573408308957-b6a0bc8c9e4a?w=200'),
  ('Sets',       'sets',       'https://images.unsplash.com/photo-1584302179602-e4c3d3fd629d?w=200');

-- ── Banners (home page strips, managed via CRM) ──────────────
CREATE TABLE IF NOT EXISTS banners (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  icon        VARCHAR(10)  DEFAULT '🎁',
  heading     VARCHAR(200) NOT NULL,
  body        TEXT,
  bg_color    VARCHAR(20)  DEFAULT '#1A1200',
  text_color  VARCHAR(20)  DEFAULT '#FAF7F2',
  is_active   TINYINT(1)   DEFAULT 1,
  sort_order  INT          DEFAULT 1,
  created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  updated_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);


UPDATE categories SET image_url = 'https://images.unsplash.com/photo-1651395835317-d2868e8ebcac?q=80&w=1794&auto=format&fit=crop&ixlib=rb-4.1.0&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D' WHERE id = 5;
UPDATE categories SET image_url = 'https://plus.unsplash.com/premium_photo-1681276170092-446cd1b5b32d?q=80&w=688&auto=format&fit=crop&ixlib=rb-4.1.0&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D' WHERE id = 6;
UPDATE categories SET image_url = 'https://images.unsplash.com/photo-1770399821052-78e8244290d3?q=80&w=627&auto=format&fit=crop&ixlib=rb-4.1.0&ixid=M3wxMjA3fDB8MHxwaG90by1wYWdlfHx8fGVufDB8fHx8fA%3D%3D' WHERE id = 7;