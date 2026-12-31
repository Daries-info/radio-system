<?php

/**
 * Tests of the status of Icecast servers.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Source\IcecastSource;
use Daries\Radio\Source\NowPlaying;
use Daries\Radio\Source\SourceException;
use Daries\Radio\Station\Station;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IcecastSourceTest extends TestCase
{
    public function testAsksOncePerServer(): void
    {
        self::assertSame(
            ['https://radio.example.org:8443/status-json.xsl'],
            new IcecastSource()->addresses($this->station(['status_streams' => '/live, /low'])),
        );
    }

    public function testReadsASingleMount(): void
    {
        $playing = $this->read('{"icestats":{"source":{"listenurl":"http://localhost:8000/live","listeners":5,"title":"Artist - Title"}}}');

        self::assertTrue($playing->online);
        self::assertSame(['Artist', 'Title', 5], [$playing->artist, $playing->title, $playing->listeners]);
    }

    public function testAddsUpTheListenersOfSeveralMounts(): void
    {
        $body = '{"icestats":{"source":[
            {"listenurl":"http://x:8000/other","listeners":100,"title":"Other"},
            {"listenurl":"http://x:8000/low","listeners":2},
            {"listenurl":"http://x:8000/live","listeners":5,"artist":"A - B","title":"C - D"}]}}';
        $playing = $this->read($body, ['status_streams' => '/live,/low,/gone']);

        self::assertSame(['A - B', 'C - D', 7], [$playing->artist, $playing->title, $playing->listeners]);
    }

    public function testMissingMountIsOffAir(): void
    {
        self::assertFalse($this->read('{"icestats":{"server_id":"Icecast 2.4.4"}}')->online);
        self::assertFalse($this->read('{"icestats":{"source":[{"listenurl":"http://x/other"}]}}')->online);
    }

    public function testAcceptsTheDashOfAnEmptyTitle(): void
    {
        $playing = $this->read('{"icestats":{"source":{"listenurl":"http://x/live","listeners":1,"title": - }}}');

        self::assertSame([true, '', 1], [$playing->online, $playing->title, $playing->listeners]);
    }

    #[DataProvider('broken')]
    public function testRefusesOtherAnswers(string $body): void
    {
        $this->expectException(SourceException::class);
        $this->read($body);
    }

    /** @return array<string, array{string}> */
    public static function broken(): array
    {
        return ['a web page' => ['<html></html>'], 'no statistics' => ['{"a":1}'], 'odd source' => ['{"icestats":{"source":5}}']];
    }

    /** @param array<string, string> $row */
    private function read(string $body, array $row = []): NowPlaying
    {
        $source = new IcecastSource();

        return $source->read($this->station($row), [$source->addresses($this->station($row))[0] => $body]);
    }

    /** @param array<string, string> $row */
    private function station(array $row = []): Station
    {
        return Station::fromRow($row + ['source' => 'icecast', 'url_normal' => 'https://radio.example.org:8443/live']);
    }
}
