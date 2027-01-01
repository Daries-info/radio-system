<?php

/**
 * What an upload may look like.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Daries\Radio\Tonveil\Media;

final class UploadLimits
{
    /** Largest file in MB, the setting of the website. */
    public const string SETTING = 'daries.radio-system.upload_max_mb';

    public const int DEFAULT_MB = 1024;

    public const int MAX_MB = 2047;

    private const int MAX_PART = 8_388_608;

    /** Room for the other fields of a multipart request. */
    private const int OVERHEAD = 65_536;

    /** Size of the parts which this PHP accepts. */
    public static function partSize(string $uploadMax, string $postMax): int
    {
        $upload = ini_parse_quantity($uploadMax);
        $post = ini_parse_quantity($postMax);
        $size = min(
            self::MAX_PART,
            $upload > 0 ? $upload : self::MAX_PART,
            $post > 0 ? $post - self::OVERHEAD : self::MAX_PART,
        );

        return max(self::OVERHEAD, $size);
    }

    /** The name without folders and control characters, short enough for Tonveil. */
    public static function fileName(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = trim((string)preg_replace('/[\x00-\x1f\x7f]/', '', mb_scrub($name)));
        $extension = pathinfo($name, PATHINFO_EXTENSION);

        return mb_strlen($name) <= 200
            ? $name
            : \sprintf('%s.%s', mb_substr($name, 0, 190), mb_substr($extension, 0, 8));
    }

    /** For the attribute "accept" of a file field. */
    public static function extensions(): string
    {
        return implode(',', array_map(static fn(string $format): string => \sprintf('.%s', $format), Media::FORMATS));
    }

    public static function accepts(string $name): bool
    {
        return in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), Media::FORMATS, true);
    }
}
