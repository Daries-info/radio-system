<?php

/**
 * The titles of the servers in the admin panel.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Library\LibraryAccess;
use Daries\Radio\Library\LibraryFilter;
use Daries\Radio\Library\TimeCode;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\MediaApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerFailures;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use Forenkern\Controller\Controller;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;

use function Forenkern\t;

/** Search the titles of a server. */
final class LibraryController extends Controller
{
    private const string PATH = 'admin/radio/library';

    private Servers $servers { get => new Servers($this->app->db); }

    /** With a single server its titles at once. */
    public function index(): Response
    {
        $servers = $this->readable();

        return count($servers) === 1
            ? $this->redirect($this->path($servers[0]->id))
            : $this->view('daries.radio-system::admin/library-servers', ['servers' => $servers]);
    }

    public function show(int $id): Response
    {
        $server = $this->server($id);
        $filter = LibraryFilter::read($this->request->query(...));
        $items = [];
        $total = 0;
        $problem = $this->problem($server);
        if ($problem === null) {
            try {
                $page = $this->api($server)->page($filter->search, $filter->type, $filter->state, LibraryFilter::PER_PAGE, $filter->offset());
                $total = $page->total;
                $items = array_map(static fn(Media $media): array => [
                    'media' => $media,
                    'duration' => $media->durationMs > 0 ? TimeCode::format($media->durationMs, tenths: false) : '–',
                ], $page->items);
            } catch (TonveilException $e) {
                $problem = $this->failed($server, $e);
            }
        }

        return $this->view('daries.radio-system::admin/library', [
            'server' => $server,
            'others' => count($this->readable()) > 1,
            'filter' => $filter,
            'items' => $items,
            'total' => $total,
            'pages' => $filter->pages($total),
            'problem' => $problem,
            'path' => $this->path($server->id),
            'types' => Media::TYPES,
            'states' => Media::STATES,
        ]);
    }

    /** @return list<Server> those whose key may see titles */
    private function readable(): array
    {
        return array_values(array_filter($this->servers->all(), static fn(Server $server): bool => $server->readsMedia()));
    }

    private function server(int $id): Server
    {
        $server = $this->found($this->servers->find($id));

        return $server->readsMedia() ? $server : throw new HttpException(404);
    }

    private function api(Server $server): MediaApi
    {
        return new MediaApi(new Clients($this->app->crypto, new Transport())->for($server));
    }

    private function problem(Server $server): ?string
    {
        $problem = LibraryAccess::problem($server);

        return $problem === null ? null : t(\sprintf('radio.server.hint.%s', $problem));
    }

    /** Notes the failure at the server and tells it. */
    private function failed(Server $server, TonveilException $e): string
    {
        new ServerFailures($this->servers)->note($server, $e, time());

        return $e->error === TonveilError::Refused
            ? t('radio.library.error.refused', ['code' => $e->apiCode])
            : t(\sprintf('radio.server.hint.%s', $e->error->value));
    }

    private function path(int $server): string
    {
        return \sprintf('%s/%d', self::PATH, $server);
    }
}
