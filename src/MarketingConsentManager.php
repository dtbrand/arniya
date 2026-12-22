<?php
/**
 * Customer-controlled promotional WhatsApp consent.
 * A missing event means unknown and never grants marketing permission.
 */

declare(strict_types=1);

namespace DTBrand;

use PDO;
use Throwable;

final class MarketingConsentManager
{
    private const TABLE = 'customer_whatsapp_marketing_consent_events';

    public function __construct(private ?PDO $pdo)
    {
    }

    /** @return array{success:bool, consent_state:string, recorded_at:?string, error?:string} */
    public function getWhatsAppMarketingConsent(int $customerId): array
    {
        if ($customerId <= 0 || $this->pdo === null) {
            return ['success' => false, 'consent_state' => 'unknown', 'recorded_at' => null, 'error' => 'storage_unavailable'];
        }

        try {
            $stmt = $this->pdo->prepare(
                'SELECT consent_state, recorded_at FROM `' . self::TABLE . '` WHERE customer_id = :customer_id ORDER BY id DESC LIMIT 1'
            );
            $stmt->execute([':customer_id' => $customerId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!is_array($row)) {
                return ['success' => true, 'consent_state' => 'unknown', 'recorded_at' => null];
            }
            $state = (string)($row['consent_state'] ?? '');
            if (!in_array($state, ['opted_in', 'opted_out'], true)) {
                return ['success' => false, 'consent_state' => 'unknown', 'recorded_at' => null, 'error' => 'invalid_consent_record'];
            }
            return ['success' => true, 'consent_state' => $state, 'recorded_at' => (string)($row['recorded_at'] ?? '') ?: null];
        } catch (Throwable $e) {
            error_log('MarketingConsentManager could not read WhatsApp marketing consent: ' . $e->getMessage());
            return ['success' => false, 'consent_state' => 'unknown', 'recorded_at' => null, 'error' => 'storage_unavailable'];
        }
    }

    /**
     * Record an explicit customer decision. Repeating the current state is idempotent.
     * @return array{success:bool, consent_state:string, recorded_at:?string, changed?:bool, error?:string}
     */
    public function setWhatsAppMarketingConsent(int $customerId, string $state): array
    {
        if ($customerId <= 0 || !in_array($state, ['opted_in', 'opted_out'], true)) {
            return ['success' => false, 'consent_state' => 'unknown', 'recorded_at' => null, 'error' => 'invalid_request'];
        }
        if ($this->pdo === null) {
            return ['success' => false, 'consent_state' => 'unknown', 'recorded_at' => null, 'error' => 'storage_unavailable'];
        }

        $ownsTransaction = !$this->pdo->inTransaction();
        try {
            if ($ownsTransaction) $this->pdo->beginTransaction();

            $customerSql = 'SELECT id FROM customers WHERE id = :customer_id AND status = :status LIMIT 1';
            if ((string)$this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') $customerSql .= ' FOR UPDATE';
            $customer = $this->pdo->prepare($customerSql);
            $customer->execute([':customer_id' => $customerId, ':status' => 'active']);
            if ($customer->fetchColumn() === false) {
                if ($ownsTransaction) $this->pdo->rollBack();
                return ['success' => false, 'consent_state' => 'unknown', 'recorded_at' => null, 'error' => 'active_customer_required'];
            }

            $latest = $this->pdo->prepare(
                'SELECT consent_state, recorded_at FROM `' . self::TABLE . '` WHERE customer_id = :customer_id ORDER BY id DESC LIMIT 1'
            );
            $latest->execute([':customer_id' => $customerId]);
            $current = $latest->fetch(PDO::FETCH_ASSOC);
            if (is_array($current) && (string)($current['consent_state'] ?? '') === $state) {
                if ($ownsTransaction) $this->pdo->commit();
                return [
                    'success' => true,
                    'consent_state' => $state,
                    'recorded_at' => (string)($current['recorded_at'] ?? '') ?: null,
                    'changed' => false
                ];
            }

            $insert = $this->pdo->prepare(
                'INSERT INTO `' . self::TABLE . '` (customer_id, consent_state, source) VALUES (:customer_id, :consent_state, :source)'
            );
            $insert->execute([
                ':customer_id' => $customerId,
                ':consent_state' => $state,
                ':source' => 'account_settings'
            ]);
            $eventId = (int)$this->pdo->lastInsertId();
            $verify = $this->pdo->prepare(
                'SELECT consent_state, recorded_at FROM `' . self::TABLE . '` WHERE id = :id AND customer_id = :customer_id LIMIT 1'
            );
            $verify->execute([':id' => $eventId, ':customer_id' => $customerId]);
            $saved = $verify->fetch(PDO::FETCH_ASSOC);
            if (!is_array($saved) || (string)($saved['consent_state'] ?? '') !== $state) {
                throw new \RuntimeException('Consent decision could not be confirmed after insertion.');
            }

            if ($ownsTransaction) $this->pdo->commit();
            return [
                'success' => true,
                'consent_state' => $state,
                'recorded_at' => (string)($saved['recorded_at'] ?? '') ?: null,
                'changed' => true
            ];
        } catch (Throwable $e) {
            if ($ownsTransaction && $this->pdo->inTransaction()) $this->pdo->rollBack();
            error_log('MarketingConsentManager could not save WhatsApp marketing consent: ' . $e->getMessage());
            return ['success' => false, 'consent_state' => 'unknown', 'recorded_at' => null, 'error' => 'storage_unavailable'];
        }
    }
}
