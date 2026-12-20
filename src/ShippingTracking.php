<?php

namespace DTBrand;

/**
 * Read saved order-status history for shipment tracking across legacy schemas.
 */
final class ShippingTracking
{
    /**
     * Resolve the order selected by the shipping dashboard's tracking link.
     * Invalid or array-shaped query values never become a different order ID.
     *
     * @param array<int, array<string, mixed>> $orders
     * @return array{requested: bool, order_id: ?int}
     */
    public static function resolveInitialOrderSelection(array $orders, mixed $rawOrderId, mixed $rawAwb): array
    {
        $requested = $rawOrderId !== null || $rawAwb !== null;
        $orderId = null;
        if (is_int($rawOrderId) || is_string($rawOrderId)) {
            $candidate = trim((string)$rawOrderId);
            if (preg_match('/^[0-9]{1,10}$/D', $candidate) === 1) {
                $parsed = (int)$candidate;
                if ($parsed > 0 && $parsed <= 2147483647) $orderId = $parsed;
            }
        }

        if ($orderId !== null) {
            foreach ($orders as $order) {
                if (filter_var($order['id'] ?? null, FILTER_VALIDATE_INT) === $orderId) {
                    return ['requested' => true, 'order_id' => $orderId];
                }
            }
        }

        $awb = is_string($rawAwb) ? trim($rawAwb) : '';
        if (strlen($awb) > 100 || preg_match('/[\x00-\x1F\x7F]/', $awb) === 1) $awb = '';
        if ($awb !== '') {
            $needle = strtolower($awb);
            foreach ($orders as $order) {
                $tracking = strtolower(trim((string)($order['tracking_number'] ?? $order['awb_number'] ?? '')));
                $number = strtolower(trim((string)($order['order_number'] ?? '')));
                if ($tracking === $needle || $number === $needle) {
                    $matchedId = filter_var($order['id'] ?? null, FILTER_VALIDATE_INT);
                    if (is_int($matchedId) && $matchedId > 0 && $matchedId <= 2147483647) {
                        return ['requested' => true, 'order_id' => $matchedId];
                    }
                }
            }
        }

        return ['requested' => $requested, 'order_id' => null];
    }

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
