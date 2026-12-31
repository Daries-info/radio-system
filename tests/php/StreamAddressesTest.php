<?php

/**
 * Tests of the addresses of a stream.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Station\StreamAddress;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\Stream;
use Daries\Radio\Tonveil\StreamAddresses;
use PHPUnit\Framework\TestCase;

final class StreamAddressesTest extends TestCase
{
    public function testQualitiesAboveAndBelowTheDefault(): void
    {
        $addresses = StreamAddresses::of($this->server(), $this->stream(192, [128, 192, 256, 320]));

        self::assertSame([
            'url_normal' => 'https://radio.example.org:8001/stream',
            'url_low' => 'https://radio.example.org:8001/stream?format=mp3&bitrate=128',
            'url_high' => 'https://radio.example.org:8001/stream?format=mp3&bitrate=320',
        ], $addresses);
        foreach ($addresses as $address) {
            self::assertNull(StreamAddress::error($address));
        }
    }

    public function testNothingBelowTheLowestBitrate(): void
    {
        self::assertSame('', StreamAddresses::of($this->server(), $this->stream(128, [128, 320]))['url_low']);
    }

    public function testWithoutMp3ThereIsOneQualityOnly(): void
    {
        $addresses = StreamAddresses::of($this->server(), $this->stream(128, [128, 320], ['aac']));

        self::assertSame(['', ''], [$addresses['url_low'], $addresses['url_high']]);
    }

    public function testHttpAndTheHostForListeners(): void
    {
        $server = $this->server(['stream_https' => 0, 'public_host' => 'listen.example.org']);

        self::assertSame('http://listen.example.org:9000/stream', StreamAddresses::of($server, $this->stream(128, []), 9000)['url_normal']);
    }

    /** @param array<string, mixed> $row */
    private function server(array $row = []): Server
    {
        return Server::fromRow($row + ['host' => 'radio.example.org']);
    }

    /**
     * @param list<int> $bitrates
     * @param list<string> $formats
     */
    private function stream(int $default, array $bitrates, array $formats = ['mp3', 'aac']): Stream
    {
        return Stream::fromAnswer([
            'id' => 'b129cc62-c984-45a1-950b-e2bbe2edfcf1', 'name' => 'Studio', 'listener_port' => 8001,
            'default_bitrate' => $default, 'listener_bitrates' => $bitrates, 'listener_formats' => $formats,
        ]);
    }
}
