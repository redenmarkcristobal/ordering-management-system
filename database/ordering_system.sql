-- ============================================================================
-- Ordering-Management-System — MySQL / MariaDB Database Schema
-- File: database/ordering_system.sql
-- Target: XAMPP (MySQL / MariaDB, InnoDB, utf8mb4)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `ordering_system`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `ordering_system`;

SET NAMES utf8mb4;
SET time_zone = '+00:00';

-- ----------------------------------------------------------------------------
-- 1. users
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `user_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(160) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(30) DEFAULT NULL,
  `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`user_id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role_active` (`role`, `is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. user_addresses
-- ----------------------------------------------------------------------------
CREATE TABLE `user_addresses` (
  `address_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL,
  `label` VARCHAR(50) NOT NULL DEFAULT 'Home',
  `recipient_name` VARCHAR(120) NOT NULL,
  `phone` VARCHAR(30) NOT NULL,
  `street_address` VARCHAR(255) NOT NULL,
  `city` VARCHAR(100) NOT NULL,
  `province` VARCHAR(100) NOT NULL,
  `postal_code` VARCHAR(20) DEFAULT NULL,
  `is_default` TINYINT(1) NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`address_id`),
  KEY `idx_user_addresses_user` (`user_id`),
  CONSTRAINT `fk_user_addresses_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. categories
-- ----------------------------------------------------------------------------
CREATE TABLE `categories` (
  `category_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(100) NOT NULL,
  `slug` VARCHAR(120) NOT NULL,
  `description` VARCHAR(255) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `sort_order` INT UNSIGNED NOT NULL DEFAULT 0,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`category_id`),
  UNIQUE KEY `uq_categories_name` (`name`),
  UNIQUE KEY `uq_categories_slug` (`slug`),
  KEY `idx_categories_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. products
-- ----------------------------------------------------------------------------
CREATE TABLE `products` (
  `product_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category_id` INT UNSIGNED NOT NULL,
  `sku_prefix` VARCHAR(50) DEFAULT NULL,
  `name` VARCHAR(160) NOT NULL,
  `slug` VARCHAR(180) NOT NULL,
  `short_description` VARCHAR(255) DEFAULT NULL,
  `editorial_note` VARCHAR(255) DEFAULT NULL,
  `description` TEXT DEFAULT NULL,
  `specifications` TEXT DEFAULT NULL,
  `base_price` DECIMAL(10,2) UNSIGNED NOT NULL,
  `primary_image` VARCHAR(255) DEFAULT NULL,
  `gallery_images` TEXT DEFAULT NULL,
  `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
  `is_bestseller` TINYINT(1) NOT NULL DEFAULT 0,
  `status` ENUM('active', 'draft', 'archived') NOT NULL DEFAULT 'active',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`product_id`),
  UNIQUE KEY `uq_products_slug` (`slug`),
  KEY `idx_products_category` (`category_id`),
  KEY `idx_products_featured_status` (`is_featured`, `status`),
  KEY `idx_products_price` (`base_price`),
  CONSTRAINT `fk_products_category`
    FOREIGN KEY (`category_id`) REFERENCES `categories` (`category_id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. product_images
-- ----------------------------------------------------------------------------
CREATE TABLE `product_images` (
  `image_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `image_path` VARCHAR(255) NOT NULL,
  `alt_text` VARCHAR(200) NOT NULL,
  `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`image_id`),
  KEY `idx_product_images_product_sort` (`product_id`, `sort_order`),
  KEY `idx_product_images_primary` (`product_id`, `is_primary`),
  CONSTRAINT `fk_product_images_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. product_variants
-- ----------------------------------------------------------------------------
CREATE TABLE `product_variants` (
  `variant_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `product_id` INT UNSIGNED NOT NULL,
  `variant_sku` VARCHAR(64) NOT NULL,
  `size_label` VARCHAR(24) NOT NULL,
  `color_name` VARCHAR(60) NOT NULL,
  `color_hex` VARCHAR(20) NOT NULL DEFAULT '#1f3d2b',
  `price_override` DECIMAL(10,2) UNSIGNED DEFAULT NULL,
  `stock_qty` INT UNSIGNED NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`variant_id`),
  UNIQUE KEY `uq_product_variants_sku` (`variant_sku`),
  UNIQUE KEY `uq_product_variant_combo` (`product_id`, `size_label`, `color_name`),
  KEY `idx_variants_product_stock` (`product_id`, `stock_qty`),
  KEY `idx_variants_size_color` (`size_label`, `color_name`),
  CONSTRAINT `fk_product_variants_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. carts
-- ----------------------------------------------------------------------------
CREATE TABLE `carts` (
  `cart_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `session_token` VARCHAR(128) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`cart_id`),
  UNIQUE KEY `uq_carts_user` (`user_id`),
  UNIQUE KEY `uq_carts_session` (`session_token`),
  CONSTRAINT `fk_carts_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
    ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. cart_items
-- ----------------------------------------------------------------------------
CREATE TABLE `cart_items` (
  `cart_item_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `cart_id` INT UNSIGNED NOT NULL,
  `variant_id` INT UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`cart_item_id`),
  UNIQUE KEY `uq_cart_items_cart_variant` (`cart_id`, `variant_id`),
  KEY `idx_cart_items_variant` (`variant_id`),
  CONSTRAINT `fk_cart_items_cart`
    FOREIGN KEY (`cart_id`) REFERENCES `carts` (`cart_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_cart_items_variant`
    FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`variant_id`)
    ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. orders
-- ----------------------------------------------------------------------------
CREATE TABLE `orders` (
  `order_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_number` VARCHAR(40) NOT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `customer_name` VARCHAR(120) NOT NULL,
  `customer_email` VARCHAR(160) NOT NULL,
  `customer_phone` VARCHAR(30) NOT NULL,
  `shipping_address` TEXT NOT NULL,
  `city_municipality` VARCHAR(100) NOT NULL DEFAULT '',
  `province` VARCHAR(100) NOT NULL DEFAULT '',
  `postal_code` VARCHAR(20) NOT NULL DEFAULT '',
  `delivery_instructions` VARCHAR(500) DEFAULT NULL,
  `payment_method` ENUM('cod', 'bank_transfer', 'gcash') NOT NULL DEFAULT 'cod',
  `payment_status` ENUM('pending', 'paid', 'failed', 'refunded') NOT NULL DEFAULT 'pending',
  `order_status` ENUM('pending', 'confirmed', 'processing', 'packed', 'shipped', 'out_for_delivery', 'delivered', 'cancelled', 'rejected') NOT NULL DEFAULT 'pending',
  `subtotal` DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `shipping_fee` DECIMAL(10,2) UNSIGNED NOT NULL DEFAULT 0.00,
  `total_amount` DECIMAL(10,2) UNSIGNED NOT NULL,
  `notes` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_id`),
  UNIQUE KEY `uq_orders_number` (`order_number`),
  KEY `idx_orders_user` (`user_id`),
  KEY `idx_orders_status_created` (`order_status`, `created_at`),
  KEY `idx_orders_email` (`customer_email`),
  CONSTRAINT `fk_orders_user`
    FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. order_items
-- ----------------------------------------------------------------------------
CREATE TABLE `order_items` (
  `order_item_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `product_id` INT UNSIGNED DEFAULT NULL,
  `variant_id` INT UNSIGNED DEFAULT NULL,
  `product_name` VARCHAR(160) NOT NULL,
  `sku` VARCHAR(64) NOT NULL,
  `size_label` VARCHAR(24) NOT NULL,
  `color_name` VARCHAR(60) NOT NULL,
  `unit_price` DECIMAL(10,2) UNSIGNED NOT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `line_total` DECIMAL(10,2) UNSIGNED NOT NULL,
  PRIMARY KEY (`order_item_id`),
  KEY `idx_order_items_order` (`order_id`),
  KEY `idx_order_items_product` (`product_id`),
  KEY `idx_order_items_variant` (`variant_id`),
  CONSTRAINT `fk_order_items_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_order_items_product`
    FOREIGN KEY (`product_id`) REFERENCES `products` (`product_id`)
    ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_order_items_variant`
    FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`variant_id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. order_status_history
-- ----------------------------------------------------------------------------
CREATE TABLE `order_status_history` (
  `history_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL,
  `changed_by_user_id` INT UNSIGNED DEFAULT NULL,
  `old_status` VARCHAR(40) DEFAULT NULL,
  `new_status` VARCHAR(40) NOT NULL,
  `remark` VARCHAR(255) DEFAULT NULL,
  `changed_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`history_id`),
  KEY `idx_order_status_history_order_time` (`order_id`, `changed_at`),
  KEY `idx_order_status_history_user` (`changed_by_user_id`),
  CONSTRAINT `fk_order_status_history_order`
    FOREIGN KEY (`order_id`) REFERENCES `orders` (`order_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_order_status_history_user`
    FOREIGN KEY (`changed_by_user_id`) REFERENCES `users` (`user_id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. inventory_logs
-- ----------------------------------------------------------------------------
CREATE TABLE `inventory_logs` (
  `log_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `variant_id` INT UNSIGNED NOT NULL,
  `changed_by_user_id` INT UNSIGNED DEFAULT NULL,
  `movement_type` ENUM('restock', 'order_deduction', 'order_return', 'manual_adjustment') NOT NULL,
  `quantity_delta` INT NOT NULL,
  `stock_after` INT UNSIGNED NOT NULL,
  `reference_note` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`log_id`),
  KEY `idx_inventory_logs_variant_time` (`variant_id`, `created_at`),
  KEY `idx_inventory_logs_type` (`movement_type`),
  KEY `idx_inventory_logs_user` (`changed_by_user_id`),
  CONSTRAINT `fk_inventory_logs_variant`
    FOREIGN KEY (`variant_id`) REFERENCES `product_variants` (`variant_id`)
    ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_inventory_logs_user`
    FOREIGN KEY (`changed_by_user_id`) REFERENCES `users` (`user_id`)
    ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- Reference Seed Data
-- ============================================================================

INSERT INTO `categories` (`name`, `slug`, `description`, `is_active`) VALUES
  ('Court & Low-Top', 'court-low-top', 'Clean low-profile daily sneakers with editorial court proportions.', 1),
  ('Runner & Trail', 'runner-trail', 'Textured runners and everyday silhouettes built for all-day wear.', 1),
  ('Studio Editions', 'studio-editions', 'Limited studio footwear releases in earthy seasonal tones.', 1);

INSERT INTO `products` (`category_id`, `sku_prefix`, `name`, `slug`, `editorial_note`, `description`, `base_price`, `is_featured`, `status`) VALUES
  (1, 'SNK-001', 'Verde Court 01', 'verde-court-01', 'Featured Edition', 'Low-top editorial sneaker featured in studio showcase.', 4290.00, 1, 'active'),
  (1, 'SNK-002', 'Studio Runner 02', 'studio-runner-02', 'Studio Series', 'Sculpted daily sneaker photographed in studio session 02.', 4590.00, 1, 'active'),
  (2, 'SNK-003', 'Terracotta Drift 03', 'terracotta-drift-03', 'Seasonal Line', 'Versatile low-top silhouette from studio session 03.', 4450.00, 1, 'active'),
  (2, 'SNK-004', 'Canopy Trainer 04', 'canopy-trainer-04', 'Everyday Wear', 'Balanced outsole and structured upper from studio session 04.', 4690.00, 0, 'active'),
  (3, 'SNK-005', 'Cream Archive 05', 'cream-archive-05', 'Archive Cut', 'Refined footwear profile from studio session 05.', 4890.00, 0, 'active'),
  (3, 'SNK-006', 'Moss Low 06', 'moss-low-06', 'Studio Series', 'Minimalist sneaker profile from studio session 06.', 4390.00, 0, 'active'),
  (1, 'SNK-007', 'Field Low 07', 'field-low-07', 'Court Line', 'Structured everyday sneaker from studio session 07.', 4250.00, 0, 'active'),
  (2, 'SNK-008', 'Dune Walk 08', 'dune-walk-08', 'Runner Line', 'Cushioned street silhouette from studio session 08.', 4550.00, 0, 'active'),
  (3, 'SNK-009', 'Studio Court 09', 'atelier-court-09', 'Studio Series', 'Clean panel construction from studio session 09.', 4750.00, 0, 'active'),
  (1, 'SNK-010', 'Nike Air Trainer 1 "Chicago Split"', 'nike-air-trainer-1-chicago-split', 'Sale — Was ₱4,500', 'Nike Air Trainer 1 "Chicago Split" featuring a white tumbled leather upper, perforated toe box, cream suede overlays, signature midfoot lockdown strap with red NIKE branding, and split University Red & Black Swoosh. Marked down from ₱4,500 to ₱1,999.', 1999.00, 0, 'active');

INSERT INTO `product_images` (`product_id`, `image_path`, `alt_text`, `is_primary`, `sort_order`) VALUES
  (1, 'asset/img/products/sneaker-feature-01.png', 'Verde Court 01 featured sneaker view', 1, 1),
  (2, 'asset/img/products/sneaker-studio-01.png', 'Studio Runner 02 studio product shot', 1, 1),
  (3, 'asset/img/products/sneaker-studio-02.png', 'Terracotta Drift 03 studio product shot', 1, 1),
  (4, 'asset/img/products/sneaker-studio-03.png', 'Canopy Trainer 04 studio product shot', 1, 1),
  (5, 'asset/img/products/sneaker-studio-04.png', 'Cream Archive 05 studio product shot', 1, 1),
  (6, 'asset/img/products/sneaker-studio-05.png', 'Moss Low 06 studio product shot', 1, 1),
  (7, 'asset/img/products/sneaker-studio-06.png', 'Field Low 07 studio product shot', 1, 1),
  (8, 'asset/img/products/sneaker-studio-07.png', 'Dune Walk 08 studio product shot', 1, 1),
  (9, 'asset/img/products/sneaker-studio-08.png', 'Studio Court 09 studio product shot', 1, 1),
  (10, 'asset/img/products/sneaker-studio-09.png', 'Nike Air Trainer 1 Chicago Split studio product shot', 1, 1);

INSERT INTO `product_variants` (`product_id`, `variant_sku`, `size_label`, `color_name`, `price_override`, `stock_qty`) VALUES
  (1, 'SNK-001-40-GRN', 'EU 40', 'Forest Green', NULL, 12),
  (1, 'SNK-001-41-GRN', 'EU 41', 'Forest Green', NULL, 15),
  (1, 'SNK-001-42-CRM', 'EU 42', 'Cream', NULL, 10),
  (2, 'SNK-002-41-CRM', 'EU 41', 'Cream', NULL, 14),
  (2, 'SNK-002-42-TER', 'EU 42', 'Terracotta', NULL, 8),
  (3, 'SNK-003-41-TER', 'EU 41', 'Terracotta', NULL, 11),
  (3, 'SNK-003-43-CHR', 'EU 43', 'Charcoal', NULL, 9),
  (4, 'SNK-004-41-GRN', 'EU 41', 'Forest Green', NULL, 10),
  (4, 'SNK-004-42-GRN', 'EU 42', 'Forest Green', NULL, 12),
  (5, 'SNK-005-42-CRM', 'EU 42', 'Cream', NULL, 7),
  (6, 'SNK-006-41-GRN', 'EU 41', 'Forest Green', NULL, 9),
  (7, 'SNK-007-42-CHR', 'EU 42', 'Charcoal', NULL, 13),
  (8, 'SNK-008-42-CRM', 'EU 42', 'Cream', NULL, 8),
  (9, 'SNK-009-43-TER', 'EU 43', 'Terracotta', NULL, 6),
  (10, 'SNK-010-41-CHR', 'US 11.5', 'White / University Red', NULL, 15);

INSERT INTO `inventory_logs` (`variant_id`, `changed_by_user_id`, `movement_type`, `quantity_delta`, `stock_after`, `reference_note`)
SELECT `variant_id`, NULL, 'restock', `stock_qty`, `stock_qty`, 'Initial catalog stock seed'
FROM `product_variants`;

UPDATE `products` SET `short_description` = COALESCE(`editorial_note`, LEFT(`description`, 200)), `is_bestseller` = IF(`product_id` IN (1, 2, 3), 1, 0);
UPDATE `products` p JOIN `product_images` pi ON pi.`product_id` = p.`product_id` AND pi.`is_primary` = 1 SET p.`primary_image` = pi.`image_path`;

INSERT INTO `users` (`full_name`, `email`, `password_hash`, `phone`, `role`, `is_active`) VALUES
  ('Store Administrator', 'admin12345@gmail.com', '$2y$12$LCvHH3jE5ciN9wn9mFwiw.iqGuwmcOabypplCoKGqSXUG0mF5SI/2', '+63 917 000 0000', 'admin', 1);
