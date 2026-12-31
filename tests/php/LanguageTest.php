<?php

/**
 * Tests of the language files.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Station\AddressError;
use PHPUnit\Framework\TestCase;

final class LanguageTest extends TestCase
{
    public function testGermanAndEnglishHaveTheSameKeys(): void
    {
        self::assertSame($this->keys('en'), $this->keys('de'));
    }

    /** Keys which are built at runtime and which the package checker therefore does not see. */
    public function testDynamicKeysExist(): void
    {
        $keys = $this->keys('en');
        foreach (AddressError::cases() as $error) {
            self::assertContains($error->value, $keys);
        }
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
