<?php

/**
 * Tests of the actions of the crew, against the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Crew\LiveAction;
use Daries\Radio\Crew\LiveBoard;
use Daries\Radio\Crew\LiveCommand;
use Daries\Radio\Crew\LiveControl;
use Daries\Radio\Crew\LiveOutcome;
use Daries\Radio\Crew\LivePayload;
use Daries\Radio\Crew\LiveResult;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\StreamSync;
use Daries\Radio\Tonveil\Stream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('curl')]
final class LiveControlTest extends TonveilTestCase
{
    private const string PLAYBACK = 'aaaaaaaa-0000-4000-8000-000000000001';
    private const string DJ = 'bbbbbbbb-0000-4000-8000-000000000001';
    private const string OTHER = 'cccccccc-0000-4000-8000-000000000001';

    private Station $station;

    protected function setUp(): void
    {
        parent::setUp();
        $id = new StreamSync($this->stations, $this->servers, $this->clients())->adopt($this->server, Stream::fromAnswer($this->stream()));
        $this->stations->save($id, ['active' => 1]);
        $this->station = $this->stations->find($id) ?? self::fail('Not stored');
        $this->servers->record($this->server, ['permissions' => 'streams:read,streams:control']);
        $this->onAir('waiting');
    }

    public function testADisconnectIsSentWithWhomItMeansAndForHowLong(): void
    {
        $outcome = $this->carryOut(['dj_id' => self::DJ, 'dj_state' => 'waiting', 'block' => '3600'], LiveAction::Disconnect);

        self::assertSame([LiveResult::Done, 'Mia'], [$outcome->result, $outcome->djName]);
        self::assertSame(['dj_id' => self::DJ, 'dj_state' => 'waiting', 'block_seconds' => 3600], $this->lastBody());
    }

    public function testSomethingElseByNowChangesNothing(): void
    {
        $outcome = $this->carryOut(['playback_id' => self::OTHER], LiveAction::Skip);

        self::assertSame([LiveResult::Moot, 'radio.crew.error.changed'], [$outcome->result, $outcome->message]);
    }

    public function testNobodyWaiting(): void
    {
        $this->onAir('none');

        $outcome = $this->carryOut(['dj_id' => self::DJ], LiveAction::OnAir);

        self::assertSame([LiveResult::Moot, 'radio.crew.error.not_waiting'], [$outcome->result, $outcome->message]);
    }

    public function testAServerErrorLeavesTheOutcomeOpenWithoutAPause(): void
    {
        $this->fake->set(['failActions' => true] + $this->fake->state());

        $outcome = $this->carryOut(['playback_id' => self::PLAYBACK], LiveAction::Skip);

        self::assertSame(LiveResult::Unknown, $outcome->result);
        self::assertSame(0, $this->servers->find($this->server->id)?->retryAt);
    }

    public function testAKeyWithoutControlSendsNothing(): void
    {
        $this->servers->record($this->server, ['permissions' => 'streams:read']);
        $before = count($this->fake->requests());

        $outcome = $this->carryOut(['playback_id' => self::PLAYBACK], LiveAction::Skip);

        self::assertSame(LiveResult::Failed, $outcome->result);
        self::assertCount($before, $this->fake->requests());
    }

    /** @param array<string, string> $input */
    #[DataProvider('incomplete')]
    public function testACommandNeedsEverythingItMeans(LiveAction $action, array $input): void
    {
        self::assertNull(LiveCommand::read($action, static fn(string $key): string => $input[$key] ?? ''));
    }

    /** @return iterable<string, array{LiveAction, array<string, string>}> */
    public static function incomplete(): iterable
    {
        yield 'skip without title' => [LiveAction::Skip, []];
        yield 'skip with another value' => [LiveAction::Skip, ['playback_id' => 'now']];
        yield 'on air without DJ' => [LiveAction::OnAir, []];
        yield 'disconnect without DJ' => [LiveAction::Disconnect, ['dj_state' => 'live', 'block' => '60']];
        yield 'disconnect with an unknown state' => [LiveAction::Disconnect, ['dj_id' => self::DJ, 'dj_state' => 'none', 'block' => '60']];
        yield 'disconnect without duration' => [LiveAction::Disconnect, ['dj_id' => self::DJ, 'dj_state' => 'live']];
        yield 'disconnect with another duration' => [LiveAction::Disconnect, ['dj_id' => self::DJ, 'dj_state' => 'live', 'block' => '61']];
    }

    public function testButtonsOfTheCard(): void
    {
        $waiting = $this->card(control: true);
        self::assertSame([false, true, true], [$waiting['skip'], $waiting['onAir'], $waiting['disconnect']]);
        self::assertStringContainsString('{block}', $waiting['confirm']);
        self::assertStringNotContainsString('{block}', $waiting['question']);

        $this->onAir('none');
        $alone = $this->card(control: true);
        self::assertSame([true, false, false], [$alone['skip'], $alone['onAir'], $alone['disconnect']]);

        $watching = $this->card(control: false);
        self::assertSame([false, false, false], [$watching['skip'], $watching['onAir'], $watching['disconnect']]);
    }

    /**
     * @return array{id: int, title: string, color: string, running: bool, state: string, program: string, song: string,
     *     next: string, listeners: string, dj: string, note: string, playbackId: string, djId: string, djState: string, skip: bool,
     *     onAir: bool, disconnect: bool, confirm: string, question: string}
     */
    private function card(bool $control): array
    {
        $text = static fn(string $key, array $params = []): string => implode(' ', [$key, ...array_values($params)]);
        $board = new LiveBoard($this->stations, $this->servers, $this->clients());

        return new LivePayload($text, static fn(int $time): string => (string)$time, $control)->card($board->read(time())[0]);
    }

    private function onAir(string $djState): void
    {
        $dj = $djState === 'none' ? ['state' => 'none'] : ['state' => $djState, 'id' => self::DJ, 'display_name' => 'Mia'];
        $this->fake->set(['status' => [self::STREAM => [
            'running' => true, 'program' => 'autodj', 'title' => 'Band - Song', 'listeners' => 1, 'dj' => $dj,
            'track' => ['playback_id' => self::PLAYBACK, 'source' => 'autodj', 'artist' => 'Band', 'title' => 'Song'],
        ]]] + $this->fake->state());
    }

    /** @param array<string, string> $input */
    private function carryOut(array $input, LiveAction $action): LiveOutcome
    {
        $command = LiveCommand::read($action, static fn(string $key): string => $input[$key] ?? '') ?? self::fail('Refused');

        return new LiveControl($this->servers, $this->clients())->run($this->station, $command, time());
    }

    /** @return array<string, mixed> */
    private function lastBody(): array
    {
        $requests = $this->fake->requests();

        return (end($requests) ?: self::fail('No request'))['body'];
    }
}
