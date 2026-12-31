<?php

/**
 * Tests of the stream and history requests against the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use DateTimeImmutable;
use Daries\Radio\Tonveil\Client;
use Daries\Radio\Tonveil\HistoryApi;
use Daries\Radio\Tonveil\HistoryEntry;
use Daries\Radio\Tonveil\StreamsApi;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension('curl')]
final class StreamsApiTest extends TestCase
{
    private const string UNKNOWN = '00000000-0000-4000-8000-000000000000';

    private static TestCertificate $certificate;
    private FakeTonveil $fake;

    public static function setUpBeforeClass(): void
    {
        self::$certificate = new TestCertificate();
    }

    public static function tearDownAfterClass(): void
    {
        self::$certificate->remove();
    }

    protected function setUp(): void
    {
        $this->fake = new FakeTonveil(self::$certificate);
    }

    protected function tearDown(): void
    {
        $this->fake->stop();
    }

    public function testCreateChangeAndDelete(): void
    {
        $api = $this->api();

        $stream = $api->create(['name' => 'Studio', 'listener_bitrates' => [128, 320], 'max_wait_seconds' => null]);
        self::assertSame(['Studio', [128, 320], null], [$stream->name, $stream->listenerBitrates, $stream->maxWaitSeconds]);
        self::assertSame([$stream->id], array_column($api->all(), 'id'));

        self::assertSame('Night', $api->update($stream->id, ['name' => 'Night'])->name);
        self::assertSame(['name' => 'Night'], $this->lastRequest()['body']);

        $api->delete($stream->id);
        self::assertSame([], $api->all());
    }

    public function testStartAndStop(): void
    {
        $api = $this->api();
        $id = $api->create(['name' => 'Studio'])->id;

        self::assertTrue($api->start($id)->running);
        self::assertSame('offline', $api->stop($id)->program);
        self::assertSame('POST', $this->lastRequest()['method']);
        self::assertTrue($api->restart($id)->running);
    }

    public function testRefusalsSayWhatIsWrong(): void
    {
        $taken = $this->error(fn() => $this->api()->create(['name' => 'taken']));
        $invalid = $this->error(fn() => $this->api()->create(['name' => 'invalid']));

        self::assertSame([TonveilError::Refused, 'port_in_use', ['port' => 8001]], [$taken->error, $taken->apiCode, $taken->details]);
        self::assertSame('name', $invalid->details['field'] ?? null);
        self::assertFalse($invalid->unknown);
    }

    public function testAnUnansweredChangeMayHaveHappened(): void
    {
        $api = $this->api(new Transport(self::$certificate->certificateFile, writeSeconds: 1));

        self::assertTrue($this->error(static fn() => $api->create(['name' => 'slow']))->unknown);
        self::assertCount(1, $api->all());
    }

    public function testAChangeWhichNeverLeftDidNotHappen(): void
    {
        $api = $this->api(pin: 'sha256//AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=');

        self::assertFalse($this->error(static fn() => $api->create(['name' => 'Studio']))->unknown);
        self::assertSame([], $this->fake->requests());
    }

    public function testIdsAreCheckedBeforeTheyAreSent(): void
    {
        self::assertSame('not_found', $this->error(fn() => $this->api()->delete('../keys'))->apiCode);
        self::assertSame([], $this->fake->requests());
        self::assertSame('not_found', $this->error(fn() => $this->api()->find(self::UNKNOWN))->apiCode);
    }

    public function testSkipPutOnAirAndDisconnectSayWhomTheyMean(): void
    {
        $api = $this->api();
        [$id, $playback, $dj] = $this->onAir($api, 'waiting');

        $api->skip($id, $playback);
        self::assertSame(['playback_id' => $playback], $this->lastRequest()['body']);

        $api->putOnAir($id, $dj);
        self::assertSame('live', $api->status($id)->djState);

        $api->disconnect($id, $dj, 'live', 900);
        self::assertSame(['dj_id' => $dj, 'dj_state' => 'live', 'block_seconds' => 900], $this->lastRequest()['body']);
        self::assertSame('none', $api->status($id)->djState);
    }

    public function testAnotherTitleOrDjIsNotHit(): void
    {
        $api = $this->api();
        [$id, , $dj] = $this->onAir($api, 'waiting');

        self::assertSame('changed', $this->error(static fn() => $api->skip($id, self::UNKNOWN))->apiCode);
        self::assertSame('changed', $this->error(static fn() => $api->putOnAir($id, self::UNKNOWN))->apiCode);
        self::assertSame('changed', $this->error(static fn() => $api->disconnect($id, $dj, 'live', 0))->apiCode);
        self::assertSame('waiting', $api->status($id)->djState);
    }

    public function testAServerErrorAfterAnActionLeavesTheOutcomeOpen(): void
    {
        $api = $this->api();
        [$id, $playback] = $this->onAir($api, 'waiting');
        $this->fake->set(['failActions' => true] + $this->fake->state());

        self::assertTrue($this->error(static fn() => $api->skip($id, $playback))->unknown);
    }

    public function testTheNextTitleIsOnlyReadWhenAskedFor(): void
    {
        $api = $this->api();
        [$id] = $this->onAir($api, 'waiting');

        self::assertSame(['', ''], [$api->status($id)->nextArtist, $api->status($id)->nextTitle]);
        self::assertSame(['Secret', 'Next'], [$api->status($id, withNext: true)->nextArtist, $api->status($id, withNext: true)->nextTitle]);
    }

    public function testHistoryOfAPeriod(): void
    {
        $api = $this->api();
        $id = $api->create(['name' => 'Studio'])->id;
        $entry = static fn(int $number, ?string $type, string $time): array => [
            'id' => $number, 'source' => 'autodj', 'media_type' => $type, 'artist' => 'Band', 'title' => \sprintf('Song %d', $number),
            'dj_name' => '', 'started_at' => $time, 'played_ms' => 1000,
        ];
        $this->fake->set(['streams' => $this->fake->state()['streams'], 'history' => [$id => [
            $entry(1, 'music', '2026-03-01T10:00:00.000001Z'),
            $entry(2, 'jingle', '2026-03-01T10:03:00Z'),
            $entry(3, null, '2026-03-01T10:04:00Z'),
        ]]]);
        $history = new HistoryApi($this->client());
        $from = new DateTimeImmutable('2026-03-01T00:00:00Z');
        $to = new DateTimeImmutable('2026-03-02T00:00:00Z');

        $ids = static fn(array $entries): array => array_map(static fn(HistoryEntry $entry): int => $entry->id, $entries);
        self::assertSame([3, 2, 1], $ids($history->entries($id, $from, $to)));
        self::assertSame([3, 1], $ids($history->entries($id, $from, $to, exclude: HistoryApi::NOT_PUBLIC)));
        // "to" is not included, to the microsecond.
        self::assertSame([], $ids($history->entries($id, $from, new DateTimeImmutable('2026-03-01T10:00:00.000001Z'))));
        self::assertSame([3], $ids($history->entries($id, $from, $to, limit: 1)));
    }

    /** @return array{string, string, string} stream, running title and DJ */
    private function onAir(StreamsApi $api, string $djState): array
    {
        $id = $api->create(['name' => 'Studio'])->id;
        $playback = 'aaaaaaaa-0000-4000-8000-000000000001';
        $dj = 'bbbbbbbb-0000-4000-8000-000000000001';
        $this->fake->set(['status' => [$id => [
            'running' => true, 'program' => 'autodj', 'title' => 'Band - Song', 'listeners' => 1,
            'dj' => ['state' => $djState, 'id' => $dj, 'display_name' => 'Mia', 'on_air_at' => '2026-03-01T10:00:00Z'],
            'track' => ['playback_id' => $playback, 'source' => 'autodj', 'artist' => 'Band', 'title' => 'Song'],
            'next' => ['playback_id' => self::UNKNOWN, 'source' => 'autodj', 'artist' => 'Secret', 'title' => 'Next'],
        ]]] + $this->fake->state());

        return [$id, $playback, $dj];
    }

    /** @return array{path: string, method: string, body: array<string, mixed>, authorization: bool} */
    private function lastRequest(): array
    {
        $requests = $this->fake->requests();

        return end($requests) ?: self::fail('No request');
    }

    private function api(?Transport $transport = null, ?string $pin = null): StreamsApi
    {
        return new StreamsApi($this->client($transport, $pin));
    }

    private function client(?Transport $transport = null, ?string $pin = null): Client
    {
        return new Client($transport ?? new Transport(self::$certificate->certificateFile), $this->fake->address, $pin, 'ok');
    }

    /** @param callable(): mixed $action */
    private function error(callable $action): TonveilException
    {
        try {
            $action();
        } catch (TonveilException $e) {
            return $e;
        }
        self::fail('No error');
    }
}
