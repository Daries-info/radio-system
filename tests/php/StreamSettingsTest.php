<?php

/**
 * Tests of the settings of a stream between form and API.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Tonveil\Stream;
use Daries\Radio\Tonveil\StreamSettings;
use PHPUnit\Framework\TestCase;

final class StreamSettingsTest extends TestCase
{
    public function testEmptyPortsAreLeftToTonveil(): void
    {
        $data = StreamSettings::fromForm(StreamSettings::values(null));

        self::assertArrayNotHasKey('dj_port', $data);
        self::assertArrayNotHasKey('listener_port', $data);
        self::assertNull($data['max_wait_seconds']);
        self::assertSame([128, 192, 256, 320], $data['listener_bitrates']);
    }

    public function testEmptyNumbersOfTheFormMayBeNull(): void
    {
        $data = StreamSettings::fromForm(['dj_port' => null, 'listener_port' => null, 'max_wait_seconds' => null] + StreamSettings::values(null));

        self::assertArrayNotHasKey('dj_port', $data);
        self::assertArrayNotHasKey('listener_port', $data);
        self::assertNull($data['max_wait_seconds']);
    }

    public function testOnlyChangesAreSent(): void
    {
        $stream = $this->stream();
        $values = StreamSettings::values($stream);

        self::assertSame([], StreamSettings::changes($stream, StreamSettings::fromForm($values)));

        $values = ['name' => 'Night', 'listener_bitrates' => ['320', '128'], 'max_wait_seconds' => '', 'listener_port' => '8100'] + $values;
        self::assertEquals(
            ['name' => 'Night', 'listener_port' => 8100, 'max_wait_seconds' => null, 'listener_bitrates' => [128, 320]],
            StreamSettings::changes($stream, StreamSettings::fromForm($values)),
        );
    }

    private function stream(): Stream
    {
        return Stream::fromAnswer([
            'id' => 'b129cc62-c984-45a1-950b-e2bbe2edfcf1', 'name' => 'Studio', 'timezone' => 'Europe/Berlin', 'dj_port' => 8000,
            'listener_port' => 8001, 'max_wait_seconds' => 90, 'default_bitrate' => 128, 'listener_formats' => ['mp3'],
            'listener_bitrates' => [128, 192], 'dj_buffer_ms' => 2000, 'grace_seconds' => 60,
        ]);
    }
}
