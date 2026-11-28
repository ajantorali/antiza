-- BusinessFlow ERP consolidated fresh-install schema
-- MySQL 8.0+ / MariaDB version supporting JSON and CHECK-compatible DDL.
-- Select the target database in phpMyAdmin before importing this file, or run:
--   mysql -u USER -p DATABASE_NAME < database/full_schema.sql
-- This is for a NEW EMPTY database only. Existing installations must use database/migrate.php.
-- No business/user rows, passwords, courier API credentials, or uploaded files are included.
SET NAMES utf8mb4;
SET time_zone = '+00:00';

CREATE TABLE users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(150) NOT NULL,
  email VARCHAR(190) NULL,
  phone VARCHAR(32) NULL,
  password_hash VARCHAR(255) NOT NULL,
  avatar_path VARCHAR(255) NULL,
  email_verified_at DATETIME NULL,
  status ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_phone (phone)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE password_resets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_password_reset_token (token_hash),
  KEY idx_password_reset_user (user_id),
  CONSTRAINT fk_password_reset_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE email_verifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  verified_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_email_verification_token (token_hash),
  CONSTRAINT fk_email_verification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE businesses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(180) NOT NULL,
  slug VARCHAR(180) NOT NULL,
  business_type VARCHAR(80) NOT NULL,
  country CHAR(2) NOT NULL DEFAULT 'BD',
  currency CHAR(3) NOT NULL DEFAULT 'BDT',
  timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Dhaka',
  phone VARCHAR(32) NULL,
  email VARCHAR(190) NULL,
  address TEXT NULL,
  logo_path VARCHAR(255) NULL,
  status ENUM('active','suspended','pending') NOT NULL DEFAULT 'active',
  suspension_reason VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_business_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE roles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  slug VARCHAR(80) NOT NULL,
  is_system TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_role_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE permissions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  slug VARCHAR(120) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_permission_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE role_permissions (
  role_id BIGINT UNSIGNED NOT NULL,
  permission_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (role_id, permission_id),
  CONSTRAINT fk_role_permission_role FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE,
  CONSTRAINT fk_role_permission_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE business_users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  role_id BIGINT UNSIGNED NOT NULL,
  status ENUM('active','inactive','invited') NOT NULL DEFAULT 'active',
  invited_at DATETIME NULL,
  joined_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_business_user (business_id, user_id),
  KEY idx_business_user_user (user_id),
  CONSTRAINT fk_business_user_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_business_user_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_business_user_role FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE user_sessions (
  id CHAR(64) NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_user_session_user (user_id),
  CONSTRAINT fk_user_session_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  identity_hash CHAR(64) NOT NULL,
  ip_address VARCHAR(45) NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_login_attempt_key_time (identity_hash, attempted_at),
  KEY idx_login_attempt_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE branches (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  address TEXT NULL,
  phone VARCHAR(32) NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_branch_business (business_id),
  CONSTRAINT fk_branch_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE warehouses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  branch_id BIGINT UNSIGNED NULL,
  manager_membership_id BIGINT UNSIGNED NULL,
  name VARCHAR(150) NOT NULL,
  code VARCHAR(50) NOT NULL,
  address TEXT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_warehouse_business_code (business_id, code),
  KEY idx_warehouse_business (business_id),
  KEY idx_warehouse_manager (manager_membership_id),
  CONSTRAINT fk_warehouse_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_warehouse_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE SET NULL,
  CONSTRAINT fk_warehouse_manager FOREIGN KEY (manager_membership_id) REFERENCES business_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE business_settings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  setting_key VARCHAR(100) NOT NULL,
  setting_value TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_business_setting (business_id, setting_key),
  CONSTRAINT fk_business_setting_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE categories (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  parent_id BIGINT UNSIGNED NULL,
  name VARCHAR(150) NOT NULL,
  slug VARCHAR(180) NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_category_business_slug (business_id, slug),
  KEY idx_category_business (business_id),
  CONSTRAINT fk_category_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_category_parent FOREIGN KEY (parent_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE brands (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  slug VARCHAR(180) NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_brand_business_slug (business_id, slug),
  KEY idx_brand_business (business_id),
  CONSTRAINT fk_brand_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE products (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  category_id BIGINT UNSIGNED NULL,
  brand_id BIGINT UNSIGNED NULL,
  name VARCHAR(180) NOT NULL,
  code VARCHAR(80) NULL,
  website_url VARCHAR(2048) NULL,
  sku_prefix VARCHAR(30) NULL,
  description TEXT NULL,
  purchase_price DECIMAL(18,4) NOT NULL DEFAULT 0,
  selling_price DECIMAL(18,4) NOT NULL DEFAULT 0,
  discount_price DECIMAL(18,4) NULL,
  unit VARCHAR(30) NOT NULL DEFAULT 'pcs',
  weight DECIMAL(12,3) NULL,
  tax_percent DECIMAL(7,3) NOT NULL DEFAULT 0,
  status ENUM('active','inactive','archived') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_product_business_code (business_id, code),
  KEY idx_product_business (business_id),
  KEY idx_product_category (category_id),
  CONSTRAINT fk_product_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_product_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  CONSTRAINT fk_product_brand FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE product_attributes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(100) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_attribute_business_name (business_id, name),
  CONSTRAINT fk_attribute_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE attribute_values (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  attribute_id BIGINT UNSIGNED NOT NULL,
  value VARCHAR(100) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_attribute_value (attribute_id, value),
  CONSTRAINT fk_attribute_value_attribute FOREIGN KEY (attribute_id) REFERENCES product_attributes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE product_variants (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  sku VARCHAR(100) NOT NULL,
  barcode VARCHAR(100) NULL,
  attribute_combination_json JSON NULL,
  purchase_price DECIMAL(18,4) NOT NULL DEFAULT 0,
  selling_price DECIMAL(18,4) NOT NULL DEFAULT 0,
  discount_price DECIMAL(18,4) NULL,
  weight DECIMAL(12,3) NULL,
  status ENUM('active','inactive','archived') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_variant_business_sku (business_id, sku),
  UNIQUE KEY uq_variant_business_barcode (business_id, barcode),
  KEY idx_variant_business_product (business_id, product_id),
  CONSTRAINT fk_variant_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_variant_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE product_variant_attributes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  attribute_id BIGINT UNSIGNED NOT NULL,
  attribute_value_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_variant_attribute (variant_id, attribute_id),
  KEY idx_variant_attribute_business (business_id),
  CONSTRAINT fk_variant_attribute_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_variant_attribute_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE,
  CONSTRAINT fk_variant_attribute_attribute FOREIGN KEY (attribute_id) REFERENCES product_attributes(id) ON DELETE CASCADE,
  CONSTRAINT fk_variant_attribute_value FOREIGN KEY (attribute_value_id) REFERENCES attribute_values(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE variant_images (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_variant_image_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_variant_image_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE product_images (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  product_id BIGINT UNSIGNED NOT NULL,
  color_name VARCHAR(100) NULL,
  size_name VARCHAR(100) NULL,
  file_path VARCHAR(255) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_product_images_product (business_id, product_id, sort_order),
  CONSTRAINT fk_product_image_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_product_image_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stock_levels (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  warehouse_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(18,4) NOT NULL DEFAULT 0,
  reserved_quantity DECIMAL(18,4) NOT NULL DEFAULT 0,
  damaged_quantity DECIMAL(18,4) NOT NULL DEFAULT 0,
  low_stock_threshold DECIMAL(18,4) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_stock_warehouse_variant (warehouse_id, variant_id),
  KEY idx_stock_business (business_id),
  CONSTRAINT fk_stock_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_stock_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE CASCADE,
  CONSTRAINT fk_stock_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stock_movements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  warehouse_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  movement_type ENUM('stock_in','stock_out','adjustment','transfer','damaged','returned','sold','reserved','released') NOT NULL,
  quantity_delta DECIMAL(18,4) NOT NULL,
  balance_after DECIMAL(18,4) NOT NULL,
  reference_type VARCHAR(50) NULL,
  reference_id BIGINT UNSIGNED NULL,
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_movement_business (business_id, created_at),
  KEY idx_movement_variant (variant_id),
  CONSTRAINT fk_movement_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_movement_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id),
  CONSTRAINT fk_movement_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id),
  CONSTRAINT fk_movement_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stock_reservations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  warehouse_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(18,4) NOT NULL,
  reference_type VARCHAR(50) NOT NULL,
  reference_id BIGINT UNSIGNED NOT NULL,
  status ENUM('reserved','released','consumed','cancelled') NOT NULL DEFAULT 'reserved',
  expires_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_reservation_business_reference (business_id, reference_type, reference_id),
  CONSTRAINT fk_reservation_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_reservation_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id),
  CONSTRAINT fk_reservation_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stock_transfers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  from_warehouse_id BIGINT UNSIGNED NOT NULL,
  to_warehouse_id BIGINT UNSIGNED NOT NULL,
  status ENUM('draft','in_transit','received','cancelled') NOT NULL DEFAULT 'draft',
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_stock_transfer_business (business_id),
  CONSTRAINT fk_transfer_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_transfer_from FOREIGN KEY (from_warehouse_id) REFERENCES warehouses(id),
  CONSTRAINT fk_transfer_to FOREIGN KEY (to_warehouse_id) REFERENCES warehouses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  phone VARCHAR(32) NULL,
  email VARCHAR(190) NULL,
  notes TEXT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customer_business_phone (business_id, phone),
  KEY idx_customer_business (business_id),
  CONSTRAINT fk_customer_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE customer_addresses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  label VARCHAR(50) NOT NULL DEFAULT 'Address',
  recipient_name VARCHAR(150) NULL,
  phone VARCHAR(32) NULL,
  address_line TEXT NOT NULL,
  city VARCHAR(100) NULL,
  area VARCHAR(100) NULL,
  postal_code VARCHAR(20) NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_customer_address_business (business_id),
  CONSTRAINT fk_customer_address_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_address_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NULL,
  warehouse_id BIGINT UNSIGNED NULL,
  order_number VARCHAR(50) NOT NULL,
  source ENUM('manual','website','shopify','woocommerce','facebook','api') NOT NULL DEFAULT 'manual',
  order_status ENUM('pending','confirmed','processing','ready_to_ship','shipped','delivered','cancelled','returned') NOT NULL DEFAULT 'pending',
  payment_status ENUM('unpaid','partially_paid','paid','refunded') NOT NULL DEFAULT 'unpaid',
  fulfillment_status ENUM('unfulfilled','reserved','packed','shipped','delivered','returned','cancelled') NOT NULL DEFAULT 'unfulfilled',
  customer_name VARCHAR(150) NOT NULL,
  customer_phone VARCHAR(32) NOT NULL,
  shipping_address TEXT NULL,
  city VARCHAR(100) NULL,
  area VARCHAR(100) NULL,
  subtotal DECIMAL(18,4) NOT NULL DEFAULT 0,
  discount DECIMAL(18,4) NOT NULL DEFAULT 0,
  delivery_charge DECIMAL(18,4) NOT NULL DEFAULT 0,
  additional_charge DECIMAL(18,4) NOT NULL DEFAULT 0,
  total DECIMAL(18,4) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  idempotency_key VARCHAR(100) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_order_business_number (business_id, order_number),
  UNIQUE KEY uq_order_business_idempotency (business_id, idempotency_key),
  KEY idx_order_business_status (business_id, order_status),
  KEY idx_order_customer_phone (business_id, customer_phone),
  CONSTRAINT fk_order_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_order_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  CONSTRAINT fk_order_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id) ON DELETE SET NULL,
  CONSTRAINT fk_order_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE order_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NULL,
  product_name VARCHAR(180) NOT NULL,
  sku VARCHAR(100) NULL,
  variant_description VARCHAR(255) NULL,
  quantity DECIMAL(18,4) NOT NULL,
  unit_price DECIMAL(18,4) NOT NULL,
  discount DECIMAL(18,4) NOT NULL DEFAULT 0,
  line_total DECIMAL(18,4) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_order_item_business_order (business_id, order_id),
  CONSTRAINT fk_order_item_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_order_item_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_order_item_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE order_status_histories (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  from_status VARCHAR(40) NULL,
  to_status VARCHAR(40) NOT NULL,
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_order_history_business_order (business_id, order_id),
  CONSTRAINT fk_order_history_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_order_history_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_order_history_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NULL,
  payment_method VARCHAR(50) NOT NULL,
  amount DECIMAL(18,4) NOT NULL,
  status ENUM('pending','completed','failed','refunded') NOT NULL DEFAULT 'pending',
  transaction_reference VARCHAR(150) NULL,
  paid_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_payment_business_order (business_id, order_id),
  CONSTRAINT fk_payment_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_payment_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE refunds (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NULL,
  amount DECIMAL(18,4) NOT NULL,
  reason TEXT NULL,
  status ENUM('pending','approved','rejected','completed') NOT NULL DEFAULT 'pending',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_refund_business_order (business_id, order_id),
  CONSTRAINT fk_refund_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_refund_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE invoice_templates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  paper_size VARCHAR(30) NOT NULL DEFAULT 'A4',
  width_mm DECIMAL(8,2) NULL,
  height_mm DECIMAL(8,2) NULL,
  template_css LONGTEXT NULL,
  template_html LONGTEXT NULL,
  settings_json JSON NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_invoice_template_business (business_id),
  CONSTRAINT fk_invoice_template_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE invoices (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  template_id BIGINT UNSIGNED NULL,
  invoice_number VARCHAR(50) NOT NULL,
  subtotal DECIMAL(18,4) NOT NULL DEFAULT 0,
  discount DECIMAL(18,4) NOT NULL DEFAULT 0,
  delivery_charge DECIMAL(18,4) NOT NULL DEFAULT 0,
  total DECIMAL(18,4) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  pdf_path VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_invoice_business_number (business_id, invoice_number),
  KEY idx_invoice_business_order (business_id, order_id),
  CONSTRAINT fk_invoice_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_invoice_order FOREIGN KEY (order_id) REFERENCES orders(id),
  CONSTRAINT fk_invoice_template FOREIGN KEY (template_id) REFERENCES invoice_templates(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE invoice_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_id BIGINT UNSIGNED NOT NULL,
  order_item_id BIGINT UNSIGNED NULL,
  product_name VARCHAR(180) NOT NULL,
  variant_description VARCHAR(255) NULL,
  sku VARCHAR(100) NULL,
  quantity DECIMAL(18,4) NOT NULL,
  unit_price DECIMAL(18,4) NOT NULL,
  line_total DECIMAL(18,4) NOT NULL,
  PRIMARY KEY (id),
  CONSTRAINT fk_invoice_item_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
  CONSTRAINT fk_invoice_item_order_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE courier_providers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(100) NOT NULL,
  code VARCHAR(50) NOT NULL,
  is_live_supported TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_courier_provider_code (code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE courier_accounts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  provider_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  credentials_json TEXT NULL,
  base_url VARCHAR(255) NULL,
  environment ENUM('sandbox','production') NOT NULL DEFAULT 'sandbox',
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_courier_account_business (business_id),
  CONSTRAINT fk_courier_account_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_courier_account_provider FOREIGN KEY (provider_id) REFERENCES courier_providers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE shipments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  courier_account_id BIGINT UNSIGNED NULL,
  consignment_id VARCHAR(150) NULL,
  tracking_url VARCHAR(255) NULL,
  status VARCHAR(50) NOT NULL DEFAULT 'pending',
  manual_status_override TINYINT(1) NOT NULL DEFAULT 0,
  cod_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  delivery_charge DECIMAL(18,4) NOT NULL DEFAULT 0,
  courier_charge DECIMAL(18,4) NULL DEFAULT NULL,
  idempotency_key VARCHAR(100) NULL,
  provider_payload JSON NULL,
  booked_at DATETIME NULL,
  delivered_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_shipment_business_idempotency (business_id, idempotency_key),
  UNIQUE KEY uq_shipment_business_consignment (business_id, consignment_id),
  KEY idx_shipment_business_order (business_id, order_id),
  CONSTRAINT fk_shipment_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_shipment_order FOREIGN KEY (order_id) REFERENCES orders(id),
  CONSTRAINT fk_shipment_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tracking_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  shipment_id BIGINT UNSIGNED NOT NULL,
  status VARCHAR(50) NOT NULL,
  description TEXT NULL,
  occurred_at DATETIME NOT NULL,
  payload_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_tracking_shipment (shipment_id, occurred_at),
  CONSTRAINT fk_tracking_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE courier_dispatch_batches (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  courier_account_id BIGINT UNSIGNED NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  delivery_zone ENUM('inside_dhaka','outside_dhaka','remote') NOT NULL DEFAULT 'outside_dhaka',
  parcel_weight_kg DECIMAL(8,2) NOT NULL DEFAULT 0.50,
  status ENUM('queued','processing','completed','completed_with_errors') NOT NULL DEFAULT 'queued',
  total_count INT UNSIGNED NOT NULL DEFAULT 0,
  sent_count INT UNSIGNED NOT NULL DEFAULT 0,
  failed_count INT UNSIGNED NOT NULL DEFAULT 0,
  started_at DATETIME NULL,
  completed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_dispatch_batch_business (business_id, created_at),
  KEY idx_dispatch_batch_courier (courier_account_id),
  CONSTRAINT fk_dispatch_batch_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_dispatch_batch_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id),
  CONSTRAINT fk_dispatch_batch_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE courier_dispatch_jobs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  batch_id BIGINT UNSIGNED NOT NULL,
  business_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  courier_account_id BIGINT UNSIGNED NOT NULL,
  delivery_zone ENUM('inside_dhaka','outside_dhaka','remote') NOT NULL DEFAULT 'outside_dhaka',
  parcel_weight_kg DECIMAL(8,2) NOT NULL DEFAULT 0.50,
  status ENUM('queued','processing','sent','failed','uncertain') NOT NULL DEFAULT 'queued',
  attempt_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  shipment_id BIGINT UNSIGNED NULL,
  last_error TEXT NULL,
  started_at DATETIME NULL,
  completed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_dispatch_job_queue (status, id),
  KEY idx_dispatch_job_business_order (business_id, order_id, status),
  KEY idx_dispatch_job_batch (batch_id, status),
  CONSTRAINT fk_dispatch_job_batch FOREIGN KEY (batch_id) REFERENCES courier_dispatch_batches(id) ON DELETE CASCADE,
  CONSTRAINT fk_dispatch_job_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_dispatch_job_order FOREIGN KEY (order_id) REFERENCES orders(id),
  CONSTRAINT fk_dispatch_job_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id),
  CONSTRAINT fk_dispatch_job_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE courier_webhooks (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  courier_account_id BIGINT UNSIGNED NOT NULL,
  idempotency_key VARCHAR(150) NULL,
  payload_json JSON NULL,
  signature_valid TINYINT(1) NOT NULL DEFAULT 0,
  processed TINYINT(1) NOT NULL DEFAULT 0,
  received_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_courier_webhook_account (courier_account_id),
  UNIQUE KEY uq_courier_webhook_idempotency (courier_account_id, idempotency_key),
  CONSTRAINT fk_courier_webhook_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE courier_api_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  courier_account_id BIGINT UNSIGNED NULL,
  action VARCHAR(80) NOT NULL,
  request_payload JSON NULL,
  response_payload JSON NULL,
  status_code INT NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  error_message TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_courier_api_log_business (business_id, created_at),
  CONSTRAINT fk_courier_api_log_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_courier_api_log_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE courier_settlements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  courier_account_id BIGINT UNSIGNED NOT NULL,
  delivered_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  courier_charge DECIMAL(18,4) NOT NULL DEFAULT 0,
  return_adjustment DECIMAL(18,4) NOT NULL DEFAULT 0,
  expected_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  actual_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  difference_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  settlement_date DATE NULL,
  status ENUM('pending','partial','settled') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_courier_settlement_business (business_id),
  CONSTRAINT fk_courier_settlement_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_courier_settlement_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE suppliers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  phone VARCHAR(32) NULL,
  email VARCHAR(190) NULL,
  address TEXT NULL,
  opening_due DECIMAL(18,4) NOT NULL DEFAULT 0,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  KEY idx_supplier_business (business_id),
  CONSTRAINT fk_supplier_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE purchase_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL,
  warehouse_id BIGINT UNSIGNED NOT NULL,
  purchase_number VARCHAR(50) NOT NULL,
  status ENUM('draft','ordered','partially_received','received','cancelled') NOT NULL DEFAULT 'draft',
  subtotal DECIMAL(18,4) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_purchase_business_number (business_id, purchase_number),
  KEY idx_purchase_business_supplier (business_id, supplier_id),
  CONSTRAINT fk_purchase_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_purchase_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  CONSTRAINT fk_purchase_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id),
  CONSTRAINT fk_purchase_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE purchase_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  purchase_order_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(18,4) NOT NULL,
  received_quantity DECIMAL(18,4) NOT NULL DEFAULT 0,
  unit_cost DECIMAL(18,4) NOT NULL,
  line_total DECIMAL(18,4) NOT NULL,
  PRIMARY KEY (id),
  CONSTRAINT fk_purchase_item_order FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_purchase_item_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stock_receivings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  purchase_order_id BIGINT UNSIGNED NOT NULL,
  warehouse_id BIGINT UNSIGNED NOT NULL,
  received_quantity DECIMAL(18,4) NOT NULL,
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_stock_receiving_business (business_id),
  CONSTRAINT fk_receiving_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_receiving_purchase FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id),
  CONSTRAINT fk_receiving_warehouse FOREIGN KEY (warehouse_id) REFERENCES warehouses(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE supplier_payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL,
  purchase_order_id BIGINT UNSIGNED NULL,
  amount DECIMAL(18,4) NOT NULL,
  payment_method VARCHAR(50) NOT NULL,
  transaction_reference VARCHAR(150) NULL,
  paid_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  CONSTRAINT fk_supplier_payment_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_supplier_payment_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id),
  CONSTRAINT fk_supplier_payment_purchase FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE accounts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  account_type ENUM('asset','liability','equity','income','expense') NOT NULL,
  code VARCHAR(50) NULL,
  opening_balance DECIMAL(18,4) NOT NULL DEFAULT 0,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_account_business_code (business_id, code),
  KEY idx_account_business (business_id),
  CONSTRAINT fk_account_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE journal_entries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  entry_number VARCHAR(50) NOT NULL,
  entry_date DATE NOT NULL,
  reference_type VARCHAR(50) NULL,
  reference_id BIGINT UNSIGNED NULL,
  description TEXT NULL,
  status ENUM('draft','posted','reversed') NOT NULL DEFAULT 'posted',
  reversed_by BIGINT UNSIGNED NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_journal_business_number (business_id, entry_number),
  KEY idx_journal_business_date (business_id, entry_date),
  CONSTRAINT fk_journal_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_journal_reversed FOREIGN KEY (reversed_by) REFERENCES journal_entries(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE journal_entry_lines (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  journal_entry_id BIGINT UNSIGNED NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  debit DECIMAL(18,4) NOT NULL DEFAULT 0,
  credit DECIMAL(18,4) NOT NULL DEFAULT 0,
  memo VARCHAR(255) NULL,
  PRIMARY KEY (id),
  KEY idx_journal_line_entry (journal_entry_id),
  CONSTRAINT fk_journal_line_entry FOREIGN KEY (journal_entry_id) REFERENCES journal_entries(id) ON DELETE CASCADE,
  CONSTRAINT fk_journal_line_account FOREIGN KEY (account_id) REFERENCES accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ledger_entries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  journal_entry_line_id BIGINT UNSIGNED NOT NULL,
  debit DECIMAL(18,4) NOT NULL DEFAULT 0,
  credit DECIMAL(18,4) NOT NULL DEFAULT 0,
  balance_after DECIMAL(18,4) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_ledger_business_account (business_id, account_id),
  CONSTRAINT fk_ledger_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_ledger_account FOREIGN KEY (account_id) REFERENCES accounts(id),
  CONSTRAINT fk_ledger_line FOREIGN KEY (journal_entry_line_id) REFERENCES journal_entry_lines(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE expenses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  account_id BIGINT UNSIGNED NULL,
  category VARCHAR(100) NOT NULL,
  amount DECIMAL(18,4) NOT NULL,
  expense_date DATE NOT NULL,
  description TEXT NULL,
  payment_method VARCHAR(50) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_expense_business_date (business_id, expense_date),
  CONSTRAINT fk_expense_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_expense_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE returns (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  return_number VARCHAR(50) NOT NULL,
  reason TEXT NULL,
  status ENUM('requested','approved','inspecting','received','restocked','damaged','rejected','completed') NOT NULL DEFAULT 'requested',
  refund_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_return_business_number (business_id, return_number),
  KEY idx_return_business_order (business_id, order_id),
  CONSTRAINT fk_return_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_return_order FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE return_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  return_id BIGINT UNSIGNED NOT NULL,
  order_item_id BIGINT UNSIGNED NULL,
  variant_id BIGINT UNSIGNED NULL,
  quantity DECIMAL(18,4) NOT NULL,
  inspection_status ENUM('pending','sellable','damaged') NOT NULL DEFAULT 'pending',
  restocked TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  CONSTRAINT fk_return_item_return FOREIGN KEY (return_id) REFERENCES returns(id) ON DELETE CASCADE,
  CONSTRAINT fk_return_item_order_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE SET NULL,
  CONSTRAINT fk_return_item_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE exchanges (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  exchange_number VARCHAR(50) NOT NULL,
  status ENUM('requested','approved','received','completed','rejected') NOT NULL DEFAULT 'requested',
  additional_payment DECIMAL(18,4) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_exchange_business_number (business_id, exchange_number),
  CONSTRAINT fk_exchange_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_exchange_order FOREIGN KEY (order_id) REFERENCES orders(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE subscription_plans (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(80) NOT NULL,
  slug VARCHAR(80) NOT NULL,
  price_monthly DECIMAL(18,4) NOT NULL DEFAULT 0,
  price_yearly DECIMAL(18,4) NOT NULL DEFAULT 0,
  limits_json JSON NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_subscription_plan_slug (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE subscriptions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  plan_id BIGINT UNSIGNED NOT NULL,
  status ENUM('trial','active','past_due','cancelled','expired') NOT NULL DEFAULT 'trial',
  trial_ends_at DATETIME NULL,
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_subscription_business (business_id),
  CONSTRAINT fk_subscription_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_subscription_plan FOREIGN KEY (plan_id) REFERENCES subscription_plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE subscription_payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  subscription_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(18,4) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'BDT',
  provider VARCHAR(50) NULL,
  provider_reference VARCHAR(150) NULL,
  status ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  paid_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_subscription_payment_business (business_id),
  CONSTRAINT fk_subscription_payment_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_subscription_payment_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(100) NULL,
  entity_id BIGINT UNSIGNED NULL,
  old_values JSON NULL,
  new_values JSON NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_audit_business_created (business_id, created_at),
  CONSTRAINT fk_audit_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE SET NULL,
  CONSTRAINT fk_audit_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NULL,
  title VARCHAR(180) NOT NULL,
  message TEXT NOT NULL,
  type VARCHAR(50) NOT NULL DEFAULT 'info',
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notification_user_read (user_id, read_at),
  CONSTRAINT fk_notification_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE support_tickets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NULL,
  user_id BIGINT UNSIGNED NULL,
  subject VARCHAR(180) NOT NULL,
  message TEXT NOT NULL,
  status ENUM('open','pending','resolved','closed') NOT NULL DEFAULT 'open',
  priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_support_business_status (business_id, status),
  CONSTRAINT fk_support_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE SET NULL,
  CONSTRAINT fk_support_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE support_ticket_replies (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  ticket_id BIGINT UNSIGNED NOT NULL,
  sender_type ENUM('business','platform') NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  message TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_support_ticket_replies_ticket (ticket_id, created_at),
  CONSTRAINT fk_support_ticket_replies_ticket FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_support_ticket_replies_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Consolidated schema additions through application migration 030.
-- Intended for a NEW, EMPTY MySQL 8+ database. Do not run over a populated database.

CREATE TABLE supplier_ledgers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(150) NOT NULL,
  opening_balance DECIMAL(18,4) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_supplier_ledger_owner (business_id,supplier_id),
  CONSTRAINT fk_supplier_ledger_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_supplier_ledger_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE supplier_ledger_entries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  supplier_id BIGINT UNSIGNED NOT NULL,
  ledger_id BIGINT UNSIGNED NULL,
  entry_date DATE NOT NULL,
  entry_type ENUM('purchase','payment','adjustment') NOT NULL,
  product_name VARCHAR(255) NULL,
  unit_type ENUM('dozen','pair','product') NULL,
  quantity DECIMAL(18,4) NULL,
  rate DECIMAL(18,4) NULL,
  amount DECIMAL(18,4) NOT NULL,
  calculation_mode ENUM('auto','manual') NOT NULL DEFAULT 'auto',
  payment_method VARCHAR(50) NULL,
  received_by VARCHAR(150) NULL,
  notes TEXT NULL,
  receipt_path VARCHAR(255) NULL,
  receipt_paths JSON NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_supplier_entry_owner_date (business_id,supplier_id,entry_date,id),
  CONSTRAINT fk_supplier_entry_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_supplier_entry_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
  CONSTRAINT fk_supplier_entry_ledger FOREIGN KEY (ledger_id) REFERENCES supplier_ledgers(id) ON DELETE SET NULL,
  CONSTRAINT fk_supplier_entry_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE business_roles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_business_role_name (business_id,name),
  CONSTRAINT fk_business_role_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE business_role_permissions (
  business_role_id BIGINT UNSIGNED NOT NULL,
  permission_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (business_role_id,permission_id),
  CONSTRAINT fk_business_role_permission_role FOREIGN KEY (business_role_id) REFERENCES business_roles(id) ON DELETE CASCADE,
  CONSTRAINT fk_business_role_permission_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sales_channels (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_sales_channel_business_name (business_id,name),
  UNIQUE KEY uq_sales_channel_business_id (business_id,id),
  CONSTRAINT fk_sales_channel_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_sales_channel_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sales_channel_sources (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  channel_id BIGINT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_sales_source_channel_name (business_id,channel_id,name),
  UNIQUE KEY uq_sales_source_business_id (business_id,id),
  CONSTRAINT fk_sales_source_channel FOREIGN KEY (business_id,channel_id) REFERENCES sales_channels(business_id,id) ON DELETE CASCADE,
  CONSTRAINT fk_sales_source_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE platform_super_admins (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(190) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  totp_secret_encrypted TEXT NOT NULL,
  totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
  failed_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_platform_super_admin_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE business_subscription_overrides (
  business_id BIGINT UNSIGNED NOT NULL,
  monthly_order_limit INT UNSIGNED NULL,
  staff_create_allowed TINYINT(1) NULL,
  staff_limit_override INT UNSIGNED NULL,
  reason VARCHAR(500) NOT NULL,
  updated_by_admin BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (business_id),
  CONSTRAINT fk_business_subscription_override_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_business_subscription_override_admin FOREIGN KEY (updated_by_admin) REFERENCES platform_super_admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE business_user_permission_overrides (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  membership_id BIGINT UNSIGNED NOT NULL,
  permission_id BIGINT UNSIGNED NOT NULL,
  effect ENUM('allow','deny') NOT NULL,
  reason VARCHAR(500) NOT NULL,
  granted_by_admin BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_business_member_permission_override (membership_id,permission_id),
  KEY idx_permission_override_business (business_id),
  CONSTRAINT fk_permission_override_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_permission_override_membership FOREIGN KEY (membership_id) REFERENCES business_users(id) ON DELETE CASCADE,
  CONSTRAINT fk_permission_override_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE,
  CONSTRAINT fk_permission_override_admin FOREIGN KEY (granted_by_admin) REFERENCES platform_super_admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE subscription_change_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  requested_by BIGINT UNSIGNED NOT NULL,
  requested_plan_id BIGINT UNSIGNED NOT NULL,
  note VARCHAR(500) NULL,
  status ENUM('pending','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
  reviewed_by_admin BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_subscription_request_business (business_id,status,created_at),
  CONSTRAINT fk_subscription_request_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_subscription_request_user FOREIGN KEY (requested_by) REFERENCES users(id),
  CONSTRAINT fk_subscription_request_plan FOREIGN KEY (requested_plan_id) REFERENCES subscription_plans(id),
  CONSTRAINT fk_subscription_request_admin FOREIGN KEY (reviewed_by_admin) REFERENCES platform_super_admins(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE business_activity_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  actor_user_id BIGINT UNSIGNED NULL,
  actor_membership_id BIGINT UNSIGNED NULL,
  event_key VARCHAR(100) NOT NULL,
  subject_type VARCHAR(80) NULL,
  subject_id VARCHAR(100) NULL,
  summary VARCHAR(255) NOT NULL,
  metadata_json JSON NULL,
  request_id CHAR(36) NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_activity_business_time (business_id,created_at,id),
  KEY idx_activity_actor_time (business_id,actor_membership_id,created_at),
  KEY idx_activity_subject_time (business_id,subject_type,subject_id,created_at),
  KEY idx_activity_event_time (business_id,event_key,created_at),
  CONSTRAINT fk_activity_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_activity_user FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_activity_membership FOREIGN KEY (actor_membership_id) REFERENCES business_users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE account_transactions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  transaction_type ENUM('deposit') NOT NULL DEFAULT 'deposit',
  amount DECIMAL(18,4) NOT NULL,
  transaction_date DATE NOT NULL,
  reference VARCHAR(150) NULL,
  notes TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_account_tx_business_account_date (business_id,account_id,transaction_date),
  CONSTRAINT fk_account_tx_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_account_tx_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_account_tx_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE courier_statement_imports (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  courier_account_id BIGINT UNSIGNED NOT NULL,
  file_name VARCHAR(255) NOT NULL,
  row_count INT UNSIGNED NOT NULL DEFAULT 0,
  matched_count INT UNSIGNED NOT NULL DEFAULT 0,
  imported_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_courier_import_business_date (business_id,created_at),
  CONSTRAINT fk_courier_import_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_courier_import_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_courier_import_user FOREIGN KEY (imported_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE courier_statement_rows (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  import_id BIGINT UNSIGNED NOT NULL,
  courier_account_id BIGINT UNSIGNED NOT NULL,
  shipment_id BIGINT UNSIGNED NULL,
  tracking_id VARCHAR(150) NOT NULL,
  statement_cod DECIMAL(18,4) NOT NULL DEFAULT 0,
  delivery_fee DECIMAL(18,4) NOT NULL DEFAULT 0,
  return_fee DECIMAL(18,4) NOT NULL DEFAULT 0,
  settlement_amount DECIMAL(18,4) NOT NULL DEFAULT 0,
  payment_reference VARCHAR(150) NULL,
  result ENUM('matched','short_payment','cod_mismatch','fee_mismatch','unmatched','duplicate') NOT NULL DEFAULT 'unmatched',
  raw_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_courier_statement_business_tracking (business_id,tracking_id), KEY idx_courier_statement_import (import_id),
  CONSTRAINT fk_courier_statement_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_courier_statement_import FOREIGN KEY (import_id) REFERENCES courier_statement_imports(id) ON DELETE CASCADE,
  CONSTRAINT fk_courier_statement_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_courier_statement_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE courier_financial_transactions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  courier_account_id BIGINT UNSIGNED NOT NULL,
  account_id BIGINT UNSIGNED NULL,
  transaction_type ENUM('cod_collected','courier_settlement','bank_received') NOT NULL,
  amount DECIMAL(18,4) NOT NULL,
  transaction_date DATE NOT NULL,
  reference VARCHAR(150) NULL,
  notes VARCHAR(500) NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_courier_finance_business_date (business_id,transaction_date), KEY idx_courier_finance_account_type (courier_account_id,transaction_type),
  CONSTRAINT fk_courier_finance_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_courier_finance_courier FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_courier_finance_account FOREIGN KEY (account_id) REFERENCES accounts(id) ON DELETE SET NULL,
  CONSTRAINT fk_courier_finance_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE courier_disputes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  courier_account_id BIGINT UNSIGNED NOT NULL,
  shipment_id BIGINT UNSIGNED NULL,
  tracking_id VARCHAR(150) NULL,
  issue_type ENUM('missing_payment','short_payment','duplicate_payment','cod_mismatch','delivery_fee','return_fee','lost_parcel','other') NOT NULL,
  expected_amount DECIMAL(18,4) NULL,
  claimed_amount DECIMAL(18,4) NULL,
  description TEXT NOT NULL,
  status ENUM('open','submitted','waiting_courier','resolved','rejected') NOT NULL DEFAULT 'open',
  resolution TEXT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_courier_dispute_business_status (business_id,status),
  CONSTRAINT fk_courier_dispute_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_courier_dispute_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id) ON DELETE CASCADE,
  CONSTRAINT fk_courier_dispute_shipment FOREIGN KEY (shipment_id) REFERENCES shipments(id) ON DELETE SET NULL,
  CONSTRAINT fk_courier_dispute_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE courier_cost_profiles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  business_id BIGINT UNSIGNED NOT NULL,
  courier_account_id BIGINT UNSIGNED NOT NULL,
  inside_dhaka_fee DECIMAL(18,4) NOT NULL DEFAULT 0,
  outside_dhaka_fee DECIMAL(18,4) NOT NULL DEFAULT 0,
  cod_percent DECIMAL(8,4) NOT NULL DEFAULT 0,
  return_fee DECIMAL(18,4) NOT NULL DEFAULT 0,
  exchange_fee DECIMAL(18,4) NOT NULL DEFAULT 0,
  packaging_cost DECIMAL(18,4) NOT NULL DEFAULT 0,
  included_weight_kg DECIMAL(8,3) NOT NULL DEFAULT 0.5,
  extra_weight_fee_per_kg DECIMAL(18,4) NOT NULL DEFAULT 0,
  remote_area_surcharge DECIMAL(18,4) NOT NULL DEFAULT 0,
  marketing_cost DECIMAL(18,4) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_courier_cost_profile (business_id,courier_account_id),
  CONSTRAINT fk_courier_cost_profile_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_courier_cost_profile_account FOREIGN KEY (courier_account_id) REFERENCES courier_accounts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stock_transfer_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  transfer_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(18,4) NOT NULL,
  PRIMARY KEY (id), KEY idx_stock_transfer_item_transfer (transfer_id),
  CONSTRAINT fk_stock_transfer_item_transfer FOREIGN KEY (transfer_id) REFERENCES stock_transfers(id) ON DELETE CASCADE,
  CONSTRAINT fk_stock_transfer_item_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stock_receiving_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  stock_receiving_id BIGINT UNSIGNED NOT NULL,
  purchase_item_id BIGINT UNSIGNED NOT NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(18,4) NOT NULL,
  PRIMARY KEY (id), KEY idx_stock_receiving_item_receipt (stock_receiving_id),
  CONSTRAINT fk_stock_receiving_item_receipt FOREIGN KEY (stock_receiving_id) REFERENCES stock_receivings(id) ON DELETE CASCADE,
  CONSTRAINT fk_stock_receiving_item_purchase FOREIGN KEY (purchase_item_id) REFERENCES purchase_items(id),
  CONSTRAINT fk_stock_receiving_item_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE exchange_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  exchange_id BIGINT UNSIGNED NOT NULL,
  direction ENUM('returned','replacement') NOT NULL,
  order_item_id BIGINT UNSIGNED NULL,
  variant_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(18,4) NOT NULL,
  unit_price DECIMAL(18,4) NOT NULL,
  line_total DECIMAL(18,4) NOT NULL,
  inspection_status ENUM('pending','sellable','damaged') NOT NULL DEFAULT 'pending',
  PRIMARY KEY (id), KEY idx_exchange_item_exchange (exchange_id),
  CONSTRAINT fk_exchange_item_exchange FOREIGN KEY (exchange_id) REFERENCES exchanges(id) ON DELETE CASCADE,
  CONSTRAINT fk_exchange_item_order_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE SET NULL,
  CONSTRAINT fk_exchange_item_variant FOREIGN KEY (variant_id) REFERENCES product_variants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE business_order_sequences (
  business_id BIGINT UNSIGNED NOT NULL,
  next_order_number BIGINT UNSIGNED NOT NULL DEFAULT 1,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (business_id),
  CONSTRAINT fk_order_sequence_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE platform_settings (
  setting_key VARCHAR(80) NOT NULL,
  setting_value VARCHAR(255) NOT NULL,
  updated_by_admin BIGINT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_key),
  CONSTRAINT fk_platform_settings_admin FOREIGN KEY (updated_by_admin) REFERENCES platform_super_admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE platform_subscription_invoices (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_number VARCHAR(40) NULL,
  business_id BIGINT UNSIGNED NOT NULL,
  plan_id BIGINT UNSIGNED NOT NULL,
  business_name VARCHAR(190) NOT NULL,
  recipient_name VARCHAR(190) NULL,
  recipient_email VARCHAR(190) NULL,
  issuer_name VARCHAR(190) NOT NULL,
  plan_name VARCHAR(100) NOT NULL,
  plan_slug VARCHAR(80) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'BDT',
  period_start DATETIME NOT NULL,
  period_end DATETIME NULL,
  amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  paid_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  status ENUM('pending','partial','paid','void') NOT NULL DEFAULT 'pending',
  note VARCHAR(500) NULL,
  issued_by_admin BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), UNIQUE KEY uq_platform_subscription_invoice_number (invoice_number),
  KEY idx_platform_invoice_business (business_id,created_at), KEY idx_platform_invoice_status_date (status,created_at),
  CONSTRAINT fk_platform_invoice_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE RESTRICT,
  CONSTRAINT fk_platform_invoice_plan FOREIGN KEY (plan_id) REFERENCES subscription_plans(id) ON DELETE RESTRICT,
  CONSTRAINT fk_platform_invoice_admin FOREIGN KEY (issued_by_admin) REFERENCES platform_super_admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE platform_subscription_payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  invoice_id BIGINT UNSIGNED NOT NULL,
  amount DECIMAL(18,2) NOT NULL,
  payment_method VARCHAR(40) NOT NULL,
  reference VARCHAR(150) NULL,
  note VARCHAR(500) NULL,
  paid_at DATETIME NOT NULL,
  received_by_admin BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id), KEY idx_platform_payment_invoice (invoice_id,paid_at), KEY idx_platform_payment_date (paid_at),
  CONSTRAINT fk_platform_payment_invoice FOREIGN KEY (invoice_id) REFERENCES platform_subscription_invoices(id) ON DELETE RESTRICT,
  CONSTRAINT fk_platform_payment_admin FOREIGN KEY (received_by_admin) REFERENCES platform_super_admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Final columns and keys added by migrations 003-030.
ALTER TABLE users ADD COLUMN username VARCHAR(80) NULL AFTER name, ADD UNIQUE KEY uq_users_username (username);
ALTER TABLE business_users
  MODIFY status ENUM('active','inactive','invited','removed') NOT NULL DEFAULT 'active',
  ADD COLUMN staff_code VARCHAR(30) NOT NULL AFTER user_id,
  ADD COLUMN removed_at DATETIME NULL AFTER joined_at,
  ADD COLUMN removed_by BIGINT UNSIGNED NULL AFTER removed_at,
  ADD COLUMN business_role_id BIGINT UNSIGNED NULL AFTER role_id,
  ADD UNIQUE KEY uq_business_staff_code (business_id,staff_code),
  ADD UNIQUE KEY uq_business_user_business_id (business_id,id),
  ADD KEY idx_business_member_status (business_id,status,created_at),
  ADD KEY idx_business_user_custom_role (business_role_id),
  ADD CONSTRAINT fk_business_user_removed_by FOREIGN KEY (removed_by) REFERENCES users(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_business_user_custom_role FOREIGN KEY (business_role_id) REFERENCES business_roles(id) ON DELETE SET NULL;
ALTER TABLE orders
  ADD COLUMN channel_id BIGINT UNSIGNED NULL AFTER source,
  ADD COLUMN source_id BIGINT UNSIGNED NULL AFTER channel_id,
  ADD COLUMN taken_by_membership_id BIGINT UNSIGNED NULL AFTER created_by,
  ADD COLUMN district_name VARCHAR(100) NULL AFTER shipping_address,
  ADD COLUMN upazila_name VARCHAR(100) NULL AFTER district_name,
  ADD KEY idx_order_business_channel_date (business_id,channel_id,created_at),
  ADD KEY idx_order_business_taken_date (business_id,taken_by_membership_id,created_at),
  ADD CONSTRAINT fk_order_sales_channel FOREIGN KEY (business_id,channel_id) REFERENCES sales_channels(business_id,id) ON DELETE RESTRICT,
  ADD CONSTRAINT fk_order_sales_source FOREIGN KEY (business_id,source_id) REFERENCES sales_channel_sources(business_id,id) ON DELETE RESTRICT,
  ADD CONSTRAINT fk_order_taken_membership FOREIGN KEY (business_id,taken_by_membership_id) REFERENCES business_users(business_id,id) ON DELETE RESTRICT;
ALTER TABLE shipments
  ADD COLUMN delivery_zone ENUM('inside_dhaka','outside_dhaka','remote') NOT NULL DEFAULT 'outside_dhaka' AFTER delivery_charge,
  ADD COLUMN parcel_weight_kg DECIMAL(8,3) NULL AFTER delivery_zone;
ALTER TABLE courier_accounts
  ADD COLUMN deleted_at DATETIME NULL AFTER enabled,
  ADD KEY idx_courier_account_business_deleted (business_id,deleted_at);
ALTER TABLE expenses
  ADD COLUMN payee VARCHAR(150) NULL AFTER category,
  ADD KEY idx_expense_business_payee_date (business_id,payee,expense_date);
ALTER TABLE invoices
  ADD COLUMN first_printed_at DATETIME NULL AFTER paid_amount,
  ADD COLUMN print_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER first_printed_at;

-- Idempotency is tracked by the application migration runner. This complete
-- schema marker prevents rerunning incremental ALTER statements on this fresh install.
CREATE TABLE migrations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  migration VARCHAR(190) NOT NULL UNIQUE,
  executed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO migrations (migration) VALUES
('001_initial_schema'),('002_product_variant_attributes'),('003_product_gallery'),('004_product_image_size'),
('005_pathao_courier_provider'),('006_erp_operations_workflows'),('007_manual_courier_status_override'),
('008_supplier_ledgers'),('009_supplier_payment_receipts'),('010_tenant_staff_roles'),('011_courier_permission'),
('012_staff_identity_activity_log'),('013_sales_channels'),('014_dashboard_access_all_roles'),('015_platform_super_admin'),
('016_business_suspension_reason'),('017_subscription_tiers_and_overrides'),('018_subscription_staff_limits'),
('019_support_ticket_replies'),('020_finance_funds_and_expense_payees'),('021_subscription_supplier_limits'),
('022_shipment_courier_charges'),('023_courier_charge_pending'),('024_subscription_sales_channel_limits'),
('025_courier_reconciliation'),('026_business_order_sequences'),('027_courier_account_archiving'),
('028_platform_subscription_invoices'),('029_order_delivery_locations'),('030_invoice_print_tracking'),('031_warehouse_officer_assignment'),('032_courier_dispatch_queue'),('033_subscription_tier_capacity'),('034_basic_supplier_allowance');

-- Initial reference records. Safe to run database/seed.php afterward as well.
INSERT INTO roles (name,slug,is_system) VALUES
('Owner','owner',1),('Admin','admin',1),('Manager','manager',1),('Order Manager','order-manager',1),
('Inventory Manager','inventory-manager',1),('Accountant','accountant',1),('Staff','staff',1);
INSERT INTO permissions (name,slug) VALUES
('View dashboard','dashboard.view'),('View products','products.view'),('Create products','products.create'),('Update products','products.update'),('Delete products','products.delete'),
('View inventory','inventory.view'),('Adjust inventory','inventory.adjust'),('View orders','orders.view'),('Create orders','orders.create'),('Update orders','orders.update'),
('View customers','customers.view'),('Manage customers','customers.manage'),('View finance','finance.view'),('Manage finance','finance.manage'),('Manage staff','staff.manage'),
('Manage settings','settings.manage'),('View reports','reports.view'),('Manage returns','returns.manage'),('Manage suppliers','suppliers.manage'),('Manage purchases','purchases.manage'),
('Manage couriers','couriers.manage'),('Manage sales channels','channels.manage');
INSERT IGNORE INTO role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM roles r CROSS JOIN permissions p WHERE r.slug='owner';
INSERT IGNORE INTO role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM roles r CROSS JOIN permissions p
WHERE r.slug='admin' AND p.slug IN ('inventory.view','inventory.adjust','returns.manage','suppliers.manage','purchases.manage','staff.manage','couriers.manage','channels.manage');
INSERT IGNORE INTO role_permissions (role_id,permission_id)
SELECT r.id,p.id FROM roles r CROSS JOIN permissions p WHERE p.slug='dashboard.view';
INSERT INTO subscription_plans (name,slug,price_monthly,price_yearly,limits_json,status) VALUES
('Basic','basic',0,0,JSON_OBJECT('monthly_orders',50,'staff_limit',1,'supplier_limit',1,'sales_channels',1,'staff_create',true,'full_features',false),'active'),
('Starter','starter',500,6000,JSON_OBJECT('monthly_orders',500,'staff_limit',3,'supplier_limit',1,'sales_channels',2,'staff_create',true,'full_features',false),'active'),
('Standard','standard',1000,12000,JSON_OBJECT('monthly_orders',1500,'staff_limit',10,'supplier_limit',5,'sales_channels',5,'staff_create',true,'full_features',false),'active'),
('Premium','premium',2000,24000,JSON_OBJECT('monthly_orders',2500,'staff_limit',20,'supplier_limit',20,'sales_channels',10,'staff_create',true,'full_features',false),'active'),
('Gold','gold',5000,60000,JSON_OBJECT('monthly_orders',7000,'staff_limit',50,'supplier_limit',50,'sales_channels',10,'staff_create',true,'full_features',false),'active'),
('Enterprise','enterprise',10000,120000,JSON_OBJECT('monthly_orders',null,'staff_limit',null,'supplier_limit',null,'sales_channels',null,'staff_create',true,'full_features',true),'active');
INSERT INTO courier_providers (name,code,is_live_supported) VALUES
('Pathao','pathao',1),('Steadfast','steadfast',1),('REDX','redx',0),('eCourier','ecourier',0),('Paperfly','paperfly',0);
INSERT INTO platform_settings (setting_key,setting_value) VALUES ('company_name','Antiza');
