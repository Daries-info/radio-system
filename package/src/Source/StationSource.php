<?php

/**
 * A server which tells what it is playing.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

use Daries\Radio\Station\Station;

interface StationSource
{
    /** @return list<string> status pages to fetch, empty without a usable server address */
    public function addresses(Station $station): array;

    /**
     * @param array<string, ?string> $answers body by address, null if it could not be fetched
     * @throws SourceException
     */
    public function read(Station $station, array $answers): NowPlaying;
}
