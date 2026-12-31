<?php

/**
 * Tests of what the crew sees, against the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Crew\CrewAccess;
use Daries\Radio\Crew\LiveBoard;
use Daries\Radio\Crew\LivePayload;
use Daries\Radio\Crew\LiveProblem;
use Daries\Radio\Crew\LiveState;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\StreamSync;
use Daries\Radio\Tonveil\Stream;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('curl')]
final class LiveBoardTest extends TonveilTestCase
{
    private const string OTHER = 'c229cc62-c984-45a1-950b-e2bbe2edfcf1';

    private int $station;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fake->set([
            'streams' => [self::STREAM => $this->stream(), self::OTHER => $this->stream(['id' => self::OTHER, 'name' => 'Other'])],
            'status' => [self::STREAM => [
                'running' => true, 'program' => 'autodj', 'title' => 'Band - Song', 'listeners' => 4,
                'dj' => ['state' => 'waiting', 'id' => 'bbbbbbbb-0000-4000-8000-000000000001', 'display_name' => 'Mia', 'on_air_at' => '2026-03-01T10:00:00Z'],
                'next' => ['source' => 'autodj', 'artist' => 'Secret', 'title' => 'Next'],
            ]],
        ]);
        $this->station = $this->adopt(self::STREAM, active: true);
    }

    public function testActiveStreamStationsOnly(): void
    {
        $inactive = $this->adopt(self::OTHER, active: false);
        $address = $this->stations->save(null, ['title' => 'Address only', 'source' => 'url', 'color' => Station::DEFAULT_COLOR, 'active' => 1]);
        $board = $this->board();

        self::assertSame([$this->station], array_column($board->stations(), 'id'));
        self::assertNotNull($board->find($this->station));
        self::assertNull($board->find($inactive));
        self::assertNull($board->find($address));
    }

    public function testTheCardOfAStream(): void
    {
        $card = $this->payload()->card($this->board()->read(time())[0]);

        self::assertSame(
            [true, 'radio.stream.running', 'radio.stream.program.autodj', 'Band - Song', 'radio.player.listeners 4', ''],
            [$card['running'], $card['state'], $card['program'], $card['song'], $card['listeners'], $card['note']],
        );
        self::assertSame('radio.crew.dj.waiting Mia, radio.crew.dj.expected 10:00', $card['dj']);
        self::assertStringNotContainsString('Secret', (string)json_encode($card));
        self::assertStringNotContainsString($this->fake->address->host, (string)json_encode($card));
    }

    public function testTheNextTitleIsOnlyThereWhenItIsWanted(): void
    {
        $this->fake->set(['status' => [self::STREAM => [
            'running' => true, 'program' => 'autodj', 'title' => 'Band - Song', 'dj' => ['state' => 'none'],
            'next' => ['source' => 'autodj', 'artist' => 'Secret', 'title' => 'Next'],
        ]]] + $this->fake->state());
        $board = $this->board();

        self::assertSame('', $this->payload(next: true)->card($board->read(time())[0])['next']);
        self::assertSame('', $this->payload()->card($board->read(time(), withNext: true)[0])['next']);
        self::assertSame('radio.crew.next Secret - Next', $this->payload(next: true)->card($board->read(time(), withNext: true)[0])['next']);
    }

    public function testAJingleIsShownByItsOwnName(): void
    {
        $this->fake->set(['status' => [self::STREAM => [
            'running' => true, 'program' => 'autodj', 'title' => 'Studio', 'dj' => ['state' => 'none'],
            'track' => ['source' => 'insert', 'artist' => 'Station', 'title' => 'Jingle'],
        ]]] + $this->fake->state());

        self::assertSame('Station - Jingle', $this->payload()->card($this->board()->read(time())[0])['song']);
    }

    public function testARefusedKeyIsSentOnce(): void
    {
        $this->adopt(self::OTHER, active: true);
        $this->servers->record($this->server, ['api_key' => $this->crypto->encrypt('wrong')]);
        $before = count($this->fake->requests());

        $states = $this->board()->read(time());

        self::assertSame([LiveProblem::Server, LiveProblem::Server], array_column($states, 'problem'));
        self::assertCount($before + 1, $this->fake->requests());
        // Not again with the next look at the page.
        $this->board()->read(time());
        self::assertCount($before + 1, $this->fake->requests());
    }

    public function testAServerInItsPauseIsNotAsked(): void
    {
        $this->servers->record($this->server, ['retry_at' => time() + 30]);
        $before = count($this->fake->requests());

        $states = $this->board()->read(time());

        self::assertSame([LiveProblem::Unreachable], array_column($states, 'problem'));
        self::assertCount($before, $this->fake->requests());
    }

    public function testAStreamWhichIsGone(): void
    {
        $this->fake->set(['streams' => []]);

        self::assertSame([LiveProblem::Stream], array_column($this->board()->read(time()), 'problem'));
    }

    public function testGuestsAreNeverAdmitted(): void
    {
        self::assertFalse(CrewAccess::admits(guest: true, right: true));
        self::assertFalse(CrewAccess::admits(guest: false, right: false));
        self::assertTrue(CrewAccess::admits(guest: false, right: true));
    }

    private function board(): LiveBoard
    {
        return new LiveBoard($this->stations, $this->servers, $this->clients());
    }

    private function payload(bool $next = false): LivePayload
    {
        return new LivePayload(
            static fn(string $key, array $params = []): string => implode(' ', [$key, ...array_values($params)]),
            static fn(int $time): string => gmdate('H:i', $time),
            next: $next,
        );
    }

    private function adopt(string $stream, bool $active): int
    {
        $id = new StreamSync($this->stations, $this->servers, $this->clients())
            ->adopt($this->server, Stream::fromAnswer($this->stream(['id' => $stream])));
        $this->stations->save($id, ['active' => (int)$active]);

        return $id;
    }
}
