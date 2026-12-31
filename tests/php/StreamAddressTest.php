<?php

/**
 * Tests of the check of stream addresses.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Station\AddressError;
use Daries\Radio\Station\StreamAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StreamAddressTest extends TestCase
{
    #[DataProvider('accepted')]
    public function testAccepts(string $address): void
    {
        self::assertNull(StreamAddress::error($address));
    }

    /** @return iterable<array{string}> */
    public static function accepted(): iterable
    {
        yield ['http://radio.example.org'];
        yield ['https://radio.example.org/live'];
        yield ['HTTPS://Radio.Example.org/live.mp3'];
        yield ['http://stream.example.org:8000/;'];
        yield ['http://stream.example.org:65535/;stream.nsv?sid=1&x=%20'];
        yield ['https://example.org?type=.m3u'];
        yield ['https://xn--mller-kva.example.org/a@b'];
        yield ['http://192.0.2.10:8000/radio.ogg'];
        yield ['http://localhost/stream'];
    }

    #[DataProvider('refused')]
    public function testRefuses(string $address): void
    {
        self::assertSame(AddressError::Invalid, StreamAddress::error($address));
    }

    /** @return iterable<array{string}> */
    public static function refused(): iterable
    {
        yield [''];
        yield ['radio.example.org/live'];
        yield ['ftp://example.org/live'];
        yield ['javascript:alert(1)'];
        yield ['http://'];
        yield ['http:///live'];
        yield ['http://user@example.org/live'];
        yield ['http://user:secret@example.org/live'];
        yield ['http://example.org/live#part'];
        yield ['http://[::1]/live'];
        yield ['http://example.org:/live'];
        yield ['http://example.org:0/live'];
        yield ['http://example.org:65536/live'];
        yield ['http://exa_mple.org/live'];
        yield ['http://-example.org/live'];
        yield ['http://example..org/live'];
        yield ['http://müller.example.org/live'];
        yield ['http://999.0.0.1/live'];
        yield ['http://127.1/live'];
        yield ['http://2130706433/live'];
        yield ['http://0x7f.0.0.0x1/live'];
        yield ['http://example.org/a b'];
        yield ["http://example.org/live\n"];
        yield ["http://example.org/live\r\nhttp://evil.example.org"];
        yield ["http://example.org/live\u{2028}"];
        yield ['http://example.org\\@evil.example.org'];
        yield ["http://example.org/\xff"];
        yield [\sprintf('http://example.org/%s', str_repeat('a', 250))];
    }

    #[DataProvider('playlists')]
    public function testRefusesPlaylistFiles(string $address): void
    {
        self::assertSame(AddressError::Playlist, StreamAddress::error($address));
    }

    /** @return iterable<array{string}> */
    public static function playlists(): iterable
    {
        yield ['http://example.org/listen.m3u'];
        yield ['http://example.org/hls/index.M3U8'];
        yield ['http://example.org/listen.pls?sid=1'];
        yield ['http://example.org/listen.asx'];
        yield ['https://example.org/listen.xspf'];
    }
}
