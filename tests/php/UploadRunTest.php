<?php

/**
 * Tests of the way of a file from the browser to Tonveil, against the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Library\Upload;
use Daries\Radio\Library\UploadCleanup;
use Daries\Radio\Library\UploadIntake;
use Daries\Radio\Library\UploadLimits;
use Daries\Radio\Library\UploadLock;
use Daries\Radio\Library\UploadRun;
use Daries\Radio\Library\Uploads;
use Daries\Radio\Library\UploadState;
use Daries\Radio\Library\UploadStore;
use Daries\Radio\Tonveil\MediaApi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('curl')]
final class UploadRunTest extends TonveilTestCase
{
    private Uploads $uploads;
    private UploadStore $store;
    private int $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->servers->record($this->server, ['permissions' => 'media:read,media:write', 'all_streams' => 1, 'ok_at' => 1]);
        $this->server = $this->servers->find($this->server->id) ?? self::fail('Gone');
        $this->uploads = new Uploads($this->db);
        $this->store = new UploadStore(\sprintf('%s/uploads-%s', $this->folder(), bin2hex(random_bytes(4))));
        $this->now = time();
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob(\sprintf('%s/*', $this->store->folder)) ?: []);
        if (is_dir($this->store->folder)) {
            rmdir($this->store->folder);
        }
        parent::tearDown();
    }

    public function testAFileArrivesInPartsAndIsHandedOver(): void
    {
        $intake = $this->intake();
        $upload = $this->started('The Waves - Blue Hour.mp3', 'abcdefgh');

        self::assertSame(4, $intake->append($upload, 0, $this->part('abcd')));
        // A part which does not fit changes nothing.
        self::assertSame(4, $intake->append($upload, 0, $this->part('abcd')));
        self::assertSame(4, $intake->append($upload, 4, $this->part('too long')));
        self::assertFalse($intake->finish($upload));
        // The same file again goes on with it.
        self::assertSame($upload->id, $this->started('The Waves - Blue Hour.mp3', 'abcdefgh')->id);
        self::assertSame(8, $intake->append($upload, 4, $this->part('efgh')));
        self::assertTrue($intake->finish($upload));
        self::assertFalse($intake->finish($upload));

        self::assertNull($this->runner()->run());

        $done = $this->reload($upload);
        self::assertSame([UploadState::Done, '', 0], [$done->state, $done->error, $this->store->size($done->token)]);
        self::assertSame('Blue Hour', $this->api()->find($done->foundId)->title);
    }

    public function testWhatCannotBeUploadedIsRefusedAtOnce(): void
    {
        $intake = $this->intake();
        $start = fn(string $name, int $size, string $type = 'music'): mixed => $intake->start($this->server, 7, $name, $size, $type, '', 100);

        self::assertSame('radio.upload.error.format', $start('notes.txt', 5));
        self::assertSame('radio.upload.error.type', $start('a.mp3', 5, 'talk'));
        self::assertSame('radio.upload.error.empty', $start('a.mp3', 0));
        self::assertSame('radio.upload.error.too_large', $start('a.mp3', 101));
        $upload = $start('../../b.mp3', 5);
        self::assertInstanceOf(Upload::class, $upload);
        self::assertSame('b.mp3', $upload->name);
    }

    public function testTheSameAudioIsRefusedWithALink(): void
    {
        $first = $this->queued('a.mp3', 'same audio');
        $this->runner()->run();
        $second = $this->queued('b.mp3', 'same audio');
        $this->runner()->run();

        $failed = $this->reload($second);
        self::assertSame([UploadState::Failed, 'duplicate', $this->reload($first)->foundId, false], [$failed->state, $failed->error, $failed->foundId, $failed->foundRemoved]);
        self::assertSame(0, $this->store->size($second->token));
    }

    public function testADuplicateAfterAnUnclearAttemptIsItsOwnResult(): void
    {
        $upload = $this->queued('a.mp3', 'stored anyway');
        $this->fake->set(['failUpload' => 'stored'] + $this->fake->state());
        self::assertSame(60, $this->runner()->run());
        $waiting = $this->reload($upload);
        self::assertSame([UploadState::Queued, 'unclear', true], [$waiting->state, $waiting->error, $waiting->unclear]);

        $this->fake->set(array_diff_key($this->fake->state(), ['failUpload' => 0]));
        $this->now += 61;
        self::assertNull($this->runner()->run());

        self::assertSame(UploadState::Done, $this->reload($upload)->state);
        self::assertSame(1, $this->api()->page()->total);
    }

    public function testTheFileOfATitleIsReplaced(): void
    {
        $first = $this->queued('a.mp3', 'old take');
        $this->runner()->run();
        $title = $this->reload($first)->foundId;
        $upload = $this->queued('b.mp3', 'the new take', $title);

        $this->runner()->run();

        $after = $this->reload($upload);
        self::assertSame([UploadState::Done, $title], [$after->state, $after->foundId]);
        self::assertSame(12, $this->api()->find($title)->size);
    }

    public function testAnUnclearReplacementIsSeenAtTheNewPath(): void
    {
        $first = $this->queued('a.mp3', 'old take');
        $this->runner()->run();
        $title = $this->reload($first)->foundId;
        $upload = $this->queued('b.mp3', 'the new take', $title);
        $this->fake->set(['failUpload' => 'stored'] + $this->fake->state());
        $this->runner()->run();
        $this->now += 61;
        $this->runner()->run();

        self::assertSame(UploadState::Done, $this->reload($upload)->state);
        $puts = array_filter($this->fake->requests(), static fn(array $request): bool => $request['method'] === 'PUT');
        self::assertCount(1, $puts);
    }

    /** @return iterable<string, array{string, UploadState, string, bool}> failure, state, error, whether the file stays */
    public static function failures(): iterable
    {
        yield 'busy' => ['busy', UploadState::Queued, 'busy', true];
        yield 'server error' => ['internal', UploadState::Queued, 'unclear', true];
        yield 'no space' => ['no_space', UploadState::Failed, 'no_space', true];
        yield 'no location' => ['no_location', UploadState::Failed, 'no_location', true];
    }

    #[DataProvider('failures')]
    public function testAFailureIsNoted(string $failure, UploadState $state, string $error, bool $kept): void
    {
        $upload = $this->queued('a.mp3', 'content');
        $this->fake->set(['failUpload' => $failure]);

        $this->runner()->run();

        $after = $this->reload($upload);
        self::assertSame([$state, $error, $kept], [$after->state, $after->error, $this->store->size($after->token) > 0]);
        // Neither of them tells that the server is down.
        if ($failure === 'busy' || $failure === 'no_space') {
            self::assertSame(0, $this->servers->find($this->server->id)?->retryAt);
        }
    }

    public function testAnUnreadableFileIsDropped(): void
    {
        $upload = $this->queued('a.mp3', 'BROKEN file');

        $this->runner()->run();

        $after = $this->reload($upload);
        self::assertSame([UploadState::Failed, 'unsupported_format', 0], [$after->state, $after->error, $this->store->size($after->token)]);
    }

    public function testAfterTooManyTriesItWaitsForAPerson(): void
    {
        $upload = $this->queued('a.mp3', 'content');
        $this->fake->set(['failUpload' => 'busy']);
        for ($i = 0; $i < 10; $i++) {
            $this->runner()->run();
            $this->now += 1000;
        }
        $failed = $this->reload($upload);
        self::assertSame([UploadState::Failed, 10], [$failed->state, $failed->attempts]);

        $this->fake->set([]);
        self::assertTrue($this->intake()->retry($failed));
        $this->runner()->run();

        self::assertSame(UploadState::Done, $this->reload($upload)->state);
    }

    public function testOnlyOneRunSends(): void
    {
        $upload = $this->queued('a.mp3', 'content');
        $lock = UploadLock::acquire($this->db, fn(): int => $this->now) ?? self::fail('Not free');

        self::assertSame(60, $this->runner()->run());
        self::assertSame(UploadState::Queued, $this->reload($upload)->state);

        $lock->release();
        $this->runner()->run();
        self::assertSame(UploadState::Done, $this->reload($upload)->state);
    }

    public function testAnUploadOfARunWhichDiedIsSentAgain(): void
    {
        $upload = $this->queued('a.mp3', 'content');
        $this->uploads->update($upload->id, ['state' => UploadState::Sending->value], $this->now);
        self::assertFalse($this->intake()->discard($this->reload($upload)));
        self::assertTrue($this->uploads->waiting($this->now));

        // It is put back, and others go first.
        self::assertSame(60, $this->runner()->run());
        self::assertFalse($this->uploads->waiting($this->now));
        $this->now += 61;
        self::assertTrue($this->uploads->waiting($this->now));
        $this->runner()->run();

        self::assertSame(UploadState::Done, $this->reload($upload)->state);
    }

    public function testAFileWhichEndsEveryRunIsGivenUp(): void
    {
        $upload = $this->queued('a.mp3', 'content');
        $this->uploads->update($upload->id, ['state' => UploadState::Sending->value, 'attempts' => 10, 'unclear' => 1], $this->now);
        $this->runner()->run();
        $this->now += 61;

        $this->runner()->run();

        $after = $this->reload($upload);
        self::assertSame([UploadState::Failed, 'unclear', true], [$after->state, $after->error, $after->unclear]);
        self::assertCount(0, $this->sent());
    }

    /** @return iterable<string, array{string, UploadState, string}> key of the server, state, error */
    public static function keys(): iterable
    {
        yield 'refused' => ['bad', UploadState::Failed, 'unauthorized'];
        yield 'forbidden' => ['forbidden', UploadState::Failed, 'forbidden'];
        yield 'rate limited' => ['rate', UploadState::Queued, 'rate_limited'];
    }

    #[DataProvider('keys')]
    public function testARefusedRequest(string $key, UploadState $state, string $error): void
    {
        $upload = $this->queued('a.mp3', 'content');
        $this->change(['api_key' => $this->crypto->encrypt($key)]);

        $this->runner()->run();
        $this->runner()->run();

        $after = $this->reload($upload);
        self::assertSame([$state, $error, 7, false], [$after->state, $after->error, $this->store->size($after->token), $after->unclear]);
        self::assertCount(1, $this->sent());
    }

    public function testAnUnreachableServerIsTriedAgain(): void
    {
        $upload = $this->queued('a.mp3', 'content');
        $this->change(['port' => 1]);

        $this->runner()->run();

        $after = $this->reload($upload);
        self::assertSame([UploadState::Queued, 'unreachable', false], [$after->state, $after->error, $after->unclear]);
    }

    public function testATooLargeFileIsDropped(): void
    {
        $upload = $this->queued('a.mp3', 'content');
        $this->fake->set(['maxUploadMb' => 0]);

        $this->runner()->run();

        $after = $this->reload($upload);
        self::assertSame([UploadState::Failed, 'too_large', 0], [$after->state, $after->error, $this->store->size($after->token)]);
    }

    public function testADuplicateOfARemovedTitleSaysSo(): void
    {
        $first = $this->queued('a.mp3', 'same audio');
        $this->runner()->run();
        $this->api()->remove($this->reload($first)->foundId);
        $second = $this->queued('b.mp3', 'same audio');

        $this->runner()->run();

        $after = $this->reload($second);
        self::assertSame(['duplicate', true], [$after->error, $after->foundRemoved]);

        $this->uploads->restored($this->server->id, $after->foundId);
        self::assertFalse($this->reload($second)->foundRemoved);
    }

    public function testTheMarkOfAnUnclearAttemptSurvivesARefusal(): void
    {
        $upload = $this->queued('a.mp3', 'stored anyway');
        $this->fake->set(['failUpload' => 'stored']);
        $this->runner()->run();
        $this->fake->set(array_diff_key($this->fake->state(), ['failUpload' => 0]));
        $this->servers->record($this->server, ['permissions' => 'media:read']);
        $this->now += 61;
        $this->runner()->run();
        self::assertSame([UploadState::Failed, true], [$this->reload($upload)->state, $this->reload($upload)->unclear]);

        $this->servers->record($this->server, ['permissions' => 'media:read,media:write']);
        self::assertTrue($this->intake()->retry($this->reload($upload)));
        $this->runner()->run();

        self::assertSame(UploadState::Done, $this->reload($upload)->state);
    }

    public function testAKeyWhichOnlyReadsSendsNothing(): void
    {
        $upload = $this->queued('a.mp3', 'content');
        $this->servers->record($this->server, ['permissions' => 'media:read']);
        $before = count($this->fake->requests());

        $this->runner()->run();

        self::assertSame([UploadState::Failed, 'server'], [$this->reload($upload)->state, $this->reload($upload)->error]);
        self::assertCount($before, $this->fake->requests());
    }

    public function testAbandonedUploadsAndStrayFilesGo(): void
    {
        $abandoned = $this->started('a.mp3', 'content');
        $this->intake()->append($abandoned, 0, $this->part('cont'));
        $stray = str_repeat('f', 32);
        file_put_contents($this->store->path($stray), 'x');
        $cleanup = new UploadCleanup($this->uploads, $this->store);

        $cleanup->run($this->now + 60);
        self::assertSame(4, $this->store->size($abandoned->token));

        $cleanup->run($this->now + 2 * 86400);
        self::assertSame([null, 0, 0], [$this->uploads->find($abandoned->id), $this->store->size($abandoned->token), $this->store->size($stray)]);
    }

    public function testADeletedMemberLeavesCompleteFilesOnly(): void
    {
        $unfinished = $this->started('a.mp3', 'content');
        $complete = $this->queued('b.mp3', 'other');

        self::assertSame([$unfinished->id], array_column($this->uploads->forgetMember(7), 'id'));
        self::assertNull($this->reload($complete)->userId);
    }

    public function testThePartsFitTheLimitsOfPhp(): void
    {
        self::assertSame(2_097_152, UploadLimits::partSize('2M', '8M'));
        self::assertSame(8_388_608, UploadLimits::partSize('1G', '0'));
        self::assertSame(1_048_576 - 65_536, UploadLimits::partSize('10M', '1M'));
    }

    /** @param array<string, int|string> $data */
    private function change(array $data): void
    {
        $this->servers->save($this->server->id, $data);
        $this->server = $this->servers->find($this->server->id) ?? self::fail('Gone');
    }

    /** @return list<array<string, mixed>> files which reached the server */
    private function sent(): array
    {
        return array_values(array_filter(
            $this->fake->requests(),
            static fn(array $request): bool => in_array($request['method'], ['POST', 'PUT'], true) && str_starts_with((string)$request['path'], '/api/v1/media'),
        ));
    }

    private function intake(): UploadIntake
    {
        return new UploadIntake($this->uploads, $this->store, fn(): int => $this->now);
    }

    private function runner(): UploadRun
    {
        return new UploadRun($this->db, $this->store, $this->clients(), fn(): int => $this->now);
    }

    private function api(): MediaApi
    {
        return new MediaApi($this->clients()->for($this->server));
    }

    private function started(string $name, string $content, string $media = ''): Upload
    {
        $upload = $this->intake()->start($this->server, 7, $name, strlen($content), 'music', $media, 1000);
        self::assertInstanceOf(Upload::class, $upload);

        return $upload;
    }

    private function queued(string $name, string $content, string $media = ''): Upload
    {
        $upload = $this->started($name, $content, $media);
        $this->intake()->append($upload, 0, $this->part($content));
        self::assertTrue($this->intake()->finish($upload));

        return $this->reload($upload);
    }

    private function part(string $content): string
    {
        $path = \sprintf('%s/part', $this->folder());
        file_put_contents($path, $content);
        clearstatcache(true, $path);

        return $path;
    }

    private function reload(Upload $upload): Upload
    {
        return $this->uploads->find($upload->id) ?? self::fail('Gone');
    }
}
