<?php

/**
 * Tests of what the form of a title changes.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Library\TitleChanges;
use Daries\Radio\Tonveil\Media;
use PHPUnit\Framework\TestCase;

final class TitleChangesTest extends TestCase
{
    public function testAnUntouchedFormChangesNothing(): void
    {
        // Rounded in the form, must not be sent back.
        $media = $this->media(['start_cut_ms' => 1234, 'end_cut_ms' => 59_960, 'year' => 1999]);

        $changes = TitleChanges::read($media, TitleChanges::values($media));

        self::assertSame([[], []], [$changes->changes, $changes->errors]);
    }

    public function testOnlyChangedFieldsAreSent(): void
    {
        $media = $this->media(['year' => 1999, 'start_cut_ms' => 1000]);

        $changes = TitleChanges::read($media, ['artist' => 'Anna Berg', 'year' => '', 'start' => '', 'end' => '0:50,5'] + TitleChanges::values($media));

        self::assertSame(['artist' => 'Anna Berg', 'year' => null, 'start_cut_ms' => null, 'end_cut_ms' => 50_500], $changes->changes);
        self::assertSame([], $changes->errors);
    }

    public function testImpossibleValuesAreRefused(): void
    {
        $media = $this->media([]);
        $input = TitleChanges::values($media);
        $errors = static fn(array $changed): array => TitleChanges::read($media, $changed + $input)->errors;

        self::assertSame(['year' => 'radio.library.error.year', 'start' => 'radio.library.error.time'], $errors(['year' => '0', 'start' => 'x']));
        self::assertSame(['start' => 'radio.library.error.start'], $errors(['start' => '2:00']));
        self::assertSame(['end' => 'radio.library.error.end'], $errors(['start' => '0:30', 'end' => '0:10']));
        self::assertSame(['end' => 'radio.library.error.end'], $errors(['end' => '1:01']));
    }

    public function testAChangeByOthersIsSeen(): void
    {
        self::assertNotSame(TitleChanges::fingerprint($this->media([])), TitleChanges::fingerprint($this->media(['album' => 'Tides'])));
        // The analysis changes other fields only.
        self::assertSame(TitleChanges::fingerprint($this->media([])), TitleChanges::fingerprint($this->media(['state' => 'ready', 'duration_ms' => 1])));
    }

    /** @param array<string, mixed> $changes */
    private function media(array $changes): Media
    {
        return Media::fromAnswer($changes + [
            'id' => '50dd7064-483b-4839-89b1-3cb9345e08d1', 'title' => 'Daylight', 'artist' => 'North', 'state' => 'pending',
            'type' => 'music', 'duration_ms' => 60_000,
        ]);
    }
}
