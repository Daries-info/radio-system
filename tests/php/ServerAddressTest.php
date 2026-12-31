<?php

/**
 * Tests of the addresses of Tonveil servers.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Tonveil\ServerAddress;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ServerAddressTest extends TestCase
{
    #[DataProvider('usable')]
    public function testUsableAddresses(string $text, string $label): void
    {
        self::assertSame($label, ServerAddress::parse($text)?->label());
    }

    /** @return iterable<array{string, string}> */
    public static function usable(): iterable
    {
        yield ['radio.example.org', 'radio.example.org:9443'];
        yield ['Radio.Example.org:443', 'radio.example.org:443'];
        yield ['https://radio.example.org:9543/', 'radio.example.org:9543'];
        yield ['https://127.0.0.1:9543/api/v1', '127.0.0.1:9543'];
        yield ['localhost', 'localhost:9443'];
    }

    #[DataProvider('unusable')]
    public function testUnusableAddresses(string $text): void
    {
        self::assertNull(ServerAddress::parse($text));
    }

    /** @return iterable<array{string}> */
    public static function unusable(): iterable
    {
        yield [''];
        yield ['http://radio.example.org'];
        yield ['https://user@radio.example.org'];
        yield ['radio.example.org:0'];
        yield ['radio.example.org:70000'];
        yield ['radio.example.org/admin'];
        yield ['radio.example.org?x=1'];
        yield ['[::1]:9443'];
        yield ['1.2.3'];
    }
}
