<?php

/**
 * The crew area.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller;

use Daries\Radio\Crew\CrewAccess;
use Daries\Radio\Crew\LiveBoard;
use Daries\Radio\Crew\LivePayload;
use Daries\Radio\Site\RadioPage;
use Daries\Radio\Status\PlayTimes;
use Forenkern\Controller\Controller;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;

use function Forenkern\t;

final class CrewController extends Controller
{
    /** What the streams are doing. */
    public function index(): Response
    {
        if (!CrewAccess::mayView($this->app->user)) {
            throw new HttpException(403);
        }
        RadioPage::of($this->app)->showCrew();

        return $this->view('daries.radio-system::crew', ['cards' => $this->cards()]);
    }

    /**
     * The same as JSON. The route has no right of its own: a lost session gets a status
     * instead of the way to the login.
     */
    public function live(): Response
    {
        $user = $this->app->user;
        $response = CrewAccess::mayView($user)
            ? Response::json(['cards' => $this->cards()])
            : Response::json(['error' => 'no access'], $user->isGuest ? 401 : 403);
        $response->headers += ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex'];

        return $response;
    }

    /** @return list<array<string, mixed>> */
    private function cards(): array
    {
        $now = time();
        $payload = new LivePayload(t(...), new PlayTimes($this->app->timezone, $now)->clock(...));

        return array_map($payload->card(...), LiveBoard::of($this->app)->read($now));
    }
}
