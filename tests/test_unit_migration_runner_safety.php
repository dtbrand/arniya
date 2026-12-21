<?php
declare(strict_types=1);

require_once __DIR__ . '/../database/migrate.php';

$checks = 0;
$assert = static function (bool $condition, string $message) use (&$checks): void {
    $checks++;
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
};

$migrationDir = sys_get_temp_dir() . '/dt_migration_safety_' . bin2hex(random_bytes(5));
mkdir($migrationDir, 0700, true);
try {
    file_put_contents($migrationDir . '/2026_01_01_000001_invalid.sql', 'CREATE TABLE broken (');
    file_put_contents($migrationDir . '/2026_01_01_000002_must_not_run.sql', 'CREATE TABLE should_not_exist (id INTEGER);');

    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $runner = new DatabaseMigrationRunner($migrationDir, '');
    $runner->setPDO($pdo);
    $result = $runner->runMigrations(true);

    $assert(($result['status'] ?? '') === 'error', 'SQL migration failure must return error status');
    $assert(count($result['executed'] ?? []) === 1, 'Runner must stop at the first failed migration');
    $assert(($result['executed'][0]['status'] ?? '') === 'ERROR', 'Failed migration must be reported as ERROR');
    $assert($pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='should_not_exist'")->fetchColumn() === false, 'Later migrations must not run after a failure');

    $source = file_get_contents(__DIR__ . '/../database/migrate.php');
    $assert(is_string($source) && !str_contains($source, 'Gautam9006MasterInstall') && !str_contains($source, 'dt_audit_key_2026'), 'Migration runner must not contain reusable web access keys');
    $assert(is_string($source) && str_contains($source, 'if (!$isCli)'), 'Direct web execution must be rejected');
    $assert(is_string($source) && str_contains($source, 'if (is_file($envFile))') && !str_contains($source, "is_file(\$envFile) && !getenv('DB_NAME')") && str_contains($source, "\$existingValue === false || \$existingValue === ''"), 'Migration runner must fill missing .env credentials when only some DB variables are exported');
    $installer = file_get_contents(__DIR__ . '/../install.php');
    $assert(is_string($installer) && str_contains($installer, 'new DatabaseMigrationRunner(__DIR__ . \'/database/migrations\', \'\')'), 'Installer must use the shared migration runner without importing the optional master seed file');
    $assert(is_string($installer) && str_contains($installer, '$migrationRunner->runMigrations(true)'), 'Installer must apply the complete ordered migration directory');
    $schemaReference = file_get_contents(__DIR__ . '/../database/schema.sql');
    $masterBaseline = file_get_contents(__DIR__ . '/../database/arniya_master_production.sql');
    $databaseGuide = file_get_contents(__DIR__ . '/../DATABASE.md');
    $assert(is_string($schemaReference) && str_contains($schemaReference, 'NOT a complete standalone installation schema') && is_string($masterBaseline) && str_contains($masterBaseline, 'NOT a complete standalone dump'), 'SQL schema snapshots must identify themselves as migration baselines, not complete install dumps');
    $assert(is_string($databaseGuide) && str_contains($databaseGuide, 'The directory is the complete, current ledger') && !str_contains($databaseGuide, 'the 25 SQL migrations'), 'Database guide must identify the migration directory as its current source of truth without a stale migration count');
    $paymentFeeMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_14_000001_add_order_payment_fee.sql');
    $assert(is_string($paymentFeeMigration) && str_contains($paymentFeeMigration, "TABLE_NAME = 'orders'") && str_contains($paymentFeeMigration, "COLUMN_NAME = 'payment_fee'") && str_contains($paymentFeeMigration, "'SELECT 1'"), 'Payment-fee migration must safely skip the column when the master schema already contains it');
    $socialHandleMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_18_000002_add_social_channel_handle.sql');
    $assert(is_string($socialHandleMigration) && str_contains($socialHandleMigration, "TABLE_NAME = 'social_channels'") && str_contains($socialHandleMigration, "COLUMN_NAME = 'handle'") && str_contains($socialHandleMigration, 'ADD COLUMN `handle` VARCHAR(100) NULL') && str_contains($socialHandleMigration, "'SELECT 1'"), 'Social channel handle migration must add its editor field idempotently');
    $legacyOrderItemTotalsMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_18_000003_backfill_legacy_order_item_totals.sql');
    $assert(is_string($legacyOrderItemTotalsMigration) && str_contains($legacyOrderItemTotalsMigration, "COLUMN_NAME = 'subtotal'") && str_contains($legacyOrderItemTotalsMigration, "COLUMN_NAME = 'total_price'") && str_contains($legacyOrderItemTotalsMigration, '`total_price` = `subtotal`') && str_contains($legacyOrderItemTotalsMigration, 'WHERE `total_price` = 0.00 AND `subtotal` > 0.00') && str_contains($legacyOrderItemTotalsMigration, "'SET @order_item_total_backfill_skipped = 1'"), 'Forward migration backfills only zero canonical item totals when both legacy and canonical columns exist');
    $idempotencyGuardMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_19_000003_guard_order_idempotency_uniqueness.sql');
    $assert(is_string($idempotencyGuardMigration) && str_contains($idempotencyGuardMigration, 'uq_orders_idempotency_key') && str_contains($idempotencyGuardMigration, 'order_idempotency_conflicts') && str_contains($idempotencyGuardMigration, 'MIN(`id`)') && str_contains($idempotencyGuardMigration, 'SET conflicted_order.`idempotency_key` = NULL') && !str_contains($idempotencyGuardMigration, 'DELETE FROM `orders`'), 'Checkout idempotency migration must audit duplicate keys, keep one canonical order, and preserve every order row');
    $idempotencySchema = file_get_contents(__DIR__ . '/../database/schema.sql');
    $assert(is_string($idempotencySchema) && str_contains($idempotencySchema, '`idempotency_key` VARCHAR(64) DEFAULT NULL') && str_contains($idempotencySchema, 'UNIQUE KEY `uq_orders_idempotency_key` (`idempotency_key`)'), 'Canonical schema must enforce unique nullable checkout idempotency keys');
    $creditReceiptMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_19_000004_create_customer_credit_receipts.sql');
    $creditIndexMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_19_000006_add_customer_credit_receipts_index.sql');
    $assert(is_string($creditReceiptMigration) && !preg_match('/^CREATE INDEX\b/m', $creditReceiptMigration) && is_string($creditIndexMigration) && str_contains($creditIndexMigration, 'information_schema.STATISTICS') && str_contains($creditIndexMigration, 'INDEX_NAME = \'idx_customer_credit_receipts_customer_created\'') && str_contains($creditIndexMigration, "'SELECT 1'") && str_contains($creditIndexMigration, 'PREPARE customer_credit_receipts_index_stmt'), 'Customer credit receipt index creation must be metadata-guarded so a completed DDL can be retried before the ledger write');
    $balanceAdjustmentMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_20_000001_create_customer_balance_adjustments.sql');
    $balancePermissionMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_20_000002_seed_customer_balance_adjustment_permission.sql');
    $assert(is_string($balanceAdjustmentMigration) && str_contains($balanceAdjustmentMigration, 'CREATE TABLE IF NOT EXISTS `customer_balance_adjustments`') && str_contains($balanceAdjustmentMigration, '`adjustment_amount` DECIMAL(12,2)') && str_contains($balanceAdjustmentMigration, '`balance_before` DECIMAL(12,2)') && str_contains($balanceAdjustmentMigration, '`balance_after` DECIMAL(12,2)') && str_contains($balanceAdjustmentMigration, '`reason` VARCHAR(500) NOT NULL') && str_contains($balanceAdjustmentMigration, 'ON DELETE RESTRICT'), 'Historical balance adjustment migration must create a reasoned append-only ledger that preserves customer accounting history');
    $assert(is_string($balancePermissionMigration) && str_contains($balancePermissionMigration, "SELECT 'admin', 'customers', 'adjust_balance'") && !str_contains($balancePermissionMigration, "SELECT 'manager'") && !str_contains($balancePermissionMigration, "SELECT 'support'") && str_contains($balancePermissionMigration, 'WHERE NOT EXISTS'), 'Balance adjustment permission migration must idempotently grant only the standard Admin role');
    $assert(is_string($schemaReference) && str_contains($schemaReference, 'CREATE TABLE IF NOT EXISTS `customer_balance_adjustments`') && is_string($masterBaseline) && str_contains($masterBaseline, 'CREATE TABLE IF NOT EXISTS `customer_balance_adjustments`'), 'Fresh schema references must include the same adjustment ledger as the forward migration');
    $customerNotesMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_21_000001_create_customer_notes.sql');
    $customerNotesDdlFragments = [
        'CREATE TABLE IF NOT EXISTS `customer_notes`',
        '`id` INT AUTO_INCREMENT PRIMARY KEY',
        '`customer_id` INT NOT NULL',
        '`author_id` INT DEFAULT NULL',
        '`author_name` VARCHAR(150) NOT NULL',
        '`note_text` TEXT NOT NULL',
        '`is_important` TINYINT(1) NOT NULL DEFAULT 0',
        '`created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
        'INDEX `idx_customer_notes_customer_order` (`customer_id`, `is_important`, `created_at`, `id`)',
        'FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE',
    ];
    $customerNotesMigrationComplete = is_string($customerNotesMigration);
    foreach ($customerNotesDdlFragments as $fragment) {
        $customerNotesMigrationComplete = $customerNotesMigrationComplete && str_contains((string)$customerNotesMigration, $fragment);
    }
    $assert($customerNotesMigrationComplete, 'Customer notes migration must create every API column, query index, and cascading customer foreign key.');
    $assert(is_string($schemaReference) && is_string($masterBaseline)
        && str_contains($schemaReference, 'CREATE TABLE IF NOT EXISTS `customer_notes`')
        && str_contains($masterBaseline, 'CREATE TABLE IF NOT EXISTS `customer_notes`')
        && str_contains($schemaReference, 'idx_customer_notes_customer_order')
        && str_contains($masterBaseline, 'idx_customer_notes_customer_order')
        && str_contains($schemaReference, 'fk_customer_notes_customer')
        && str_contains($masterBaseline, 'fk_customer_notes_customer'), 'Both canonical SQL snapshots must contain the customer notes table, ordering index, and foreign key.');
    $customerNotesIntegration = file_get_contents(__DIR__ . '/integration/mysql_customer_notes_migration.php');
    $assert(is_string($customerNotesIntegration)
        && str_contains($customerNotesIntegration, "getenv('CANDIDATE_MYSQL') !== '1'")
        && str_contains($customerNotesIntegration, 'ON DELETE CASCADE')
        && str_contains($customerNotesIntegration, 'Repeated migration SQL changed')
        && str_contains($customerNotesIntegration, 'ORDER BY `is_important` DESC'), 'Customer notes MySQL integration check must be candidate-only and cover migration reruns plus API query shape.');
    $adminSeedMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_16_000001_schema_sync_variants_sizes_and_content.sql');
    $assert(is_string($adminSeedMigration) && !str_contains($adminSeedMigration, 'TKh8H1.PfQx37YgCzwiKb.Kj') && !str_contains($adminSeedMigration, 'sess_dtbrand_') && !str_contains($adminSeedMigration, 'INSERT INTO `users`'), 'Schema migration must not create reusable admin credentials or fabricated active sessions');
    $assert(is_string($adminSeedMigration) && !str_contains($adminSeedMigration, 'INSERT INTO `reviews`') && !str_contains($adminSeedMigration, 'Priya Sharma') && !str_contains($adminSeedMigration, 'verified_buyer'), 'Schema migration must not inject fictional reviews or mark fabricated purchases verified');
    $assert(is_string($adminSeedMigration) && !str_contains($adminSeedMigration, 'UPDATE `products`') && !str_contains($adminSeedMigration, 'INSERT INTO `products`') && !str_contains($adminSeedMigration, 'INSERT INTO `product_variants`') && !str_contains($adminSeedMigration, 'stock_qty'), 'Schema migration must not replace merchant catalog fields or seed fabricated inventory balances');
    $assert(is_string($adminSeedMigration) && str_contains($adminSeedMigration, "NULLIF(`image`, '')") && str_contains($adminSeedMigration, "NULLIF(`cta_url`, '')") && !str_contains($adminSeedMigration, 'INSERT IGNORE INTO `curated_collections`'), 'Marketing migration backfills only blank banner fields and does not publish sample collections');
    $assert(is_string($adminSeedMigration) && str_contains($adminSeedMigration, "'cancelled', 'return_initiated', 'returned', 'refunded'") && str_contains($adminSeedMigration, "'failed', 'credit', 'partially_refunded', 'refunded'"), 'Order enum migration retains return and partial-refund states already present in newer schemas');
    $securitySeedMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_12_000010_create_admin_security_roles_and_permissions_tables.sql');
    $assert(is_string($securitySeedMigration) && !str_contains($securitySeedMigration, 'INSERT IGNORE INTO `admin_login_audit`') && !str_contains($securitySeedMigration, 'test_intruder@gmail.com') && !str_contains($securitySeedMigration, 'sess_master_001'), 'Admin security migration must not seed fictional authentication audit evidence');
    $auditMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_12_000011_enhance_audit_logs_and_activity_tracking.sql');
    $assert(is_string($auditMigration) && !str_contains($auditMigration, 'INSERT INTO `audit_logs`') && !str_contains($auditMigration, 'corr_auth_8901') && !str_contains($auditMigration, 'SEC-REVOKE-99'), 'Audit migration must not insert fictional administrator actions or security events');
    $developerQueueMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_12_000013_create_developer_and_webhook_queue_tables.sql');
    $assert(is_string($developerQueueMigration) && !str_contains($developerQueueMigration, 'evt_rzp_01') && !str_contains($developerQueueMigration, 'evt_cfr_02') && !str_contains($developerQueueMigration, 'job_wa_901') && !str_contains($developerQueueMigration, 'job_inv_902'), 'Developer migration must leave webhook and job ledgers empty until real runtime events occur');
    $governanceMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_12_000012_create_system_governance_and_feature_flags.sql');
    $assert(is_string($governanceMigration) && str_contains($governanceMigration, 'INSERT IGNORE INTO `feature_flags`') && !str_contains($governanceMigration, ", 1, 'payments')") && !str_contains($governanceMigration, 'Enables server-to-server') && str_contains($governanceMigration, 'Registry placeholder; runtime toggle is not implemented.'), 'Unwired feature flags must start disabled, remain informational, and not overwrite admin metadata');
    $assert(is_string($governanceMigration) && str_contains($governanceMigration, 'INSERT IGNORE INTO `cron_jobs`') && str_contains($governanceMigration, "'order_timeout_cleanup'") && str_contains($governanceMigration, "'backup_hourly_snapshot'") && !str_contains($governanceMigration, "('inventory_sync'") && !str_contains($governanceMigration, "'success', 24"), 'Cron registry must seed only implemented handlers with clean disabled idle history');
    $schemaSource = file_get_contents(__DIR__ . '/../database/schema.sql');
    $systemManagerSource = file_get_contents(__DIR__ . '/../src/SystemManager.php');
    $cronActiveDefault = "`is_active` TINYINT(1) NOT NULL DEFAULT 0";
    $assert(is_string($governanceMigration) && str_contains($governanceMigration, $cronActiveDefault) && is_string($schemaSource) && str_contains($schemaSource, $cronActiveDefault) && is_string($systemManagerSource) && str_contains($systemManagerSource, $cronActiveDefault), 'Migration, fresh schema, and runtime cron registry must all default new jobs to disabled');
    $integrationMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_12_000008_create_integrations_admin_tables.sql');
    $assert(is_string($integrationMigration) && str_contains($integrationMigration, 'INSERT IGNORE INTO `integrations`') && str_contains($integrationMigration, "'inactive', 0, NULL, NULL, 'unconfigured'") && !str_contains($integrationMigration, 'rzp_live_') && !str_contains($integrationMigration, '200 OK') && !str_contains($integrationMigration, '••••'), 'Integration migration must not seed placeholder credentials or fictional connected/health status');
    $gatewayMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_02_000001_create_payment_gateways_and_webhooks.sql');
    $assert(is_string($gatewayMigration) && str_contains($gatewayMigration, '`is_active` TINYINT(1) NOT NULL DEFAULT 0') && str_contains($gatewayMigration, '`is_test_mode` TINYINT(1) NOT NULL DEFAULT 1') && preg_match("/\\(\\s*'razorpay'.*?\\n\\s*0,\\s*1,\\s*0,/s", $gatewayMigration) === 1 && preg_match("/\\(\\s*'cashfree'.*?\\n\\s*0,\\s*1,\\s*0,/s", $gatewayMigration) === 1, 'Unconfigured Razorpay and Cashfree gateways must start disabled in test mode');
    $notificationMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_12_000007_create_notifications_admin_tables.sql');
    $assert(is_string($notificationMigration) && str_contains($notificationMigration, "DEFAULT 'queued'") && str_contains($notificationMigration, "DEFAULT 'unconfigured'") && str_contains($notificationMigration, "'unconfigured', NULL, NULL") && !str_contains($notificationMigration, '••••') && !str_contains($notificationMigration, 'dt_order_placed_v1') && !str_contains($notificationMigration, 'DLT_1407161234567'), 'Notification migration must not seed enabled providers, fake delivery success, or provider approval IDs');
    $shippingMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_12_000003_create_shipping_admin_tables.sql');
    $shippingApiSource = file_get_contents(__DIR__ . '/../api/shipping.php');
    $assert(is_string($shippingMigration) && !str_contains($shippingMigration, 'INSERT IGNORE INTO `shipping_zones`') && str_contains($shippingMigration, '`base_rate` DECIMAL(10,2) NOT NULL DEFAULT 0.00') && str_contains($shippingMigration, "`sla` VARCHAR(100) NOT NULL DEFAULT 'Not configured'") && str_contains($shippingMigration, "'Delhivery', 'express'") && !str_contains($shippingMigration, '19,000+ Pincodes'), 'Shipping migration must not seed estimated rates or unverified carrier service claims');
    $assert(is_string($shippingApiSource) && str_contains($shippingApiSource, "shippingTableExists(\$pdo, 'shipping_zones')") && str_contains($shippingApiSource, "shippingTableExists(\$pdo, 'shipping_audit_logs')") && !str_contains($shippingApiSource, 'CREATE TABLE'), 'Shipping API must fail closed when migration-backed storage is unavailable instead of creating runtime tables');
    $marketingMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_12_000005_create_marketing_content_tables.sql');
    $contentSyncMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_09_16_000001_schema_sync_variants_sizes_and_content.sql');
    $marketingCleanupMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_17_000003_disable_unverified_seeded_marketing.sql');
    $assert(is_string($marketingMigration) && str_contains($marketingMigration, '`is_active` TINYINT(1) NOT NULL DEFAULT 0') && str_contains($marketingMigration, '`is_marquee` TINYINT(1) NOT NULL DEFAULT 0') && !str_contains($marketingMigration, 'INSERT IGNORE INTO `announcements`') && !str_contains($marketingMigration, 'INSERT IGNORE INTO `share_templates`') && !str_contains($marketingMigration, 'facebook.com/dtbrands') && !str_contains($marketingMigration, '100% Cash On Delivery'), 'Marketing migration must not publish unverified announcements, social profiles, or share copy');
    $assert(is_string($contentSyncMigration) && !str_contains($contentSyncMigration, 'INSERT INTO `seo_metadata`') && !str_contains($contentSyncMigration, '100% COD & fast delivery'), 'Content schema migration must not seed unverified promotional SEO claims');
    $assert(is_string($marketingCleanupMigration) && str_contains($marketingCleanupMigration, "WHERE `message` = 'Surat Mill Direct Wholesale & Reseller HUB") && str_contains($marketingCleanupMigration, "`account_url` = 'https://facebook.com/dtbrands'") && str_contains($marketingCleanupMigration, "`meta_description` = 'Direct from Surat weaving mill") && str_contains($marketingCleanupMigration, "`is_active` = 0"), 'Forward migration must disable or remove only unchanged known sample marketing records');
    $homepageLayoutMigration = file_get_contents(__DIR__ . '/../database/migrations/2026_12_20_000005_wire_homepage_sections_to_storefront.sql');
    $homepageLayoutKeys = ['hero_slider', 'category_grid', 'featured_products', 'deals', 'collections_grid', 'recommended_products', 'customer_reviews', 'product_videos'];
    $homepageLayoutHasEveryTemplate = is_string($homepageLayoutMigration);
    foreach ($homepageLayoutKeys as $homepageLayoutKey) {
        $homepageLayoutHasEveryTemplate = $homepageLayoutHasEveryTemplate && str_contains($homepageLayoutMigration, "('{$homepageLayoutKey}',");
    }
    $assert($homepageLayoutHasEveryTemplate
        && str_contains((string)$homepageLayoutMigration, 'INSERT IGNORE INTO `homepage_sections`')
        && !str_contains((string)$homepageLayoutMigration, 'custom_html'),
        'Homepage layout migration must idempotently register only allowlisted public templates');
    $seederSource = file_get_contents(__DIR__ . '/../database/seeders/DatabaseSeeder.php');
    $assert(is_string($seederSource) && str_contains($seederSource, "getenv('INITIAL_ADMIN_PASSWORD')") && str_contains($seederSource, 'strlen($initialAdminPassword) < 12') && !preg_match("/(?:INITIAL_ADMIN_PASSWORD|adminPassword)\\s*=\\s*[\"'][^\"']{12,}[\"']/", $seederSource), 'Database seeder must require a configured strong initial-admin password and contain no hard-coded password assignment');

    $unsupportedDir = sys_get_temp_dir() . '/dt_migration_format_' . bin2hex(random_bytes(5));
    mkdir($unsupportedDir, 0700, true);
    try {
        file_put_contents($unsupportedDir . '/2026_01_01_000001_unsupported.php', '<?php throw new RuntimeException("must never execute");');
        file_put_contents($unsupportedDir . '/2026_01_01_000002_must_not_run.sql', 'CREATE TABLE after_unsupported (id INTEGER);');
        $unsupportedPdo = new PDO('sqlite::memory:');
        $unsupportedPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $unsupportedRunner = new DatabaseMigrationRunner($unsupportedDir, '');
        $unsupportedRunner->setPDO($unsupportedPdo);
        $unsupportedResult = $unsupportedRunner->runMigrations(true);
        $assert(($unsupportedResult['status'] ?? '') === 'error', 'Unsupported PHP migrations must fail instead of reporting overall success');
        $assert(($unsupportedResult['executed'][0]['status'] ?? '') === 'ERROR', 'Unsupported migration format must be recorded as an error');
        $assert($unsupportedPdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='after_unsupported'")->fetchColumn() === false, 'Later SQL migrations must not run after an unsupported file');
    } finally {
        foreach (glob($unsupportedDir . '/*') ?: [] as $file) @unlink($file);
        @rmdir($unsupportedDir);
    }

    $ledgerDir = sys_get_temp_dir() . '/dt_migration_ledger_' . bin2hex(random_bytes(5));
    mkdir($ledgerDir, 0700, true);
    try {
        file_put_contents($ledgerDir . '/2026_01_01_000001_should_not_run.sql', 'CREATE TABLE ledger_failure_guard (id INTEGER);');
        $ledgerPdo = new PDO('sqlite::memory:');
        $ledgerPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $ledgerPdo->exec('CREATE TABLE `_migrations` (`id` INTEGER PRIMARY KEY)');
        $ledgerRunner = new DatabaseMigrationRunner($ledgerDir, '');
        $ledgerRunner->setPDO($ledgerPdo);
        $ledgerResult = $ledgerRunner->runMigrations(true);
        $assert(($ledgerResult['status'] ?? '') === 'error', 'Unreadable migration ledger must stop the runner');
        $assert(($ledgerResult['executed'] ?? null) === [], 'Ledger failure must report that no migration was executed');
        $assert($ledgerPdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='ledger_failure_guard'")->fetchColumn() === false, 'Migrations must not run when the applied migration ledger cannot be read');
    } finally {
        foreach (glob($ledgerDir . '/*') ?: [] as $file) @unlink($file);
        @rmdir($ledgerDir);
    }

    $recoveryDir = sys_get_temp_dir() . '/dt_migration_recovery_' . bin2hex(random_bytes(5));
    mkdir($recoveryDir, 0700, true);
    try {
        $receiptDdl = 'CREATE TABLE IF NOT EXISTS recovery_receipts (customer_id INTEGER NOT NULL, created_at TEXT NOT NULL); CREATE INDEX IF NOT EXISTS recovery_receipts_customer_created ON recovery_receipts (customer_id, created_at);';
        file_put_contents($recoveryDir . '/2026_01_01_000004_create_receipts.sql', $receiptDdl);
        file_put_contents($recoveryDir . '/2026_01_01_000005_create_followup.sql', 'CREATE TABLE followup_migration_ran (id INTEGER PRIMARY KEY);');
        $recoveryPdo = new PDO('sqlite::memory:');
        $recoveryPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $recoveryPdo->exec($receiptDdl); // Simulate DDL completed before the ledger insert.
        $recoveryRunner = new DatabaseMigrationRunner($recoveryDir, '');
        $recoveryRunner->setPDO($recoveryPdo);
        $recoveryResult = $recoveryRunner->runMigrations(true);
        $assert(($recoveryResult['status'] ?? '') === 'success', 'An idempotent index migration must recover after DDL completed without its ledger marker');
        $assert($recoveryPdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name='followup_migration_ran'")->fetchColumn() === 'followup_migration_ran', 'Later migrations must proceed after an already-created index is recognized on retry');
    } finally {
        foreach (glob($recoveryDir . '/*') ?: [] as $file) @unlink($file);
        @rmdir($recoveryDir);
    }
} finally {
    foreach (glob($migrationDir . '/*') ?: [] as $file) @unlink($file);
    @rmdir($migrationDir);
}

echo "PASS: {$checks} migration runner safety checks\n";
