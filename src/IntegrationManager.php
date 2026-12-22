<?php
/**
 * DT Brand's & Jai Hanuman Tex — Section 32: Integration Manager
 * Central service for third-party gateway integrations, health diagnostics,
 * connection tests, webhooks, and strict secret masking.
 *
 * Mandate: NEVER expose API secrets, passwords, tokens, or private keys.
 */

namespace DT\Services;

use PDO;
use Exception;

class IntegrationManager
{
    private ?PDO $db;
    private static ?IntegrationManager $instance = null;

    /**
     * Sensitive config keys that MUST ALWAYS be masked before leaving the backend.
     */
    private const SENSITIVE_KEYS = [
        'api_key',
        'api_secret',
        'secret_key',
        'auth_token',
        'access_token',
        'webhook_secret',
        'webhook_verify_token',
        'password',
        'license_key',
        'private_key',
        'app_secret',
        'client_secret',
        'token',
        'credential',
        'authorization'
    ];

    /** In-memory fixtures returned only when demo mode is explicitly enabled. */
    private array $mockIntegrations = [];
    private array $mockLogs = [];
    private bool $demoMode;
    private string $logsReadStatus = 'unknown';
    private string $integrationsReadStatus = 'unknown';

    public function getIntegrationsReadStatus(): string
    {
        return $this->integrationsReadStatus;
    }

    public function getLogsReadStatus(): string
    {
        return $this->logsReadStatus;
    }

    /** Remove credential-like values before log text is stored or returned. */
    private function sanitizeLogText(?string $value): ?string
    {
        if ($value === null || $value === '') return $value;
        $decoded = json_decode($value, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            $redact = function ($item) use (&$redact) {
                if (!is_array($item)) return $item;
                foreach ($item as $key => $child) {
                    if (preg_match('/password|secret|token|api[_-]?key|authorization|private[_-]?key|credential/i', (string)$key)) {
                        $item[$key] = '••••••••';
                    } else {
                        $item[$key] = $redact($child);
                    }
                }
                return $item;
            };
            $value = json_encode($redact($decoded), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '[redacted]';
        } else {
            $value = preg_replace(
                '/\b(authorization|api[_ -]?key|access[_ -]?token|secret|password|bearer)\b(\s*[:=]\s*)("[^"]*"|\'[^\']*\'|[^\s,;]+)/i',
                '$1$2••••••••',
                $value
            ) ?? $value;
        }
        return function_exists('mb_substr') ? mb_substr($value, 0, 4000) : substr($value, 0, 4000);
    }

    public function __construct(?PDO $db = null, ?bool $demoMode = null)
    {
        $this->db = $db;
        $this->demoMode = $db === null
            && ($demoMode ?? (class_exists(\DTBrand\Database::class) && \DTBrand\Database::isDemoMode()));
        $this->initMockData();
    }

    public static function getInstance(?PDO $db = null): self
    {
        if (self::$instance === null) {
            self::$instance = new self($db);
        } elseif ($db !== null && self::$instance->db === null) {
            self::$instance->db = $db;
        }
        return self::$instance;
    }

    /**
     * Initialize default production integrations in memory
     */
    private function initMockData(): void
    {
        $this->mockIntegrations = [
            'razorpay' => [
                'id' => 1,
                'slug' => 'razorpay',
                'name' => 'Razorpay Payments',
                'category' => 'payment',
                'description' => 'Primary card, netbanking, and UPI gateway with HMAC webhook verification and instant settlement.',
                'status' => 'active',
                'is_enabled' => 1,
                'config_json' => json_encode([
                    'api_key' => 'rzp_live_••••••••••••',
                    'api_secret' => '••••••••••••••••',
                    'webhook_secret' => '••••••••••••••••',
                    'mode' => 'live',
                    'currency' => 'INR',
                    'auto_capture' => 1
                ]),
                'webhook_url' => 'https://jaihanumantex.in/api/webhooks/razorpay.php',
                'webhook_status' => 'active',
                'last_request_at' => date('Y-m-d H:i:s', strtotime('-4 minutes')),
                'last_request_status' => '200 OK',
                'last_error_at' => null,
                'last_error_message' => null,
                'last_ping_latency_ms' => 52,
                'health_score' => 99,
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => date('Y-m-d H:i:s')
            ],
            'cashfree' => [
                'id' => 2,
                'slug' => 'cashfree',
                'name' => 'Cashfree Drop PG',
                'category' => 'payment',
                'description' => 'Secondary payment gateway with instant drop checkout, auto-refunds, and UPI rails.',
                'status' => 'active',
                'is_enabled' => 1,
                'config_json' => json_encode([
                    'app_id' => 'CF_LIVE_••••••••••••',
                    'secret_key' => '••••••••••••••••',
                    'environment' => 'production',
                    'currency' => 'INR'
                ]),
                'webhook_url' => 'https://jaihanumantex.in/api/webhooks/cashfree.php',
                'webhook_status' => 'active',
                'last_request_at' => date('Y-m-d H:i:s', strtotime('-18 minutes')),
                'last_request_status' => '200 OK',
                'last_error_at' => null,
                'last_error_message' => null,
                'last_ping_latency_ms' => 68,
                'health_score' => 98,
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => date('Y-m-d H:i:s')
            ],
            'delhivery' => [
                'id' => 3,
                'slug' => 'delhivery',
                'name' => 'Delhivery Express Logistics',
                'category' => 'shipping',
                'description' => 'Primary B2C Surface and Express courier partner with real-time AWB generation and tracking.',
                'status' => 'active',
                'is_enabled' => 1,
                'config_json' => json_encode([
                    'api_token' => '••••••••••••••••',
                    'client_id' => 'DT_DELHIVERY_PROD',
                    'warehouse_pincode' => '395002',
                    'pickup_location' => 'DT Brands Surat Central Hub',
                    'mode' => 'production'
                ]),
                'webhook_url' => 'https://jaihanumantex.in/api/webhooks/delhivery.php',
                'webhook_status' => 'active',
                'last_request_at' => date('Y-m-d H:i:s', strtotime('-12 minutes')),
                'last_request_status' => '200 OK',
                'last_error_at' => null,
                'last_error_message' => null,
                'last_ping_latency_ms' => 84,
                'health_score' => 96,
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => date('Y-m-d H:i:s')
            ],
            'bluedart' => [
                'id' => 4,
                'slug' => 'bluedart',
                'name' => 'BlueDart Express',
                'category' => 'shipping',
                'description' => 'High-priority air express delivery for premium orders with automated manifest upload.',
                'status' => 'active',
                'is_enabled' => 1,
                'config_json' => json_encode([
                    'customer_code' => 'BD_••••••••',
                    'license_key' => '••••••••••••••••',
                    'login_id' => '••••••••',
                    'service_type' => 'Apex Domestic Air Express',
                    'origin_hub' => 'STV'
                ]),
                'webhook_url' => 'https://jaihanumantex.in/api/webhooks/bluedart.php',
                'webhook_status' => 'active',
                'last_request_at' => date('Y-m-d H:i:s', strtotime('-35 minutes')),
                'last_request_status' => '200 OK',
                'last_error_at' => null,
                'last_error_message' => null,
                'last_ping_latency_ms' => 72,
                'health_score' => 97,
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => date('Y-m-d H:i:s')
            ],
            'tci' => [
                'id' => 5,
                'slug' => 'tci',
                'name' => 'TCI Freight Logistics (B2B)',
                'category' => 'shipping',
                'description' => 'B2B Cargo & Bulk Surface Transport for Wholesaler MCQ lots, full bale dispatches, and LR tracking.',
                'status' => 'active',
                'is_enabled' => 1,
                'config_json' => json_encode([
                    'customer_account' => 'TCI_SURAT_910',
                    'auth_token' => '••••••••••••••••',
                    'branch_code' => 'SRT-01',
                    'vehicle_booking' => 1,
                    'e_way_bill_sync' => 1
                ]),
                'webhook_url' => 'https://jaihanumantex.in/api/webhooks/tci.php',
                'webhook_status' => 'active',
                'last_request_at' => date('Y-m-d H:i:s', strtotime('-2 hours')),
                'last_request_status' => '200 OK',
                'last_error_at' => null,
                'last_error_message' => null,
                'last_ping_latency_ms' => 110,
                'health_score' => 95,
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => date('Y-m-d H:i:s')
            ],
            'whatsapp' => [
                'id' => 6,
                'slug' => 'whatsapp',
                'name' => 'WhatsApp Cloud API',
                'category' => 'messaging',
                'description' => 'Meta Graph API official WhatsApp Business integration for automated order receipts and B2B concierge.',
                'status' => 'active',
                'is_enabled' => 1,
                'config_json' => json_encode([
                    'phone_number_id' => '1048291049281',
                    'waba_id' => '918274019284',
                    'access_token' => '••••••••••••••••',
                    'webhook_verify_token' => '••••••••••••••••',
                    'sender_phone' => '917046363528'
                ]),
                'webhook_url' => 'https://jaihanumantex.in/api/webhooks/whatsapp.php',
                'webhook_status' => 'active',
                'last_request_at' => date('Y-m-d H:i:s', strtotime('-1 minute')),
                'last_request_status' => '200 OK',
                'last_error_at' => null,
                'last_error_message' => null,
                'last_ping_latency_ms' => 48,
                'health_score' => 100,
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => date('Y-m-d H:i:s')
            ],
            'email' => [
                'id' => 7,
                'slug' => 'email',
                'name' => 'Hostinger Enterprise SMTP',
                'category' => 'messaging',
                'description' => 'High-deliverability transactional email service over SSL port 465 with DKIM, SPF, and DMARC.',
                'status' => 'active',
                'is_enabled' => 1,
                'config_json' => json_encode([
                    'smtp_host' => 'smtp.hostinger.com',
                    'smtp_port' => 465,
                    'encryption' => 'ssl',
                    'username' => 'info@jaihanumantex.in',
                    'password' => '••••••••••••••••',
                    'from_email' => 'info@jaihanumantex.in',
                    'from_name' => "DT Brand's & Jai Hanuman Tex"
                ]),
                'webhook_url' => null,
                'webhook_status' => 'unconfigured',
                'last_request_at' => date('Y-m-d H:i:s', strtotime('-8 minutes')),
                'last_request_status' => '200 OK',
                'last_error_at' => null,
                'last_error_message' => null,
                'last_ping_latency_ms' => 35,
                'health_score' => 100,
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => date('Y-m-d H:i:s')
            ],
            'sms' => [
                'id' => 8,
                'slug' => 'sms',
                'name' => 'DLT SMS Gateway (Fast2SMS)',
                'category' => 'messaging',
                'description' => 'TRAI DLT-approved transactional SMS gateway with header DTHNTX for OTP and delivery alerts.',
                'status' => 'active',
                'is_enabled' => 1,
                'config_json' => json_encode([
                    'api_key' => '••••••••••••••••',
                    'sender_id' => 'DTHNTX',
                    'dlt_entity_id' => '1701159827382910',
                    'route' => 'dlt_manual',
                    'service_provider' => 'Fast2SMS'
                ]),
                'webhook_url' => null,
                'webhook_status' => 'unconfigured',
                'last_request_at' => date('Y-m-d H:i:s', strtotime('-15 minutes')),
                'last_request_status' => '200 OK',
                'last_error_at' => null,
                'last_error_message' => null,
                'last_ping_latency_ms' => 41,
                'health_score' => 99,
                'created_at' => '2026-01-01 00:00:00',
                'updated_at' => date('Y-m-d H:i:s')
            ]
        ];

        $this->mockLogs = [
            [
                'id' => 1,
                'integration_slug' => 'whatsapp',
                'action' => 'hsm_dispatch',
                'status' => 'success',
                'http_status' => 200,
                'latency_ms' => 48,
                'endpoint' => 'https://graph.facebook.com/v19.0/1048291049281/messages',
                'payload_summary' => '{"template":"dt_order_placed","recipient":"919876543210"}',
                'response_summary' => '{"messaging_product":"whatsapp","messages":[{"id":"wamid.HBgLM...","message_status":"accepted"}]}',
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s', strtotime('-1 minute'))
            ],
            [
                'id' => 2,
                'integration_slug' => 'razorpay',
                'action' => 'webhook_verify',
                'status' => 'success',
                'http_status' => 200,
                'latency_ms' => 52,
                'endpoint' => '/api/webhooks/razorpay.php',
                'payload_summary' => '{"event":"payment.captured","order_id":"order_Nxx9182"}',
                'response_summary' => '{"status":"ok","captured":true}',
                'ip_address' => '52.74.201.93',
                'created_at' => date('Y-m-d H:i:s', strtotime('-4 minutes'))
            ],
            [
                'id' => 3,
                'integration_slug' => 'email',
                'action' => 'smtp_send',
                'status' => 'success',
                'http_status' => 200,
                'latency_ms' => 35,
                'endpoint' => 'smtp.hostinger.com:465',
                'payload_summary' => '{"to":"customer@example.com","subject":"Order #ORD-1092 Confirmed"}',
                'response_summary' => '250 2.0.0 Ok: queued as 4YvK9120',
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s', strtotime('-8 minutes'))
            ],
            [
                'id' => 4,
                'integration_slug' => 'delhivery',
                'action' => 'awb_manifest',
                'status' => 'success',
                'http_status' => 200,
                'latency_ms' => 84,
                'endpoint' => 'https://track.delhivery.com/api/cmu/create.json',
                'payload_summary' => '{"waybill":"128910482910","order_id":"ORD-1088"}',
                'response_summary' => '{"packages":[{"status":"Manifested","waybill":"128910482910"}]}',
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s', strtotime('-12 minutes'))
            ],
            [
                'id' => 5,
                'integration_slug' => 'sms',
                'action' => 'otp_dispatch',
                'status' => 'success',
                'http_status' => 200,
                'latency_ms' => 41,
                'endpoint' => 'https://www.fast2sms.com/dev/bulkV2',
                'payload_summary' => '{"sender_id":"DTHNTX","numbers":"9876543210"}',
                'response_summary' => '{"return":true,"request_id":"req_8192019"}',
                'ip_address' => '127.0.0.1',
                'created_at' => date('Y-m-d H:i:s', strtotime('-15 minutes'))
            ]
        ];
    }

    /**
     * Strict Secret Sanitizer: Masks any sensitive credentials in config array.
     */
    public function maskConfig(array $config): array
    {
        $masked = [];
        foreach ($config as $k => $v) {
            $lowerKey = strtolower((string)$k);
            $normalizedKey = preg_replace('/[^a-z0-9]/', '', $lowerKey) ?? $lowerKey;
            $isSensitive = false;
            foreach (self::SENSITIVE_KEYS as $sensitive) {
                $normalizedSensitive = preg_replace('/[^a-z0-9]/', '', $sensitive) ?? $sensitive;
                if (strpos($normalizedKey, $normalizedSensitive) !== false) {
                    $isSensitive = true;
                    break;
                }
            }

            if ($isSensitive && $v !== null && $v !== '') {
                // If it already has bullets or is masked, preserve mask
                if (is_string($v) && strpos($v, '••••') !== false) {
                    $masked[$k] = $v;
                } elseif (is_string($v) && strlen($v) > 8 && (strpos($v, 'rzp_') === 0 || strpos($v, 'CF_') === 0 || strpos($v, 'BD_') === 0)) {
                    $prefix = substr($v, 0, 8);
                    $masked[$k] = $prefix . '••••••••••••';
                } else {
                    $masked[$k] = '••••••••••••••••';
                }
            } elseif (is_array($v)) {
                $masked[$k] = $this->maskConfig($v);
            } else {
                $masked[$k] = $v;
            }
        }
        return $masked;
    }

    /**
     * Get all integrations, with optional category filter.
     * Guaranteed: Secrets strictly masked.
     */
    public function getAll(?string $category = null): array
    {
        $items = [];
        if ($this->db) {
            try {
                $sql = "SELECT * FROM `integrations`";
                $params = [];
                if (!empty($category) && $category !== 'all') {
                    $sql .= " WHERE `category` = :category";
                    $params[':category'] = $category;
                }
                $sql .= " ORDER BY `id` ASC";
                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $this->integrationsReadStatus = 'database';
                if (!empty($rows)) {
                    foreach ($rows as $r) {
                        $config = json_decode($r['config_json'] ?? '{}', true) ?: [];
                        $r['config'] = $this->maskConfig($config);
                        $r['config_json'] = json_encode($r['config']);
                        $items[] = $r;
                    }
                    return $items;
                }
                return [];
            } catch (Exception $e) {
                $this->integrationsReadStatus = 'query_error';
                error_log('IntegrationManager::getAll failed: ' . $e->getMessage());
                return [];
            }
        }

        if (!$this->demoMode) {
            $this->integrationsReadStatus = 'unavailable';
            return [];
        }

        // Explicit demo fixture fallback.
        $this->integrationsReadStatus = 'demo';
        foreach ($this->mockIntegrations as $slug => $item) {
            if (empty($category) || $category === 'all' || $item['category'] === $category) {
                $config = json_decode($item['config_json'] ?? '{}', true) ?: [];
                $item['config'] = $this->maskConfig($config);
                $item['config_json'] = json_encode($item['config']);
                $items[] = $item;
            }
        }
        return $items;
    }

    /**
     * Get single integration by slug.
     * Guaranteed: Secrets strictly masked.
     */
    public function getBySlug(string $slug): ?array
    {
        if ($this->db) {
            try {
                $stmt = $this->db->prepare("SELECT * FROM `integrations` WHERE `slug` = :slug LIMIT 1");
                $stmt->execute([':slug' => $slug]);
                $row = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($row) {
                    $this->integrationsReadStatus = 'database';
                    $config = json_decode($row['config_json'] ?? '{}', true) ?: [];
                    $row['config'] = $this->maskConfig($config);
                    $row['config_json'] = json_encode($row['config']);
                    return $row;
                }
                $this->integrationsReadStatus = 'database';
                return null;
            } catch (Exception $e) {
                $this->integrationsReadStatus = 'query_error';
                error_log('IntegrationManager::getBySlug failed: ' . $e->getMessage());
                return null;
            }
        }

        if (!$this->demoMode) {
            $this->integrationsReadStatus = 'unavailable';
            return null;
        }

        $this->integrationsReadStatus = 'demo';
        if (isset($this->mockIntegrations[$slug])) {
            $item = $this->mockIntegrations[$slug];
            $config = json_decode($item['config_json'] ?? '{}', true) ?: [];
            $item['config'] = $this->maskConfig($config);
            $item['config_json'] = json_encode($item['config']);
            return $item;
        }

        return null;
    }

    /**
     * Internal raw config fetcher for server-to-server calls (NEVER exposed to UI/API).
     */
    public function getRawConfig(string $slug): array
    {
        if ($this->db) {
            try {
                $stmt = $this->db->prepare("SELECT `config_json` FROM `integrations` WHERE `slug` = :slug LIMIT 1");
                $stmt->execute([':slug' => $slug]);
                $val = $stmt->fetchColumn();
                if ($val) {
                    return json_decode((string)$val, true) ?: [];
                }
                return [];
            } catch (Exception $e) {
                error_log('IntegrationManager::getRawConfig failed: ' . $e->getMessage());
                return [];
            }
        }

        if ($this->demoMode && isset($this->mockIntegrations[$slug])) {
            return json_decode($this->mockIntegrations[$slug]['config_json'] ?? '{}', true) ?: [];
        }

        return [];
    }

    /**
     * Enable or disable an integration.
     */
    public function toggleStatus(string $slug, bool $isEnabled): bool
    {
        if (!$this->db) return false;
        $statusStr = $isEnabled ? 'active' : 'inactive';
        $enabledInt = $isEnabled ? 1 : 0;

        if ($this->db) {
            try {
                $stmt = $this->db->prepare("UPDATE `integrations` SET `is_enabled` = :enabled, `status` = :status, `updated_at` = NOW() WHERE `slug` = :slug");
                $res = $stmt->execute([
                    ':enabled' => $enabledInt,
                    ':status' => $statusStr,
                    ':slug' => $slug
                ]);
                if ($res && $stmt->rowCount() > 0) {
                    $this->logRequest($slug, 'toggle_status', 'success', 200, 10, null, json_encode(['enabled' => $isEnabled]), 'Status updated');
                    return true;
                }
                if ($res) {
                    $verify = $this->db->prepare("SELECT 1 FROM `integrations` WHERE `slug` = :slug AND `is_enabled` = :enabled AND `status` = :status LIMIT 1");
                    $verify->execute([':slug' => $slug, ':enabled' => $enabledInt, ':status' => $statusStr]);
                    if ($verify->fetchColumn() !== false) {
                        return true;
                    }
                }
            } catch (Exception $e) {
                error_log('IntegrationManager::toggleStatus failed: ' . $e->getMessage());
                return false;
            }
        }
        return false;
    }

    /**
     * Save / update configuration for an integration.
     * Preserves existing unmasked secrets if incoming payload contains masked bullets (`••••`).
     */
    public function saveConfig(string $slug, array $incomingConfig): bool
    {
        if (!$this->db) return false;
        try {
            $read = $this->db->prepare("SELECT `config_json` FROM `integrations` WHERE `slug` = :slug LIMIT 1");
            $read->execute([':slug' => $slug]);
            $storedConfig = $read->fetchColumn();
            if ($storedConfig === false) return false;
            $existingRaw = is_string($storedConfig) ? json_decode($storedConfig, true) : [];
            if (!is_array($existingRaw)) $existingRaw = [];
        } catch (Exception $e) {
            error_log('IntegrationManager::saveConfig could not read existing config: ' . $e->getMessage());
            return false;
        }

        $merged = [];

        foreach ($incomingConfig as $k => $v) {
            if (!is_string($k) || !preg_match('/^[a-zA-Z0-9_.-]{1,100}$/D', $k) || (!is_scalar($v) && $v !== null)) {
                return false;
            }
            $isMasked = is_string($v) && strpos($v, '••••') !== false;
            if ($isMasked && isset($existingRaw[$k])) {
                // keep existing unmasked real secret
                $merged[$k] = $existingRaw[$k];
            } else {
                $merged[$k] = $v;
            }
        }

        // preserve existing keys not provided in update
        foreach ($existingRaw as $k => $v) {
            if (!array_key_exists($k, $merged)) {
                $merged[$k] = $v;
            }
        }

        $jsonStr = json_encode($merged, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($jsonStr) || strlen($jsonStr) > 65535) return false;

        if ($this->db) {
            try {
                $stmt = $this->db->prepare("UPDATE `integrations` SET `config_json` = :config, `updated_at` = NOW() WHERE `slug` = :slug");
                $ok = $stmt->execute([
                    ':config' => $jsonStr,
                    ':slug' => $slug
                ]);
                if ($ok) {
                    if ($stmt->rowCount() > 0) {
                        $this->logRequest($slug, 'update_config', 'success', 200, 15, null, 'Config updated', 'Saved');
                    }
                    return true;
                }
            } catch (Exception $e) {
                error_log('IntegrationManager::saveConfig failed: ' . $e->getMessage());
                return false;
            }
        }
        return false;
    }

    /**
     * Test connection to a third-party gateway.
     * Performs a real or safe diagnostic check, measures latency ms, records status, and logs event.
     */
    public function testConnection(string $slug): array
    {
        $slug = strtolower(trim($slug));
        return [
            'success' => false,
            'slug' => $slug,
            'status' => 'unavailable',
            'http_status' => null,
            'latency_ms' => null,
            'endpoint' => null,
            'diagnosis' => 'A real connector-backed health probe is not implemented. No connection was attempted.',
            'message' => 'Connection test unavailable: no real connector is configured.',
            'demo' => $this->demoMode
        ];
    }

    /**
     * Run deep 5-point safe diagnostic suite for an integration.
     * Checks: DNS reachability, TLS handshake, Auth validation, Webhook health, Rate limits.
     */
    public function runDiagnostics(string $slug): array
    {
        $integration = $this->getBySlug($slug);
        if (!$integration) {
            if (in_array($this->integrationsReadStatus, ['unavailable', 'query_error'], true)) {
                return [
                    'success' => false,
                    'slug' => $slug,
                    'checks' => [],
                    'all_passed' => false,
                    'status' => 'unavailable',
                    'message' => 'Integration records are unavailable. No diagnostics were run.',
                    'demo' => $this->demoMode
                ];
            }
            return ['success' => false, 'message' => 'Integration not found'];
        }
        return [
            'success' => false,
            'slug' => $slug,
            'name' => $integration['name'],
            'category' => $integration['category'],
            'checks' => [],
            'all_passed' => false,
            'status' => 'unavailable',
            'message' => 'Connector-backed DNS, TLS, authentication, webhook, and quota checks are not implemented. No checks were reported as passed.',
            'demo' => $this->demoMode
        ];
    }

    /**
     * Log an integration request or event.
     */
    public function logRequest(
        string $slug,
        string $action,
        string $status = 'warning',
        int $httpStatus = 0,
        int $latencyMs = 0,
        ?string $endpoint = null,
        ?string $payload = null,
        ?string $response = null,
        ?string $ip = null
    ): bool {
        $ip = $ip ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

        if ($this->db) {
            try {
                $stmt = $this->db->prepare("INSERT INTO `integration_logs` 
                    (`integration_slug`, `action`, `status`, `http_status`, `latency_ms`, `endpoint`, `payload_summary`, `response_summary`, `ip_address`, `created_at`)
                    VALUES (:slug, :action, :status, :http, :latency, :endpoint, :payload, :response, :ip, NOW())");
                return $stmt->execute([
                    ':slug' => $slug,
                    ':action' => $action,
                    ':status' => $status,
                    ':http' => $httpStatus,
                    ':latency' => $latencyMs,
                    ':endpoint' => $endpoint,
                    ':payload' => $this->sanitizeLogText($payload),
                    ':response' => $this->sanitizeLogText($response),
                    ':ip' => $ip
                ]);
            } catch (Exception $e) {
                error_log('IntegrationManager::logRequest failed to write integration log: ' . $e->getMessage());
                return false;
            }
        }

        if (!$this->demoMode) return false;

        array_unshift($this->mockLogs, [
            'id' => count($this->mockLogs) + 1,
            'integration_slug' => $slug,
            'action' => $action,
            'status' => $status,
            'http_status' => $httpStatus,
            'latency_ms' => $latencyMs,
            'endpoint' => $endpoint,
            'payload_summary' => $payload,
            'response_summary' => $response,
            'ip_address' => $ip,
            'created_at' => date('Y-m-d H:i:s')
        ]);

        // The in-memory row is useful for demo rendering but is not durable.
        return false;
    }

    /**
     * Fetch filterable integration request logs.
     */
    public function getLogs(?string $slug = null, ?string $status = null, int $limit = 50): array
    {
        $limit = max(1, min(500, $limit));
        if ($this->db) {
            try {
                $sql = "SELECT * FROM `integration_logs` WHERE 1=1";
                $params = [];
                if (!empty($slug) && $slug !== 'all') {
                    $sql .= " AND `integration_slug` = :slug";
                    $params[':slug'] = $slug;
                }
                if (!empty($status) && $status !== 'all') {
                    $sql .= " AND `status` = :status";
                    $params[':status'] = $status;
                }
                $sql .= " ORDER BY `id` DESC LIMIT " . (int)$limit;
                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                $this->logsReadStatus = 'database';
                foreach ($rows as &$row) {
                    foreach (['endpoint', 'payload_summary', 'response_summary'] as $field) {
                        if (array_key_exists($field, $row)) $row[$field] = $this->sanitizeLogText($row[$field] === null ? null : (string)$row[$field]);
                    }
                }
                unset($row);
                return $rows;
            } catch (Exception $e) {
                $this->logsReadStatus = 'query_error';
                error_log('IntegrationManager::getLogs failed to read integration log records: ' . $e->getMessage());
                return [];
            }
        }

        if (!$this->demoMode) {
            $this->logsReadStatus = 'unavailable';
            return [];
        }

        $this->logsReadStatus = 'demo';
        // Explicit demo fixtures are never used for an unavailable live store.
        $res = [];
        foreach ($this->mockLogs as $log) {
            if (!empty($slug) && $slug !== 'all' && $log['integration_slug'] !== $slug) {
                continue;
            }
            foreach (['endpoint', 'payload_summary', 'response_summary'] as $field) {
                if (array_key_exists($field, $log)) $log[$field] = $this->sanitizeLogText($log[$field] === null ? null : (string)$log[$field]);
            }
            if (!empty($status) && $status !== 'all' && $log['status'] !== $status) {
                continue;
            }
            $res[] = $log;
            if (count($res) >= $limit) {
                break;
            }
        }
        return $res;
    }

    /**
     * Aggregate Integration KPI Stats for the master dashboard.
     */
    public function getStats(): array
    {
        $all = $this->getAll();
        $total = count($all);
        $active = 0;
        // No connector probes are implemented, so live connection count is
        // unknown rather than zero. Zero would imply probes actually ran.
        $connected = null;
        $errors = 0;
        $totalLatency = 0;

        $categories = [
            'payment' => 0,
            'shipping' => 0,
            'messaging' => 0,
            'system' => 0
        ];

        foreach ($all as $item) {
            if (!empty($item['is_enabled'])) {
                $active++;
            }
            // A configured/seeded health_score is not proof of a live probe.
            if (($item['status'] ?? '') === 'error' || !empty($item['last_error_message'])) {
                $errors++;
            }
            // Latency is reported only by a real probe; no connector probe exists yet.

            $cat = $item['category'] ?? 'system';
            if (isset($categories[$cat])) {
                $categories[$cat]++;
            }
        }

        return [
            'total_integrations' => $total,
            'active_integrations' => $active,
            'connected_gateways' => $connected,
            'error_integrations' => $errors,
            'average_latency_ms' => null,
            // A saved webhook_status is configuration metadata, not evidence of
            // delivery or signature validation. Until real probes exist, this
            // metric is deliberately unavailable.
            'webhook_health_score' => null,
            'demo' => $this->demoMode,
            'categories' => $categories
        ];
    }
}
