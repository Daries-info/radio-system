<?php

/**
 * The rotation plan of a title: puts a time with a level over it.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use DateTimeImmutable;
use DateTimeZone;
use Daries\Radio\Tonveil\RotationLevel;
use Daries\Radio\Tonveil\RotationRange;
use Daries\Radio\Tonveil\RotationSegment;

final readonly class RotationPlan
{
    /** Limits of Tonveil. */
    private const int MAX_DAYS = 3660;

    private const int MAX_SEGMENTS = 200;

    /** @param list<RotationRange> $ranges days which are not low, from today on in their order */
    public function __construct(private array $ranges) {}

    /**
     * The segments from $from on which give the days up to $to the level and leave the later ones
     * as they are. Earlier days are not part of them: Tonveil keeps those.
     *
     * @param string $from Y-m-d
     * @param string $to Y-m-d
     * @return list<RotationSegment>|null null if the plan gets too large
     */
    public function segments(string $from, string $to, RotationLevel $level): ?array
    {
        $ranges = [new RotationRange($from, $to, $level)];
        $after = self::add($to, 1);
        foreach ($this->ranges as $range) {
            if ($range->to > $to) {
                $ranges[] = new RotationRange(max($range->from, $after), $range->to, $range->level);
            }
        }

        /** @var list<array{int, RotationLevel}> $runs days and level, without two of one level in a row */
        $runs = [];
        $append = static function (int $days, RotationLevel $level) use (&$runs): void {
            $last = array_key_last($runs);
            if ($last !== null && $runs[$last][1] === $level) {
                $runs[$last][0] += $days;
            } elseif ($days > 0) {
                $runs[] = [$days, $level];
            }
        };
        $day = $from;
        foreach ($ranges as $range) {
            $append(self::days($day, $range->from), RotationLevel::Low);
            $append(self::days($range->from, $range->to) + 1, $range->level);
            $day = self::add($range->to, 1);
        }
        // Low at the end needs no entry.
        if ($runs !== [] && $runs[array_key_last($runs)][1] === RotationLevel::Low) {
            array_pop($runs);
        }

        $segments = [];
        foreach ($runs as [$days, $of]) {
            for (; $days > 0; $days -= self::MAX_DAYS) {
                $segments[] = new RotationSegment(min($days, self::MAX_DAYS), $of);
            }
        }

        return count($segments) > self::MAX_SEGMENTS ? null : $segments;
    }

    /** The day a number of days later. */
    public static function add(string $day, int $days): string
    {
        return self::date($day)->modify(\sprintf('%+d days', $days))->format('Y-m-d');
    }

    public static function date(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day, new DateTimeZone('UTC'));
    }

    private static function days(string $from, string $to): int
    {
        return intdiv(self::date($to)->getTimestamp() - self::date($from)->getTimestamp(), 86400);
    }
}
