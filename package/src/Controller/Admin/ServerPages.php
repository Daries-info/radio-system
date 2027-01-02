<?php

/**
 * What the pages share which manage something on a Tonveil server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Library\BulkResult;
use Daries\Radio\Library\LibraryAccess;
use Daries\Radio\Tonveil\CategoriesApi;
use Daries\Radio\Tonveil\Client;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\MediaApi;
use Daries\Radio\Tonveil\PlaylistsApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerFailures;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use Forenkern\Controller\Controller;
use Forenkern\Http\HttpException;

use function Forenkern\t;

abstract class ServerPages extends Controller
{
    /** Address of the pages of an area. */
    protected const string PATH = '';

    /** Start of the keys of the texts for refusals of Tonveil, completed by the code. */
    protected const string ERRORS = 'radio.library.error';

    /** Refusals of Tonveil with such a text. */
    protected const array CODES = ['not_found', 'conflict', 'validation_failed', 'location_unavailable'];

    protected Servers $servers { get => new Servers($this->app->db); }

    /** Whether the key of the server may see what the pages are about. */
    abstract protected function mayRead(Server $server): bool;

    /** @return list<Server> those whose key may */
    protected function readable(): array
    {
        return array_values(array_filter($this->servers->all(), $this->mayRead(...)));
    }

    protected function server(int $id): Server
    {
        $server = $this->found($this->servers->find($id));

        return $this->mayRead($server) ? $server : throw new HttpException(404);
    }

    /** Why the server cannot be asked now, as a text. */
    protected function problem(Server $server): ?string
    {
        $problem = LibraryAccess::connectionProblem($server)
            ?? ($this->mayRead($server) ? null : TonveilError::Forbidden->value);

        return $problem === null ? null : t(\sprintf('radio.server.hint.%s', $problem));
    }

    /**
     * Notes the failure at the server and tells it.
     *
     * @param string|null $texts start of the keys, if the refusal is about something else
     */
    protected function failed(Server $server, TonveilException $e, ?string $texts = null): string
    {
        if ($e->unknown) {
            return t('radio.library.unknown');
        }
        new ServerFailures($this->servers)->note($server, $e, time());

        return match (true) {
            $e->error !== TonveilError::Refused => t(\sprintf('radio.server.hint.%s', $e->error->value)),
            in_array($e->apiCode, static::CODES, true) => t(\sprintf('%s.%s', $texts ?? static::ERRORS, $e->apiCode)),
            default => t('radio.library.error.refused', ['code' => $e->apiCode]),
        };
    }

    /**
     * What a change of several things, one after the other, did.
     *
     * @param BulkResult<mixed> $result
     */
    protected function report(Server $server, BulkResult $result): string
    {
        $parts = [t('radio.bulk.done', ['n' => count($result->done)])];
        foreach (['refused' => $result->refused, 'unclear' => $result->unclear, 'skipped' => $result->skipped] as $key => $number) {
            if ($number > 0) {
                $parts[] = t(\sprintf('radio.bulk.%s', $key), ['n' => $number]);
            }
        }
        if ($result->failure !== null) {
            $parts[] = $this->failed($server, $result->failure);
        }

        return implode(' ', $parts);
    }

    protected function api(Server $server): MediaApi
    {
        return new MediaApi($this->client($server));
    }

    protected function categoriesApi(Server $server): CategoriesApi
    {
        return new CategoriesApi($this->client($server));
    }

    protected function playlistsApi(Server $server): PlaylistsApi
    {
        return new PlaylistsApi($this->client($server));
    }

    protected function client(Server $server): Client
    {
        return new Clients($this->app->crypto, new Transport())->for($server);
    }

    protected function path(int $server): string
    {
        return \sprintf('%s/%d', static::PATH, $server);
    }
}
