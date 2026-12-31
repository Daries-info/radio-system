<?php

/**
 * Entry point of the radio system package.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio;

use Daries\Radio\Controller\Admin\StationController as AdminStationController;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Forenkern\App;
use Forenkern\Package\Registrar;
use Forenkern\User\Permission;

use function Forenkern\t;

final class Plugin implements \Forenkern\Package\Plugin
{
    /** Runs on every request: register only, no database queries. */
    public function boot(Registrar $register): void
    {
        $register->permission(new Permission('daries.radio-system.view', 'radio', guests: true, members: true));
        $register->permission(new Permission('daries.radio-system.stations', 'admin'));

        $this->administration($register, $register->app);
    }

    private function administration(Registrar $register, App $app): void
    {
        $manage = Station::MANAGE;
        $register->adminMenu('content', 'radio/stations', 'radio.stations', 'music', $manage);
        $register->adminGet('radio/stations', [AdminStationController::class, 'index'], $manage);
        $register->adminGet('radio/stations/new', [AdminStationController::class, 'create'], $manage);
        $register->adminPost('radio/stations/new', [AdminStationController::class, 'store'], $manage);
        $register->adminGet('radio/stations/{id}', [AdminStationController::class, 'edit'], $manage);
        $register->adminPost('radio/stations/{id}', [AdminStationController::class, 'update'], $manage);
        $register->adminPost('radio/stations/{id}/delete', [AdminStationController::class, 'delete'], $manage);
        $register->check(static fn(): ?array => $app->user->can($manage) && new Stations($app->db)->activeCount() === 0
            ? ['text' => t('radio.check.no_station'), 'path' => 'admin/radio/stations']
            : null);
    }
}
