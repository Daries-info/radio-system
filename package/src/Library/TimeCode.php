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
    public static function format(int $milliseconds, bool $tenths = true): string
    {
        $tenth = intdiv($milliseconds + 50, 100);
        $seconds = $tenths ? intdiv($tenth, 10) : intdiv($milliseconds + 500, 1000);
        $text = \sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);

        return $tenths ? \sprintf('%s,%d', $text, $tenth % 10) : $text;
    }

    /**
     * A sum in the units which are written out: hours and minutes from one hour on.
     *
     * @return array{'hours'|'minutes'|'seconds', array<string, int>}
     */
    public static function total(int $milliseconds): array
    {
        $seconds = intdiv($milliseconds + 500, 1000);

        return match (true) {
            $seconds >= 3600 => ['hours', ['h' => intdiv($seconds, 3600), 'm' => intdiv($seconds, 60) % 60]],
            $seconds >= 60 => ['minutes', ['m' => intdiv($seconds, 60), 's' => $seconds % 60]],
            default => ['seconds', ['s' => $seconds]],
        };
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
