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
use Daries\Radio\Source\SourceType;
use Daries\Radio\Source\StatusFetcher;
use Daries\Radio\Station\Stations;

final readonly class StatusRefresher
{
    public function __construct(
        private Stations $stations,
        private StatusStore $store,
        private StatusFetcher $fetcher,
        private ?TonveilReader $tonveil = null,
    ) {}

    /** @param list<int> $ids */
    public function refresh(array $ids, int $now): void
    {
        $started = hrtime(true);
        $jobs = [];
        $addresses = [];
        $streams = [];
        foreach ($ids as $id) {
            // Tonveil is asked one station after the other, below.
            if ($this->stations->find($id)?->source === SourceType::Tonveil) {
                $streams[] = $id;
                continue;
            }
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
        if ($jobs !== []) {
            $answers = $this->fetcher->fetch(array_values(array_unique($addresses)));
            foreach ($jobs as [$station, $source, $claim]) {
                try {
                    $this->store->succeeded($station->id, $claim, $source->read($station, $answers), $now);
                } catch (SourceException $e) {
                    $this->store->failed($station->id, $claim, $e->error, $now);
                }
            }
        }
        foreach ($streams as $id) {
            $this->tonveil?->read($id, $now + intdiv(hrtime(true) - $started, 1_000_000_000));
        }
    }
}
