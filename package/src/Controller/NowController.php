<?php

/**
 * What a station is playing, for the player.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller;

use Daries\Radio\Dj\OnAirDj;
use Daries\Radio\Source\StatusHttp;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Daries\Radio\Status\NowPayload;
use Daries\Radio\Status\PlayTimes;
use Daries\Radio\Status\StationNews;
use Daries\Radio\Status\StatusRefresher;
use Daries\Radio\Status\StatusStore;
use Daries\Radio\Status\TonveilReader;
use Forenkern\Controller\Controller;
use Forenkern\Http\Response;

final class NowController extends Controller
{
    /** JSON with the current title, for the player. */
    public function show(int $id): Response
    {
        $station = $this->asked($id);
        if ($station === null) {
            return $this->answer(['error' => 'not found'], 404);
        }

        return $this->answer(NowPayload::now($station, new StatusStore($this->app->db)->read($station->id, time())));
    }

    /** JSON with the current title and the ones before, for the page of a station. */
    public function recent(int $id): Response
    {
        $station = $this->asked($id);
        if ($station === null) {
            return $this->answer(['error' => 'not found'], 404);
        }
        $now = time();
        [$status, $plays] = new StationNews($this->app->db)->read($station, $now);

        $dj = new OnAirDj($this->app)->of($station, $status);

        return $this->answer(NowPayload::recent($station, $status, $plays, new PlayTimes($this->app->timezone, $now)->of(...), $dj));
    }

    /** The station, after its server was asked if it is due. Null if the visitor may not ask for it. */
    private function asked(int $id): ?Station
    {
        $stations = new Stations($this->app->db);
        $station = $stations->find($id);
        // visibleTo() and not the player list: that one leaves out stations without HTTPS.
        if ($station === null || !$station->visibleTo($this->app->user) || !$station->source->hasStatus()) {
            return null;
        }
        if (StatusHttp::available()) {
            new StatusRefresher($stations, new StatusStore($this->app->db), new StatusHttp(), TonveilReader::of($this->app))
                ->refresh([$station->id], time());
        }

        return $station;
    }

    /** @param array<string, mixed> $data */
    private function answer(array $data, int $status = 200): Response
    {
        $response = Response::json($data, $status);
        $response->headers += ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex'];

        return $response;
    }
}
