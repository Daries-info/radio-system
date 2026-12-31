<?php

/**
 * When a title was played, in the time zone of the website.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Status;

use DateTimeImmutable;
use DateTimeZone;

use function Forenkern\datetime;
use function Forenkern\t;

final readonly class PlayTimes
{
    public function __construct(private DateTimeZone $zone, private int $now) {}

    /** The time of the day for today, else with the date. */
    public function of(int $time): string
    {
        $date = new DateTimeImmutable('@' . $time)->setTimezone($this->zone);
        $today = new DateTimeImmutable('@' . $this->now)->setTimezone($this->zone);

        return $date->format('Y-m-d') === $today->format('Y-m-d') ? $date->format(t('radio.time')) : datetime($time);
    }
}
