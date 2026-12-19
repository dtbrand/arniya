<?php

namespace DTBrand;

/** Convert supported carrier status strings into order fulfillment states. */
final class CarrierStatusMapper
{
    public static function delhivery(string $status): ?string
    {
        $status = strtolower(trim($status));
        if (strpos($status, 'rto') !== false || strpos($status, 'return') !== false) return 'returned';
        if (strpos($status, 'delivered') !== false) return 'delivered';
        if (strpos($status, 'out for delivery') !== false || strpos($status, 'out_for_delivery') !== false) return 'out_for_delivery';
        if (strpos($status, 'in transit') !== false || strpos($status, 'dispatched') !== false || strpos($status, 'shipped') !== false) return 'dispatched';
        if (strpos($status, 'cancel') !== false) return 'cancelled';
        return null;
    }

    public static function blueDart(string $status): ?string
    {
        $status = strtolower(trim($status));
        if (strpos($status, 'return') !== false || strpos($status, 'rto') !== false) return 'returned';
        if (strpos($status, 'delivered') !== false || $status === 'dl') return 'delivered';
        if (strpos($status, 'out for delivery') !== false || strpos($status, 'out_for_delivery') !== false || $status === 'oo') return 'out_for_delivery';
        if (strpos($status, 'transit') !== false || strpos($status, 'dispatched') !== false || strpos($status, 'shipped') !== false || $status === 'it') return 'dispatched';
        return null;
    }

    public static function tci(string $status): ?string
    {
        $status = strtolower(trim($status));
        if (strpos($status, 'return') !== false || strpos($status, 'rto') !== false) return 'returned';
        if (strpos($status, 'delivered') !== false) return 'delivered';
        if (strpos($status, 'out for delivery') !== false || strpos($status, 'out_for_delivery') !== false) return 'out_for_delivery';
        if (strpos($status, 'transit') !== false || strpos($status, 'dispatched') !== false || strpos($status, 'booked') !== false) return 'dispatched';
        return null;
    }
}
