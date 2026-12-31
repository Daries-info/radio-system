<?php

/**
 * Text which comes from a foreign server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

final class ForeignText
{
    /** Length of the columns for artist and title. */
    public const int MAX_LENGTH = 190;

    /** Servers which do not send UTF-8 mostly send Windows-1252. */
    public static function utf8(string $raw): string
    {
        return mb_check_encoding($raw, 'UTF-8') ? $raw : (string)mb_convert_encoding($raw, 'UTF-8', 'Windows-1252');
    }

    /** One line without control characters and changes of the writing direction. */
    public static function clean(string $text): string
    {
        $text = (string)preg_replace('~[\s\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]+~u', ' ', self::utf8($text));

        return trim(mb_substr(trim($text), 0, self::MAX_LENGTH));
    }
}
