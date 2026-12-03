-- Nivis Labs shop backend schema (MySQL 5.7+ / MariaDB 10.3+)
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS categories (
  id INT AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL UNIQUE,
  name VARCHAR(190) NOT NULL,
  url_key VARCHAR(190) NOT NULL UNIQUE,
  parent_id INT NULL,
  description TEXT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  status TINYINT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS products (
  id INT AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL UNIQUE,
  sku VARCHAR(120) NOT NULL UNIQUE,
  name VARCHAR(255) NOT NULL,
  url_key VARCHAR(190) NOT NULL UNIQUE,
  subtitle VARCHAR(500) NULL,
  short_description TEXT NULL,
  description MEDIUMTEXT NULL,
  price DECIMAL(12,2) NOT NULL DEFAULT 0,          -- selling price (what the customer pays, GST inclusive)
  mrp DECIMAL(12,2) NULL,                          -- optional strike-through price
  qty INT NOT NULL DEFAULT 0,
  manage_stock TINYINT NOT NULL DEFAULT 1,
  weight_grams INT NOT NULL DEFAULT 200,
  concern VARCHAR(190) NULL,
  ingredient VARCHAR(190) NULL,
  product_type VARCHAR(190) NULL,
  size VARCHAR(60) NULL,
  stars DECIMAL(2,1) NULL,
  reviews_count INT NULL,
  bought_tag VARCHAR(120) NULL,
  link VARCHAR(255) NULL,
  status TINYINT NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_categories (
  product_id INT NOT NULL,
  category_id INT NOT NULL,
  is_primary TINYINT NOT NULL DEFAULT 0,
  PRIMARY KEY (product_id, category_id),
  CONSTRAINT fk_pc_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_pc_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_images (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  path VARCHAR(500) NOT NULL,                      -- "/assets/catalog/..." or a full https URL
  sort_order INT NOT NULL DEFAULT 0,
  CONSTRAINT fk_img_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_attributes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  code VARCHAR(80) NOT NULL,
  name VARCHAR(120) NOT NULL,
  value VARCHAR(500) NOT NULL,
  CONSTRAINT fk_attr_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customers (
  id INT AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL UNIQUE,
  full_name VARCHAR(190) NOT NULL,
  email VARCHAR(254) NULL UNIQUE,
  phone VARCHAR(20) NULL UNIQUE,
  password_hash VARCHAR(255) NULL,
  status TINYINT NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customer_addresses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL UNIQUE,
  customer_id INT NOT NULL,
  full_name VARCHAR(190) NULL,
  telephone VARCHAR(30) NULL,
  address_1 VARCHAR(255) NULL,
  address_2 VARCHAR(255) NULL,
  city VARCHAR(120) NULL,
  province VARCHAR(60) NULL,
  country CHAR(2) NOT NULL DEFAULT 'IN',
  postcode VARCHAR(20) NULL,
  is_default TINYINT NOT NULL DEFAULT 0,
  CONSTRAINT fk_addr_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customer_tokens (
  token_hash CHAR(64) PRIMARY KEY,
  customer_id INT NOT NULL,
  type VARCHAR(10) NOT NULL,                       -- access | refresh | reset
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (customer_id),
  CONSTRAINT fk_tok_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS otp_challenges (
  id CHAR(36) PRIMARY KEY,
  phone VARCHAR(20) NOT NULL,
  purpose VARCHAR(20) NOT NULL,
  code_hash CHAR(64) NOT NULL,
  attempts INT NOT NULL DEFAULT 0,
  used TINYINT NOT NULL DEFAULT 0,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (phone, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS coupons (
  id INT AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL UNIQUE,
  description VARCHAR(255) NULL,
  discount_type VARCHAR(10) NOT NULL DEFAULT 'percent', -- percent | fixed
  discount_value DECIMAL(12,2) NOT NULL DEFAULT 0,
  max_discount DECIMAL(12,2) NULL,
  min_subtotal DECIMAL(12,2) NULL,
  free_shipping TINYINT NOT NULL DEFAULT 0,
  usage_limit INT NULL,
  used_count INT NOT NULL DEFAULT 0,
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  status TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS carts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL UNIQUE,
  customer_id INT NULL,
  customer_full_name VARCHAR(190) NULL,
  customer_email VARCHAR(254) NULL,
  customer_phone VARCHAR(30) NULL,
  coupon VARCHAR(60) NULL,
  billing_address JSON NULL,
  shipping_address JSON NULL,
  shipping_method_code VARCHAR(60) NULL,
  payment_method_code VARCHAR(40) NULL,
  payment_method_name VARCHAR(120) NULL,
  status TINYINT NOT NULL DEFAULT 1,               -- 1 active, 0 converted to order
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cart_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL UNIQUE,
  cart_id INT NOT NULL,
  product_id INT NOT NULL,
  qty INT NOT NULL DEFAULT 1,
  CONSTRAINT fk_ci_cart FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE CASCADE,
  CONSTRAINT fk_ci_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS orders (
  id INT AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL UNIQUE,
  order_number VARCHAR(20) NOT NULL UNIQUE,
  cart_id INT NULL,
  customer_id INT NULL,
  customer_full_name VARCHAR(190) NULL,
  customer_email VARCHAR(254) NULL,
  customer_phone VARCHAR(30) NULL,
  currency CHAR(3) NOT NULL DEFAULT 'INR',
  coupon VARCHAR(60) NULL,
  sub_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
  shipping_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
  grand_total DECIMAL(12,2) NOT NULL DEFAULT 0,
  total_qty INT NOT NULL DEFAULT 0,
  total_weight_grams INT NOT NULL DEFAULT 0,
  shipping_method_code VARCHAR(60) NULL,
  shipping_method_name VARCHAR(120) NULL,
  payment_method_code VARCHAR(40) NULL,
  payment_method_name VARCHAR(120) NULL,
  billing_address JSON NULL,
  shipping_address JSON NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'new',             -- new | processing | shipped | delivered | completed | canceled
  payment_status VARCHAR(30) NOT NULL DEFAULT 'pending', -- pending | paid | failed | refunded | cod
  shipment_status VARCHAR(30) NOT NULL DEFAULT 'pending',-- pending | created | shipped | delivered | canceled
  razorpay_order_id VARCHAR(60) NULL,
  razorpay_payment_id VARCHAR(60) NULL,
  shiprocket_order_id VARCHAR(40) NULL,
  shiprocket_shipment_id VARCHAR(40) NULL,
  shiprocket_awb VARCHAR(60) NULL,
  shiprocket_courier VARCHAR(120) NULL,
  shiprocket_status VARCHAR(120) NULL,
  shiprocket_error VARCHAR(500) NULL,
  shipping_note TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX (customer_id),
  INDEX (razorpay_order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  product_id INT NULL,
  product_sku VARCHAR(120) NOT NULL,
  product_name VARCHAR(255) NOT NULL,
  thumbnail VARCHAR(500) NULL,
  qty INT NOT NULL,
  price DECIMAL(12,2) NOT NULL,
  line_total DECIMAL(12,2) NOT NULL,
  weight_grams INT NOT NULL DEFAULT 0,
  CONSTRAINT fk_oi_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS order_activities (
  id INT AUTO_INCREMENT PRIMARY KEY,
  order_id INT NOT NULL,
  comment VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_oa_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  name VARCHAR(80) PRIMARY KEY,
  value TEXT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(254) NOT NULL UNIQUE,
  full_name VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS widgets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  uuid CHAR(36) NOT NULL UNIQUE,
  name VARCHAR(190) NOT NULL,
  type VARCHAR(60) NOT NULL DEFAULT 'slider',
  settings JSON NULL,
  status TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO settings (name, value) VALUES
  ('shipping_flat_rate', '60'),
  ('shipping_free_above', '499'),
  ('cod_enabled', '0'),
  ('cod_fee', '0'),
  ('store_name', 'Nivis Labs');
