<?php

/**
 * Fetches status pages of radio servers.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Source;

interface StatusFetcher
{
    /**
     * @param list<string> $addresses
     * @return array<string, ?string> body by address, null if it could not be fetched
     */
    public function fetch(array $addresses): array;
}
