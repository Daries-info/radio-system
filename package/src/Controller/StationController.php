<?php

/**
 * Stations on the website.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller;

use Daries\Radio\Dj\OnAirDj;
use Daries\Radio\Site\RadioPage;
use Daries\Radio\Station\Playlist;
use Daries\Radio\Station\Quality;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Daries\Radio\Status\History;
use Daries\Radio\Status\NowPayload;
use Daries\Radio\Status\PlayTimes;
use Daries\Radio\Status\StationNews;
use Forenkern\Controller\Controller;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;

/** Overview, page of a station, its title history and its playlist file. */
final class StationController extends Controller
{
    private Stations $stations { get => new Stations($this->app->db); }

    public function index(): Response
    {
        if (!$this->app->user->can(Station::VIEW)) {
            return $this->app->user->isGuest ? $this->login('radio') : throw new HttpException(404);
        }
        $stations = $this->stations->visibleTo($this->app->user);

        return count($stations) === 1 ? $this->redirect($stations[0]->path()) : $this->overview($stations);
    }

    /**
     * The radio as start page. Forenkern checks the right before. A single station is shown
     * at once, a redirect would leave the start page.
     */
    public function home(): Response
    {
        $stations = $this->stations->visibleTo($this->app->user);

        return count($stations) === 1 ? $this->station($stations[0]) : $this->overview($stations);
    }

    public function show(string $slug): Response
    {
        preg_match('/^(\d{1,18})(?:-|\z)/', $slug, $parts);
        // Access comes first: redirecting an old address would give away the name of a hidden station.
        $station = $this->open((int)($parts[1] ?? 0));
        if ($station instanceof Response) {
            return $station;
        }
        if (\sprintf('radio/station/%s', $slug) !== $station->path()) {
            return $this->redirect($station->path());
        }

        return $this->station($station);
    }

    /** @param list<Station> $stations */
    private function overview(array $stations): Response
    {
        RadioPage::of($this->app)->show();

        return $this->view('daries.radio-system::stations', ['stations' => $stations]);
    }

    private function station(Station $station): Response
    {
        $user = $this->app->user;
        $visible = $station->visibleTo($user);
        $playable = $station->playable($this->request->secure) !== [];
        $now = time();
        [$status, $plays] = new StationNews($this->app->db)->read($station, $now);
        RadioPage::of($this->app)->showStation();

        return $this->view('daries.radio-system::station', [
            'station' => $station,
            'preview' => !$visible,
            // The player only offers what the visitor may see.
            'playable' => $visible && $playable,
            'externalOnly' => !$playable && $station->addresses() !== [],
            'status' => $station->source->hasStatus() ? $status : null,
            'dj' => new OnAirDj($this->app)->of($station, $status),
            // A preview must not ask: radio/now answers those only who see the station.
            'live' => $visible && $station->source->hasStatus(),
            'plays' => NowPayload::plays($plays, new PlayTimes($this->app->timezone, $now)->of(...)),
            // With one visible station the overview leads straight back.
            'overview' => $user->can(Station::VIEW) && count($this->stations->visibleTo($user)) !== 1,
        ]);
    }

    /** The played titles, 24 hours on each page. */
    public function history(int $id): Response
    {
        $station = $this->open($id, '/history');
        if ($station instanceof Response) {
            return $station;
        }
        if (!$station->hasHistory()) {
            throw new HttpException(404);
        }
        // Older titles are deleted, there is nothing to page through.
        $pages = min($station->historyDays, (int)$this->app->settings->get(History::KEEP_PLAYS));
        $wanted = $this->request->query('page', '1');
        $page = preg_match('/^[1-9]\d{0,3}\z/', $wanted) === 1 ? (int)$wanted : 0;
        if ($page < 1 || $page > $pages) {
            throw new HttpException(404);
        }
        $now = time();
        $to = $now - ($page - 1) * 86400;
        // The first page includes the title which starts this second.
        $plays = new History($this->app->db)->between($station->id, $to - 86400, $page === 1 ? $now + 1 : $to);
        $times = new PlayTimes($this->app->timezone, $now);
        RadioPage::of($this->app)->show();

        return $this->view('daries.radio-system::history', [
            'station' => $station,
            'preview' => !$station->visibleTo($this->app->user),
            'days' => array_map(static fn(array $list): array => [
                'heading' => $times->heading($list[0]->startedAt),
                'plays' => NowPayload::plays($list, $times->clock(...)),
            ], $times->byDate($plays)),
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    /** M3U file for external players. An unknown or missing quality gives the normal one. */
    public function listen(int $id): Response
    {
        $station = $this->open($id);
        if ($station instanceof Response) {
            return $station;
        }
        $address = $station->address(Quality::tryFrom($this->request->query('quality')) ?? Quality::Normal)
            ?? throw new HttpException(404);
        $slug = $station->slug();

        return new Response(Playlist::m3u($station->title, $address), 200, [
            'Content-Type' => Playlist::TYPE,
            'Content-Disposition' => \sprintf('attachment; filename="%s.m3u"', $slug === '' ? 'radio' : $slug),
        ]);
    }

    /** The station, or the way to the login for a guest who may get access there. */
    private function open(int $id, string $subpage = ''): Station|Response
    {
        $station = $this->found($this->stations->find($id));
        $user = $this->app->user;
        if ($station->visibleTo($user) || $user->can(Station::MANAGE)) {
            return $station;
        }

        // The target carries the number only, not the name of the station.
        return $user->isGuest && $station->openToMembers()
            ? $this->login(\sprintf('radio/station/%d%s', $station->id, $subpage))
            : throw new HttpException(404);
    }

    private function login(string $target): Response
    {
        return Response::redirect($this->app->url('login', ['to' => $target]));
    }
}
