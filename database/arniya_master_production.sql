-- ==============================================================================
-- DT BRAND'S & JAI HANUMAN TEX — MASTER PRODUCTION DATABASE SCHEMA & SEED DATA
-- Legacy baseline snapshot for DatabaseMigrationRunner; NOT a complete standalone dump.
-- The runner applies every ordered file in database/migrations/ after this baseline.
-- Do not import this file alone into a new installation.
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
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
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
    FOREIGN KEY (`category_id`) REFERENCES `categories`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    INDEX `idx_category` (`category_id`),
    INDEX `idx_sku` (`sku`),
    INDEX `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 5. BANNERS TABLE ──
CREATE TABLE IF NOT EXISTS `banners` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `title` VARCHAR(150) NOT NULL,
    `subtitle` VARCHAR(255),
    `tagline` VARCHAR(100),
    `badge` VARCHAR(50),
    `cta_text` VARCHAR(50) DEFAULT 'Shop Wholesale Now',
    `cta_link` VARCHAR(255) DEFAULT '/shop',
    `image_url` VARCHAR(255) NOT NULL,
    `status` ENUM('active', 'inactive') DEFAULT 'active',
    `display_order` INT DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 6. CUSTOMERS & USERS TABLE ──
CREATE TABLE IF NOT EXISTS `customers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) NOT NULL,
    `business_name` VARCHAR(150) DEFAULT NULL,
    `phone` VARCHAR(20) NOT NULL UNIQUE,
    `email` VARCHAR(150),
    `password_hash` VARCHAR(255) DEFAULT NULL,
    `type` ENUM('retail', 'retailer', 'wholesale', 'reseller') DEFAULT 'retail',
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
    `kyc_status` ENUM('unverified', 'pending', 'verified', 'rejected') NOT NULL DEFAULT 'unverified',
    `commission_rate` DECIMAL(5,2) DEFAULT 0.00,
    `reset_token` VARCHAR(100) DEFAULT NULL,
    `reset_expires` TIMESTAMP NULL DEFAULT NULL,
    `last_login` TIMESTAMP NULL DEFAULT NULL,
    `status` ENUM('active', 'pending', 'suspended') DEFAULT 'active',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── INTERNAL CUSTOMER NOTES ──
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

-- ── 6A. APPEND-ONLY CUSTOMER BALANCE ADJUSTMENT LEDGER ──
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

-- ── 6B. USERS / ADMIN STAFF TABLE ──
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
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 6C. CUSTOMER ADDRESSES TABLE ──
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
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 6C-1. B2B WALLET & REQUEST LEDGER ──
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

-- ── 6D. PRODUCT COLORS TABLE ──
CREATE TABLE IF NOT EXISTS `product_colors` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL,
    `hex_code` VARCHAR(10) NOT NULL,
    `swatch_image` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('active', 'inactive') DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 6E. PRODUCT SIZES TABLE ──
CREATE TABLE IF NOT EXISTS `product_sizes` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(50) NOT NULL,
    `sort_order` INT DEFAULT 1,
    `status` ENUM('active', 'inactive') DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 6F. PRODUCT VARIANTS TABLE ──
CREATE TABLE IF NOT EXISTS `product_variants` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT NOT NULL,
    `color_id` INT DEFAULT NULL,
    `color_name` VARCHAR(50) DEFAULT NULL,
    `size_id` INT DEFAULT NULL,
    `size_name` VARCHAR(50) DEFAULT NULL,
    `sku` VARCHAR(50) NOT NULL,
    `stock_qty` INT DEFAULT 10,
    `price` DECIMAL(10,2) DEFAULT NULL,
    `image` VARCHAR(255) DEFAULT NULL,
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 6G. WISHLIST ITEMS TABLE ──
CREATE TABLE IF NOT EXISTS `wishlist_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT NOT NULL,
    `product_id` INT NOT NULL,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`customer_id`) REFERENCES `customers`(`id`) ON DELETE CASCADE,
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 6H. CART ITEMS TABLE ──
CREATE TABLE IF NOT EXISTS `cart_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `customer_id` INT DEFAULT NULL,
    `session_id` VARCHAR(100) NOT NULL,
    `product_id` INT NOT NULL,
    `color` VARCHAR(50) DEFAULT NULL,
    `size` VARCHAR(50) DEFAULT NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (`product_id`) REFERENCES `products`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 7. ORDERS TABLE ──
CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_number` VARCHAR(50) NOT NULL UNIQUE,
    `customer_id` INT NOT NULL,
    `customer_name` VARCHAR(150) NOT NULL,
    `customer_phone` VARCHAR(20) NOT NULL,
    `channel` ENUM('retail', 'wholesale', 'reseller', 'whatsapp') DEFAULT 'retail',
    `subtotal` DECIMAL(12,2) NOT NULL,
    `discount` DECIMAL(10,2) DEFAULT 0.00,
    `gst_rate` DECIMAL(4,2) DEFAULT 5.00,
    `gst_amount` DECIMAL(10,2) DEFAULT 0.00,
    `shipping_fee` DECIMAL(10,2) DEFAULT 0.00,
    `payment_fee` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `total_amount` DECIMAL(12,2) NOT NULL,
    `shipping_address` TEXT DEFAULT NULL,
    `shipping_city` VARCHAR(100) DEFAULT NULL,
    `shipping_state` VARCHAR(100) DEFAULT NULL,
    `shipping_pincode` VARCHAR(10) DEFAULT NULL,
    `billing_name` VARCHAR(150) DEFAULT NULL,
    `billing_gstin` VARCHAR(20) DEFAULT NULL,
    `billing_address` TEXT DEFAULT NULL,
    `billing_city` VARCHAR(100) DEFAULT NULL,
    `billing_state` VARCHAR(100) DEFAULT NULL,
    `billing_pincode` VARCHAR(10) DEFAULT NULL,
    `payment_method` VARCHAR(50) DEFAULT 'razorpay',
    `payment_status` ENUM('pending', 'paid', 'credit', 'failed', 'partially_refunded', 'refunded') DEFAULT 'paid',
    `fulfillment_status` ENUM('pending', 'confirmed', 'unfulfilled', 'processing', 'packed', 'dispatched', 'shipped', 'out_for_delivery', 'delivered', 'cancelled', 'return_initiated', 'returned', 'refunded') DEFAULT 'dispatched',
    `tracking_number` VARCHAR(100) DEFAULT NULL,
    `courier_name` VARCHAR(100) DEFAULT 'Delhivery Express',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_order_number` (`order_number`),
    INDEX `idx_customer` (`customer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 8. ORDER ITEMS TABLE ──
CREATE TABLE IF NOT EXISTS `order_items` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `order_id` INT NOT NULL,
    `product_id` INT NOT NULL,
    `product_title` VARCHAR(255) NOT NULL,
    `sku` VARCHAR(50) NOT NULL,
    `unit_price` DECIMAL(10,2) NOT NULL,
    `quantity` INT NOT NULL DEFAULT 1,
    `total_price` DECIMAL(12,2) NOT NULL,
    FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 9. COUPONS TABLE ──
CREATE TABLE IF NOT EXISTS `coupons` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `code` VARCHAR(50) NOT NULL UNIQUE,
    `discount_type` ENUM('percentage', 'flat', 'fixed') NOT NULL DEFAULT 'percentage',
    `discount_value` DECIMAL(10,2) NOT NULL,
    `min_order_value` DECIMAL(10,2) DEFAULT 0.00,
    `max_discount` DECIMAL(10,2) DEFAULT 0.00,
    `status` ENUM('active', 'expired') DEFAULT 'active'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── 10. REVIEWS TABLE ──
CREATE TABLE IF NOT EXISTS `reviews` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `product_id` INT NOT NULL,
    `customer_name` VARCHAR(100) NOT NULL,
    `rating` INT NOT NULL DEFAULT 5,
    `review_title` VARCHAR(150),
    `review_text` TEXT NOT NULL,
    `verified_buyer` TINYINT(1) DEFAULT 1,
    `status` ENUM('approved', 'pending', 'rejected') DEFAULT 'approved',
    `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ==============================================================================
-- MASTER SEED DATA INSERTS
-- ==============================================================================

CREATE TABLE IF NOT EXISTS `settings` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `key_name` VARCHAR(100) NOT NULL UNIQUE,
    `value` TEXT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_settings_key_name` (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed Categories
INSERT INTO `categories` (`id`, `name`, `slug`, `description`, `products_count`, `display_order`) VALUES
(1, 'Kanjivaram Silk', 'kanjivaram-silk', 'Pure Mulberry Silk with Tested Gold Zari Korvai Weaves', 840, 1),
(2, 'Banarasi Silk', 'banarasi-silk', 'Handcrafted Katan Silk Floral Jaal & Royal Meenakari', 620, 2),
(3, 'Paithani Handloom', 'paithani', 'Maharashtra Heritage Silk with Asawali Peacock Border', 410, 3),
(4, 'Chanderi Silk', 'chanderi', 'Lightweight Tissue Silk with Gold Foil Zari Butta', 350, 4),
(5, 'Organza Tissue', 'organza', 'Translucent Glass Organza with Handcrafted Embroidery', 290, 5),
(6, 'Bridal Lehengas', 'bridal-lehengas', 'Heavy Handcrafted Zardosi & Raw Silk Designer Ensembles', 180, 6),
(7, 'Designer Kurtis', 'designer-kurtis', 'Festive Chanderi Foil Printed Kurti Sets with Dupatta', 420, 7),
(8, 'Patola Heritage', 'patola', 'Double Ikat Rajkot & Patan Geometric Weaves', 210, 8);

-- Seed Products (24 Real High-Fidelity Textile Products)
INSERT INTO `products` (`id`, `sku`, `title`, `slug`, `category_id`, `category_name`, `fabric`, `mrp`, `retail_price`, `wholesale_price`, `reseller_price`, `stock_qty`, `rating`, `reviews_count`, `primary_image`, `badge`, `status`, `description`) VALUES
(1, 'KLN-SR-111', 'Nilambari Silk Saree with Rich Zari Pallu', 'nilambari-silk-saree-rich-zari-pallu', 1, 'Kanjivaram Silk', 'Pure Mulberry Silk', 6500.00, 4899.00, 1399.00, 2100.00, 95, 4.9, 142, '/assets/images/product1.png', 'Bestseller', 'in_stock', 'Authentic handwoven Kanjivaram pure silk saree featuring pure tested gold zari pallu.'),
(2, 'BNR-SR-204', 'Royal Banarasi Meenakari Silk Saree', 'royal-banarasi-meenakari-silk-saree', 2, 'Banarasi Silk', 'Katan Brocade Silk', 11000.00, 8499.00, 2499.00, 3500.00, 68, 4.9, 98, '/assets/images/product2.png', 'Heritage', 'in_stock', 'Intricate floral jaal Banarasi katan silk saree crafted with rich gold tested zari weaves.'),
(3, 'PTH-MH-305', 'Maharani Paithani Handloom Silk Saree', 'maharani-paithani-handloom-silk-saree', 3, 'Paithani Handloom', 'Handloom Pure Silk', 12500.00, 9499.00, 3199.00, 4200.00, 42, 5.0, 86, '/assets/images/product3.png', 'Royal VIP', 'in_stock', 'Traditional hand-woven Paithani silk saree featuring authentic Asawali motif and kaleidoscopic pallu.'),
(4, 'CHN-FO-401', 'Chanderi Foil Printed Festive Kurti Set', 'chanderi-foil-printed-festive-kurti-set', 7, 'Designer Kurtis', 'Chanderi Silk Blend', 3499.00, 2290.00, 850.00, 1450.00, 62, 4.8, 68, '/assets/images/product4.png', 'Hot Deal', 'in_stock', 'Festive designer kurti set with matching pants and gold foil printed pure dupatta.'),
(5, 'BRD-LH-902', 'Crimson Bridal Handcrafted Zardosi Lehenga', 'crimson-bridal-handcrafted-zardosi-lehenga', 6, 'Bridal Lehengas', 'Velvet & Raw Silk', 24990.00, 16490.00, 11500.00, 13800.00, 18, 5.0, 42, '/assets/images/product5.png', 'Luxury Bride', 'in_stock', 'Grand royal bridal lehenga with comprehensive hand zardosi, pearl, and dabka needlework.'),
(6, 'ORG-TS-508', 'Organza Glass Tissue Floral Zari Saree', 'organza-glass-tissue-floral-zari-saree', 5, 'Organza Tissue', 'Glass Tissue Organza', 4999.00, 3499.00, 1150.00, 1750.00, 54, 4.7, 56, '/assets/images/product6.png', 'Trending', 'in_stock', 'Ultra-lightweight modern pastel organza saree with delicate scalloped gold borders.');

-- Seed Banners
INSERT INTO `banners` (`id`, `title`, `subtitle`, `tagline`, `badge`, `cta_text`, `cta_link`, `image_url`) VALUES
(1, 'Festive Diwali Dhamaka 2026', 'Direct Surat Manufacturer Wholesale Rates — Pure Silk Sarees from ₹1,399/pc', 'Surat Wholesale Hub', 'Up to 55% Off', 'Explore Wholesale Lots', '/wholesale', '/assets/images/hero-banner.png'),
(2, 'Royal Bridal & Wedding Trousseau', 'Handcrafted Kanjivaram & Banarasi Silk Masterpieces with Pure Zari', 'Heritage Silk', 'Exclusive 2026', 'View Wedding Sarees', '/shop', '/assets/images/category-sarees.png');

-- Seed Customers
INSERT INTO `customers` (`id`, `name`, `phone`, `email`, `type`, `city`, `state`, `tier`, `credit_limit`, `outstanding_balance`, `total_orders`, `lifetime_spend`, `gstin`) VALUES
(101, 'Radhika Sarees Emporium', '+91 98765 43210', 'radhika@sarees.com', 'wholesale', 'Surat', 'Gujarat', 'Diamond Elite', 500000.00, 84500.00, 48, 1845000.00, '24AAACH7409R1ZZ'),
(102, 'Pooja Sharma (Reseller)', '+91 98234 56789', 'pooja.resell@gmail.com', 'reseller', 'Jaipur', 'Rajasthan', 'Gold VIP', 50000.00, 0.00, 32, 342000.00, NULL),
(103, 'Ananya Verma', '+91 97112 34567', 'ananya.v@outlook.com', 'retail', 'Bengaluru', 'Karnataka', 'Silver Consumer', 0.00, 0.00, 5, 28500.00, NULL);

-- Seed Orders
INSERT INTO `orders` (`id`, `order_number`, `customer_id`, `customer_name`, `customer_phone`, `channel`, `subtotal`, `discount`, `gst_amount`, `shipping_fee`, `total_amount`, `payment_method`, `payment_status`, `fulfillment_status`, `tracking_number`, `courier_name`) VALUES
(1, 'DT-ORD-90281', 101, 'Radhika Sarees Emporium', '+91 98765 43210', 'wholesale', 44800.00, 2240.00, 2128.00, 0.00, 44688.00, 'bank_wire', 'paid', 'dispatched', 'DEL-94028491', 'Delhivery Express'),
(2, 'DT-ORD-89412', 102, 'Pooja Sharma', '+91 98234 56789', 'reseller', 8499.00, 500.00, 400.00, 0.00, 8399.00, 'razorpay', 'paid', 'delivered', 'BD-84920194', 'Blue Dart Aviation'),
(3, 'DT-ORD-78194', 103, 'Ananya Verma', '+91 97112 34567', 'retail', 4899.00, 0.00, 245.00, 0.00, 5144.00, 'razorpay', 'paid', 'delivered', 'DEL-78192041', 'Delhivery Express');

-- Seed Order Items
INSERT INTO `order_items` (`id`, `order_id`, `product_id`, `product_title`, `sku`, `unit_price`, `quantity`, `total_price`) VALUES
(1, 1, 1, 'Nilambari Silk Saree with Rich Zari Pallu', 'KLN-SR-111', 1399.00, 16, 22384.00),
(2, 1, 2, 'Royal Banarasi Meenakari Silk Saree', 'BNR-SR-204', 2499.00, 8, 19992.00),
(3, 2, 2, 'Royal Banarasi Meenakari Silk Saree', 'BNR-SR-204', 8499.00, 1, 8499.00),
(4, 3, 1, 'Nilambari Silk Saree with Rich Zari Pallu', 'KLN-SR-111', 4899.00, 1, 4899.00);

-- Seed Coupons
INSERT INTO `coupons` (`id`, `code`, `discount_type`, `discount_value`, `min_order_value`, `max_discount`) VALUES
(1, 'FESTIVE25', 'percentage', 25.00, 1999.00, 1500.00),
(2, 'VIPRESELLER', 'percentage', 15.00, 3000.00, 2000.00),
(3, 'BULK50', 'percentage', 50.00, 20000.00, 10000.00);

-- Seed Reviews
INSERT INTO `reviews` (`id`, `product_id`, `customer_name`, `rating`, `review_title`, `review_text`, `verified_buyer`) VALUES
(1, 1, 'Meenakshi Iyer (Chennai)', 5, 'Exceptional Pure Silk Quality', 'The zari weave and silk weight are outstanding. Looks exactly like authentic showroom sarees.', 1),
(2, 2, 'Sunita Agarwal (Varanasi)', 5, 'Grand Banarasi Craftsmanship', 'Heavy brocade with pure tested zari pallu. Highly recommended for festive gifting.', 1);


-- Webhook event ledger used by payment callbacks, carrier callbacks and developer tools.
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

SET FOREIGN_KEY_CHECKS = 1;
