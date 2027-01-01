<?php

/**
 * What the pages of the library share.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Library\LibraryAccess;
use Daries\Radio\Library\UploadRun;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\MediaApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\Transport;
use Forenkern\Controller\Controller;
use Forenkern\Http\HttpException;

abstract class LibraryPages extends Controller
{
    protected const string PATH = 'admin/radio/library';

    protected Servers $servers { get => new Servers($this->app->db); }

    /** Whether uploads get handed over on this website. */
    protected bool $available { get => UploadRun::available((string)$this->app->settings->get('system.cron')); }

    /** @return list<Server> those whose key may see titles */
    protected function readable(): array
    {
        return array_values(array_filter($this->servers->all(), static fn(Server $server): bool => $server->readsMedia()));
    }

    protected function server(int $id): Server
    {
        $server = $this->found($this->servers->find($id));

        return $server->readsMedia() ? $server : throw new HttpException(404);
    }

    /** A server whose key may change titles, whether it can be reached now or not. */
    protected function managed(int $id): Server
    {
        $server = $this->server($id);

        return $server->managesMedia() ? $server : throw new HttpException(403);
    }

    /** A server whose titles may be changed now. */
    protected function writable(int $id): Server
    {
        $server = $this->managed($id);

        return LibraryAccess::problem($server) === null ? $server : throw new HttpException(403);
    }

    protected function api(Server $server): MediaApi
    {
        return new MediaApi(new Clients($this->app->crypto, new Transport())->for($server));
    }

    protected function path(int $server): string
    {
        return \sprintf('%s/%d', self::PATH, $server);
    }

    protected function titlePath(int $server, string $media): string
    {
        return \sprintf('%s/title/%s', $this->path($server), $media);
    }
}
