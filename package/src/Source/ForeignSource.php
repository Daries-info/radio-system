<?php

/**
 * Common parts of the sources which read status pages.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

use Daries\Radio\Station\Station;
use Daries\Radio\Station\StreamAddress;

/**
 * A station can have several streams on its server, for example one per quality. The first
 * one gives the title, the listeners of all of them are added up.
 */
abstract class ForeignSource implements StationSource
{
    public function addresses(Station $station): array
    {
        return array_values(array_unique(array_column($this->streams($station), 0)));
    }

    public function read(Station $station, array $answers): NowPlaying
    {
        $first = null;
        $listeners = 0;
        $complete = true;
        foreach ($this->streams($station) as $number => [$address, $stream]) {
            try {
                $answer = $answers[$address] ?? throw new SourceException(SourceError::Unreachable);
                $reading = $this->stream($answer, $stream);
            } catch (SourceException $e) {
                if ($number === 0) {
                    throw $e;
                }
                $complete = false;
                continue;
            }
            $first ??= $reading;
            $complete = $complete && $reading->listeners !== null;
            $listeners += $reading->listeners ?? 0;
        }
        if ($first === null) {
            throw new SourceException(SourceError::Address);
        }

        // A part of the sum would look like a loss of listeners.
        return new NowPlaying($first->online, $first->artist, $first->title, $complete ? $listeners : null);
    }

    /** @return list<array{string, string}> per stream the status page and the stream within it */
    abstract protected function streams(Station $station): array;

    /** @throws SourceException */
    abstract protected function stream(string $answer, string $stream): NowPlaying;

    /** Address of the server without a slash at the end, null without a usable one. */
    protected function server(Station $station): ?string
    {
        if ($station->statusUrl !== '') {
            return StatusAddress::isServer($station->statusUrl) ? rtrim($station->statusUrl, '/') : null;
        }
        if (StreamAddress::error($station->urlNormal) !== null || preg_match('~^https?://[^/?#]+~i', $station->urlNormal, $origin) !== 1) {
            return null;
        }

        return $origin[0];
    }

    /** @return list<string> the entered streams, else the fallback */
    protected function chosen(Station $station, string $fallback): array
    {
        $streams = StatusAddress::streams($station->source, $station->statusStreams);

        return match ($streams) {
            null => [],
            [] => [$fallback],
            default => $streams,
        };
    }
}
