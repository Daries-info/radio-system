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
use function Forenkern\day;
use function Forenkern\t;

final readonly class PlayTimes
{
    public function __construct(private DateTimeZone $zone, private int $now) {}

    /** The time of the day for today, else with the date. */
    public function of(int $time): string
    {
        $date = $this->date($time);
        $today = $this->date($this->now);

        return $date->format('Y-m-d') === $today->format('Y-m-d') ? $date->format(t('radio.time')) : datetime($time);
    }

    /** The time of the day alone, below a heading with the date. */
    public function clock(int $time): string
    {
        return $this->date($time)->format(t('radio.time'));
    }

    /** "Today, …", "Yesterday, …" or the date alone. */
    public function heading(int $time): string
    {
        $date = $this->date($time)->format('Y-m-d');
        $today = $this->date($this->now);

        return match ($date) {
            $today->format('Y-m-d') => t('radio.today', ['date' => day($time)]),
            $today->modify('-1 day')->format('Y-m-d') => t('radio.yesterday', ['date' => day($time)]),
            default => day($time),
        };
    }

    /**
     * @param list<Play> $plays
     * @return list<non-empty-list<Play>> the plays of one date each, in the given order
     */
    public function byDate(array $plays): array
    {
        $dates = [];
        foreach ($plays as $play) {
            $dates[$this->date($play->startedAt)->format('Y-m-d')][] = $play;
        }

        return array_values($dates);
    }

    private function date(int $time): DateTimeImmutable
    {
        return new DateTimeImmutable('@' . $time)->setTimezone($this->zone);
    }
}
