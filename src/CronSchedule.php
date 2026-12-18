<?php
declare(strict_types=1);

namespace DTBrand;

/** Small, dependency-free matcher for standard five-field cron expressions. */
final class CronSchedule
{
    private const FIELD_RANGES = [[0, 59], [0, 23], [1, 31], [1, 12], [0, 7]];

    public static function isValid(string $expression): bool
    {
        $fields = preg_split('/\s+/', trim($expression)) ?: [];
        if (count($fields) !== 5) return false;
        foreach ($fields as $index => $field) {
            if (self::matchingValues($field, ...self::FIELD_RANGES[$index]) === null) return false;
        }
        return true;
    }

    public static function isDue(string $expression, \DateTimeInterface $time): bool
    {
        $fields = preg_split('/\s+/', trim($expression)) ?: [];
        if (count($fields) !== 5) return false;
        $values = [(int)$time->format('i'), (int)$time->format('G'), (int)$time->format('j'), (int)$time->format('n'), (int)$time->format('w')];
        $matches = [];
        foreach ($fields as $index => $field) {
            $allowed = self::matchingValues($field, ...self::FIELD_RANGES[$index]);
            if ($allowed === null) return false;
            $value = $values[$index];
            $matches[$index] = in_array($value, $allowed, true) || ($index === 4 && $value === 0 && in_array(7, $allowed, true));
        }

        $dayOfMonthWildcard = $fields[2] === '*';
        $dayOfWeekWildcard = $fields[4] === '*';
        $dayMatches = ($dayOfMonthWildcard || $dayOfWeekWildcard)
            ? ($matches[2] && $matches[4])
            : ($matches[2] || $matches[4]);

        return $matches[0] && $matches[1] && $matches[3] && $dayMatches;
    }

    /** Return the next matching minute after $from, or null if none occurs within one year. */
    public static function nextRunAt(string $expression, \DateTimeInterface $from): ?string
    {
        $fields = preg_split('/\s+/', trim($expression)) ?: [];
        if (count($fields) !== 5) return null;
        $sets = [];
        foreach ($fields as $index => $field) {
            $sets[$index] = self::matchingValues($field, ...self::FIELD_RANGES[$index]);
            if ($sets[$index] === null) return null;
            sort($sets[$index]);
        }

        $timezone = $from->getTimezone();
        $fromTimestamp = $from->getTimestamp();
        $start = (new \DateTimeImmutable('@' . $fromTimestamp))->setTimezone($timezone)->modify('+1 minute');
        $start = $start->setTime((int)$start->format('G'), (int)$start->format('i'), 0);
        $day = $start->setTime(0, 0, 0);
        $endDate = $day->modify('+366 days');

        while ($day <= $endDate) {
            $month = (int)$day->format('n');
            $dom = (int)$day->format('j');
            $dow = (int)$day->format('w');
            $monthMatches = in_array($month, $sets[3], true);
            $domMatches = in_array($dom, $sets[2], true);
            $dowMatches = in_array($dow, $sets[4], true) || ($dow === 0 && in_array(7, $sets[4], true));
            $domWildcard = $fields[2] === '*';
            $dowWildcard = $fields[4] === '*';
            $dayMatches = ($domWildcard || $dowWildcard)
                ? ($domMatches && $dowMatches)
                : ($domMatches || $dowMatches);

            if ($monthMatches && $dayMatches) {
                foreach ($sets[1] as $hour) {
                    foreach ($sets[0] as $minute) {
                        $candidate = $day->setTime($hour, $minute, 0);
                        if ($candidate >= $start) return $candidate->format('Y-m-d H:i:s');
                    }
                }
            }
            $day = $day->modify('+1 day');
        }
        return null;
    }

    /** @return list<int>|null */
    private static function matchingValues(string $field, int $min, int $max): ?array
    {
        if ($field === '') return null;
        $values = [];
        foreach (explode(',', $field) as $part) {
            if ($part === '') return null;
            $segments = explode('/', $part);
            if (count($segments) > 2) return null;
            $step = isset($segments[1]) ? filter_var($segments[1], FILTER_VALIDATE_INT) : 1;
            if ($step === false || $step < 1) return null;
            $base = $segments[0];

            if ($base === '*') {
                $start = $min;
                $end = $max;
            } elseif (preg_match('/^(\d+)-(\d+)$/', $base, $m) === 1) {
                $start = (int)$m[1];
                $end = (int)$m[2];
            } elseif (preg_match('/^\d+$/', $base) === 1) {
                $start = (int)$base;
                $end = isset($segments[1]) ? $max : $start;
            } else {
                return null;
            }
            if ($start < $min || $start > $max || $end < $min || $end > $max || $start > $end) return null;
            for ($value = $start; $value <= $end; $value += $step) {
                $values[$value] = true;
            }
        }
        return array_map('intval', array_keys($values));
    }
}
