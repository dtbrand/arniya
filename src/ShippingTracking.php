<?php

namespace DTBrand;

/**
 * Read saved order-status history for shipment tracking across legacy schemas.
 */
final class ShippingTracking
{
    /**
     * @return array{available: bool, events: array<int, array{status: string, timestamp: ?string}>}
     */
    public static function readStatusEvents(\PDO $pdo, int $orderId): array
    {
        if ($orderId < 1) {
            return ['available' => false, 'events' => []];
        }

        try {
            // Older supported installations name the destination to_status;
            // newer schemas use new_status. SELECT * avoids dynamic identifiers.
            $stmt = $pdo->prepare('SELECT * FROM order_status_history WHERE order_id = ? ORDER BY id ASC');
            $stmt->execute([$orderId]);
            $events = [];
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $status = trim((string)($row['new_status'] ?? $row['to_status'] ?? ''));
                if ($status === '') {
                    continue;
                }
                $timestamp = $row['created_at'] ?? null;
                $events[] = [
                    'status' => $status,
                    'timestamp' => is_scalar($timestamp) && (string)$timestamp !== '' ? (string)$timestamp : null,
                ];
            }

            return ['available' => true, 'events' => $events];
        } catch (\Throwable $e) {
            // Legacy installations may not have the optional history table.
            return ['available' => false, 'events' => []];
        }
    }
}
