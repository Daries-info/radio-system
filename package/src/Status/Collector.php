<?php

/**
 * Collects history and listeners of all stations, also without visitors of the player.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Status;

use Daries\Radio\Source\SourceType;
use Daries\Radio\Source\StatusFetcher;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;

final readonly class Collector
{
    /** Seconds up to which an answer counts as a sample of the listeners. */
    private const int FRESH = 90;

    public function __construct(
        private Stations $stations,
        private StatusStore $store,
        private History $history,
        private StatusFetcher $fetcher,
        private ?TonveilReader $tonveil = null,
    ) {}

    /** @param int $keepDays days for which played titles are kept */
    public function run(int $now, int $keepDays = 90): void
    {
        $stations = $this->stations->withStatus();
        new StatusRefresher($this->stations, $this->store, $this->fetcher, $this->tonveil)
            ->refresh(array_map(static fn(Station $station): int => $station->id, $stations), $now);
        foreach ($stations as $station) {
            if ($station->source === SourceType::Tonveil) {
                $this->tonveil?->catchUp($station, $now, $keepDays);
            }
            // Also stations which a visitor has just asked for, they were not due.
            $status = $this->store->read($station->id, $now);
            if ($status->online === true && $status->listeners !== null && $status->seenAt > $now - self::FRESH) {
                $this->history->sample($station->id, $status->listeners, $now);
            }
        }
    }
}
