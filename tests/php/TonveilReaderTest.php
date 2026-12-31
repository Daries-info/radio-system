<?php

/**
 * Tests of titles, listeners and history of stream stations, against the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Source\SourceError;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\StreamSync;
use Daries\Radio\Status\History;
use Daries\Radio\Status\Play;
use Daries\Radio\Status\Status;
use Daries\Radio\Status\StatusStore;
use Daries\Radio\Status\TonveilHistory;
use Daries\Radio\Status\TonveilReader;
use Daries\Radio\Tonveil\Stream;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('curl')]
final class TonveilReaderTest extends TonveilTestCase
{
    private Station $station;
    private int $now;

    protected function setUp(): void
    {
        parent::setUp();
        $id = new StreamSync($this->stations, $this->servers, $this->clients())->adopt($this->server, Stream::fromAnswer($this->stream()));
        $this->station = $this->reload($id);
        $this->now = time();
    }

    public function testTitleListenersAndHistoryOfTheAutoDj(): void
    {
        $this->tell(
            $this->answer(['program' => 'autodj', 'listeners' => 7, 'track' => $this->track('autodj', 'Band', 'Song'),
                'next' => $this->track('autodj', 'Secret', 'Next')]),
            [$this->entry(2, 'Band', 'Song', 10), $this->entry(1, 'Other', 'Before', 200)],
        );

        $status = $this->read();

        self::assertSame([true, 'Band - Song', 7], [$status->online, $status->song(), $status->listeners]);
        self::assertSame(['Band - Song', 'Other - Before'], $this->plays());
        self::assertSame(0, $this->db->count('SELECT COUNT(*) FROM {radio_songs} WHERE artist = ?', ['Secret']));
    }

    public function testAJingleKeepsTheTitleBeforeIt(): void
    {
        $this->tell($this->answer(['program' => 'autodj', 'track' => $this->track('autodj', 'Band', 'Song')]), []);
        $this->read();

        $this->tell(
            $this->answer(['program' => 'autodj', 'track' => $this->track('insert', 'Station', 'Jingle')]),
            [$this->entry(3, 'Station', 'Jingle', 1, type: 'jingle'), $this->entry(2, 'Band', 'Song', 200)],
        );

        self::assertSame('Band - Song', $this->read(10)->song());
    }

    public function testMusicWhichIsInsertedIsShown(): void
    {
        $this->tell(
            $this->answer(['program' => 'autodj', 'track' => $this->track('insert', 'Guest', 'Request')]),
            [$this->entry(4, 'Guest', 'Request', 1, source: 'insert')],
        );

        self::assertSame('Guest - Request', $this->read()->song());
    }

    /** A title which goes on after a DJ gets no new entry in the history. */
    public function testAResumedTitleComesFromTheStatus(): void
    {
        $this->tell(
            $this->answer(['program' => 'autodj', 'track' => $this->track('autodj', 'Band', 'Song')]),
            [$this->entry(5, '', 'DJ - Track', 20, source: 'dj'), $this->entry(4, 'Band', 'Song', 100)],
        );

        self::assertSame('Band - Song', $this->read()->song());
    }

    public function testTheTitleOfADj(): void
    {
        $dj = ['state' => 'live', 'display_name' => 'DJ Nova'];
        $this->tell(
            $this->answer(['program' => 'dj', 'dj' => $dj, 'title' => 'Artist - Track']),
            [$this->entry(6, '', 'Artist - Track', 1, source: 'dj', dj: 'DJ Nova')],
        );

        $status = $this->read();

        self::assertSame(['Artist', 'Track'], [$status->artist, $status->title]);
        self::assertSame(['Artist - Track'], $this->plays());
    }

    public function testOnlyADjOnAirIsNamed(): void
    {
        $dj = ['state' => 'live', 'id' => 'bbbbbbbb-0000-4000-8000-000000000001', 'display_name' => 'DJ Nova'];
        $this->tell($this->answer(['program' => 'dj', 'dj' => $dj, 'title' => 'Artist - Track']), []);
        $status = $this->read();
        self::assertSame([$dj['id'], 'DJ Nova'], [$status->djId, $status->djName]);

        // A DJ who only waits is not on air.
        $this->tell($this->answer(['program' => 'autodj', 'dj' => ['state' => 'waiting'] + $dj, 'track' => $this->track('autodj', 'Band', 'Song')]), []);
        $status = $this->read(10);
        self::assertSame(['', ''], [$status->djId, $status->djName]);
    }

    public function testADjWithoutATitleShowsNone(): void
    {
        foreach (['DJ Nova', 'Studio'] as $number => $placeholder) {
            $this->tell(
                $this->answer(['program' => 'dj', 'dj' => ['state' => 'live', 'display_name' => 'DJ Nova'], 'title' => $placeholder]),
                [$this->entry(7, '', 'DJ Nova', 1, source: 'dj', dj: 'DJ Nova'), $this->entry(8, '', 'Studio', 1, source: 'dj', dj: 'x')],
            );

            self::assertSame([true, ''], [$this->read($number * 10)->online, $this->read($number * 10)->title]);
        }
        $this->catchUp();
        self::assertSame([], $this->plays());
        self::assertSame(0, $this->db->count('SELECT COUNT(*) FROM {radio_songs}'));
    }

    public function testOffAir(): void
    {
        $this->tell($this->answer(['running' => false, 'program' => 'offline', 'title' => 'Studio']), []);

        $status = $this->read();

        self::assertSame([false, '', null], [$status->online, $status->title, $status->listeners]);
    }

    public function testAStreamWhichIsGone(): void
    {
        $this->fake->set(['streams' => []]);

        self::assertSame(SourceError::Stream, $this->read()->error);
    }

    public function testARefusedKeyIsNotTriedAgain(): void
    {
        $this->db->update('radio_servers', ['api_key' => $this->crypto->encrypt('wrong')], ['id' => $this->server->id]);

        self::assertSame(SourceError::Server, $this->read()->error);
        $asked = count($this->fake->requests());
        self::assertSame(SourceError::Server, $this->read(60)->error);

        self::assertCount($asked, $this->fake->requests());
        self::assertSame('unauthorized', $this->servers->find($this->server->id)?->state());
    }

    public function testAServerWhichDoesNotAnswerIsLeftAloneForAWhile(): void
    {
        $this->db->update('radio_servers', ['port' => 1], ['id' => $this->server->id]);

        self::assertSame(SourceError::Unreachable, $this->read()->error);
        self::assertSame($this->now + 30, $this->servers->find($this->server->id)?->retryAt);
        self::assertSame($this->now, $this->read(10)->checkedAt);
    }

    public function testAGapInTheHistoryIsFilledOnce(): void
    {
        $this->stations->save($this->station->id, ['history_days' => 3]);
        $this->tell($this->answer([]), [
            $this->entry(1, 'Band', 'Three days ago', 3 * 86400 - 60),
            $this->entry(2, 'Band', 'Two days ago', 2 * 86400),
            $this->entry(3, 'Station', 'Ad', 86400, type: 'ad'),
            $this->entry(4, 'Band', 'Now', 30),
            // From before Tonveil had types.
            $this->entry(5, 'Station', 'Old jingle', 40, source: 'insert', type: null),
        ]);

        $this->catchUp();
        $this->catchUp(60);

        self::assertSame(['Band - Now', 'Band - Two days ago', 'Band - Three days ago'], $this->plays());
    }

    public function testALongGapTakesSeveralRuns(): void
    {
        $this->stations->save($this->station->id, ['history_days' => 12]);
        $this->tell($this->answer([]), [$this->entry(1, 'Band', 'Old', 11 * 86400), $this->entry(2, 'Band', 'New', 30)]);

        $this->catchUp();
        self::assertSame(['Band - Old'], $this->plays());

        $this->catchUp();
        self::assertSame(['Band - New', 'Band - Old'], $this->plays());
    }

    public function testAWindowWithMoreTitlesThanOneAnswerHolds(): void
    {
        $this->stations->save($this->station->id, ['history_days' => 1]);
        $this->tell($this->answer([]), array_map(
            fn(int $number): array => $this->entry($number, 'Band', 'Song ' . $number, 30 + (600 - $number) * 10),
            range(600, 1),
        ));

        $this->catchUp();

        self::assertSame(600, $this->db->count('SELECT COUNT(*) FROM {radio_plays} WHERE station_id = ?', [$this->station->id]));
    }

    public function testNeverFurtherThanTheTitlesAreKept(): void
    {
        $this->stations->save($this->station->id, ['history_days' => 30]);
        $this->tell($this->answer([]), [$this->entry(1, 'Band', 'Old', 3 * 86400), $this->entry(2, 'Band', 'New', 30)]);

        $this->catchUp(keep: 1);

        self::assertSame(['Band - New'], $this->plays());
    }

    private function read(int $later = 0): Status
    {
        $store = new StatusStore($this->db);
        $this->reader($store)->read($this->station->id, $this->now + $later);

        return $store->read($this->station->id, $this->now + $later);
    }

    private function catchUp(int $later = 0, int $keep = 90): void
    {
        $this->reader(new StatusStore($this->db))->catchUp($this->reload($this->station->id), $this->now + $later, $keep);
    }

    private function reader(StatusStore $store): TonveilReader
    {
        return new TonveilReader($this->stations, $store, $this->servers, $this->clients(), new TonveilHistory($this->db));
    }

    private function reload(int $id): Station
    {
        return $this->stations->find($id) ?? self::fail('Gone');
    }

    /** @return list<string> the newest first */
    private function plays(): array
    {
        return array_map(static fn(Play $play): string => $play->song(), new History($this->db)->recent($this->station->id, 20));
    }

    /**
     * @param array<string, mixed> $status
     * @param list<array<string, mixed>> $history
     */
    private function tell(array $status, array $history): void
    {
        $this->fake->set(['streams' => [self::STREAM => $this->stream()], 'status' => [self::STREAM => $status], 'history' => [self::STREAM => $history]]);
    }

    /**
     * @param array<string, mixed> $values
     * @return array<string, mixed>
     */
    private function answer(array $values): array
    {
        return $values + ['running' => true, 'program' => 'silence', 'title' => 'Studio', 'listeners' => 0, 'dj' => ['state' => 'none']];
    }

    /** @return array<string, string> */
    private function track(string $source, string $artist, string $title): array
    {
        return ['source' => $source, 'artist' => $artist, 'title' => $title];
    }

    /** @return array<string, mixed> */
    private function entry(int $id, string $artist, string $title, int $ago, string $source = 'autodj', ?string $type = 'music', string $dj = ''): array
    {
        return [
            'id' => $id, 'source' => $source, 'media_type' => $source === 'dj' ? null : $type, 'artist' => $artist, 'title' => $title,
            'dj_name' => $dj, 'started_at' => gmdate('Y-m-d\\TH:i:s\\Z', time() - $ago), 'played_ms' => 0,
        ];
    }
}
