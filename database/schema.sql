-- ==============================================================================
-- DT BRAND'S & JAI HANUMAN TEX — MASTER PRODUCTION DATABASE SCHEMA
-- Baseline reference snapshot; NOT a complete standalone installation schema.
-- Do not import this file alone. Use install.php to apply database/migrations/*.sql.
-- Later coupon, payment, audit, shipping, and admin features are migration-owned.
-- Target: MySQL 8.0+ / MariaDB
-- ==============================================================================

SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+05:30";

-- ── 1. CATEGORIES TABLE ──
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `description` TEXT,
    `image` VARCHAR(255) DEFAULT '/assets/images/category-sarees.png',
    `banner_image` VARCHAR(255) DEFAULT '/assets/images/hero-banner.png',
    `products_count` INT DEFAULT 0,
    `display_order` INT DEFAULT 1,
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_cat_slug` (`slug`),
    INDEX `idx_cat_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 2. SUBCATEGORIES TABLE ──
CREATE TABLE IF NOT EXISTS `subcategories` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `category_id` INT NOT NULL,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(100) NOT NULL UNIQUE,
    `description` TEXT,
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_subcat_category` (`category_id`),
    INDEX `idx_subcat_slug` (`slug`),
    FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Product brands / house labels ──
CREATE TABLE IF NOT EXISTS `product_brands` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `slug` VARCHAR(150) NOT NULL UNIQUE,
    `description` TEXT NULL,
    `logo_url` VARCHAR(255) NULL,
    `seo_title` VARCHAR(255) NULL,
    `seo_description` VARCHAR(500) NULL,
    `tier` VARCHAR(50) NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_brand_slug` (`slug`),
    INDEX `idx_brand_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 3. PRODUCTS TABLE ──
CREATE TABLE IF NOT EXISTS `products` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `sku` VARCHAR(50) NOT NULL UNIQUE,
    `title` VARCHAR(255) NOT NULL,
    `slug` VARCHAR(255) NOT NULL UNIQUE,
    `category_id` INT DEFAULT 1,
    `brand_id` INT UNSIGNED DEFAULT NULL,
    `category_name` VARCHAR(100) NOT NULL,
    `subcategory_id` INT DEFAULT NULL,
    `subcategory` VARCHAR(100) DEFAULT NULL,
    `fabric` VARCHAR(100) DEFAULT 'Pure Silk',
    `weave` VARCHAR(100) DEFAULT 'Handloom Brocade',
    `zari_type` VARCHAR(100) DEFAULT 'Tested Gold Zari',
    `pallu_style` VARCHAR(100) DEFAULT 'Heavy Rich Zari Pallu',
    `blouse_piece` VARCHAR(100) DEFAULT 'Running Blouse Included (0.8m)',
    `occasion` VARCHAR(100) DEFAULT 'Bridal & Festive',
    `mrp` DECIMAL(10,2) NOT NULL,
    `retail_price` DECIMAL(10,2) NOT NULL,
    `wholesale_price` DECIMAL(10,2) NOT NULL,
    `reseller_price` DECIMAL(10,2) NOT NULL,
    `moq_single` INT DEFAULT 1,
    `moq_half_set` INT DEFAULT 4,
    `moq_full_set` INT DEFAULT 8,
    `moq_master_bale` INT DEFAULT 24,
    `stock_qty` INT DEFAULT 50,
    `rating` DECIMAL(2,1) DEFAULT 4.9,
    `reviews_count` INT DEFAULT 120,
    `primary_image` VARCHAR(255) NOT NULL,
    `badge` VARCHAR(50) DEFAULT 'Bestseller',
    `is_featured` TINYINT(1) DEFAULT 1,
    `is_bestseller` TINYINT(1) DEFAULT 1,
    `status` ENUM('in_stock', 'low_stock', 'out_of_stock', 'draft') DEFAULT 'in_stock',
    `description` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_products_category` (`category_id`),
    INDEX `idx_products_sku` (`sku`),
    INDEX `idx_products_slug` (`slug`),
    INDEX `idx_products_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Product attributes / selectable taxonomy terms ──
CREATE TABLE IF NOT EXISTS `product_attributes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `slug` VARCHAR(150) NOT NULL UNIQUE,
    `type` ENUM('text','select','color','size','swatch') NOT NULL DEFAULT 'text',
    `values_json` TEXT NULL,
    `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_attr_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 4. PRODUCT MEDIA TABLE ──
CREATE TABLE IF NOT EXISTS `product_media` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT NOT NULL,
    `image_url` VARCHAR(255) NOT NULL,
    `is_primary` TINYINT(1) DEFAULT 0,
    `sort_order` INT DEFAULT 0,
    INDEX `idx_media_product` (`product_id`),
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 5. PRODUCT COLORS TABLE ──
CREATE TABLE IF NOT EXISTS `product_colors` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL,
    `hex_code` VARCHAR(10) NOT NULL,
    `swatch_image` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('active', 'inactive') DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 6. PRODUCT SIZES TABLE ──
CREATE TABLE IF NOT EXISTS `product_sizes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL,
    `sort_order` INT DEFAULT 1,
    `status` ENUM('active', 'inactive') DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 7. PRODUCT VARIANTS TABLE ──
CREATE TABLE IF NOT EXISTS `product_variants` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT NOT NULL,
    `color_id` INT DEFAULT NULL,
    `color_name` VARCHAR(50) DEFAULT NULL,
    `size_id` INT DEFAULT NULL,
    `size_name` VARCHAR(50) DEFAULT NULL,
    `sku` VARCHAR(50) NOT NULL UNIQUE,
    `stock_qty` INT DEFAULT 10,
    `mrp` DECIMAL(10,2) DEFAULT NULL,
    `price` DECIMAL(10,2) DEFAULT NULL,
    `wholesale_price` DECIMAL(10,2) DEFAULT NULL,
    `reseller_price` DECIMAL(10,2) DEFAULT NULL,
    `image` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_variant_product` (`product_id`),
    INDEX `idx_variant_color` (`color_id`),
    INDEX `idx_variant_size` (`size_id`),
    UNIQUE KEY `uniq_prod_color_size` (`product_id`, `color_id`, `size_id`),
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 8. CUSTOMERS TABLE ──
CREATE TABLE IF NOT EXISTS `customers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `business_name` VARCHAR(150) DEFAULT NULL,
    `phone` VARCHAR(20) NOT NULL UNIQUE,
    `email` VARCHAR(150),
    `password_hash` VARCHAR(255) DEFAULT NULL,
    `type` ENUM('retail', 'wholesale', 'reseller', 'retailer') DEFAULT 'retail',
    `requested_trade_type` ENUM('retailer', 'wholesale', 'reseller') DEFAULT NULL,
    `city` VARCHAR(100),
    `state` VARCHAR(100),
    `tier` VARCHAR(50) DEFAULT 'Standard',
    `credit_limit` DECIMAL(12,2) DEFAULT 0.00,
    `outstanding_balance` DECIMAL(12,2) DEFAULT 0.00,
    `total_orders` INT DEFAULT 0,
    `lifetime_spend` DECIMAL(12,2) DEFAULT 0.00,
    `gstin` VARCHAR(20) DEFAULT NULL,
    `gst_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `pan` VARCHAR(20) DEFAULT NULL,
    `kyc_status` ENUM('unverified', 'pending', 'verified', 'rejected') DEFAULT 'unverified',
    `commission_rate` DECIMAL(5,2) DEFAULT 0.00,
    `reset_token` VARCHAR(100) DEFAULT NULL,
    `reset_expires` TIMESTAMP NULL DEFAULT NULL,
    `last_login` TIMESTAMP NULL DEFAULT NULL,
    `status` ENUM('active', 'pending', 'suspended') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_cust_phone` (`phone`),
    INDEX `idx_cust_email` (`email`),
    INDEX `idx_cust_type` (`type`),
    INDEX `idx_cust_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 8.1 APPEND-ONLY CUSTOMER WHATSAPP MARKETING CONSENT ──
-- No row means unknown; only the latest explicit opted_in event is eligible for outreach.
CREATE TABLE IF NOT EXISTS `customer_whatsapp_marketing_consent_events` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_id` INT NOT NULL,
    `consent_state` ENUM('opted_in', 'opted_out') NOT NULL,
    `source` VARCHAR(40) NOT NULL DEFAULT 'account_settings',
    `recorded_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    INDEX `idx_customer_whatsapp_consent_latest` (`customer_id`, `id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 8A. INTERNAL CUSTOMER NOTES ──
CREATE TABLE IF NOT EXISTS `customer_notes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT NOT NULL,
    `author_id` INT DEFAULT NULL,
    `author_name` VARCHAR(150) NOT NULL,
    `note_text` TEXT NOT NULL,
    `is_important` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_customer_notes_customer_order` (`customer_id`, `is_important`, `created_at`, `id`),
    CONSTRAINT `fk_customer_notes_customer`
        FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 8B. APPEND-ONLY CUSTOMER BALANCE ADJUSTMENT LEDGER ──
CREATE TABLE IF NOT EXISTS `customer_balance_adjustments` (
    `adjustment_id` VARCHAR(64) NOT NULL,
    `customer_id` INT NOT NULL,
    `adjustment_amount` DECIMAL(12,2) NOT NULL,
    `balance_before` DECIMAL(12,2) NOT NULL,
    `balance_after` DECIMAL(12,2) NOT NULL,
    `currency` VARCHAR(3) NOT NULL DEFAULT 'INR',
    `reason` VARCHAR(500) NOT NULL,
    `reference_text` VARCHAR(100) DEFAULT NULL,
    `idempotency_hash` CHAR(64) NOT NULL,
    `adjusted_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`adjustment_id`),
    INDEX `idx_customer_balance_adjustments_customer_created` (`customer_id`, `created_at`),
    CONSTRAINT `fk_customer_balance_adjustments_customer`
        FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 9. USERS / ADMIN STAFF TABLE ──
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(150) NOT NULL UNIQUE,
    `phone` VARCHAR(20) DEFAULT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('super_admin', 'admin', 'manager', 'staff') DEFAULT 'admin',
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `last_login` TIMESTAMP NULL DEFAULT NULL,
    `reset_token` VARCHAR(100) DEFAULT NULL,
    `reset_expires` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 10. CUSTOMER ADDRESSES TABLE ──
CREATE TABLE IF NOT EXISTS `addresses` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT NOT NULL,
    `recipient_name` VARCHAR(150) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `address_line1` VARCHAR(255) NOT NULL,
    `address_line2` VARCHAR(255),
    `city` VARCHAR(100) NOT NULL,
    `state` VARCHAR(100) NOT NULL,
    `pincode` VARCHAR(10) NOT NULL,
    `address_type` VARCHAR(32) NOT NULL DEFAULT 'home',
    `is_default` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_addr_customer` (`customer_id`),
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── B2B WALLET & REQUEST LEDGER ──
CREATE TABLE IF NOT EXISTS `wallets` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT NOT NULL UNIQUE,
    `balance` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `pending_payout` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `lifetime_earned` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_wallet_customer` (`customer_id`),
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `wallet_transactions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `wallet_id` INT NOT NULL,
    `customer_id` INT NOT NULL,
    `order_id` INT DEFAULT NULL,
    `transaction_type` ENUM('credit', 'debit', 'payout', 'adjustment') NOT NULL,
    `amount` DECIMAL(10,2) NOT NULL,
    `balance_after` DECIMAL(12,2) NOT NULL,
    `reference_note` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('completed', 'pending', 'cancelled') NOT NULL DEFAULT 'completed',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_wtx_customer` (`customer_id`),
    INDEX `idx_wtx_order` (`order_id`),
    INDEX `idx_wtx_status_type` (`status`, `transaction_type`),
    FOREIGN KEY (`wallet_id`) REFERENCES `wallets`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 11. CART ITEMS TABLE ──
CREATE TABLE IF NOT EXISTS `cart_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT DEFAULT NULL,
    `session_id` VARCHAR(100) NOT NULL,
    `product_id` INT NOT NULL,
    `variant_id` INT DEFAULT NULL,
    `color` VARCHAR(50) DEFAULT NULL,
    `size` VARCHAR(50) DEFAULT NULL,
    `price` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `quantity` INT NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_cart_session` (`session_id`),
    INDEX `idx_cart_customer` (`customer_id`),
    INDEX `idx_cart_variant` (`variant_id`),
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 12. WISHLIST ITEMS TABLE ──
CREATE TABLE IF NOT EXISTS `wishlist_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT NOT NULL,
    `product_id` INT NOT NULL,
    `variant_id` INT DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_wishlist_customer` (`customer_id`),
    INDEX `idx_wishlist_product` (`product_id`),
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 13. ORDERS TABLE ──
CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_number` VARCHAR(50) NOT NULL UNIQUE,
    `idempotency_key` VARCHAR(64) DEFAULT NULL,
    `customer_id` INT DEFAULT NULL,
    `customer_name` VARCHAR(150) NOT NULL,
    `customer_phone` VARCHAR(20) NOT NULL,
    `customer_email` VARCHAR(150) DEFAULT NULL,
    `channel` ENUM('retail', 'wholesale', 'reseller', 'retailer', 'whatsapp') DEFAULT 'retail',
    `subtotal` DECIMAL(12,2) NOT NULL,
    `discount` DECIMAL(10,2) DEFAULT 0.00,
    `gst_rate` DECIMAL(4,2) DEFAULT 5.00,
    `gst_amount` DECIMAL(10,2) DEFAULT 0.00,
    `shipping_fee` DECIMAL(10,2) DEFAULT 0.00,
    `payment_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `total_amount` DECIMAL(12,2) NOT NULL,
    `payment_method` ENUM('cod', 'razorpay', 'bank_transfer', 'wallet', 'credit') DEFAULT 'razorpay',
    `payment_status` ENUM('pending', 'paid', 'failed', 'partially_refunded', 'refunded') DEFAULT 'pending',
    `order_status` ENUM('new', 'pending', 'confirmed', 'unfulfilled', 'processing', 'packed', 'dispatched', 'shipped', 'out_for_delivery', 'delivered', 'cancelled', 'return_initiated', 'returned', 'refunded') DEFAULT 'new',
    `shipping_address` TEXT NOT NULL,
    `shipping_city` VARCHAR(100) DEFAULT NULL,
    `shipping_state` VARCHAR(100) DEFAULT NULL,
    `shipping_pincode` VARCHAR(10) DEFAULT NULL,
    `billing_name` VARCHAR(150) DEFAULT NULL,
    `billing_gstin` VARCHAR(20) DEFAULT NULL,
    `billing_address` TEXT DEFAULT NULL,
    `billing_city` VARCHAR(100) DEFAULT NULL,
    `billing_state` VARCHAR(100) DEFAULT NULL,
    `billing_pincode` VARCHAR(10) DEFAULT NULL,
    `awb_number` VARCHAR(50) DEFAULT NULL,
    `courier_partner` VARCHAR(50) DEFAULT NULL,
    `tracking_url` VARCHAR(255) DEFAULT NULL,
    `notes` TEXT,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_order_number` (`order_number`),
    UNIQUE KEY `uq_orders_idempotency_key` (`idempotency_key`),
    INDEX `idx_order_customer` (`customer_id`),
    INDEX `idx_order_status` (`order_status`),
    INDEX `idx_order_payment` (`payment_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 14. ORDER ITEMS TABLE ──
CREATE TABLE IF NOT EXISTS `order_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL,
    `product_id` INT NOT NULL,
    `variant_id` INT DEFAULT NULL,
    `product_title` VARCHAR(255) NOT NULL,
    `sku` VARCHAR(50) NOT NULL,
    `color` VARCHAR(50) DEFAULT NULL,
    `size` VARCHAR(50) DEFAULT NULL,
    `unit_price` DECIMAL(10,2) NOT NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    `subtotal` DECIMAL(12,2) NOT NULL,
    INDEX `idx_item_order` (`order_id`),
    INDEX `idx_item_product` (`product_id`),
    INDEX `idx_item_variant` (`variant_id`),
    FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 15. COUPONS TABLE ──
CREATE TABLE IF NOT EXISTS `coupons` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(50) NOT NULL UNIQUE,
    `title` VARCHAR(150) NOT NULL,
    `discount_type` ENUM('percentage', 'flat', 'fixed') NOT NULL DEFAULT 'percentage',
    `discount_value` DECIMAL(10,2) NOT NULL,
    `min_order_value` DECIMAL(10,2) DEFAULT 0.00,
    `min_order_amount` DECIMAL(10,2) DEFAULT 0.00,
    `max_discount` DECIMAL(10,2) DEFAULT NULL,
    `usage_limit` INT DEFAULT 1000,
    `used_count` INT DEFAULT 0,
    `channel` VARCHAR(50) NOT NULL DEFAULT 'all',
    `status` ENUM('active', 'inactive', 'expired') DEFAULT 'active',
    `starts_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_coupon_code` (`code`),
    INDEX `idx_coupon_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 16. WEBHOOK EVENTS TABLE (legacy + developer ledger compatible) ──
CREATE TABLE IF NOT EXISTS `webhook_events` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `provider` VARCHAR(50) NULL DEFAULT NULL,
    `event_id` VARCHAR(150) NOT NULL UNIQUE,
    `event_type` VARCHAR(64) NOT NULL DEFAULT 'system.event',
    `direction` ENUM('inbound', 'outbound') NOT NULL DEFAULT 'inbound',
    `source_gateway` VARCHAR(50) NOT NULL DEFAULT 'system',
    `target_url` VARCHAR(255) NULL,
    `payload` JSON NULL,
    `payload_json` LONGTEXT NULL,
    `headers_json` TEXT NULL,
    `signature` VARCHAR(255) NULL,
    `signature_valid` TINYINT(1) DEFAULT 1,
    `status` ENUM('received', 'processing', 'processed', 'pending', 'delivered', 'failed') NOT NULL DEFAULT 'received',
    `http_status` INT NULL,
    `response_body` TEXT NULL,
    `attempts` INT NOT NULL DEFAULT 1,
    `max_attempts` INT NOT NULL DEFAULT 5,
    `next_retry_at` DATETIME NULL,
    `error` TEXT DEFAULT NULL,
    `received_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    `processed_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_webhook_provider` (`provider`),
    INDEX `idx_webhook_status` (`status`),
    INDEX `idx_wh_type` (`event_type`),
    INDEX `idx_wh_gateway` (`source_gateway`),
    INDEX `idx_wh_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── WHATSAPP INBOUND MESSAGE INBOX PROJECTION ──
CREATE TABLE IF NOT EXISTS `whatsapp_inbound_messages` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `message_id` VARCHAR(191) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    `sender_wa_id` VARCHAR(16) NOT NULL,
    `sender_name` VARCHAR(150) DEFAULT NULL,
    `message_type` VARCHAR(32) NOT NULL DEFAULT 'unknown',
    `message_text` TEXT NOT NULL,
    `provider_timestamp` DATETIME DEFAULT NULL,
    `received_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_whatsapp_inbound_message_id` (`message_id`),
    KEY `idx_whatsapp_inbound_sender_id` (`sender_wa_id`, `id`),
    KEY `idx_whatsapp_inbound_received_at` (`received_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 17. NOTIFICATIONS TABLE ──
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT DEFAULT NULL,
    `customer_id` INT DEFAULT NULL,
    `type` VARCHAR(50) NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `message` TEXT NOT NULL,
    `link` VARCHAR(255) DEFAULT NULL,
    `is_read` TINYINT(1) DEFAULT 0,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_notif_user` (`user_id`),
    INDEX `idx_notif_read` (`is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 18. AUDIT LOGS TABLE ──
CREATE TABLE IF NOT EXISTS `audit_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `correlation_id` VARCHAR(64) NULL,
    `user_id` INT DEFAULT NULL,
    `user_name` VARCHAR(100) DEFAULT 'system',
    `actor_role` VARCHAR(50) DEFAULT 'admin',
    `action` VARCHAR(100) NOT NULL,
    `entity_type` VARCHAR(50) NOT NULL,
    `entity_id` VARCHAR(50) NOT NULL,
    `old_values` JSON DEFAULT NULL,
    `new_values` JSON DEFAULT NULL,
    `status` ENUM('success', 'warning', 'failure') NOT NULL DEFAULT 'success',
    `details` TEXT NULL,
    `ip_address` VARCHAR(45) DEFAULT NULL,
    `user_agent` VARCHAR(255) DEFAULT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_audit_corr` (`correlation_id`),
    INDEX `idx_audit_action` (`action`),
    INDEX `idx_audit_entity` (`entity_type`, `entity_id`),
    INDEX `idx_audit_created` (`created_at`),
    INDEX `idx_audit_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 19. INVENTORY LEDGER TABLE ──
CREATE TABLE IF NOT EXISTS `inventory_ledger` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT NOT NULL,
    `variant_id` INT NULL DEFAULT NULL,
    `sku` VARCHAR(100) NULL,
    `movement_type` ENUM('inward', 'outward', 'adjustment', 'order_deduction', 'order_cancellation', 'audit') NOT NULL DEFAULT 'adjustment',
    `previous_qty` INT NOT NULL DEFAULT 0,
    `adjustment_qty` INT NOT NULL DEFAULT 0,
    `receipt_unit_cost` DECIMAL(12,2) NULL DEFAULT NULL,
    `receipt_supplier` VARCHAR(120) NULL DEFAULT NULL,
    `new_qty` INT NOT NULL DEFAULT 0,
    `reason` VARCHAR(255) NULL,
    `reference_id` VARCHAR(100) NULL,
    `idempotency_hash` CHAR(64) NULL DEFAULT NULL,
    `request_fingerprint` CHAR(64) NULL DEFAULT NULL,
    `operator` VARCHAR(100) NULL DEFAULT 'Admin',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_inv_product` (`product_id`),
    INDEX `idx_inv_variant` (`variant_id`),
    INDEX `idx_inv_movement` (`movement_type`),
    INDEX `idx_inv_created` (`created_at`),
    UNIQUE KEY `uq_inv_ledger_idempotency` (`idempotency_hash`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 20. OPERATING EXPENSE LEDGER ──
CREATE TABLE IF NOT EXISTS `operating_expense_ledger` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `entry_type` ENUM('expense', 'reversal') NOT NULL,
    `amount_signed` DECIMAL(12,2) NOT NULL,
    `category` VARCHAR(40) NOT NULL,
    `description` VARCHAR(500) NOT NULL,
    `incurred_on` DATE NOT NULL,
    `vendor` VARCHAR(120) DEFAULT NULL,
    `reference_text` VARCHAR(100) DEFAULT NULL,
    `reverses_entry_id` BIGINT UNSIGNED DEFAULT NULL,
    `idempotency_hash` CHAR(64) NOT NULL,
    `request_fingerprint` CHAR(64) NOT NULL,
    `recorded_by` INT DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_operating_expense_idempotency` (`idempotency_hash`),
    UNIQUE KEY `uq_operating_expense_reversal` (`reverses_entry_id`),
    CONSTRAINT `fk_operating_expense_reversal` FOREIGN KEY (`reverses_entry_id`) REFERENCES `operating_expense_ledger` (`id`) ON DELETE RESTRICT,
    KEY `idx_operating_expense_incurred` (`incurred_on`, `id`),
    KEY `idx_operating_expense_category` (`category`, `incurred_on`),
    KEY `idx_operating_expense_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 21. FEATURE FLAGS TABLE ──
CREATE TABLE IF NOT EXISTS `feature_flags` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `flag_key` VARCHAR(64) NOT NULL UNIQUE,
    `title` VARCHAR(128) NOT NULL,
    `description` VARCHAR(255) NULL,
    `is_enabled` TINYINT(1) NOT NULL DEFAULT 0,
    `category` VARCHAR(64) NOT NULL DEFAULT 'core',
    `updated_by` INT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_ff_key` (`flag_key`),
    INDEX `idx_ff_enabled` (`is_enabled`),
    INDEX `idx_ff_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 21. CRON / BACKGROUND JOBS REGISTRY TABLE ──
CREATE TABLE IF NOT EXISTS `cron_jobs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `job_code` VARCHAR(64) NOT NULL UNIQUE,
    `name` VARCHAR(128) NOT NULL,
    `description` VARCHAR(255) NULL,
    `schedule` VARCHAR(64) NOT NULL DEFAULT '0 * * * *',
    `is_active` TINYINT(1) NOT NULL DEFAULT 0,
    `last_run_at` DATETIME NULL,
    `next_run_at` DATETIME NULL,
    `last_status` ENUM('idle', 'running', 'success', 'error') NOT NULL DEFAULT 'idle',
    `last_error` TEXT NULL,
    `last_duration_ms` INT NOT NULL DEFAULT 0,
    `total_runs` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_cron_code` (`job_code`),
    INDEX `idx_cron_active` (`is_active`),
    INDEX `idx_cron_status` (`last_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 22. STRUCTURED SYSTEM LOGS TABLE ──
CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `key_name` VARCHAR(100) NOT NULL UNIQUE,
    `value` TEXT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_settings_key_name` (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `system_logs` (
    `id` BIGINT AUTO_INCREMENT PRIMARY KEY,
    `channel` VARCHAR(32) NOT NULL DEFAULT 'system',
    `level` ENUM('DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL') NOT NULL DEFAULT 'INFO',
    `message` TEXT NOT NULL,
    `context` JSON NULL,
    `ip_address` VARCHAR(45) NULL,
    `user_agent` VARCHAR(255) NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_syslog_channel_level` (`channel`, `level`),
    INDEX `idx_syslog_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
