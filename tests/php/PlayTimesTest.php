<?php

/**
 * Tests of the dates of the played titles.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Status\Play;
use Daries\Radio\Status\PlayTimes;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class PlayTimesTest extends TestCase
{
    /** Midnight is the one of the website, not the one of UTC. */
    public function testGroupsByTheDateOfTheWebsite(): void
    {
        $times = new PlayTimes(new DateTimeZone('Europe/Berlin'), 0);
        $plays = [];
        foreach (['2027-01-02 00:10', '2027-01-01 23:50', '2027-01-01 00:00'] as $number => $time) {
            $plays[] = new Play($number, '', $time, new DateTimeImmutable($time, new DateTimeZone('Europe/Berlin'))->getTimestamp());
        }

        self::assertSame(
            [['2027-01-02 00:10'], ['2027-01-01 23:50', '2027-01-01 00:00']],
            array_map(static fn(array $list): array => array_column($list, 'title'), $times->byDate($plays)),
        );
    }
}
