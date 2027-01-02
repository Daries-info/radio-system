<?php

/**
 * Tests of putting a time over a rotation plan.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Library\RotationPlan;
use Daries\Radio\Tonveil\RotationLevel;
use Daries\Radio\Tonveil\RotationRange;
use PHPUnit\Framework\TestCase;

final class RotationPlanTest extends TestCase
{
    public function testATimeWithoutAPlanIsOneSegment(): void
    {
        self::assertSame([[5, 'high']], $this->segments([], '2027-03-01', '2027-03-05', RotationLevel::High));
        self::assertSame([[1, 'medium']], $this->segments([], '2027-03-01', '2027-03-01', RotationLevel::Medium));
    }

    public function testLaterDaysStayAsTheyAre(): void
    {
        $plan = [['2027-03-01', '2027-03-31', RotationLevel::Medium], ['2027-04-10', '2027-04-19', RotationLevel::High]];

        // In the middle of a range: its end stays.
        self::assertSame(
            [[5, 'high'], [22, 'medium'], [9, 'low'], [10, 'high']],
            $this->segments($plan, '2027-03-05', '2027-03-09', RotationLevel::High),
        );
        // Over the end of one into the next, which has the same level.
        self::assertSame([[26, 'high']], $this->segments($plan, '2027-03-25', '2027-04-15', RotationLevel::High));
        // Before everything.
        self::assertSame(
            [[2, 'high'], [1, 'low'], [31, 'medium'], [9, 'low'], [10, 'high']],
            $this->segments($plan, '2027-02-26', '2027-02-27', RotationLevel::High),
        );
    }

    public function testLowTakesDaysOut(): void
    {
        $plan = [['2027-03-01', '2027-03-10', RotationLevel::High]];

        self::assertSame([], $this->segments($plan, '2027-03-01', '2027-03-10', RotationLevel::Low));
        self::assertSame([[3, 'low'], [4, 'high']], $this->segments($plan, '2027-03-04', '2027-03-06', RotationLevel::Low));
    }

    public function testLongGapsAreSplitAndTooManySegmentsRefused(): void
    {
        self::assertSame(
            [[1, 'high'], [3660, 'low'], [339, 'low'], [1, 'high']],
            $this->segments([['2038-02-11', '2038-02-11', RotationLevel::High]], '2027-03-01', '2027-03-01', RotationLevel::High),
        );

        $many = [];
        for ($i = 0; $i < 101; $i++) {
            $day = RotationPlan::add('2028-01-01', $i * 2);
            $many[] = [$day, $day, RotationLevel::High];
        }
        self::assertNull($this->plan($many)->segments('2027-03-01', '2027-03-01', RotationLevel::High));
    }

    /**
     * @param list<array{string, string, RotationLevel}> $ranges
     * @return list<array{int, string}>
     */
    private function segments(array $ranges, string $from, string $to, RotationLevel $level): array
    {
        $segments = $this->plan($ranges)->segments($from, $to, $level) ?? self::fail('Too large');

        return array_map(static fn($segment): array => [$segment->days, $segment->level->value], $segments);
    }

    /** @param list<array{string, string, RotationLevel}> $ranges */
    private function plan(array $ranges): RotationPlan
    {
        return new RotationPlan(array_map(static fn(array $range): RotationRange => new RotationRange(...$range), $ranges));
    }
}
