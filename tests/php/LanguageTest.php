<?php

/**
 * Tests of the language files.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Daries.info - Free License <https://daries.info/license/free.html>
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use PHPUnit\Framework\TestCase;

final class LanguageTest extends TestCase
{
    public function testGermanAndEnglishHaveTheSameKeys(): void
    {
        self::assertSame($this->keys('en'), $this->keys('de'));
    }

    /** @return list<string> */
    private function keys(string $language): array
    {
        /** @var array<string, string> $texts */
        $texts = require \sprintf('%s/../../package/lang/%s.php', __DIR__, $language);
        $keys = array_keys($texts);
        sort($keys);

        return $keys;
    }
}
