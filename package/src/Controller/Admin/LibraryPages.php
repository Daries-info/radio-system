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
use Daries\Radio\Library\LibraryFilter;
use Daries\Radio\Library\RotationPlan;
use Daries\Radio\Library\UploadRun;
use Daries\Radio\Tonveil\CategoriesApi;
use Daries\Radio\Tonveil\Client;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\MediaApi;
use Daries\Radio\Tonveil\RotationApi;
use Daries\Radio\Tonveil\RotationLevel;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerFailures;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\TonveilError;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use Forenkern\Controller\Controller;
use Forenkern\Http\HttpException;
use Forenkern\View\Form;

use function Forenkern\t;

abstract class LibraryPages extends Controller
{
    protected const string PATH = 'admin/radio/library';

    /** Refusals of Tonveil with a text of their own. */
    private const array CODES = ['not_found', 'conflict', 'validation_failed', 'location_unavailable'];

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

    /** Why the server cannot be asked now, as a text. */
    protected function problem(Server $server): ?string
    {
        $problem = LibraryAccess::problem($server);

        return $problem === null ? null : t(\sprintf('radio.server.hint.%s', $problem));
    }

    /** Notes the failure at the server and tells it. */
    protected function failed(Server $server, TonveilException $e): string
    {
        if ($e->unknown) {
            return t('radio.library.unknown');
        }
        new ServerFailures($this->servers)->note($server, $e, time());

        return match (true) {
            $e->error !== TonveilError::Refused => t(\sprintf('radio.server.hint.%s', $e->error->value)),
            in_array($e->apiCode, self::CODES, true) => t(\sprintf('radio.library.error.%s', $e->apiCode)),
            default => t('radio.library.error.refused', ['code' => $e->apiCode]),
        };
    }

    protected function api(Server $server): MediaApi
    {
        return new MediaApi($this->client($server));
    }

    protected function categoriesApi(Server $server): CategoriesApi
    {
        return new CategoriesApi($this->client($server));
    }

    private function client(Server $server): Client
    {
        return new Clients($this->app->crypto, new Transport())->for($server);
    }

    protected function rotationApi(Server $server): RotationApi
    {
        return new RotationApi($this->client($server));
    }

    /** The form which puts a time into the rotation of a title. */
    protected function rotationForm(): Form
    {
        $today = gmdate('Y-m-d');
        $range = ['required' => true, 'min' => $today, 'max' => RotationPlan::add($today, 3650)];
        $levels = [];
        foreach (RotationLevel::cases() as $level) {
            $levels[$level->value] = t(\sprintf('radio.rotation.level.%s', $level->value));
        }

        return new Form()
            ->add('from', 'date', t('radio.rotation.from'), $today, $range)
            ->add('to', 'date', t('radio.rotation.to'), $today, $range)
            ->add('level', 'select', t('radio.rotation.level'), RotationLevel::High->value, ['options' => $levels]);
    }

    protected function logTitle(string $action, Server $server, Media $media): void
    {
        $name = $media->artist === '' ? $media->title : \sprintf('%s – %s', $media->artist, $media->title);
        $this->app->adminLog->add(\sprintf('radio.library.%s', $action), \sprintf('%s · %s', $name, $server->name));
    }

    protected function path(int $server): string
    {
        return \sprintf('%s/%d', self::PATH, $server);
    }

    /** The list with its search and filters. */
    protected function listPath(int $server, LibraryFilter $filter, int $page): string
    {
        $query = $filter->query($page);

        return $query === [] ? $this->path($server) : \sprintf('%s?%s', $this->path($server), http_build_query($query));
    }

    protected function titlePath(int $server, string $media): string
    {
        return \sprintf('%s/title/%s', $this->path($server), $media);
    }
}
