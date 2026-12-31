<?php

/**
 * Status of an Icecast 2 server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

use Daries\Radio\Station\Station;

/** Reads /status-json.xsl, which lists every mount. A mount which is not listed is off air. */
final class IcecastSource extends ForeignSource
{
    protected function streams(Station $station): array
    {
        $server = $this->server($station);
        if ($server === null) {
            return [];
        }
        $address = \sprintf('%s/status-json.xsl', $server);
        preg_match('~^https?://[^/?#]+(/[^?#]*)?~i', $station->urlNormal, $parts);

        return array_map(static fn(string $mount): array => [$address, $mount], $this->chosen($station, $parts[1] ?? '/'));
    }

    protected function stream(string $answer, string $stream): NowPlaying
    {
        // Icecast 2.4 writes a bare dash for an empty title, which is no JSON.
        $json = preg_replace('~("(?:title|artist)"\s*:\s*)-(?=\s*[,}\]])~', '$1null', ForeignText::utf8($answer));
        $data = json_decode((string)$json, true);
        $statistics = is_array($data) ? ($data['icestats'] ?? null) : null;
        if (!is_array($statistics)) {
            throw new SourceException(SourceError::Answer);
        }
        $sources = $statistics['source'] ?? [];
        if (!is_array($sources)) {
            throw new SourceException(SourceError::Answer);
        }
        // A single mount is not wrapped in a list. Its host name is often wrong, so only the path counts.
        foreach (array_is_list($sources) ? $sources : [$sources] as $source) {
            if (is_array($source) && parse_url(self::text($source, 'listenurl'), PHP_URL_PATH) === $stream) {
                return NowPlaying::from(true, self::text($source, 'artist'), self::text($source, 'title'), $source['listeners'] ?? null);
            }
        }

        return new NowPlaying(false, listeners: 0);
    }

    /** @param array<array-key, mixed> $source */
    private static function text(array $source, string $key): string
    {
        $value = $source[$key] ?? null;

        return is_scalar($value) ? (string)$value : '';
    }
}
