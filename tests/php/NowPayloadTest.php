<?php

/**
 * Tests of what visitors are told about a station.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Station\Station;
use Daries\Radio\Status\NowPayload;
use Daries\Radio\Status\Play;
use Daries\Radio\Status\Status;
use PHPUnit\Framework\TestCase;

final class NowPayloadTest extends TestCase
{
    /** The exact keys: nothing like a next title may slip in. */
    public function testTellsNothingElse(): void
    {
        $status = new Status(true, 'Artist', 'Title', 7, songId: 3);

        self::assertSame(['online' => true, 'artist' => 'Artist', 'title' => 'Title'], NowPayload::now(Station::fromRow([]), $status));
        self::assertSame(
            ['online' => true, 'artist' => 'Artist', 'title' => 'Title', 'listeners' => 7],
            NowPayload::now(Station::fromRow(['show_listeners' => 1]), $status),
        );
        $plays = [new Play(2, 'Artist', 'Before', 100)];
        $time = static fn(int $time): string => \sprintf('@%d', $time);
        $now = ['online' => true, 'artist' => 'Artist', 'title' => 'Title'];
        self::assertSame(
            $now + ['plays' => [['time' => '@100', 'song' => 'Artist - Before']]],
            NowPayload::recent(Station::fromRow(['source' => 'icecast']), $status, $plays, $time),
        );
        self::assertSame($now, NowPayload::recent(Station::fromRow(['source' => 'icecast', 'show_history' => 0]), $status, $plays, $time));
    }
}
