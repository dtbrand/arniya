<?php
declare(strict_types=1);

namespace DTBrand;

/**
 * DeveloperManager.php — Central Enterprise Developer & API Admin Suite
 * DT Brand's & Jai Hanuman Tex
 *
 * Section 37: Developer / API Admin Implementation
 * API Registry, Probe Availability Inventory, Webhook Events & Deliveries,
 * Background Queue Jobs Studio, Route Map & Completeness Inspector,
 * Schema Migration Ledger, and Zero-Secret System Diagnostics & Profiler.
 *
 * Non-negotiable security requirements:
 * Zero secret leakage (passwords, tokens, HMAC keys, API secrets, DB credentials).
 * All admin actions require authentication, CSRF validation, and audit logging.
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/AuditManager.php';

class DeveloperManager
{
    private static ?self $instance = null;
    private ?\PDO $pdo = null;
    private string $webhookReadStatus = 'unknown';
    private string $queueReadStatus = 'unknown';

    /** @var array<string,array<string,mixed>> In-memory fallback API registry */
    private array $mockApiRegistry = [];

    /** @var array<int,array<string,mixed>> In-memory fallback webhook events */
    private array $mockWebhooks = [
        [
            'id' => 1,
            'event_id' => 'evt_rzp_01',
            'event_type' => 'payment.captured',
            'direction' => 'inbound',
            'source_gateway' => 'razorpay',
            'target_url' => 'https://jaihanumantex.in/api/webhooks/razorpay.php',
            'payload_json' => '{"entity":"event","event":"payment.captured","payload":{"payment":{"id":"pay_live_019283","amount":450000,"currency":"INR","status":"captured"}}}',
            'status' => 'delivered',
            'http_status' => 200,
            'response_body' => '{"status":"success","order_updated":true}',
            'attempts' => 1,
            'max_attempts' => 5,
            'created_at' => '2026-09-12 18:40:12'
        ],
        [
            'id' => 2,
            'event_id' => 'evt_cfr_02',
            'event_type' => 'order.paid',
            'direction' => 'inbound',
            'source_gateway' => 'cashfree',
            'target_url' => 'https://jaihanumantex.in/api/webhooks/cashfree.php',
            'payload_json' => '{"type":"PAYMENT_SUCCESS_WEBHOOK","data":{"order":{"order_id":"JH-2026-9021","order_amount":6200.00}}}',
            'status' => 'delivered',
            'http_status' => 200,
            'response_body' => '{"status":"OK","order_id":"JH-2026-9021"}',
            'attempts' => 1,
            'max_attempts' => 5,
            'created_at' => '2026-09-12 19:15:30'
        ],
        [
            'id' => 3,
            'event_id' => 'evt_wa_03',
            'event_type' => 'message.status',
            'direction' => 'inbound',
            'source_gateway' => 'whatsapp',
            'target_url' => 'https://jaihanumantex.in/api/whatsapp/webhook.php',
            'payload_json' => '{"entry":[{"changes":[{"field":"messages","value":{"statuses":[{"id":"wamid.HBgMOTE3MDQ2MzYzNTI4","status":"delivered"}]}}]}]}',
            'status' => 'delivered',
            'http_status' => 200,
            'response_body' => '{"received":true}',
            'attempts' => 1,
            'max_attempts' => 5,
            'created_at' => '2026-09-12 20:05:44'
        ],
        [
            'id' => 4,
            'event_id' => 'evt_out_04',
            'event_type' => 'order.dispatched',
            'direction' => 'outbound',
            'source_gateway' => 'shiprocket',
            'target_url' => 'https://apiv2.shiprocket.in/v1/external/orders/create/adhoc',
            'payload_json' => '{"order_id":"JH-2026-8910","pickup_location":"Surat Textile Market","delivery_pincode":"395002"}',
            'status' => 'delivered',
            'http_status' => 200,
            'response_body' => '{"order_id":8910,"shipment_id":120938,"status":"AWB Assigned"}',
            'attempts' => 1,
            'max_attempts' => 5,
            'created_at' => '2026-09-12 21:30:10'
        ],
        [
            'id' => 5,
            'event_id' => 'evt_fail_05',
            'event_type' => 'customer.sync',
            'direction' => 'outbound',
            'source_gateway' => 'crm_webhook',
            'target_url' => 'https://external-crm.example.com/api/sync',
            'payload_json' => '{"customer_id":1024,"name":"Pooja Silk House","phone":"919876543210"}',
            'status' => 'failed',
            'http_status' => 504,
            'response_body' => '{"error":"Gateway Timeout"}',
            'attempts' => 3,
            'max_attempts' => 5,
            'created_at' => '2026-09-12 22:10:00'
        ]
    ];

    /** @var array<int,array<string,mixed>> In-memory fallback queue jobs */
    private array $mockQueueJobs = [
        [
            'id' => 1,
            'job_id' => 'job_wa_901',
            'queue_name' => 'notifications',
            'job_type' => 'send_whatsapp_order_alert',
            'payload_json' => '{"phone":"917046363528","template":"order_confirmation_v2","order_id":"JH-2026-9021"}',
            'status' => 'completed',
            'attempts' => 1,
            'max_attempts' => 3,
            'error_message' => null,
            'created_at' => '2026-09-12 19:15:35',
            'completed_at' => '2026-09-12 19:15:36'
        ],
        [
            'id' => 2,
            'job_id' => 'job_inv_902',
            'queue_name' => 'inventory',
            'job_type' => 'reconcile_low_stock_threshold',
            'payload_json' => '{"category":"sarees","timestamp":1741800000}',
            'status' => 'completed',
            'attempts' => 1,
            'max_attempts' => 3,
            'error_message' => null,
            'created_at' => '2026-09-12 20:00:00',
            'completed_at' => '2026-09-12 20:00:01'
        ],
        [
            'id' => 3,
            'job_id' => 'job_mail_903',
            'queue_name' => 'emails',
            'job_type' => 'send_invoice_pdf_receipt',
            'payload_json' => '{"email":"customer@example.com","order_no":"JH-2026-9021"}',
            'status' => 'completed',
            'attempts' => 1,
            'max_attempts' => 3,
            'error_message' => null,
            'created_at' => '2026-09-12 20:30:10',
            'completed_at' => '2026-09-12 20:30:12'
        ],
        [
            'id' => 4,
            'job_id' => 'job_rep_904',
            'queue_name' => 'reports',
            'job_type' => 'generate_daily_pnl_cache',
            'payload_json' => '{"date":"2026-09-12"}',
            'status' => 'pending',
            'attempts' => 0,
            'max_attempts' => 3,
            'error_message' => null,
            'created_at' => '2026-09-12 23:15:00',
            'completed_at' => null
        ],
        [
            'id' => 5,
            'job_id' => 'job_sync_905',
            'queue_name' => 'sync',
            'job_type' => 'sync_reseller_catalogue_margins',
            'payload_json' => '{"tier_id":3,"margin_rate":15.0}',
            'status' => 'failed',
            'attempts' => 3,
            'max_attempts' => 3,
            'error_message' => 'Connection to external pricing service timed out after 30s',
            'created_at' => '2026-09-12 23:30:00',
            'completed_at' => null
        ]
    ];

    /** @var array<int,array<string,mixed>> In-memory fallback API keys */
    private array $mockApiKeys = [
        [
            'id' => 1,
            'key_prefix' => 'dthub_live_90a1',
            'name' => 'Production POS Integration',
            'role' => 'integrator',
            'scopes_json' => '["catalog:read","orders:read","orders:write"]',
            'rate_limit_rpm' => 300,
            'last_used_at' => '2026-09-12 22:45:10',
            'expires_at' => '2027-09-12 00:00:00',
            'is_active' => 1,
            'created_at' => '2026-09-01 10:00:00'
        ],
        [
            'id' => 2,
            'key_prefix' => 'dthub_live_44b2',
            'name' => 'Warehouse Barcode Scanner API',
            'role' => 'inventory_scanner',
            'scopes_json' => '["inventory:read","inventory:write"]',
            'rate_limit_rpm' => 600,
            'last_used_at' => '2026-09-12 23:20:00',
            'expires_at' => null,
            'is_active' => 1,
            'created_at' => '2026-09-05 14:00:00'
        ]
    ];

    private function __construct(?\PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->ensureTablesExist();
        $this->initApiRegistry();
    }

    public static function getInstance(?\PDO $pdo = null): self
    {
        if (self::$instance === null || $pdo !== null) {
            self::$instance = new self($pdo);
        }
        return self::$instance;
    }

    public static function resetInstance(): void
    {
        self::$instance = null;
    }

    /**
     * Self-healing table initialization
     */
    private function ensureTablesExist(): void
    {
        if ($this->pdo === null || Database::isDemoMode()) {
            return;
        }

        try {
            $driver = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
            if ($driver === 'sqlite') {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS developer_api_keys (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        key_prefix TEXT NOT NULL,
                        key_hash TEXT NOT NULL UNIQUE,
                        name TEXT NOT NULL,
                        role TEXT NOT NULL DEFAULT 'read_only',
                        scopes_json TEXT NULL,
                        rate_limit_rpm INTEGER NOT NULL DEFAULT 120,
                        last_used_at TEXT NULL,
                        expires_at TEXT NULL,
                        is_active INTEGER NOT NULL DEFAULT 1,
                        created_by INTEGER NULL,
                        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                        updated_at TEXT DEFAULT CURRENT_TIMESTAMP
                    );
                    CREATE TABLE IF NOT EXISTS webhook_events (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        event_id TEXT NOT NULL UNIQUE,
                        event_type TEXT NOT NULL,
                        direction TEXT NOT NULL DEFAULT 'inbound',
                        source_gateway TEXT NOT NULL DEFAULT 'system',
                        target_url TEXT NULL,
                        payload_json TEXT NULL,
                        headers_json TEXT NULL,
                        status TEXT NOT NULL DEFAULT 'pending',
                        http_status INTEGER NULL,
                        response_body TEXT NULL,
                        attempts INTEGER NOT NULL DEFAULT 0,
                        max_attempts INTEGER NOT NULL DEFAULT 5,
                        next_retry_at TEXT NULL,
                        signature TEXT NULL,
                        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                        updated_at TEXT DEFAULT CURRENT_TIMESTAMP
                    );
                    CREATE TABLE IF NOT EXISTS queue_jobs (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        job_id TEXT NOT NULL UNIQUE,
                        queue_name TEXT NOT NULL DEFAULT 'default',
                        job_type TEXT NOT NULL,
                        payload_json TEXT NULL,
                        status TEXT NOT NULL DEFAULT 'pending',
                        attempts INTEGER NOT NULL DEFAULT 0,
                        max_attempts INTEGER NOT NULL DEFAULT 3,
                        reserved_at TEXT NULL,
                        completed_at TEXT NULL,
                        error_message TEXT NULL,
                        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
                        updated_at TEXT DEFAULT CURRENT_TIMESTAMP
                    );
                    CREATE TABLE IF NOT EXISTS api_telemetry_logs (
                        id INTEGER PRIMARY KEY AUTOINCREMENT,
                        endpoint TEXT NOT NULL,
                        method TEXT NOT NULL DEFAULT 'GET',
                        status_code INTEGER NOT NULL DEFAULT 200,
                        latency_ms INTEGER NOT NULL DEFAULT 45,
                        ip_address TEXT NULL,
                        user_agent TEXT NULL,
                        created_at TEXT DEFAULT CURRENT_TIMESTAMP
                    );
                ");
            } else {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS `developer_api_keys` (
                        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `key_prefix` VARCHAR(16) NOT NULL,
                        `key_hash` VARCHAR(64) NOT NULL UNIQUE,
                        `name` VARCHAR(100) NOT NULL,
                        `role` VARCHAR(50) NOT NULL DEFAULT 'read_only',
                        `scopes_json` TEXT NULL,
                        `rate_limit_rpm` INT NOT NULL DEFAULT 120,
                        `last_used_at` DATETIME NULL,
                        `expires_at` DATETIME NULL,
                        `is_active` TINYINT(1) NOT NULL DEFAULT 1,
                        `created_by` INT UNSIGNED NULL,
                        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        INDEX `idx_dev_key_prefix` (`key_prefix`),
                        INDEX `idx_dev_key_active` (`is_active`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

                    CREATE TABLE IF NOT EXISTS `webhook_events` (
                        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `event_id` VARCHAR(64) NOT NULL UNIQUE,
                        `event_type` VARCHAR(64) NOT NULL,
                        `direction` ENUM('inbound', 'outbound') NOT NULL DEFAULT 'inbound',
                        `source_gateway` VARCHAR(50) NOT NULL DEFAULT 'system',
                        `target_url` VARCHAR(255) NULL,
                        `payload_json` LONGTEXT NULL,
                        `headers_json` TEXT NULL,
                        `status` ENUM('received', 'processing', 'processed', 'pending', 'delivered', 'failed') NOT NULL DEFAULT 'pending',
                        `http_status` INT NULL,
                        `response_body` TEXT NULL,
                        `attempts` INT NOT NULL DEFAULT 0,
                        `max_attempts` INT NOT NULL DEFAULT 5,
                        `next_retry_at` DATETIME NULL,
                        `signature` VARCHAR(255) NULL,
                        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        INDEX `idx_wh_type` (`event_type`),
                        INDEX `idx_wh_status` (`status`),
                        INDEX `idx_wh_gateway` (`source_gateway`),
                        INDEX `idx_wh_created` (`created_at`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

                    CREATE TABLE IF NOT EXISTS `queue_jobs` (
                        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `job_id` VARCHAR(64) NOT NULL UNIQUE,
                        `queue_name` VARCHAR(64) NOT NULL DEFAULT 'default',
                        `job_type` VARCHAR(64) NOT NULL,
                        `payload_json` LONGTEXT NULL,
                        `status` ENUM('pending', 'running', 'completed', 'failed') NOT NULL DEFAULT 'pending',
                        `attempts` INT NOT NULL DEFAULT 0,
                        `max_attempts` INT NOT NULL DEFAULT 3,
                        `reserved_at` DATETIME NULL,
                        `completed_at` DATETIME NULL,
                        `error_message` TEXT NULL,
                        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                        INDEX `idx_q_status` (`status`),
                        INDEX `idx_q_queue` (`queue_name`),
                        INDEX `idx_q_created` (`created_at`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

                    CREATE TABLE IF NOT EXISTS `api_telemetry_logs` (
                        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                        `endpoint` VARCHAR(255) NOT NULL,
                        `method` VARCHAR(10) NOT NULL DEFAULT 'GET',
                        `status_code` INT NOT NULL DEFAULT 200,
                        `latency_ms` INT NOT NULL DEFAULT 45,
                        `ip_address` VARCHAR(45) NULL,
                        `user_agent` VARCHAR(255) NULL,
                        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        INDEX `idx_telem_endpoint` (`endpoint`),
                        INDEX `idx_telem_status` (`status_code`),
                        INDEX `idx_telem_created` (`created_at`)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
                ");
            }
        } catch (\Throwable $e) {
            error_log('[DeveloperManager] Table auto-create warning: ' . $e->getMessage());
        }
    }

    /**
     * Initializes the Master API Registry catalog
     */
    private function initApiRegistry(): void
    {
        $this->mockApiRegistry = [
            'api/health.php' => [
                'endpoint' => '/api/health.php',
                'name' => 'Production Health Check',
                'category' => 'System',
                'description' => 'Returns operational heartbeat, database connectivity ping, and cache status.',
                'methods' => ['GET'],
                'auth' => 'Public (Internal)',
                'rate_limit' => '120/min',
                'csrf' => false,
                'params' => [
                    ['name' => 'format', 'type' => 'string', 'required' => false, 'default' => 'json', 'desc' => 'Response format: json or plain']
                ],
                'sample_response' => '{"status":"healthy","database":"connected","latency_ms":18,"timestamp":"2026-09-12T23:50:00Z"}',
                'status' => 'active'
            ],
            'api/products.php' => [
                'endpoint' => '/api/products.php',
                'name' => 'Product Catalog API',
                'category' => 'Catalog',
                'description' => 'Queries catalog products with multi-tier pricing (retail, reseller, wholesale).',
                'methods' => ['GET', 'POST'],
                'auth' => 'Public / Admin (POST)',
                'rate_limit' => '90/min',
                'csrf' => false,
                'params' => [
                    ['name' => 'action', 'type' => 'string', 'required' => false, 'default' => 'list', 'desc' => 'list, detail, search, filter'],
                    ['name' => 'category', 'type' => 'string', 'required' => false, 'default' => '', 'desc' => 'Category slug filter'],
                    ['name' => 'limit', 'type' => 'int', 'required' => false, 'default' => '50', 'desc' => 'Items per page, clamped to 1–100'],
                    ['name' => 'offset', 'type' => 'int', 'required' => false, 'default' => '0', 'desc' => 'Number of filtered products to skip; maximum 1,000,000']
                ],
                'sample_response' => '{"success":true,"count":0,"total_count":0,"limit":50,"offset":0,"has_more":false,"categories":[],"products":[]}',
                'status' => 'active'
            ],
            'api/orders.php' => [
                'endpoint' => '/api/orders.php',
                'name' => 'Orders Management API',
                'category' => 'Orders',
                'description' => 'Retrieves customer orders, generates tracking numbers, or updates order statuses.',
                'methods' => ['GET', 'POST'],
                'auth' => 'Customer / Admin',
                'rate_limit' => '60/min',
                'csrf' => true,
                'params' => [
                    ['name' => 'action', 'type' => 'string', 'required' => true, 'default' => 'list', 'desc' => 'list, detail, cancel, track'],
                    ['name' => 'order_number', 'type' => 'string', 'required' => false, 'default' => '', 'desc' => 'Unique order tracking number (e.g. JH-2026-9021)']
                ],
                'sample_response' => '{"status":"success","order":{"order_number":"JH-2026-9021","status":"processing","total":6200.00,"items_count":3}}',
                'status' => 'active'
            ],
            'api/payments.php' => [
                'endpoint' => '/api/payments.php',
                'name' => 'Multi-Gateway Payment API',
                'category' => 'Payments',
                'description' => 'Lists active checkout-supported payment gateways and safe public configuration. Legacy payment writes return HTTP 410.',
                'methods' => ['GET'],
                'auth' => 'Public',
                'rate_limit' => 'none',
                'csrf' => false,
                'params' => [
                    ['name' => 'action', 'type' => 'string', 'required' => false, 'default' => 'get_methods', 'desc' => 'get_methods; legacy writes return HTTP 410'],
                    ['name' => 'channel', 'type' => 'string', 'required' => false, 'default' => 'retail', 'desc' => 'retail, wholesale, reseller, retailer']
                ],
                'sample_response' => '{"success":true,"channel":"retail","methods":[{"id":"direct_upi","enabled":true,"type":"online","config":{"upi_vpa":"..."}}]}',
                'status' => 'active'
            ],
            'api/customers.php' => [
                'endpoint' => '/api/customers.php',
                'name' => 'Customer CRM & Tier API',
                'category' => 'Customers',
                'description' => 'Customer accounts, addresses, role tier verification, and loyalty points.',
                'methods' => ['GET', 'POST'],
                'auth' => 'Customer / Admin',
                'rate_limit' => '60/min',
                'csrf' => true,
                'params' => [
                    ['name' => 'action', 'type' => 'string', 'required' => true, 'default' => 'profile', 'desc' => 'profile, update, addresses, tier_info']
                ],
                'sample_response' => '{"status":"success","customer":{"id":42,"name":"Pooja Silk House","role":"reseller","margin_discount":15.0}}',
                'status' => 'active'
            ],
            'api/system.php' => [
                'endpoint' => '/api/system.php',
                'name' => 'System Administration API',
                'category' => 'System',
                'description' => 'Section 36 central telemetry, cache flush, database optimization, and maintenance mode controls.',
                'methods' => ['GET', 'POST'],
                'auth' => 'Super Admin Only',
                'rate_limit' => '60/min',
                'csrf' => true,
                'params' => [
                    ['name' => 'action', 'type' => 'string', 'required' => true, 'default' => 'telemetry', 'desc' => 'telemetry, settings, cache, database, health, maintenance, feature_flags']
                ],
                'sample_response' => '{"status":"success","action":"telemetry","data":{"health_score":98,"php_version":"8.2.18"}}',
                'status' => 'active'
            ],
            'api/developer.php' => [
                'endpoint' => '/api/developer.php',
                'name' => 'Developer & API Studio API',
                'category' => 'Developer',
                'description' => 'Section 37 Developer tools API: endpoint registry, telemetry summary, and read-only webhook and queue inventories. Live probes and job execution are unavailable.',
                'methods' => ['GET', 'POST'],
                'auth' => 'Super Admin Only',
                'rate_limit' => '120/min',
                'csrf' => true,
                'params' => [
                    ['name' => 'action', 'type' => 'string', 'required' => true, 'default' => 'telemetry', 'desc' => 'telemetry, api_list, health, webhooks, queue, routes, migrations, diagnostics; api_ping, webhook_retry, queue_run/queue_retry, and API-key mutations are unavailable']
                ],
                'sample_response' => '{"status":"success","action":"telemetry","data":{"total_apis":null,"health_score":null,"avg_latency_ms":null,"uptime_percent":null,"webhooks_read_status":"unavailable","queue_read_status":"unavailable"}}',
                'status' => 'active'
            ],
            'api/whatsapp.php' => [
                'endpoint' => '/api/whatsapp.php',
                'name' => 'WhatsApp B2B Concierge API',
                'category' => 'Marketing',
                'description' => 'Dispatches itemized cart templates, lot enquiries, and customer order updates to master WhatsApp.',
                'methods' => ['POST'],
                'auth' => 'Public / Admin',
                'rate_limit' => '30/min',
                'csrf' => true,
                'params' => [
                    ['name' => 'action', 'type' => 'string', 'required' => true, 'default' => 'send_order', 'desc' => 'send_order, product_enquiry, catalog_share'],
                    ['name' => 'phone', 'type' => 'string', 'required' => false, 'default' => '917046363528', 'desc' => 'Target phone number']
                ],
                'sample_response' => '{"status":"success","wa_url":"https://api.whatsapp.com/send?phone=917046363528&text=...","dispatched":true}',
                'status' => 'active'
            ],
            'api/cart.php' => [
                'endpoint' => '/api/cart.php',
                'name' => 'Cart & Wholesale Tier Engine',
                'category' => 'Orders',
                'description' => 'Session and database shopping cart manager with automated wholesale MOQ/MCQ rules.',
                'methods' => ['GET', 'POST'],
                'auth' => 'Public (Session)',
                'rate_limit' => '120/min',
                'csrf' => false,
                'params' => [
                    ['name' => 'action', 'type' => 'string', 'required' => true, 'default' => 'get', 'desc' => 'get, add, update, remove, clear'],
                    ['name' => 'product_id', 'type' => 'int', 'required' => false, 'default' => '0', 'desc' => 'Catalog product identifier'],
                    ['name' => 'qty', 'type' => 'int', 'required' => false, 'default' => '1', 'desc' => 'Quantity or set pack units']
                ],
                'sample_response' => '{"status":"success","items_count":4,"subtotal":12800.00,"discount":640.00,"total":12160.00}',
                'status' => 'active'
            ],
            'api/reports.php' => [
                'endpoint' => '/api/reports.php',
                'name' => 'Executive Analytics & BI API',
                'category' => 'Reports',
                'description' => 'Section 33 BI Reporting endpoint providing sales trends, customer analytics, and CSV exports.',
                'methods' => ['GET'],
                'auth' => 'Admin Only',
                'rate_limit' => '30/min',
                'csrf' => false,
                'params' => [
                    ['name' => 'report', 'type' => 'string', 'required' => true, 'default' => 'sales', 'desc' => 'sales, inventory, customers, payments, pnl'],
                    ['name' => 'range', 'type' => 'string', 'required' => false, 'default' => '30days', 'desc' => 'today, 7days, 30days, year, custom']
                ],
                'sample_response' => '{"status":"success","report":"sales","total_revenue":485000.00,"order_count":142}',
                'status' => 'active'
            ],
            'api/coupons.php' => [
                'endpoint' => '/api/coupons.php',
                'name' => 'Promotional Coupons & Vouchers',
                'category' => 'Marketing',
                'description' => 'Validates discount codes, enforces minimum order amounts and usage limits per customer.',
                'methods' => ['POST'],
                'auth' => 'Public (Session)',
                'rate_limit' => '40/min',
                'csrf' => true,
                'params' => [
                    ['name' => 'code', 'type' => 'string', 'required' => true, 'default' => '', 'desc' => 'Coupon code string (e.g. FESTIVE10)'],
                    ['name' => 'cart_total', 'type' => 'float', 'required' => true, 'default' => '0.00', 'desc' => 'Current cart total in INR']
                ],
                'sample_response' => '{"status":"success","valid":true,"discount_amount":450.00,"new_total":4050.00}',
                'status' => 'active'
            ],
            'api/shipping.php' => [
                'endpoint' => '/api/shipping.php',
                'name' => 'Logistics & Courier Rates API',
                'category' => 'Logistics',
                'description' => 'Calculates shipping costs, verifies delivery pincodes, and fetches live tracking stages.',
                'methods' => ['GET', 'POST'],
                'auth' => 'Public / Admin',
                'rate_limit' => '60/min',
                'csrf' => false,
                'params' => [
                    ['name' => 'action', 'type' => 'string', 'required' => true, 'default' => 'check_pincode', 'desc' => 'check_pincode, calculate_rates, tracking'],
                    ['name' => 'pincode', 'type' => 'string', 'required' => true, 'default' => '395002', 'desc' => '6-digit destination Indian pincode']
                ],
                'sample_response' => '{"status":"success","pincode":"395002","servicable":true,"estimated_days":"3-4 Days","shipping_fee":0.00}',
                'status' => 'active'
            ],
            'api/search.php' => [
                'endpoint' => '/api/search.php',
                'name' => 'Instant Global Search API',
                'category' => 'Catalog',
                'description' => 'High-performance autocomplete and full-text search across products, SKUs, and categories.',
                'methods' => ['GET'],
                'auth' => 'Public',
                'rate_limit' => '120/min',
                'csrf' => false,
                'params' => [
                    ['name' => 'q', 'type' => 'string', 'required' => false, 'default' => '', 'desc' => 'Optional search query, limited to 120 characters; empty query returns featured suggestions'],
                    ['name' => 'category', 'type' => 'string', 'required' => false, 'default' => '', 'desc' => 'Optional category filter, limited to 100 characters'],
                    ['name' => 'limit', 'type' => 'int', 'required' => false, 'default' => '15', 'desc' => 'Product suggestions per response, clamped to 1–30']
                ],
                'sample_response' => '{"success":true,"data":{"query":"","total":0,"categories":[],"products":[],"suggestions":[],"limit":15,"has_more":false,"trending":[]}}',
                'status' => 'active'
            ],
            'api/auth.php' => [
                'endpoint' => '/api/auth.php',
                'name' => 'Authentication & Session API',
                'category' => 'Auth',
                'description' => 'Customer registration, login, session validation, password resets, and OTP verification.',
                'methods' => ['POST'],
                'auth' => 'Public',
                'rate_limit' => '15/min',
                'csrf' => true,
                'params' => [
                    ['name' => 'action', 'type' => 'string', 'required' => true, 'default' => 'login', 'desc' => 'login, register, logout, verify_otp, refresh_session']
                ],
                'sample_response' => '{"status":"success","user":{"id":42,"role":"reseller","name":"Harmit Ethnic"}}',
                'status' => 'active'
            ]
        ];
    }

    /**
     * Get the full API registry catalog
     * @return array<string,array<string,mixed>>
     */
    public function getApiRegistry(): array
    {
        $normalized = [];
        foreach ($this->mockApiRegistry as $k => $v) {
            $withSlash = '/' . ltrim((string)$k, '/');
            $noSlash = ltrim((string)$k, '/');
            $normalized[$withSlash] = $v;
            $normalized[$noSlash] = $v;
        }
        return $normalized;
    }

    /**
     * Get dynamic base URL for current environment
     */
    public static function getBaseUrl(): string
    {
        $baseUrl = trim((string)(getenv('APP_URL') ?: 'https://jaihanumantex.in'));
        if (!filter_var($baseUrl, FILTER_VALIDATE_URL)) return 'https://jaihanumantex.in';
        $scheme = strtolower((string)parse_url($baseUrl, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https'], true) ? rtrim($baseUrl, '/') : 'https://jaihanumantex.in';
    }

    /** Return true only for unauthenticated, CSRF-free public GET endpoints. */
    public function canGenerateCurlSnippet(string $endpointKey): bool
    {
        $api = $this->mockApiRegistry[$endpointKey] ?? null;
        if (!is_array($api)) return false;
        $method = strtoupper((string)($api['methods'][0] ?? ''));
        $auth = strtolower(trim((string)($api['auth'] ?? '')));
        if ($method !== 'GET'
            || !empty($api['csrf'])
            || !str_starts_with($auth, 'public')
            || str_contains($auth, 'session')) {
            return false;
        }

        $params = $api['params'] ?? [];
        if (!is_array($params)) return false;
        foreach ($params as $param) {
            if (!is_array($param)) return false;
            if (empty($param['required'])) continue;
            $name = $param['name'] ?? null;
            if (!is_string($name) || !preg_match('/^[A-Za-z0-9_.-]{1,64}$/D', $name)
                || !array_key_exists('default', $param)
                || !(is_string($param['default']) || is_int($param['default']) || is_float($param['default']) || is_bool($param['default']))
                || (is_string($param['default']) && trim($param['default']) === '')) {
                return false;
            }
        }

        return true;
    }

    /** Generate a cURL snippet only when the endpoint can run without session credentials. */
    public function generateCurlSnippet(string $endpointKey): string
    {
        if (!$this->canGenerateCurlSnippet($endpointKey)) return '';
        $api = $this->mockApiRegistry[$endpointKey] ?? null;
        if (!is_array($api)) return '';
        $query = [];
        foreach (($api['params'] ?? []) as $param) {
            if (is_array($param) && !empty($param['required'])) {
                $query[(string)$param['name']] = $param['default'];
            }
        }
        $url = self::getBaseUrl() . (string)$api['endpoint'];
        if ($query !== []) $url .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        return 'curl -X GET ' . escapeshellarg($url) . ' -H ' . escapeshellarg('Accept: application/json');
    }

    /**
     * Get API Health matrix and aggregate health score
     * @return array<string,mixed>
     */
    public function getApiHealth(): array
    {
        $endpoints = [
            ['/api/health.php', 'GET', 'System Health Heartbeat', true],
            ['/api/products.php', 'GET', 'Product Catalog API', true],
            ['/api/orders.php', 'GET', 'Orders Gateway', true],
            ['/api/payments.php', 'POST', 'Multi-Gateway Payments', true],
            ['/api/cart.php', 'GET', 'Shopping Cart Engine', false],
            ['/api/customers.php', 'GET', 'Customer CRM', false],
            ['/api/system.php', 'GET', 'System Administration', true],
            ['/api/developer.php', 'GET', 'Developer & API Suite', false],
            ['/api/whatsapp.php', 'POST', 'WhatsApp B2B Concierge', false],
            ['/api/search.php', 'GET', 'Global Catalog Search', false],
        ];
        $results = [];
        foreach ($endpoints as [$path, $method, $name, $critical]) {
            $results[] = [
                'endpoint' => $path,
                'method' => $method,
                'name' => $name,
                'critical' => $critical,
                'status_code' => null,
                'latency_ms' => null,
                'health_status' => 'unavailable',
                'last_tested' => null,
                'response_preview' => 'No HTTP request was performed.',
            ];
        }
        return [
            'health_score' => null,
            'uptime_percent' => null,
            'uptime_percent_formatted' => 'Unavailable',
            'total_endpoints' => count($results),
            'healthy_count' => null,
            'avg_latency_ms' => null,
            'status' => 'unavailable',
            'demo' => Database::isDemoMode(),
            'endpoints' => $results,
            'checked_at' => null,
        ];
    }
    /**
     * Executes a fast, safe ping to a local API endpoint
     * @return array<string,mixed>
     */
    public function pingEndpoint(string $endpoint, string $method = 'GET', array $params = []): array
    {
        $cleanPath = '/' . ltrim($endpoint, '/');
        $localFile = dirname(__DIR__) . $cleanPath;
        if (!file_exists($localFile)) {
            return ['endpoint' => $endpoint, 'method' => $method, 'status_code' => null, 'latency_ms' => null, 'status' => 'unavailable', 'message' => 'Endpoint file not found on disk. No HTTP request was performed.'];
        }
        return [
            'endpoint' => $endpoint,
            'method' => $method,
            'status_code' => null,
            'latency_ms' => null,
            'status' => 'unavailable',
            'message' => 'An HTTP request was not performed. Live endpoint probing is not implemented.',
            'response_preview' => null,
        ];
    }
    /**
     * Records an API request in telemetry log
     */
    public function recordTelemetry(string $endpoint, string $method, int $statusCode, int $latencyMs): void
    {
        if ($this->pdo === null || Database::isDemoMode()) {
            return;
        }

        try {
            $stmt = $this->pdo->prepare("
                INSERT INTO `api_telemetry_logs` (`endpoint`, `method`, `status_code`, `latency_ms`, `ip_address`, `user_agent`)
                VALUES (:ep, :method, :code, :lat, :ip, :ua)
            ");
            $stmt->execute([
                ':ep' => $endpoint,
                ':method' => $method,
                ':code' => $statusCode,
                ':lat' => $latencyMs,
                ':ip' => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
                ':ua' => substr($_SERVER['HTTP_USER_AGENT'] ?? 'AntigravityDevAgent', 0, 255)
            ]);
        } catch (\Throwable $e) {
            // Non-blocking telemetry
        }
    }

    /**
     * Get webhook events with optional filtering
     * @param array<string,mixed> $filter
     * @return array<int,array<string,mixed>>
     */
    public function getWebhookEvents(array $filter = []): array
    {
        if (Database::isDemoMode()) {
            $this->webhookReadStatus = 'demo';
            $filtered = $this->mockWebhooks;
            if (!empty($filter['status']) && $filter['status'] !== 'all') {
                $filtered = array_filter($filtered, fn($w) => $w['status'] === $filter['status']);
            }
            if (!empty($filter['gateway']) && $filter['gateway'] !== 'all') {
                $filtered = array_filter($filtered, fn($w) => $w['source_gateway'] === $filter['gateway']);
            }
            if (!empty($filter['direction']) && $filter['direction'] !== 'all') {
                $filtered = array_filter($filtered, fn($w) => $w['direction'] === $filter['direction']);
            }
            return array_values($filtered);
        }

        if ($this->pdo === null) {
            $this->webhookReadStatus = 'unavailable';
            return [];
        }

        if ($this->pdo !== null) {
            try {
                $sql = "SELECT * FROM `webhook_events` WHERE 1=1";
                $params = [];

                if (!empty($filter['status']) && $filter['status'] !== 'all') {
                    $sql .= " AND `status` = :status";
                    $params[':status'] = $filter['status'];
                }
                if (!empty($filter['gateway']) && $filter['gateway'] !== 'all') {
                    $sql .= " AND `source_gateway` = :gw";
                    $params[':gw'] = $filter['gateway'];
                }
                if (!empty($filter['direction']) && $filter['direction'] !== 'all') {
                    $sql .= " AND `direction` = :dir";
                    $params[':dir'] = $filter['direction'];
                }

                $sql .= " ORDER BY `id` DESC LIMIT 100";
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                foreach ($rows as &$row) {
                    $provider = trim((string)($row['provider'] ?? ''));
                    if (($row['source_gateway'] ?? '') === 'system' && $provider !== '') {
                        $row['source_gateway'] = $provider;
                    }
                    if (($row['event_type'] ?? '') === 'system.event' && $provider !== '') {
                        $row['event_type'] = $provider . '.callback';
                    }
                    if (empty($row['payload_json']) && !empty($row['payload'])) {
                        $row['payload_json'] = (string)$row['payload'];
                    }
                    if (empty($row['created_at']) && !empty($row['received_at'])) {
                        $row['created_at'] = $row['received_at'];
                    }
                    if (empty($row['direction'])) $row['direction'] = 'inbound';
                    if (!isset($row['attempts'])) $row['attempts'] = 1;
                    if (!isset($row['max_attempts'])) $row['max_attempts'] = 1;
                }
                unset($row);
                $this->webhookReadStatus = 'database';
                return $rows;
            } catch (\Throwable $e) {
                error_log('[DeveloperManager] Webhook query failed: ' . $e->getMessage());
                $this->webhookReadStatus = 'query_error';
                return [];
            }
        }

        $this->webhookReadStatus = 'unavailable';
        return [];
    }

    public function getWebhookReadStatus(): string
    {
        return $this->webhookReadStatus;
    }

    /**
     * Retry a specific webhook event delivery
     * @return array<string,mixed>
     */
    public function retryWebhook(string $eventId): array
    {
        return ['success' => false, 'event_id' => $eventId, 'status' => 'unavailable', 'message' => 'Webhook delivery execution is not implemented. No event was retried.'];
    }
    /**
     * Calculate a local HMAC-SHA256 signature value; this does not verify a received webhook.
     */
    public function testHmacSignature(string $gateway, string $payload, string $secret, string $timestamp = ''): array
    {
        $calculatedHmac = match ($gateway) {
            'cashfree' => base64_encode(hash_hmac('sha256', $timestamp . $payload, $secret, true)),
            default => hash_hmac('sha256', $payload, $secret)
        };
        $headerFormat = match ($gateway) {
            'razorpay' => 'X-Razorpay-Signature: ' . $calculatedHmac,
            'cashfree' => 'x-webhook-timestamp: ' . $timestamp . "\nx-webhook-signature: " . $calculatedHmac,
            'whatsapp' => 'X-Hub-Signature-256: sha256=' . $calculatedHmac,
            default => 'X-Signature: ' . $calculatedHmac
        };
        return [
            'gateway' => $gateway,
            'algorithm' => 'sha256',
            'calculated_signature' => $calculatedHmac,
            'computed_signature' => $calculatedHmac,
            'headers_format' => $headerFormat
        ];
    }

    /**
     * Get queue statistics and counts
     * @return array<string,mixed>
     */
    public function getQueueStats(): array
    {
        $counts = [
            'total' => 0,
            'pending' => 0,
            'running' => 0,
            'completed' => 0,
            'failed' => 0
        ];

        if (Database::isDemoMode()) {
            $jobs = $this->getQueueJobs('all', count($this->mockQueueJobs));
            $counts['total'] = count($jobs);
            foreach ($jobs as $job) {
                $status = $job['status'] ?? 'pending';
                if (isset($counts[$status])) $counts[$status]++;
            }
        } elseif ($this->pdo === null) {
            $this->queueReadStatus = 'unavailable';
        } else {
            try {
                $stmt = $this->pdo->query("SELECT COUNT(*) AS total,
                    SUM(CASE WHEN `status` = 'pending' THEN 1 ELSE 0 END) AS pending,
                    SUM(CASE WHEN `status` = 'running' THEN 1 ELSE 0 END) AS running,
                    SUM(CASE WHEN `status` = 'completed' THEN 1 ELSE 0 END) AS completed,
                    SUM(CASE WHEN `status` = 'failed' THEN 1 ELSE 0 END) AS failed
                    FROM `queue_jobs`");
                $row = $stmt !== false ? $stmt->fetch(\PDO::FETCH_ASSOC) : false;
                if (!is_array($row)) {
                    throw new \RuntimeException('Queue count query did not return a result row.');
                }
                foreach (array_keys($counts) as $key) $counts[$key] = (int)($row[$key] ?? 0);
                $this->queueReadStatus = 'database';
            } catch (\Throwable $e) {
                error_log('[DeveloperManager] Queue statistics query failed: ' . $e->getMessage());
                $this->queueReadStatus = 'query_error';
            }
        }

        $counts['read_status'] = $this->queueReadStatus;
        $counts['demo'] = $this->queueReadStatus === 'demo';
        if (in_array($this->queueReadStatus, ['unavailable', 'query_error'], true)) {
            $counts['total'] = null;
            $counts['pending'] = null;
            $counts['running'] = null;
            $counts['completed'] = null;
            $counts['failed'] = null;
        }
        $counts['active_workers'] = null;
        $counts['queue_latency_ms'] = null;
        return $counts;
    }

    /**
     * Get queue jobs with status filter
     * @return array<int,array<string,mixed>>
     */
    public function getQueueJobs(string $status = 'all', int $limit = 50): array
    {
        if (Database::isDemoMode()) {
            $this->queueReadStatus = 'demo';
            $filtered = $this->mockQueueJobs;
            if ($status !== 'all') {
                $filtered = array_filter($filtered, fn($j) => $j['status'] === $status);
            }
            return array_slice(array_values($filtered), 0, max(0, $limit));
        }

        if ($this->pdo === null) {
            $this->queueReadStatus = 'unavailable';
            return [];
        }

        if ($this->pdo !== null) {
            try {
                $sql = "SELECT * FROM `queue_jobs` WHERE 1=1";
                $params = [];
                if ($status !== 'all') {
                    $sql .= " AND `status` = :status";
                    $params[':status'] = $status;
                }
                $sql .= " ORDER BY `id` DESC LIMIT " . (int)$limit;
                $stmt = $this->pdo->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                $this->queueReadStatus = 'database';
                return $rows;
            } catch (\Throwable $e) {
                error_log('[DeveloperManager] Queue query failed: ' . $e->getMessage());
                $this->queueReadStatus = 'query_error';
                return [];
            }
        }

        $this->queueReadStatus = 'unavailable';
        return [];
    }

    public function getQueueReadStatus(): string
    {
        return $this->queueReadStatus;
    }

    /**
     * Manually process a single queue job
     * @return array<string,mixed>
     */
    public function runQueueJob(string $jobId): array
    {
        return ['success' => false, 'job_id' => $jobId, 'status' => 'unavailable', 'message' => 'Queue job handlers are not implemented. The job was not run.'];
    }
    /**
     * Run all pending jobs in the queue
     * @return array<string,mixed>
     */
    public function runAllPendingJobs(): array
    {
        return ['success' => false, 'processed_count' => 0, 'status' => 'unavailable', 'message' => 'Queue job handlers are not implemented. No jobs were run.'];
    }
    /**
     * Retry a failed queue job
     * @return array<string,mixed>
     */
    public function retryQueueJob(string $jobId): array
    {
        return ['success' => false, 'job_id' => $jobId, 'status' => 'unavailable', 'message' => 'Queue retry execution is not implemented. The job was not retried.'];
    }
    /**
     * Compiles the comprehensive System Route Map
     * Auditing Section 38 (Route Completeness) and Section 122 (Zero Orphaned Links)
     * @return array<int,array<string,mixed>>
     */
    public function getRouteMap(): array
    {
        $baseDir = dirname(__DIR__);
        $routes = [
            // Admin Core
            ['route' => '/admin/dashboard/', 'method' => 'GET', 'module' => 'Admin', 'auth' => 'Admin', 'view' => 'admin/dashboard/index.php', 'desc' => 'Executive Storefront & B2B Dashboard'],
            ['route' => '/admin/products/', 'method' => 'GET', 'module' => 'Catalog', 'auth' => 'Admin', 'view' => 'admin/products/index.php', 'desc' => 'Product Catalog List & Filter'],
            ['route' => '/admin/products/add.php', 'method' => 'GET|POST', 'module' => 'Catalog', 'auth' => 'Admin', 'view' => 'admin/products/add.php', 'desc' => 'Add Product Studio'],
            ['route' => '/admin/orders/', 'method' => 'GET', 'module' => 'Orders', 'auth' => 'Admin', 'view' => 'admin/orders/index.php', 'desc' => 'Master Orders Management'],
            ['route' => '/admin/orders/create.php', 'method' => 'GET|POST', 'module' => 'Orders', 'auth' => 'Admin', 'view' => 'admin/orders/create.php', 'desc' => 'Create Order Manual Studio'],
            ['route' => '/admin/customers/', 'method' => 'GET', 'module' => 'Customers', 'auth' => 'Admin', 'view' => 'admin/customers/index.php', 'desc' => 'Customer CRM & Role Tiers'],
            ['route' => '/admin/inventory/', 'method' => 'GET|POST', 'module' => 'Inventory', 'auth' => 'Admin', 'view' => 'admin/inventory/index.php', 'desc' => 'Inventory Ledger & Low Stock'],
            ['route' => '/admin/shipping/', 'method' => 'GET|POST', 'module' => 'Shipping', 'auth' => 'Admin', 'view' => 'admin/shipping/index.php', 'desc' => 'Shipping & Logistics Hub'],
            ['route' => '/admin/payments/', 'method' => 'GET|POST', 'module' => 'Payments', 'auth' => 'Admin', 'view' => 'admin/payments/index.php', 'desc' => 'Payment Gateways & Transactions'],
            ['route' => '/admin/marketing/', 'method' => 'GET|POST', 'module' => 'Marketing', 'auth' => 'Admin', 'view' => 'admin/marketing/index.php', 'desc' => 'Marketing & Campaigns Hub'],
            ['route' => '/admin/reviews/', 'method' => 'GET|POST', 'module' => 'Reviews', 'auth' => 'Admin', 'view' => 'admin/reviews/index.php', 'desc' => 'Customer Reviews Moderation'],
            ['route' => '/admin/notifications/', 'method' => 'GET|POST', 'module' => 'Notifications', 'auth' => 'Admin', 'view' => 'admin/notifications/index.php', 'desc' => 'Notification Broadcasts'],
            ['route' => '/admin/integrations/', 'method' => 'GET|POST', 'module' => 'Integrations', 'auth' => 'Admin', 'view' => 'admin/integrations/index.php', 'desc' => 'Section 32 Integrations Suite'],
            ['route' => '/admin/reports/', 'method' => 'GET', 'module' => 'Reports', 'auth' => 'Admin', 'view' => 'admin/reports/index.php', 'desc' => 'Section 33 BI & Financial Reports'],
            ['route' => '/admin/users/', 'method' => 'GET|POST', 'module' => 'Security', 'auth' => 'Super Admin', 'view' => 'admin/users/index.php', 'desc' => 'Section 34 Users & Roles'],
            ['route' => '/admin/audit/', 'method' => 'GET', 'module' => 'Audit', 'auth' => 'Super Admin', 'view' => 'admin/audit/index.php', 'desc' => 'Section 35 Audit Log Forensic Center'],
            // Section 36: System Admin
            ['route' => '/admin/system/index.php', 'method' => 'GET', 'module' => 'System', 'auth' => 'Super Admin', 'view' => 'admin/system/index.php', 'desc' => 'Section 36 System Suite Hub'],
            ['route' => '/admin/system/health.php', 'method' => 'GET', 'module' => 'System', 'auth' => 'Super Admin', 'view' => 'admin/system/health.php', 'desc' => '8-Pillar Health Monitor'],
            ['route' => '/admin/system/settings.php', 'method' => 'GET|POST', 'module' => 'System', 'auth' => 'Super Admin', 'view' => 'admin/system/settings.php', 'desc' => 'General System Settings'],
            ['route' => '/admin/system/environment.php', 'method' => 'GET', 'module' => 'System', 'auth' => 'Super Admin', 'view' => 'admin/system/environment.php', 'desc' => 'PHP & Server Runtime Inspector'],
            ['route' => '/admin/system/database.php', 'method' => 'GET|POST', 'module' => 'System', 'auth' => 'Super Admin', 'view' => 'admin/system/database.php', 'desc' => 'Database Status & Optimization'],
            ['route' => '/admin/system/migrations.php', 'method' => 'GET', 'module' => 'System', 'auth' => 'Super Admin', 'view' => 'admin/system/migrations.php', 'desc' => 'Migration Status & Checksum'],
            ['route' => '/admin/system/cache.php', 'method' => 'GET|POST', 'module' => 'System', 'auth' => 'Super Admin', 'view' => 'admin/system/cache.php', 'desc' => 'Cache Studio & Memory'],
            ['route' => '/admin/system/storage.php', 'method' => 'GET', 'module' => 'System', 'auth' => 'Super Admin', 'view' => 'admin/system/storage.php', 'desc' => 'Disk & Media Storage Usage'],
            ['route' => '/admin/system/logs.php', 'method' => 'GET|POST', 'module' => 'System', 'auth' => 'Super Admin', 'view' => 'admin/system/logs.php', 'desc' => 'System Logs Inspector'],
            ['route' => '/admin/system/cron.php', 'method' => 'GET|POST', 'module' => 'System', 'auth' => 'Super Admin', 'view' => 'admin/system/cron.php', 'desc' => 'Cron & Scheduled Jobs Monitor'],
            ['route' => '/admin/system/maintenance.php', 'method' => 'GET|POST', 'module' => 'System', 'auth' => 'Super Admin', 'view' => 'admin/system/maintenance.php', 'desc' => 'Maintenance Mode Controls'],
            ['route' => '/admin/system/feature-flags.php', 'method' => 'GET|POST', 'module' => 'System', 'auth' => 'Super Admin', 'view' => 'admin/system/feature-flags.php', 'desc' => 'Feature Flags Console'],
            ['route' => '/admin/system/backups.php', 'method' => 'GET|POST', 'module' => 'System', 'auth' => 'Super Admin', 'view' => 'admin/system/backups.php', 'desc' => 'Database Snapshots & Restore'],
            // Section 37: Developer Admin
            ['route' => '/admin/developer/index.php', 'method' => 'GET', 'module' => 'Developer', 'auth' => 'Super Admin', 'view' => 'admin/developer/index.php', 'desc' => 'Developer Console & API Inventory'],
            ['route' => '/admin/developer/api-registry.php', 'method' => 'GET', 'module' => 'Developer', 'auth' => 'Super Admin', 'view' => 'admin/developer/api-registry.php', 'desc' => 'API Catalog & cURL Examples'],
            ['route' => '/admin/developer/api-health.php', 'method' => 'GET', 'module' => 'Developer', 'auth' => 'Super Admin', 'view' => 'admin/developer/api-health.php', 'desc' => 'API Endpoint Probe Availability Inventory'],
            ['route' => '/admin/developer/webhooks.php', 'method' => 'GET|POST', 'module' => 'Developer', 'auth' => 'Super Admin', 'view' => 'admin/developer/webhooks.php', 'desc' => 'Inbound & Outbound Webhook Ledger'],
            ['route' => '/admin/developer/queue.php', 'method' => 'GET|POST', 'module' => 'Developer', 'auth' => 'Super Admin', 'view' => 'admin/developer/queue.php', 'desc' => 'Background Jobs Queue Studio'],
            ['route' => '/admin/developer/routes.php', 'method' => 'GET', 'module' => 'Developer', 'auth' => 'Super Admin', 'view' => 'admin/developer/routes.php', 'desc' => 'System Route Map & Completeness'],
            ['route' => '/admin/developer/migrations.php', 'method' => 'GET', 'module' => 'Developer', 'auth' => 'Super Admin', 'view' => 'admin/developer/migrations.php', 'desc' => 'Schema Migration Version Ledger'],
            ['route' => '/admin/developer/diagnostics.php', 'method' => 'GET', 'module' => 'Developer', 'auth' => 'Super Admin', 'view' => 'admin/developer/diagnostics.php', 'desc' => 'Safe Developer System Diagnostics'],
            // Public Core Routes
            ['route' => '/index.php', 'method' => 'GET', 'module' => 'Storefront', 'auth' => 'Public', 'view' => 'index.php', 'desc' => 'Luxury Storefront Home'],
            ['route' => '/cart.php', 'method' => 'GET', 'module' => 'Storefront', 'auth' => 'Public', 'view' => 'cart.php', 'desc' => 'Shopping Cart with Wholesale Lot Tiers'],
            ['route' => '/checkout.php', 'method' => 'GET|POST', 'module' => 'Storefront', 'auth' => 'Public', 'view' => 'checkout.php', 'desc' => 'Multi-Gateway Checkout Studio']
        ];

        foreach ($routes as &$r) {
            $path = $baseDir . '/' . ltrim($r['view'], '/');
            $r['file_exists'] = file_exists($path);
            $r['status'] = $r['file_exists'] ? 'verified' : 'missing_view';
        }

        return $routes;
    }

    /**
     * Get safe system diagnostics without leaking sensitive configuration
     * @return array<string,mixed>
     */
    public function getDiagnostics(): array
    {
        $dbStatus = ($this->pdo === null || Database::isDemoMode()) ? 'unavailable' : 'unknown';
        $dbLatency = null;

        if ($this->pdo !== null && !Database::isDemoMode()) {
            try {
                $start = microtime(true);
                $this->pdo->query("SELECT 1");
                $dbLatency = (int)round((microtime(true) - $start) * 1000);
                $dbStatus = 'connected';
            } catch (\Throwable $e) {
                $dbStatus = 'degraded';
            }
        }

        $extensions = [
            'pdo_mysql' => extension_loaded('pdo_mysql'),
            'curl' => extension_loaded('curl'),
            'mbstring' => extension_loaded('mbstring'),
            'openssl' => extension_loaded('openssl'),
            'json' => extension_loaded('json'),
            'gd' => extension_loaded('gd'),
            'opcache' => extension_loaded('Zend OPcache'),
            'zip' => extension_loaded('zip')
        ];

        $overallStatus = $dbStatus === 'connected' ? 'optimal' : ($dbStatus === 'degraded' ? 'degraded' : 'unknown');
        $envPresence = static function (string $name, bool $secret = false): string {
            $value = getenv($name);
            if ($value === false || $value === '') return 'Not configured';
            if ($secret) return 'Configured (masked)';
            return preg_match('/pass|password|secret|token|key/i', $name) ? 'Configured (masked)' : 'Configured';
        };
        return [
            'overall_status' => $overallStatus,
            'php_version' => PHP_VERSION,
            'server_os' => PHP_OS_FAMILY . ' (' . PHP_OS . ')',
            'server_software' => $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown',
            'memory_current' => round(memory_get_usage(true) / 1024 / 1024, 2) . ' MB',
            'memory_peak' => round(memory_get_peak_usage(true) / 1024 / 1024, 2) . ' MB',
            'memory_limit' => ini_get('memory_limit') ?: '256M',
            'max_execution_time' => ini_get('max_execution_time') ?: '60',
            'upload_max_filesize' => ini_get('upload_max_filesize') ?: '64M',
            'post_max_size' => ini_get('post_max_size') ?: '64M',
            'opcache_enabled' => function_exists('opcache_get_status') && (opcache_get_status()['opcache_enabled'] ?? false),
            'database_status' => $dbStatus,
            'database_latency_ms' => $dbLatency,
            'extensions' => $extensions,
            'sanitized_env' => [
                'DB_HOST' => $envPresence('DB_HOST'),
                'DB_NAME' => $envPresence('DB_NAME'),
                'DB_USER' => $envPresence('DB_USER'),
                'DB_PASS' => $envPresence('DB_PASS', true),
                'RAZORPAY_KEY_ID' => $envPresence('RAZORPAY_KEY_ID', true),
                'RAZORPAY_KEY_SECRET' => $envPresence('RAZORPAY_KEY_SECRET', true),
                'CASHFREE_APP_ID' => $envPresence('CASHFREE_APP_ID', true),
                'CASHFREE_SECRET_KEY' => $envPresence('CASHFREE_SECRET_KEY', true),
                'WHATSAPP_ACCESS_TOKEN' => $envPresence('WHATSAPP_ACCESS_TOKEN', true)
            ]
        ];
    }

    /**
     * Get Developer API Keys
     * @return array<int,array<string,mixed>>
     */
    public function getApiKeys(): array
    {
        return $this->getApiKeyRegistryRead()['keys'];
    }

    /**
     * Read the API-key registry without confusing demo, empty, and failed reads.
     * @return array{status:string,keys:array<int,array<string,mixed>>}
     */
    public function getApiKeyRegistryRead(): array
    {
        if (Database::isDemoMode()) {
            return ['status' => 'demo', 'keys' => $this->mockApiKeys];
        }

        if ($this->pdo === null) {
            return ['status' => 'unavailable', 'keys' => []];
        }

        try {
            $stmt = $this->pdo->query("SELECT * FROM `developer_api_keys` ORDER BY `id` DESC");
            return ['status' => 'database', 'keys' => $stmt->fetchAll(\PDO::FETCH_ASSOC)];
        } catch (\Throwable $e) {
            error_log('[DeveloperManager] API key query failed: ' . $e->getMessage());
            return ['status' => 'query_error', 'keys' => []];
        }
    }

    /**
     * Generate a new developer API key
     * @param array<int,string> $scopes
     * @return array<string,mixed>
     */
    public function createApiKey(string $name, string $role, array $scopes, int $rateLimit = 120, ?int $createdBy = null): array
    {
        return [
            'success' => false,
            'status' => 'unavailable',
            'key_record' => null,
            'plain_token' => null,
            'message' => 'API key authentication and persistence are not fully implemented. No key was created.',
        ];
    }
    /**
     * Revoke an API key
     */
    public function revokeApiKey(int $id): bool
    {
        return false;
    }
    /**
     * Get Schema Migrations status
     * @return array<string,mixed>
     */
    public function getMigrationStatus(): array
    {
        require_once __DIR__ . '/SystemManager.php';
        $governance = SystemManager::getInstance($this->pdo)->getMigrationGovernance();
        $readStatus = $governance['read_status'] ?? 'unavailable';
        return [
            'available' => (bool)($governance['available'] ?? false),
            'read_status' => $readStatus,
            'total_canonical' => (int)($governance['canonical_count'] ?? 0),
            'applied_count' => $governance['applied_count'] ?? null,
            'pending_count' => $governance['pending_count'] ?? null,
            'orphaned_count' => $governance['orphaned_count'] ?? null,
            'state' => $readStatus,
            'migrations' => $governance['migrations'] ?? [],
        ];
    }

    /**
     * Get canonical migrations array with normalized fields
     * @return array<int,array<string,mixed>>
     */
    public function getMigrations(): array
    {
        require_once __DIR__ . '/SystemManager.php';
        $systemManager = SystemManager::getInstance($this->pdo);
        $canonicalStatus = $systemManager->getMigrationStatus();
        $governance = $systemManager->getMigrationGovernance();
        $canonicalByName = [];
        foreach (($canonicalStatus['migrations'] ?? []) as $canonical) {
            $name = (string)($canonical['identifier'] ?? '');
            if ($name !== '') $canonicalByName[$name] = $canonical;
        }

        $ledgerAvailable = ($governance['read_status'] ?? '') === 'database';
        $raw = $governance['migrations'] ?? [];
        $normalized = [];
        foreach ($raw as $idx => $m) {
            $file = basename(str_replace('\\', '/', (string)($m['migration'] ?? '')));
            $canonical = $canonicalByName[$file] ?? [];
            $migrationStatus = (string)($m['status'] ?? ($ledgerAvailable ? 'pending' : 'unknown'));
            $normalized[] = [
                'index' => $idx + 1,
                'file' => $file,
                'path' => isset($canonical['path']) ? 'database/migrations/' . $file : '',
                'size_bytes' => $canonical['size_bytes'] ?? null,
                'checksum' => $canonical['checksum'] ?? null,
                'status' => $migrationStatus,
                'executed' => $ledgerAvailable ? $migrationStatus === 'applied' : null,
                'description' => $m['description'] ?? 'Checked-in migration file; status depends on the database ledger.',
                'executed_at' => $m['applied_at'] ?? null,
                'execution_time_ms' => $m['execution_time_ms'] ?? null,
                'read_status' => $governance['read_status'] ?? 'unavailable',
            ];
        }
        return $normalized;
    }
}
