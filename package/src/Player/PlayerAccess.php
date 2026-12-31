<?php

/**
 * Who gets a player, and for which stations.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Player;

use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Forenkern\App;

final class PlayerAccess
{
    public function __construct(private readonly App $app) {}

    /**
     * Stations which the visitor may see and the browser can play.
     *
     * @return list<Station>
     */
    public function stations(): array
    {
        if (!$this->app->user->can(Station::VIEW)) {
            return [];
        }
        $secure = $this->app->request->secure;

        return array_values(array_filter(
            new Stations($this->app->db)->visibleTo($this->app->user),
            static fn(Station $station): bool => $station->playable($secure) !== [],
        ));
    }
}
