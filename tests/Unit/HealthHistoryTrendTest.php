<?php

declare(strict_types=1);

namespace DTBrand\Tests\Unit;

use DTBrand\HealthHistoryTrend;
use PHPUnit\Framework\TestCase;

final class HealthHistoryTrendTest extends TestCase
{
    public function testTrendUsesChronologicalSamplesAndKeepsFailedChecksAsGaps(): void
    {
        $trend = HealthHistoryTrend::databaseLatency([
            ['checked_at' => '2026-12-19 12:00:00', 'pillars' => [['name' => 'database', 'latency' => 8.04]]],
            ['checked_at' => '2026-12-19 11:00:00', 'pillars' => [['name' => 'database', 'latency' => null]]],
            ['checked_at' => '2026-12-19 10:00:00', 'pillars' => [['name' => 'database', 'latency' => 16.0]]],
            ['checked_at' => '2026-12-19 09:00:00', 'pillars' => [['name' => 'database', 'latency' => 12.04]]],
        ]);

        $this->assertSame([12.0, 16.0, null, 8.0], array_column($trend['samples'], 'latency'));
        $this->assertSame(3, $trend['measured_count']);
        $this->assertSame(8.0, $trend['min_ms']);
        $this->assertSame(16.0, $trend['max_ms']);
        $this->assertSame('M5.00 16.00 L35.00 5.00 M95.00 27.00', $trend['path']);
        $this->assertCount(3, $trend['dots']);
    }

    public function testInvalidLatencyValuesAreNotPlottedOrInterpolated(): void
    {
        $trend = HealthHistoryTrend::databaseLatency([
            ['checked_at' => '<script>alert(1)</script>', 'pillars' => [['name' => 'database', 'latency' => -1]]],
            ['checked_at' => '2026-12-19 10:00:00', 'pillars' => [['name' => 'database', 'latency' => 'INF']]],
            ['checked_at' => '2026-12-19 09:00:00', 'pillars' => [['name' => 'database', 'latency' => 7.0]]],
        ]);

        $this->assertSame([7.0, null, null], array_column($trend['samples'], 'latency'));
        $this->assertSame(1, $trend['measured_count']);
        $this->assertSame('M5.00 16.00', $trend['path']);
        $this->assertCount(1, $trend['dots']);
        $this->assertSame('2026-12-19 09:00:00', $trend['dots'][0]['checked_at']);
        $this->assertSame('<script>alert(1)</script>', $trend['samples'][2]['checked_at']);
    }

    public function testEmptyHistoryReturnsNoFabricatedTrend(): void
    {
        $trend = HealthHistoryTrend::databaseLatency([]);

        $this->assertSame(0, $trend['measured_count']);
        $this->assertNull($trend['min_ms']);
        $this->assertNull($trend['max_ms']);
        $this->assertSame('', $trend['path']);
        $this->assertSame([], $trend['dots']);
    }
}
