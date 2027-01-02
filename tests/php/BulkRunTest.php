<?php

/**
 * Tests of changing several titles one after the other, against the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Library\BulkAction;
use Daries\Radio\Library\BulkRun;
use Daries\Radio\Tonveil\FileBody;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\MediaApi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('curl')]
final class BulkRunTest extends TonveilTestCase
{
    public function testARefusedTitleDoesNotStopTheOthers(): void
    {
        [$first, $second, $third] = $this->titles();
        $this->api()->remove($first->id);
        $this->api()->remove($third->id);

        // Restoring a title which is not removed is refused.
        $result = new BulkRun()->each([$first, $second, $third], fn(Media $title) => $this->api()->restore($title->id));

        self::assertSame([[$first, $third], 1, 0, 0, null], [$result->done, $result->refused, $result->unclear, $result->skipped, $result->failure]);
    }

    /** @return iterable<string, array{string, int, int}> failure of the fake, unclear, skipped */
    public static function failures(): iterable
    {
        yield 'server error' => ['internal', 0, 2];
        yield 'answer which is none' => ['garbled', 1, 1];
    }

    #[DataProvider('failures')]
    public function testAnythingElseStops(string $failure, int $unclear, int $skipped): void
    {
        $titles = $this->titles();
        $this->fake->set(['media' => $this->fake->state()['media'], 'failTitles' => [$titles[1]->id => $failure]]);

        $result = new BulkRun()->each($titles, fn(Media $title) => $this->api()->update($title->id, ['genre' => 'Jazz']));

        self::assertSame([[$titles[0]], 0, $unclear, $skipped], [$result->done, $result->refused, $result->unclear, $result->skipped]);
        self::assertNotNull($result->failure);
        self::assertSame('', $this->api()->find($titles[2]->id)->genre);
    }

    public function testNoTitleIsStartedAfterTheTimeIsUp(): void
    {
        $titles = $this->titles();
        $now = 1000;

        $result = new BulkRun(static function () use (&$now): int {
            return $now;
        })->each($titles, function () use (&$now): void {
            $now += 15;
        });

        self::assertSame([2, 1], [count($result->done), $result->skipped]);
    }

    public function testTheBinOnlyOffersToRestore(): void
    {
        self::assertSame([BulkAction::Restore], BulkAction::forState('removed'));
        self::assertNotContains(BulkAction::Restore, BulkAction::forState(''));
    }

    /** @return list<Media> */
    private function titles(): array
    {
        return array_map(function (string $content): Media {
            $path = \sprintf('%s/%s', $this->folder(), md5($content));
            file_put_contents($path, $content);

            return $this->api()->upload(new FileBody($path, strlen($content)), \sprintf('The Waves - %s.mp3', $content), 'music');
        }, ['first', 'second', 'third']);
    }

    private function api(): MediaApi
    {
        return new MediaApi($this->clients()->for($this->server));
    }
}
