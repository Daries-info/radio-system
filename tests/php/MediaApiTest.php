<?php

/**
 * Tests of the titles in the client, against the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Tonveil\Client;
use Daries\Radio\Tonveil\FileBody;
use Daries\Radio\Tonveil\MediaApi;
use Daries\Radio\Tonveil\ServerFailures;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('curl')]
final class MediaApiTest extends TonveilTestCase
{
    public function testATitleIsUploadedFoundChangedAndDeleted(): void
    {
        $api = $this->api();

        $media = $api->upload($this->file('first'), 'The Waves - Blue Hour.mp3', 'music');
        self::assertSame(['The Waves', 'Blue Hour', 'music', 5], [$media->artist, $media->title, $media->type, $media->size]);

        $api->update($media->id, ['album' => 'Tides', 'year' => 2024, 'start_cut_ms' => 1500]);
        $found = $api->find($media->id);
        self::assertSame(['Tides', 2024, 1500, null], [$found->album, $found->year, $found->startCutMs, $found->endCutMs]);

        $api->remove($media->id);
        self::assertSame(0, $api->page()->total);
        self::assertSame('removed', $api->page(state: 'removed')->items[0]->state);
        self::assertSame('ready', $api->restore($media->id)->state);

        $api->delete($media->id);
        self::assertSame(0, $api->page(state: 'removed')->total);
    }

    public function testThePageIsSearchedFilteredAndCut(): void
    {
        $api = $this->api();
        foreach (['Nordlicht - Ebbe', 'Anna Berg - Morgen', 'Anna Berg - Abend'] as $name) {
            $api->upload($this->file($name), $name . '.mp3', 'music');
        }
        $api->upload($this->file('spot'), 'Bakery - Spot.mp3', 'ad');

        $page = $api->page('anna', 'music', limit: 1, offset: 1);

        self::assertSame([2, ['Morgen']], [$page->total, array_column($page->items, 'title')]);
        self::assertSame(1, $api->page(type: 'ad')->total);
    }

    public function testAFileIsReplaced(): void
    {
        $api = $this->api();
        $media = $api->upload($this->file('first'), 'The Waves - Blue Hour.mp3', 'music');
        $api->update($media->id, ['start_cut_ms' => 1000]);

        $new = $api->replace($media->id, $this->file('second take'), 'take two.flac');

        self::assertSame([$media->id, 11, null, 'Blue Hour'], [$new->id, $new->size, $new->startCutMs, $new->title]);
        self::assertNotSame($media->path, $new->path);
    }

    public function testTheSameAudioIsRefusedWithItsTitle(): void
    {
        $api = $this->api();
        $media = $api->upload($this->file('first'), 'a.mp3', 'music');

        $e = $this->refused(fn() => $api->upload($this->file('first'), 'b.mp3', 'music'));

        self::assertSame(['duplicate', $media->id, false], [$e->apiCode, $e->details['media_id'], $e->unknown]);
    }

    /** @return iterable<string, array{string, bool}> failure of the fake, whether the outcome is open */
    public static function failures(): iterable
    {
        yield 'busy' => ['busy', false];
        yield 'no space' => ['no_space', false];
        yield 'no location' => ['no_location', false];
        yield 'server error' => ['internal', true];
        yield 'stored but answered with an error' => ['stored', true];
    }

    #[DataProvider('failures')]
    public function testOnlyAServerErrorLeavesTheOutcomeOpen(string $failure, bool $unknown): void
    {
        $this->fake->set(['failUpload' => $failure]);

        $e = $this->refused(fn() => $this->api()->upload($this->file('first'), 'a.mp3', 'music'));

        self::assertSame($unknown, $e->unknown);
        $whole = !in_array($failure, ['busy', 'no_space', 'no_location'], true);
        self::assertSame($whole, new ServerFailures($this->servers)->note($this->server, $e, 100));
    }

    public function testASilentServerIsGivenUp(): void
    {
        $api = new MediaApi(new Client(
            new Transport(self::certificate(), 2, answerSeconds: 1),
            $this->fake->address,
            key: 'silent',
        ));

        $e = $this->refused(fn() => $api->upload($this->file('first'), 'a.mp3', 'music'));

        self::assertSame([TonveilError::Unreachable, true], [$e->error, $e->unknown]);
    }

    public function testTheUploadLimit(): void
    {
        $this->fake->set(['maxUploadMb' => 512]);

        self::assertSame(512, $this->api()->maxUploadMb());
    }

    public function testAnIdWhichIsNoneSendsNothing(): void
    {
        $before = count($this->fake->requests());

        $e = $this->refused(fn() => $this->api()->delete('../keys'));

        self::assertSame('not_found', $e->apiCode);
        self::assertCount($before, $this->fake->requests());
    }

    /** @param callable(): mixed $call */
    private function refused(callable $call): TonveilException
    {
        try {
            $call();
        } catch (TonveilException $e) {
            return $e;
        }
        self::fail('Not refused');
    }

    private function file(string $content): FileBody
    {
        $path = \sprintf('%s/%s', $this->folder(), md5($content));
        file_put_contents($path, $content);

        return new FileBody($path, strlen($content));
    }

    private function api(): MediaApi
    {
        return new MediaApi($this->clients()->for($this->server));
    }
}
