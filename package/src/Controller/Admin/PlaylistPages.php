<?php

/**
 * What the pages of the playlists share.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Tonveil\Playlist;
use Daries\Radio\Tonveil\PlaylistDetail;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\Stream;
use Daries\Radio\Tonveil\StreamsApi;
use Daries\Radio\Tonveil\TonveilException;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;

abstract class PlaylistPages extends ServerPages
{
    protected const string PATH = 'admin/radio/playlists';

    protected const string ERRORS = 'radio.playlist.error';

    protected const array CODES = ['not_found', 'conflict', 'validation_failed'];

    protected function mayRead(Server $server): bool
    {
        return $server->readsPlaylists();
    }

    /** A server which can be asked now. */
    protected function reachable(int $id): Server
    {
        $server = $this->server($id);

        return $this->problem($server) === null ? $server : throw new HttpException(403);
    }

    /** The playlist with its titles, or where to go if the server does not tell. */
    protected function find(Server $server, string $pid): PlaylistDetail|Response
    {
        try {
            return $this->playlistsApi($server)->find($pid);
        } catch (TonveilException $e) {
            if ($e->apiCode === 'not_found' && !$e->unknown) {
                throw new HttpException(404);
            }

            return $this->redirect($this->path($server->id), $this->failed($server, $e), 'error');
        }
    }

    /** Whether the key may change it. The default playlist is only shown. */
    protected function changes(Server $server, Playlist $playlist): bool
    {
        return !$playlist->default && $server->writesPlaylist($playlist->streamId);
    }

    /**
     * The playlist to change, if the key may.
     *
     * @return array{Server, PlaylistDetail|Response}
     */
    protected function changed(int $id, string $pid): array
    {
        $server = $this->reachable($id);
        $detail = $this->find($server, $pid);
        if ($detail instanceof PlaylistDetail && !$this->changes($server, $detail->playlist)) {
            throw new HttpException(403);
        }

        return [$server, $detail];
    }

    /** @return array<string, string>|null names of the streams by id, null if they cannot be asked for */
    protected function streamNames(Server $server): ?array
    {
        if (!$server->has('streams:read')) {
            return null;
        }
        try {
            $streams = new StreamsApi($this->client($server))->all();
        } catch (TonveilException $e) {
            $this->failed($server, $e);

            return null;
        }

        return array_column(array_map(static fn(Stream $stream): array => [$stream->id, $stream->name], $streams), 1, 0);
    }

    protected function playlistPath(int $server, string $playlist): string
    {
        return \sprintf('%s/%s', $this->path($server), $playlist);
    }

    protected function log(string $action, Server $server, string $name): void
    {
        $this->app->adminLog->add(\sprintf('radio.playlist.%s', $action), \sprintf('%s · %s', $name, $server->name));
    }
}
