-- Run once against an existing ordering_system database created from the
-- previous schema. Back up the database before applying this migration.
USE `ordering_system`;

-- Keep the application-owned values, then remove duplicate compatibility data.
UPDATE `product_variants`
SET `variant_sku` = COALESCE(NULLIF(`variant_sku`, ''), `sku`),
    `stock_qty` = COALESCE(`stock_qty`, `stock_quantity`);

UPDATE `products`
SET `sku_prefix` = COALESCE(NULLIF(`sku_prefix`, ''), `sku`);

UPDATE `orders`
SET `delivery_instructions` = COALESCE(NULLIF(`delivery_instructions`, ''), `delivery_notes`),
    `subtotal` = CASE WHEN `subtotal` = 0 THEN `subtotal_amount` ELSE `subtotal` END;

ALTER TABLE `product_variants`
  DROP INDEX `idx_variants_product_stock`,
  DROP INDEX `uq_product_variants_sku`,
  DROP COLUMN `sku`,
  DROP COLUMN `stock_quantity`,
  ADD UNIQUE KEY `uq_product_variants_sku` (`variant_sku`),
  ADD KEY `idx_variants_product_stock` (`product_id`, `stock_qty`);

ALTER TABLE `products`
  DROP INDEX `uq_products_sku`,
  DROP COLUMN `sku`;

ALTER TABLE `orders`
  DROP INDEX `idx_orders_status_placed`,
  DROP COLUMN `delivery_notes`,
  DROP COLUMN `subtotal_amount`,
  DROP COLUMN `placed_at`,
  ADD KEY `idx_orders_status_created` (`order_status`, `created_at`);

ALTER TABLE `order_status_history`
  MODIFY `old_status` VARCHAR(40) DEFAULT NULL,
  MODIFY `new_status` VARCHAR(40) NOT NULL;

