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

use Daries\Radio\Source\StatusHttp;
use Daries\Radio\Station\Stations;
use Daries\Radio\Status\StatusRefresher;
use Daries\Radio\Status\StatusStore;
use Forenkern\Controller\Controller;
use Forenkern\Http\Response;

final class NowController extends Controller
{
    /** JSON with the current title. It never holds the next title or an address of the server. */
    public function show(int $id): Response
    {
        $stations = new Stations($this->app->db);
        $station = $stations->find($id);
        // visibleTo() and not the player list: that one leaves out stations without HTTPS.
        if ($station === null || !$station->visibleTo($this->app->user) || !$station->source->hasStatus()) {
            return $this->answer(['error' => 'not found'], 404);
        }
        $store = new StatusStore($this->app->db);
        if (StatusHttp::available()) {
            new StatusRefresher($stations, $store, new StatusHttp())->refresh([$station->id], time());
        }
        $status = $store->read($station->id, time());
        $data = ['online' => $status->online, 'artist' => $status->artist, 'title' => $status->title];
        if ($station->showListeners) {
            $data['listeners'] = $status->listeners;
        }

        return $this->answer($data);
    }

    /** @param array<string, mixed> $data */
    private function answer(array $data, int $status = 200): Response
    {
        $response = Response::json($data, $status);
        $response->headers += ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex'];

        return $response;
    }
}
