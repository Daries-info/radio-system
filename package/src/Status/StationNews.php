<?php

/**
 * What a station is playing and has just played.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Status;

use Daries\Radio\Station\Station;
use Forenkern\Database\Connection;

final readonly class StationNews
{
    /** Earlier titles on the page of a station. */
    private const int RECENT = 10;

    public function __construct(private Connection $db) {}

    /**
     * From what is stored, no server is asked. Without history the list is empty.
     *
     * @return array{Status, list<Play>}
     */
    public function read(Station $station, int $now): array
    {
        // The plays first: a title which starts in between must not be listed as an earlier one.
        $plays = $station->hasHistory() ? new History($this->db)->recent($station->id, self::RECENT + 1) : [];
        $status = new StatusStore($this->db)->read($station->id, $now);

        return [$status, History::earlier($plays, $status, self::RECENT)];
    }
}
