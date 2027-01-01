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

use Closure;
use Daries\Radio\Library\LibraryAccess;
use Daries\Radio\Library\LibraryFilter;
use Daries\Radio\Library\TimeCode;
use Daries\Radio\Library\TitleChanges;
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
use Forenkern\View\Form;

use function Forenkern\t;

/** Search, change and remove the titles of a server. */
final class LibraryController extends Controller
{
    private const string PATH = 'admin/radio/library';
    /** Refusals of Tonveil with a text of their own. */
    private const array CODES = ['not_found', 'conflict', 'validation_failed', 'location_unavailable'];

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

    public function title(int $id, string $mid): Response
    {
        $server = $this->server($id);
        if ($this->problem($server) !== null) {
            return $this->redirect($this->path($id));
        }
        try {
            $media = $this->api($server)->find($mid);
        } catch (TonveilException $e) {
            return $this->lost($server, $e);
        }

        return $this->titlePage($server, $media, $this->form($media));
    }

    public function update(int $id, string $mid): Response
    {
        $server = $this->writable($id);
        try {
            $media = $this->api($server)->find($mid);
        } catch (TonveilException $e) {
            return $this->lost($server, $e);
        }
        if ($this->request->input('base') !== TitleChanges::fingerprint($media)) {
            return $this->titlePage($server, $media, $this->form($media), t('radio.library.changed'), 409);
        }
        $form = $this->form($media)->read($this->request);
        /** @var array<string, string> $input */
        $input = array_map(static fn(array $field): string => (string)$field['value'], $form->fields);
        $changes = TitleChanges::read($media, $input);
        foreach ($changes->errors as $field => $key) {
            $form->error($field, t($key));
        }
        if (!$form->valid) {
            return $this->titlePage($server, $media, $form, status: 422);
        }
        $path = $this->titlePath($server->id, $media->id);
        if ($changes->changes !== []) {
            try {
                $media = $this->api($server)->update($media->id, $changes->changes);
            } catch (TonveilException $e) {
                return $this->redirect($path, $this->failed($server, $e), 'error');
            }
            $this->log('edit', $server, $media);
        }

        return $this->redirect($path, t('saved'));
    }

    /** Into the bin: the file stays. */
    public function remove(int $id, string $mid): Response
    {
        return $this->change($id, $mid, 'remove', static fn(MediaApi $api) => $api->remove($mid));
    }

    public function restore(int $id, string $mid): Response
    {
        return $this->change($id, $mid, 'restore', static fn(MediaApi $api) => $api->restore($mid));
    }

    /** For good, only out of the bin. */
    public function delete(int $id, string $mid): Response
    {
        return $this->change($id, $mid, 'delete', static fn(MediaApi $api) => $api->delete($mid));
    }

    /** @param Closure(MediaApi): mixed $run */
    private function change(int $id, string $mid, string $action, Closure $run): Response
    {
        $server = $this->writable($id);
        try {
            $api = $this->api($server);
            $media = $api->find($mid);
            if ($action === 'delete' && $media->state !== 'removed') {
                return $this->redirect($this->titlePath($id, $media->id), t('radio.library.error.not_removed'), 'error');
            }
            $run($api);
        } catch (TonveilException $e) {
            return $this->lost($server, $e);
        }
        $this->log($action, $server, $media);

        return $this->redirect(
            $action === 'restore' ? $this->titlePath($id, $media->id) : $this->path($id),
            t(\sprintf('radio.library.done.%s', $action)),
        );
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

    /** A server whose titles may be changed now. */
    private function writable(int $id): Server
    {
        $server = $this->server($id);

        return $server->managesMedia() && LibraryAccess::problem($server) === null ? $server : throw new HttpException(403);
    }

    private function form(Media $media): Form
    {
        $values = TitleChanges::values($media);
        $types = [];
        foreach (Media::TYPES as $type) {
            $types[$type] = t(\sprintf('radio.library.type.%s', $type));
        }
        $form = new Form();
        $form->add('title', 'text', t('radio.library.field.title'), $values['title'], ['required' => true, 'max' => 500]);
        foreach (['artist' => 500, 'album' => 500, 'genre' => 100] as $field => $max) {
            $form->add($field, 'text', t(\sprintf('radio.library.field.%s', $field)), $values[$field], ['max' => $max]);
        }
        $form->add('year', 'text', t('radio.library.field.year'), $values['year'], ['max' => 4]);
        $form->add('type', 'select', t('radio.library.field.type'), $values['type'], ['options' => $types]);
        foreach (['start' => $media->audioStartMs, 'end' => $media->audioEndMs] as $field => $found) {
            $form->add($field, 'text', t(\sprintf('radio.library.field.%s', $field)), $values[$field], [
                'max' => 12,
                'placeholder' => 'm:ss,d',
                'help' => t('radio.library.cut_help', ['time' => $found === null ? '–' : TimeCode::format($found)]),
            ]);
        }

        return $form;
    }

    private function titlePage(Server $server, Media $media, Form $form, string $note = '', int $status = 200): Response
    {
        return $this->view('daries.radio-system::admin/library-title', [
            'server' => $server,
            'media' => $media,
            'form' => $form,
            'note' => $note,
            'base' => TitleChanges::fingerprint($media),
            'writes' => $server->managesMedia(),
            'path' => $this->titlePath($server->id, $media->id),
            'list' => $this->path($server->id),
            'duration' => $media->durationMs > 0 ? TimeCode::format($media->durationMs) : '–',
            'size' => \sprintf('%s MB', number_format($media->size / 1_048_576, 1)),
        ], $status);
    }

    /** A title which is gone is not found, other failures are told on the list. */
    private function lost(Server $server, TonveilException $e): Response
    {
        if ($e->apiCode === 'not_found' && !$e->unknown) {
            throw new HttpException(404);
        }

        return $this->redirect($this->path($server->id), $this->failed($server, $e), 'error');
    }

    private function log(string $action, Server $server, Media $media): void
    {
        $name = $media->artist === '' ? $media->title : \sprintf('%s – %s', $media->artist, $media->title);
        $this->app->adminLog->add(\sprintf('radio.library.%s', $action), \sprintf('%s · %s', $name, $server->name));
    }

    private function titlePath(int $server, string $media): string
    {
        return \sprintf('%s/title/%s', $this->path($server), $media);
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

    private function path(int $server): string
    {
        return \sprintf('%s/%d', self::PATH, $server);
    }
}
