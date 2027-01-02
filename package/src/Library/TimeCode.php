<?php

/**
 * Positions in a title as people write them: m:ss,d
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

final class TimeCode
{
    /** Seconds of each unit of a sum, a month has 30 days. */
    public const array UNITS = ['mo' => 2592000, 'w' => 604800, 'd' => 86400, 'h' => 3600, 'm' => 60, 's' => 1];

    public static function format(int $milliseconds, bool $tenths = true): string
    {
        $tenth = intdiv($milliseconds + 50, 100);
        $seconds = $tenths ? intdiv($tenth, 10) : intdiv($milliseconds + 500, 1000);
        $text = \sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);

        return $tenths ? \sprintf('%s,%d', $text, $tenth % 10) : $text;
    }

    /**
     * A sum as it is written out: the largest unit and the one below it, if that is not zero.
     *
     * @return non-empty-array<string, int> number by unit of UNITS
     */
    public static function total(int $milliseconds): array
    {
        $seconds = intdiv($milliseconds + 500, 1000);
        $units = array_keys(self::UNITS);
        $first = array_find_key(self::UNITS, static fn(int $size): bool => $seconds >= $size) ?? 's';
        $parts = [$first => intdiv($seconds, self::UNITS[$first])];
        $next = $units[(int)array_search($first, $units, true) + 1] ?? null;
        if ($next !== null) {
            $rest = intdiv($seconds % self::UNITS[$first], self::UNITS[$next]);
            if ($rest > 0) {
                $parts[$next] = $rest;
            }
        }

        return $parts;
    }

    /** Milliseconds of "ss", "m:ss" or "h:mm:ss" with an optional fraction, null if it is none. */
    public static function parse(string $text): ?int
    {
        if (preg_match('/^(?:(?:(\d{1,2}):)?(\d{1,4}):)?(\d{1,5})(?:[.,](\d{1,3}))?\z/', trim($text), $parts) !== 1) {
            return null;
        }
        [, $hours, $minutes, $seconds] = $parts;
        if ($minutes !== '' && ((int)$seconds > 59 || $hours !== '' && (int)$minutes > 59)) {
            return null;
        }

        return (((int)$hours * 60 + (int)$minutes) * 60 + (int)$seconds) * 1000 + (int)str_pad($parts[4] ?? '', 3, '0');
    }
}
