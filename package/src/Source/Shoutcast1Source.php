<?php

/**
 * Status of a Shoutcast 1 server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

use Daries\Radio\Station\Station;

/**
 * Reads /7.html. Such a server has one stream only, so every further quality is a
 * server of its own on another port.
 */
final class Shoutcast1Source extends ForeignSource
{
    protected function streams(Station $station): array
    {
        $server = $this->server($station);
        if ($server === null) {
            return [];
        }

        return array_map(static function (string $port) use ($server): array {
            $address = $port === '' ? $server : (string)preg_replace('~^(https?://[^/:]+)(?::\d+)?~i', \sprintf('${1}:%d', $port), $server);

            return [\sprintf('%s/7.html', $address), $port];
        }, $this->chosen($station, ''));
    }

    /** The page is one line: listeners, on air, peak, maximum, unique, bit rate, title. */
    protected function stream(string $answer, string $stream): NowPlaying
    {
        if (preg_match('~<body[^>]*>(.*?)</body>~is', ForeignText::utf8($answer), $body) !== 1) {
            throw new SourceException(SourceError::Answer);
        }
        // The title is the last field and may hold commas.
        $fields = explode(',', $body[1], 7);
        if (count($fields) !== 7 || !in_array($fields[1], ['0', '1'], true)) {
            throw new SourceException(SourceError::Answer);
        }

        return NowPlaying::from($fields[1] === '1', '', html_entity_decode($fields[6], ENT_QUOTES | ENT_HTML5, 'UTF-8'), $fields[0]);
    }
}
