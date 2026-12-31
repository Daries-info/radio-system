<?php

/**
 * Tests of the status of Shoutcast 1 servers.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Source\NowPlaying;
use Daries\Radio\Source\Shoutcast1Source;
use Daries\Radio\Source\SourceException;
use Daries\Radio\Station\Station;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class Shoutcast1SourceTest extends TestCase
{
    public function testEveryPortIsAServerOfItsOwn(): void
    {
        $source = new Shoutcast1Source();

        self::assertSame(['http://radio.example.org:8000/7.html'], $source->addresses($this->station()));
        self::assertSame(
            ['http://radio.example.org:8000/7.html', 'http://radio.example.org:8002/7.html'],
            $source->addresses($this->station(['status_streams' => '8000, 8002'])),
        );
        self::assertSame(
            ['https://proxy.example.org:9000/radio/7.html'],
            $source->addresses($this->station(['status_url' => 'https://proxy.example.org/radio', 'status_streams' => '9000'])),
        );
    }

    public function testReadsTheLineWithCommasInTheTitle(): void
    {
        $playing = $this->read('<HTML><meta http-equiv="Pragma" content="no-cache"><body>12,1,30,100,11,128,Artist - One, two &amp; three</body></html>');

        self::assertTrue($playing->online);
        self::assertSame(['Artist', 'One, two & three', 12], [$playing->artist, $playing->title, $playing->listeners]);
    }

    public function testOfflineAndWithoutTitle(): void
    {
        self::assertFalse($this->read('<html><body>0,0,0,100,0,128,</body></html>')->online);

        $silent = $this->read('<html><body>3,1,5,100,3,128,</body></html>');
        self::assertSame([true, '', 3], [$silent->online, $silent->title, $silent->listeners]);
    }

    #[DataProvider('broken')]
    public function testRefusesOtherPages(string $body): void
    {
        $this->expectException(SourceException::class);
        $this->read($body);
    }

    /** @return array<string, array{string}> */
    public static function broken(): array
    {
        return [
            'empty' => [''],
            'another page' => ['<html><body>Not found, sorry, try, again, later, please, now</body></html>'],
            'too short' => ['<html><body>1,1,5</body></html>'],
        ];
    }

    private function read(string $body): NowPlaying
    {
        $source = new Shoutcast1Source();

        return $source->read($this->station(), [$source->addresses($this->station())[0] => $body]);
    }

    /** @param array<string, string> $row */
    private function station(array $row = []): Station
    {
        return Station::fromRow($row + ['source' => 'shoutcast1', 'url_normal' => 'http://radio.example.org:8000/;']);
    }
}
