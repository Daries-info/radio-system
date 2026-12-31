<?php

/**
 * What visitors are told about a station.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Status;

use Closure;
use Daries\Radio\Station\Station;

/** The one place which picks the values: never a next title or an address of the server. */
final class NowPayload
{
    /** @return array{online: bool|null, artist: string, title: string, listeners?: int|null} */
    public static function now(Station $station, Status $status): array
    {
        $data = ['online' => $status->online, 'artist' => $status->artist, 'title' => $status->title];
        if ($station->showListeners) {
            $data['listeners'] = $status->listeners;
        }

        return $data;
    }

    /**
     * now() plus the DJ and the earlier titles, which a station may keep to itself.
     *
     * @param list<Play> $plays
     * @param Closure(int): string $time
     * @param array{name: string, url: string, avatar: string}|null $dj
     * @return array{online: bool|null, artist: string, title: string, listeners?: int|null, dj?: array{name: string, url: string, avatar: string}, plays?: list<array{time: string, song: string}>}
     */
    public static function recent(Station $station, Status $status, array $plays, Closure $time, ?array $dj = null): array
    {
        $data = self::now($station, $status);
        if ($dj !== null) {
            $data['dj'] = $dj;
        }
        if ($station->hasHistory()) {
            $data['plays'] = self::plays($plays, $time);
        }

        return $data;
    }

    /**
     * @param list<Play> $plays
     * @param Closure(int): string $time
     * @return list<array{time: string, song: string}>
     */
    public static function plays(array $plays, Closure $time): array
    {
        return array_map(static fn(Play $play): array => ['time' => $time($play->startedAt), 'song' => $play->song()], $plays);
    }
}
