<?php

/**
 * Status of a Shoutcast 2 server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

use Daries\Radio\Station\Station;

/** Reads /stats of every stream number. The title which comes next is never read. */
final class Shoutcast2Source extends ForeignSource
{
    protected function streams(Station $station): array
    {
        $server = $this->server($station);

        return $server === null ? [] : array_map(
            static fn(string $number): array => [\sprintf('%s/stats?sid=%d&json=1', $server, $number), $number],
            $this->chosen($station, '1'),
        );
    }

    protected function stream(string $answer, string $stream): NowPlaying
    {
        $data = json_decode(ForeignText::utf8($answer), true);
        if (!is_array($data) || !is_numeric($data['streamstatus'] ?? null)) {
            throw new SourceException(SourceError::Answer);
        }
        $title = $data['songtitle'] ?? '';

        return NowPlaying::from((int)$data['streamstatus'] === 1, '', is_string($title) ? $title : '', $data['currentlisteners'] ?? null);
    }
}
