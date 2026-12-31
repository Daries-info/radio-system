<?php

/**
 * Asks the servers of the stations which are due.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Status;

use Daries\Radio\Source\SourceException;
use Daries\Radio\Source\StatusFetcher;
use Daries\Radio\Station\Stations;

final readonly class StatusRefresher
{
    public function __construct(private Stations $stations, private StatusStore $store, private StatusFetcher $fetcher) {}

    /** @param list<int> $ids */
    public function refresh(array $ids, int $now): void
    {
        $jobs = [];
        $addresses = [];
        foreach ($ids as $id) {
            $claim = $this->store->reserve($id, $now);
            if ($claim === null) {
                continue;
            }
            // Loaded after the reservation: the settings may have just changed.
            $station = $this->stations->find($id);
            $source = $station?->source->source();
            if ($station !== null && $source !== null) {
                $jobs[] = [$station, $source, $claim];
                $addresses = [...$addresses, ...$source->addresses($station)];
            }
        }
        if ($jobs === []) {
            return;
        }

        $answers = $this->fetcher->fetch(array_values(array_unique($addresses)));
        foreach ($jobs as [$station, $source, $claim]) {
            try {
                $this->store->succeeded($station->id, $claim, $source->read($station, $answers), $now);
            } catch (SourceException $e) {
                $this->store->failed($station->id, $claim, $e->error, $now);
            }
        }
    }
}
