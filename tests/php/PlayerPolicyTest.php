<?php

/**
 * Tests of the Content Security Policy of the player.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Player\PlayerPolicy;
use Daries\Radio\Station\Station;
use PHPUnit\Framework\TestCase;

final class PlayerPolicyTest extends TestCase
{
    public function testAllowsTheServersOfTheStationsOnce(): void
    {
        $policy = PlayerPolicy::header([
            Station::fromRow(['url_normal' => 'https://Radio.example.org:8443/live', 'url_low' => 'https://radio.example.org:8443/low']),
            Station::fromRow(['url_normal' => 'https://10.0.0.1/;', 'url_high' => 'https://other.example.org/x?y=1']),
        ], true);

        self::assertStringContainsString('; media-src https://radio.example.org:8443 https://10.0.0.1 https://other.example.org; ', $policy);
    }

    public function testLeavesOutHttpOnSecurePagesAndUnusableAddresses(): void
    {
        $stations = [
            Station::fromRow(['url_normal' => 'http://plain.example.org:8000/live']),
            Station::fromRow(['url_normal' => "https://example.org; script-src *"]),
        ];

        self::assertStringContainsString("; media-src 'none'; ", PlayerPolicy::header($stations, true));
        self::assertStringContainsString('; media-src http://plain.example.org:8000; ', PlayerPolicy::header($stations, false));
    }

    public function testAllowsNothingElseFromOutside(): void
    {
        $policy = PlayerPolicy::header([], true);

        self::assertStringStartsWith("default-src 'none'; script-src 'self'; style-src 'self'; ", $policy);
        self::assertStringContainsString("frame-ancestors 'self'", $policy);
        self::assertStringContainsString("; connect-src 'self'; ", $policy);
    }
}
