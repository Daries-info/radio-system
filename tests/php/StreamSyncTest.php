<?php

/**
 * Tests of the stations of streams, against SQLite in memory and the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Source\SourceType;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\StreamSync;
use Daries\Radio\Station\Stations;
use Daries\Radio\Tonveil\Stream;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('curl')]
final class StreamSyncTest extends TonveilTestCase
{
    public function testAStreamBecomesAnInactiveStation(): void
    {
        $station = $this->adopted();

        self::assertSame(SourceType::Tonveil, $station->source);
        self::assertFalse($station->active);
        self::assertSame(['Studio', 'Studio'], [$station->title, $station->streamName]);
        self::assertSame('https://127.0.0.1:8001/stream', $station->urlNormal);
        self::assertSame($station->id, $this->stations->ofStream($this->server->id, self::STREAM)?->id);
        self::assertSame([$station->id], array_column($this->stations->ofServer($this->server->id), 'id'));
    }

    public function testChangesOfTheStreamReachTheStation(): void
    {
        $station = $this->adopted();
        $this->db->query('UPDATE {radio_stations} SET updated_at = 1');
        $sync = $this->sync();

        $sync->server($this->server);
        self::assertSame(1, $this->reload($station)->updatedAt);

        $this->fake->set(['streams' => [self::STREAM => $this->stream(['name' => 'Night', 'listener_port' => 8100])]]);
        $sync->server($this->server);
        $station = $this->reload($station);
        self::assertSame(['Night', 'https://127.0.0.1:8100/stream', 'Studio'], [$station->streamName, $station->urlNormal, $station->title]);
    }

    public function testANewPortWaitsForTheRestart(): void
    {
        $station = $this->adopted();

        $this->sync()->apply($station, $this->server, Stream::fromAnswer($this->stream(['listener_port' => 8100, 'restart_required' => true])));

        self::assertSame('https://127.0.0.1:8001/stream', $this->reload($station)->urlNormal);
    }

    public function testADetachedStationKeepsItsTitles(): void
    {
        $station = $this->adopted();
        $this->db->insert('radio_songs', ['artist' => 'Band', 'title' => 'Song', 'hash' => 'x', 'created_at' => 1, 'last_seen_at' => 1]);
        $this->db->insert('radio_plays', ['station_id' => $station->id, 'song_id' => 1, 'started_at' => 1, 'remote_id' => 5]);
        $this->db->insert('radio_status', ['station_id' => $station->id]);

        $this->stations->detach($station);

        $station = $this->reload($station);
        self::assertSame([SourceType::Url, false, '', null], [$station->source, $station->active, $station->urlNormal, $station->streamId]);
        self::assertSame(1, $this->db->count('SELECT COUNT(*) FROM {radio_plays} WHERE remote_id IS NULL'));
        self::assertSame(0, $this->db->count('SELECT COUNT(*) FROM {radio_status}'));
    }

    public function testTheMigrationsCanBeUndone(): void
    {
        foreach (array_reverse($this->migrations()) as $migration) {
            $migration->down($this->schema(), $this->db);
        }

        self::assertSame([], $this->db->column("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'fk_radio%'"));
    }

    private function reload(Station $station): Station
    {
        return $this->stations->find($station->id) ?? self::fail('Gone');
    }

    private function adopted(): Station
    {
        $id = $this->sync()->adopt($this->server, Stream::fromAnswer($this->stream()));

        return $this->stations->find($id) ?? self::fail('Not stored');
    }

    private function sync(): StreamSync
    {
        return new StreamSync($this->stations, $this->servers, $this->clients());
    }
}
