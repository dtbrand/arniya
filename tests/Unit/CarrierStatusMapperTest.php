<?php

declare(strict_types=1);

namespace DTBrand\Tests;

use DTBrand\CarrierStatusMapper;
use PHPUnit\Framework\TestCase;

final class CarrierStatusMapperTest extends TestCase
{
    public function testReturnToSenderPhrasesTakePrecedenceOverDeliveredAndTransit(): void
    {
        foreach (['RTO Delivered', 'Return Delivered', 'RTO In Transit'] as $status) {
            self::assertSame('returned', CarrierStatusMapper::delhivery($status), 'Delhivery: ' . $status);
            self::assertSame('returned', CarrierStatusMapper::blueDart($status), 'BlueDart: ' . $status);
            self::assertSame('returned', CarrierStatusMapper::tci($status), 'TCI: ' . $status);
        }
    }

    public function testOrdinaryDeliveredAndCarrierCodesRetainTheirExistingMapping(): void
    {
        self::assertSame('delivered', CarrierStatusMapper::delhivery('Delivered'));
        self::assertSame('delivered', CarrierStatusMapper::blueDart('Delivered'));
        self::assertSame('delivered', CarrierStatusMapper::blueDart('DL'));
        self::assertSame('delivered', CarrierStatusMapper::tci('Delivered'));
        self::assertSame('out_for_delivery', CarrierStatusMapper::blueDart('OO'));
        self::assertSame('dispatched', CarrierStatusMapper::blueDart('IT'));
        self::assertNull(CarrierStatusMapper::tci('Manifest Created'));
    }
}
