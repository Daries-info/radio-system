<?php

/**
 * Tests of the package manifest.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Daries.info - Free License <https://daries.info/license/free.html>
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Forenkern\Package\Manifest;
use Forenkern\Version;
use PHPUnit\Framework\TestCase;

final class ManifestTest extends TestCase
{
    public function testForenkernAcceptsTheManifest(): void
    {
        $manifest = Manifest::parse((string)file_get_contents(__DIR__ . '/../../package/package.json'));

        self::assertSame('daries.radio-system', $manifest->id);
        self::assertSame('Daries\\Radio', $manifest->namespace);
        self::assertTrue(Version::satisfies(Version::CORE, $manifest->core));
        self::assertTrue(Version::satisfies(PHP_VERSION, $manifest->php));
    }
}
