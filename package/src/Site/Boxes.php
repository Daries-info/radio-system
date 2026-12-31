<?php

/**
 * What the boxes of Forenkern know about the radio.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Site;

use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Daries\Radio\Status\StatusStore;
use Forenkern\App;
use Forenkern\Package\Registrar;
use Forenkern\User\User;

use function Forenkern\t;

/** The pages which boxes can be assigned to, and the line in the statistics box. */
final readonly class Boxes
{
    private const string OVERVIEW = 'daries.radio-system.index';

    private const string STATION = 'daries.radio-system.station.';

    public function __construct(private App $app) {}

    public function register(Registrar $register): void
    {
        $register->spots('radio.title', $this->options(...), $this->here(...));
        $register->stat('radio.stat.listeners', $this->listeners(...));
    }

    private function stations(): Stations
    {
        return new Stations($this->app->db);
    }

    /**
     * For the admin panel only, which therefore lists every station.
     *
     * @return list<array{key: string, label: string, depth?: int, path?: string}>
     */
    private function options(): array
    {
        $options = [['key' => self::OVERVIEW, 'label' => t('radio.spot.overview'), 'path' => 'radio']];
        foreach ($this->stations()->all() as $station) {
            $options[] = ['key' => self::STATION . $station->id, 'label' => $station->title, 'depth' => 1, 'path' => $station->path()];
        }

        return $options;
    }

    /**
     * Nothing for what the visitor may not see: a box would give away where it belongs.
     *
     * @return list<string>
     */
    private function here(string $path): array
    {
        $user = $this->app->user;
        if ($path === 'radio') {
            if (!$user->can(Station::VIEW)) {
                return [];
            }
            $visible = $this->stations()->visibleTo($user);

            // A single station takes the place of the overview, as start page too.
            return count($visible) === 1 ? [self::OVERVIEW, self::STATION . $visible[0]->id] : [self::OVERVIEW];
        }
        if (preg_match('~^radio/station/(\d{1,18})(?:-[a-z0-9-]*|(/history))?$~', $path, $parts) !== 1) {
            return [];
        }
        $station = $this->stations()->find((int)$parts[1]);
        if ($station === null || !$station->visibleTo($user) || (isset($parts[2]) && !$station->hasHistory())) {
            return [];
        }

        return [self::STATION . $station->id];
    }

    /** Listeners of the stations which guests see: the box shows everybody the same number. */
    private function listeners(): int
    {
        $store = new StatusStore($this->app->db);
        $now = time();
        $sum = 0;
        foreach ($this->stations()->visibleTo(User::guest($this->app)) as $station) {
            if ($station->showListeners && $station->source->hasStatus()) {
                $sum += $store->read($station->id, $now)->listeners ?? 0;
            }
        }

        return $sum;
    }
}
