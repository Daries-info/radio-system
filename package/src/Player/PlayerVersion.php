<?php

/**
 * Version of the player page, so that browsers can keep it.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Player;

use Daries\Radio\Station\Station;
use Forenkern\App;

final class PlayerVersion
{
    public function __construct(private readonly App $app) {}

    /**
     * Changes with everything the player page is built from.
     *
     * @param list<Station> $stations
     */
    public function of(array $stations): string
    {
        $parts = [
            $stations,
            $this->app->language->code,
            $this->app->styles->hash(),
            $this->app->styles->scheme($this->app->user),
            $this->app->packages->find('daries.radio-system')['version'] ?? '',
            $this->app->request->secure,
            $this->app->settings->get(PlayerBar::POLL),
        ];

        return substr(hash('xxh128', json_encode($parts, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)), 0, 16);
    }
}
