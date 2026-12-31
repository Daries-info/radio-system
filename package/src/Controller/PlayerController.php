<?php

/**
 * The player, shown in the bar and in a window of its own.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller;

use Daries\Radio\Player\PlayerAccess;
use Daries\Radio\Player\PlayerPolicy;
use Daries\Radio\Player\PlayerVersion;
use Daries\Radio\Station\Station;
use Forenkern\Controller\Controller;
use Forenkern\Http\Response;

/** A page of its own without the layout: the layout would put a bar into the bar. */
final class PlayerController extends Controller
{
    public function show(): Response
    {
        $stations = new PlayerAccess($this->app)->stations();
        if ($stations === []) {
            // Not an exception: the error page has the layout and with it the bar.
            return new Response('Not found', 404, [
                'Content-Type' => 'text/plain; charset=utf-8',
                'Cache-Control' => 'no-store',
                'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'self'",
            ]);
        }
        $wanted = (int)$this->request->query('station');
        $selected = array_find($stations, static fn(Station $station): bool => $station->id === $wanted);
        $response = $this->view('daries.radio-system::player', [
            'stations' => $stations,
            'selected' => $selected ?? $stations[0],
            'window' => $this->request->query('window') === '1',
            // Else the browser chooses the station it has remembered.
            'requested' => $selected !== null,
            // Only the station which was asked for starts by itself, never another one.
            'autoplay' => $selected !== null && $this->request->query('play') === '1',
        ]);
        $current = $this->request->query('v') === new PlayerVersion($this->app)->of($stations);
        $response->headers = [
            'Content-Type' => 'text/html; charset=utf-8',
            'Cache-Control' => $current ? 'private, max-age=600' : 'no-store',
            'Content-Security-Policy' => PlayerPolicy::header($stations, $this->request->secure),
            'X-Robots-Tag' => 'noindex',
        ] + $response->headers;

        return $response;
    }
}
