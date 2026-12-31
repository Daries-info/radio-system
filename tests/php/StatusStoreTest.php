<?php

/**
 * Tests of the stored status, against SQLite in memory.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Source\NowPlaying;
use Daries\Radio\Source\SourceError;
use Daries\Radio\Source\StatusFetcher;
use Daries\Radio\Source\StatusHttp;
use Daries\Radio\Station\Stations;
use Daries\Radio\Status\History;
use Daries\Radio\Status\Play;
use Daries\Radio\Status\StatusRefresher;
use Daries\Radio\Status\StatusStore;
use Forenkern\Database\Connection;
use Forenkern\Database\Migration;
use Forenkern\Database\Schema;
use PDO;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('pdo_sqlite')]
final class StatusStoreTest extends TestCase
{
    private const int NOW = 1_800_000_000;

    private Connection $db;
    private Stations $stations;
    private StatusStore $store;
    private int $station;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
        $pdo->exec('PRAGMA foreign_keys = ON');
        $this->db = new Connection($pdo, 'fk_');
        foreach ($this->migrations() as $migration) {
            $migration->up(new Schema($this->db), $this->db);
        }
        $this->stations = new Stations($this->db);
        $this->store = new StatusStore($this->db);
        $this->station = $this->add('https://radio.example.org/live');
    }

    public function testOnlyOneRequestPerInterval(): void
    {
        self::assertNotNull($this->store->reserve($this->station, self::NOW));
        self::assertNull($this->store->reserve($this->station, self::NOW + 9));
        self::assertNotNull($this->store->reserve($this->station, self::NOW + 10));
    }

    public function testALateResultIsDropped(): void
    {
        $old = (string)$this->store->reserve($this->station, self::NOW);
        $new = (string)$this->store->reserve($this->station, self::NOW + 10);

        $this->store->succeeded($this->station, $old, new NowPlaying(true, 'Old', 'Song'), self::NOW + 11);
        self::assertNull($this->store->read($this->station, self::NOW + 11)->online);

        $this->store->succeeded($this->station, $new, new NowPlaying(true, 'New', 'Song', 3), self::NOW + 11);
        $status = $this->store->read($this->station, self::NOW + 11);
        self::assertSame([true, 'New - Song', 3], [$status->online, $status->song(), $status->listeners]);
    }

    public function testTheDjIsForgottenWithTheNextStatus(): void
    {
        $this->store->succeeded($this->station, (string)$this->store->reserve($this->station, self::NOW), new NowPlaying(true, djId: 'id', djName: 'Mia'), self::NOW);
        self::assertSame(['id', 'Mia'], [$this->store->read($this->station, self::NOW)->djId, $this->store->read($this->station, self::NOW)->djName]);
        // An old status shows no DJ.
        self::assertSame('', $this->store->read($this->station, self::NOW + 600)->djId);

        $this->store->succeeded($this->station, (string)$this->store->reserve($this->station, self::NOW + 20), new NowPlaying(true), self::NOW + 20);
        self::assertSame('', $this->store->read($this->station, self::NOW + 20)->djId);
    }

    public function testWritesAHistoryOfChangesOnly(): void
    {
        foreach (['One', 'one', 'Two', '', 'Two', 'One'] as $number => $title) {
            $now = self::NOW + $number * 20;
            $this->store->succeeded($this->station, (string)$this->store->reserve($this->station, $now), new NowPlaying($title !== '', '', $title), $now);
        }

        self::assertSame(['One', 'Two', 'One'], $this->db->column('SELECT s.title FROM {radio_plays} p JOIN {radio_songs} s ON s.id = p.song_id ORDER BY p.id'));
        self::assertSame(2, $this->db->count('SELECT COUNT(*) FROM {radio_songs}'));
    }

    public function testWaitsLongerWhileAServerFails(): void
    {
        $now = self::NOW;
        foreach ([10, 20, 30, 40, 50, 60, 60] as $wait) {
            $this->store->failed($this->station, (string)$this->store->reserve($this->station, $now), SourceError::Unreachable, $now);
            self::assertNull($this->store->reserve($this->station, $now + $wait - 1));
            $now += $wait;
        }
        self::assertSame(SourceError::Unreachable, $this->store->read($this->station, $now)->error);
    }

    public function testForgetsOldNews(): void
    {
        $this->store->succeeded($this->station, (string)$this->store->reserve($this->station, self::NOW), new NowPlaying(true, '', 'Song', 1), self::NOW);

        self::assertTrue($this->store->read($this->station, self::NOW + 299)->online);
        $status = $this->store->read($this->station, self::NOW + 300);
        self::assertSame([null, '', null], [$status->online, $status->title, $status->listeners]);
    }

    public function testSumsUpListenersPerHour(): void
    {
        $history = new History($this->db);
        $hour = self::NOW - self::NOW % 3600;
        foreach ([5, 9, 1] as $listeners) {
            $history->sample($this->station, $listeners, $hour + 60);
        }
        $history->sample($this->station, 2, $hour + 3600);

        self::assertSame(
            [['samples' => 3, 'total' => 15, 'peak' => 9], ['samples' => 1, 'total' => 2, 'peak' => 2]],
            array_map(static fn(array $row): array => array_map(intval(...), $row), $this->db->all('SELECT samples, total, peak FROM {radio_listeners} ORDER BY hour')),
        );
    }

    public function testCleansUpAfterTheTimeToKeep(): void
    {
        $history = new History($this->db);
        $history->play($this->station, $history->song('', 'Old', self::NOW - 100 * 86400), self::NOW - 100 * 86400);
        $history->play($this->station, $history->song('', 'Recent', self::NOW), self::NOW);
        $history->sample($this->station, 1, self::NOW - 800 * 86400);
        $history->sample($this->station, 1, self::NOW);

        $history->cleanup(90, 730, self::NOW);

        self::assertSame(['Recent'], $this->db->column('SELECT title FROM {radio_songs}'));
        self::assertSame(1, $this->db->count('SELECT COUNT(*) FROM {radio_plays}'));
        self::assertSame(1, $this->db->count('SELECT COUNT(*) FROM {radio_listeners}'));
    }

    public function testReadsThePlayedTitlesNewestFirst(): void
    {
        $history = new History($this->db);
        foreach (['One', 'Two', 'Three'] as $number => $title) {
            $history->play($this->station, $history->song('Artist', $title, self::NOW), self::NOW + $number * 100);
        }

        self::assertSame(['Artist - Three', 'Artist - Two'], $this->songs($history->recent($this->station, 2)));
        // The start counts, the end does not.
        self::assertSame(['Artist - Two', 'Artist - One'], $this->songs($history->between($this->station, self::NOW, self::NOW + 200)));
        self::assertSame([], $history->recent($this->station + 1, 2));
    }

    public function testTheRunningTitleIsNoEarlierOne(): void
    {
        $history = new History($this->db);
        $history->play($this->station, $history->song('', 'Before', self::NOW), self::NOW - 100);
        $this->store->succeeded($this->station, (string)$this->store->reserve($this->station, self::NOW), new NowPlaying(true, '', 'Running'), self::NOW);
        $plays = $history->recent($this->station, 2);

        self::assertSame(['Before'], $this->songs(History::earlier($plays, $this->store->read($this->station, self::NOW), 1)));
        // Without news nothing is running, so the last title has been played.
        self::assertSame(['Running'], $this->songs(History::earlier($plays, $this->store->read($this->station, self::NOW + 300), 1)));
    }

    public function testDeletingAStationRemovesItsData(): void
    {
        $this->store->succeeded($this->station, (string)$this->store->reserve($this->station, self::NOW), new NowPlaying(true, '', 'Song', 1), self::NOW);
        new History($this->db)->sample($this->station, 1, self::NOW);

        $this->stations->delete($this->station);

        foreach (['radio_status', 'radio_plays', 'radio_listeners'] as $table) {
            self::assertSame(0, $this->db->count(\sprintf('SELECT COUNT(*) FROM {%s}', $table)), $table);
        }
        // A request for a station which is just gone does not fail.
        self::assertNull($this->store->reserve($this->station, self::NOW + 60));
    }

    public function testAsksDueStationsAndASharedServerOnce(): void
    {
        $second = $this->add('https://radio.example.org/low');
        $broken = $this->add('https://broken.example.org/live');
        $fetcher = new class implements StatusFetcher {
            /** @var list<string> */
            public array $asked = [];

            public function fetch(array $addresses): array
            {
                $this->asked = [...$this->asked, ...$addresses];
                $body = '{"icestats":{"source":{"listenurl":"http://x/live","listeners":4,"title":"A - B"}}}';

                return array_combine($addresses, array_map(static fn(string $address): ?string => str_contains($address, 'broken') ? null : $body, $addresses));
            }
        };
        $refresher = new StatusRefresher($this->stations, $this->store, $fetcher);

        $refresher->refresh([$this->station, $second, $broken], self::NOW);
        $refresher->refresh([$this->station, $second, $broken], self::NOW + 1);

        self::assertSame(['https://radio.example.org/status-json.xsl', 'https://broken.example.org/status-json.xsl'], $fetcher->asked);
        self::assertSame('A - B', $this->store->read($this->station, self::NOW)->song());
        self::assertFalse($this->store->read($second, self::NOW)->online);
        self::assertSame(SourceError::Unreachable, $this->store->read($broken, self::NOW)->error);
    }

    public function testMigrationsCanBeTakenBack(): void
    {
        $schema = new Schema($this->db);
        foreach (array_reverse($this->migrations()) as $migration) {
            $migration->down($schema, $this->db);
        }

        foreach (['radio_stations', 'radio_songs', 'radio_status', 'radio_plays', 'radio_listeners'] as $table) {
            self::assertFalse($schema->hasTable($table), $table);
        }
    }

    public function testKnowsLinkLocalAddresses(): void
    {
        foreach (['169.254.169.254', 'fe80::1', '::ffff:169.254.1.1', 'nonsense'] as $ip) {
            self::assertTrue(StatusHttp::isLinkLocal($ip), $ip);
        }
        foreach (['127.0.0.1', '10.0.0.1', '::1', '93.184.216.34', '2001:db8::1'] as $ip) {
            self::assertFalse(StatusHttp::isLinkLocal($ip), $ip);
        }
    }

    /**
     * @param list<Play> $plays
     * @return list<string>
     */
    private function songs(array $plays): array
    {
        return array_map(static fn(Play $play): string => $play->song(), $plays);
    }

    private function add(string $address): int
    {
        return $this->stations->save(null, [
            'title' => 'Station', 'description' => '', 'color' => '#000000', 'source' => 'icecast',
            'url_normal' => $address, 'audience' => 'all', 'active' => 1,
        ]);
    }

    /** @return list<Migration> */
    private function migrations(): array
    {
        $files = (array)glob(__DIR__ . '/../../package/migrations/*.php');

        return array_map(static fn(string|false $file): Migration => require (string)$file, $files);
    }
}
