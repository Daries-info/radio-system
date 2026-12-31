<?php

/**
 * Tests of the status of Shoutcast 2 servers.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Source\Shoutcast2Source;
use Daries\Radio\Source\SourceError;
use Daries\Radio\Source\SourceException;
use Daries\Radio\Station\Station;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class Shoutcast2SourceTest extends TestCase
{
    public function testAsksTheServerOfTheStreamAddress(): void
    {
        $source = new Shoutcast2Source();

        self::assertSame(
            ['https://radio.example.org:8443/stats?sid=1&json=1'],
            $source->addresses($this->station()),
        );
        self::assertSame(
            ['http://10.0.0.1:8000/proxy/stats?sid=2&json=1', 'http://10.0.0.1:8000/proxy/stats?sid=3&json=1'],
            $source->addresses($this->station(['status_url' => 'http://10.0.0.1:8000/proxy/', 'status_streams' => '2, 3, 2'])),
        );
    }

    public function testReadsTheTitleButNeverTheNextOne(): void
    {
        $playing = new Shoutcast2Source()->read($this->station(), $this->answers([
            'streamstatus' => 1,
            'currentlisteners' => 7,
            'songtitle' => 'Artist - Title - Remix',
            'nexttitle' => 'Secret - Next',
        ]));

        self::assertTrue($playing->online);
        self::assertSame(['Artist', 'Title - Remix', 7], [$playing->artist, $playing->title, $playing->listeners]);
        self::assertStringNotContainsString('Secret', (string)json_encode($playing));
    }

    public function testAddsUpTheListenersOfAllStreams(): void
    {
        $station = $this->station(['status_streams' => '1,2']);
        $first = '{"streamstatus":1,"currentlisteners":3,"songtitle":"One"}';
        $second = '{"streamstatus":1,"currentlisteners":4,"songtitle":"Two"}';
        [$a, $b] = new Shoutcast2Source()->addresses($station);

        $playing = new Shoutcast2Source()->read($station, [$a => $first, $b => $second]);
        self::assertSame(['One', 7], [$playing->title, $playing->listeners]);

        // A missing stream makes the sum unknown.
        self::assertNull(new Shoutcast2Source()->read($station, [$a => $first, $b => null])->listeners);
    }

    public function testOfflineHasNoTitle(): void
    {
        $playing = new Shoutcast2Source()->read($this->station(), $this->answers(['streamstatus' => 0, 'songtitle' => 'Old']));

        self::assertFalse($playing->online);
        self::assertSame('', $playing->title);
    }

    public function testCleansForeignText(): void
    {
        // Windows-1252, a line break and an override of the writing direction.
        $body = "{\"streamstatus\":1,\"songtitle\":\"Bj\xF6rk - A\\nB\\u202eC\"}";
        $source = new Shoutcast2Source();
        $playing = $source->read($this->station(), [$source->addresses($this->station())[0] => $body]);

        self::assertSame(['Björk', 'A B C'], [$playing->artist, $playing->title]);
        self::assertSame(190, mb_strlen($source->read($this->station(), $this->answers(['streamstatus' => 1, 'songtitle' => str_repeat('ä', 500)]))->title));
    }

    #[DataProvider('broken')]
    public function testRefusesBrokenAnswers(?string $body, SourceError $error): void
    {
        $source = new Shoutcast2Source();
        try {
            $source->read($this->station(), [$source->addresses($this->station())[0] => $body]);
            self::fail('No exception.');
        } catch (SourceException $e) {
            self::assertSame($error, $e->error);
        }
    }

    /** @return array<string, array{?string, SourceError}> */
    public static function broken(): array
    {
        return [
            'not reached' => [null, SourceError::Unreachable],
            'a web page' => ['<html></html>', SourceError::Answer],
            'another JSON' => ['{"error":"Invalid resource"}', SourceError::Answer],
        ];
    }

    public function testNeedsUsableSettings(): void
    {
        self::assertSame([], new Shoutcast2Source()->addresses($this->station(['url_normal' => 'nonsense'])));
        self::assertSame([], new Shoutcast2Source()->addresses($this->station(['status_streams' => '/live'])));
        self::assertSame([], new Shoutcast2Source()->addresses($this->station(['status_url' => 'https://example.org/?x=1'])));

        $this->expectException(SourceException::class);
        new Shoutcast2Source()->read($this->station(['url_normal' => 'nonsense']), []);
    }

    /** @param array<string, string> $row */
    private function station(array $row = []): Station
    {
        return Station::fromRow($row + ['source' => 'shoutcast2', 'url_normal' => 'https://radio.example.org:8443/stream/1']);
    }

    /**
     * @param array<string, int|string> $data
     * @return array<string, string>
     */
    private function answers(array $data): array
    {
        return [new Shoutcast2Source()->addresses($this->station())[0] => (string)json_encode($data)];
    }
}
