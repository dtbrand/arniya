<?php

declare(strict_types=1);

namespace DTBrand;

/** Build a safe, gap-aware SVG path from persisted database latency samples. */
final class HealthHistoryTrend
{
    /**
     * @param array<int, array<string, mixed>> $history Newest snapshot first.
     * @return array{
     *     samples: array<int, array{checked_at:string, latency:?float}>,
     *     measured_count: int,
     *     min_ms: ?float,
     *     max_ms: ?float,
     *     path: string,
     *     dots: array<int, array{x:float, y:float, checked_at:string, latency:float}>
     * }
     */
    public static function databaseLatency(array $history): array
    {
        $samples = [];
        foreach (array_reverse(array_values($history)) as $row) {
            if (!is_array($row)) {
                $samples[] = ['checked_at' => '', 'latency' => null];
                continue;
            }

            $latency = null;
            foreach (($row['pillars'] ?? []) as $pillar) {
                if (!is_array($pillar) || strtolower((string)($pillar['name'] ?? '')) !== 'database') {
                    continue;
                }
                $candidate = $pillar['latency'] ?? null;
                if (is_numeric($candidate) && is_finite((float)$candidate) && (float)$candidate >= 0) {
                    $latency = round((float)$candidate, 1);
                }
                break;
            }

            $samples[] = [
                'checked_at' => (string)($row['checked_at'] ?? ''),
                'latency' => $latency,
            ];
        }

        $values = array_values(array_filter(
            array_column($samples, 'latency'),
            static fn (?float $value): bool => $value !== null
        ));
        $min = $values === [] ? null : min($values);
        $max = $values === [] ? null : max($values);
        $range = ($min !== null && $max !== null) ? $max - $min : 0.0;
        $sampleCount = count($samples);
        $path = '';
        $dots = [];
        $inSegment = false;

        foreach ($samples as $index => $sample) {
            $latency = $sample['latency'];
            if ($latency === null || $min === null) {
                $inSegment = false;
                continue;
            }

            $x = $sampleCount > 1 ? 5.0 + ($index * (90.0 / ($sampleCount - 1))) : 50.0;
            $y = $range > 0 ? 27.0 - ((($latency - $min) / $range) * 22.0) : 16.0;
            $coordinate = number_format($x, 2, '.', '') . ' ' . number_format($y, 2, '.', '');
            $path .= ($inSegment ? ' L' : ($path !== '' ? ' M' : 'M')) . $coordinate;
            $inSegment = true;
            $dots[] = [
                'x' => $x,
                'y' => $y,
                'checked_at' => $sample['checked_at'],
                'latency' => $latency,
            ];
        }

        return [
            'samples' => $samples,
            'measured_count' => count($values),
            'min_ms' => $min,
            'max_ms' => $max,
            'path' => $path,
            'dots' => $dots,
        ];
    }
}
