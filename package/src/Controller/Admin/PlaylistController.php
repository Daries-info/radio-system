<?php

/**
 * The playlists of a server in the admin panel.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Library\LibraryAccess;
use Daries\Radio\Library\PlaylistChanges;
use Daries\Radio\Library\PlaylistOrder;
use Daries\Radio\Library\PlaylistRuntime;
use Daries\Radio\Library\TimeCode;
use Daries\Radio\Tonveil\Category;
use Daries\Radio\Tonveil\MediaApi;
use Daries\Radio\Tonveil\Playlist;
use Daries\Radio\Tonveil\PlaylistDetail;
use Daries\Radio\Tonveil\PlaylistEntry;
use Daries\Radio\Tonveil\PlaylistKind;
use Daries\Radio\Tonveil\PlaylistsApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\TonveilException;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;
use Forenkern\View\Form;

use function Forenkern\t;

final class PlaylistController extends PlaylistPages
{
    private const int MAX_NAME = 100;

    /** A page of 500 titles may be more than the usual answer. */
    private const int MAX_PAGE_BYTES = 4 * 1024 * 1024;

    /** With a single server its playlists at once. */
    public function index(): Response
    {
        $servers = $this->readable();

        return count($servers) === 1
            ? $this->redirect($this->path($servers[0]->id))
            : $this->view('daries.radio-system::admin/playlist-servers', ['servers' => $servers]);
    }

    public function show(int $id): Response
    {
        $server = $this->server($id);
        $problem = $this->problem($server);
        $rows = [];
        if ($problem === null) {
            try {
                $playlists = $this->playlistsApi($server)->all();
            } catch (TonveilException $e) {
                $problem = $this->failed($server, $e);
                $playlists = [];
            }
            if ($playlists !== []) {
                $categories = $this->categories($server);
                $streams = $this->streamNames($server);
                foreach ($playlists as $playlist) {
                    $rows[] = [
                        'playlist' => $playlist,
                        'content' => $this->content($playlist, $categories),
                        'empty' => $this->isEmpty($playlist, $categories),
                        'owner' => $this->owner($playlist, $streams),
                        'url' => $this->playlistPath($server->id, $playlist->id),
                    ];
                }
            }
        }

        return $this->view('daries.radio-system::admin/playlists', [
            'server' => $server,
            'others' => count($this->readable()) > 1,
            'rows' => $rows,
            'problem' => $problem,
            'creates' => $server->createsPlaylists(),
            'path' => $this->path($server->id),
            'words' => $this->words(),
        ]);
    }

    public function create(int $id): Response
    {
        $server = $this->creating($id);
        $source = $this->source($server, $this->request->query('copy'));
        if ($source instanceof Response) {
            return $source;
        }
        $kind = $source === null ? $this->kind($this->request->query('kind')) : $source->playlist->kind;
        $categories = $this->categories($server);
        if ($kind === PlaylistKind::Categories && $categories === null) {
            return $this->redirect($this->path($server->id), t('radio.library.error.categories'), 'error');
        }
        $form = $this->form(
            $server,
            $kind,
            $this->streamNames($server),
            $categories,
            $source === null ? '' : mb_substr(t('radio.playlist.copy_name', ['name' => $source->playlist->name]), 0, self::MAX_NAME),
            $source?->playlist->streamId ?? '',
            $source?->playlist->shuffle ?? false,
            $source?->playlist->categoryIds ?? [],
        );

        return $this->createPage($server, $kind, $form, $source);
    }

    public function store(int $id): Response
    {
        $server = $this->creating($id);
        $source = $this->source($server, $this->request->input('copy'));
        if ($source instanceof Response) {
            return $source;
        }
        $kind = $source === null ? $this->kind($this->request->input('kind')) : $source->playlist->kind;
        $categories = $this->categories($server);
        if ($kind === PlaylistKind::Categories && $categories === null) {
            return $this->redirect($this->path($server->id), t('radio.library.error.categories'), 'error');
        }
        $form = $this->form($server, $kind, $this->streamNames($server), $categories, '', '', false, [])->read($this->request);
        // Without the field the playlist would be shared, which a restricted key cannot create.
        if (!isset($form->fields['stream']) && !$server->writesPlaylist(null)) {
            return $this->redirect($this->path($server->id), t('radio.playlist.error.streams'), 'error');
        }
        if (!$form->valid) {
            return $this->createPage($server, $kind, $form, $source, 422);
        }
        $data = ['name' => (string)$form->get('name'), 'kind' => $kind->value];
        if (isset($form->fields['stream']) && $form->get('stream') !== '') {
            $data['stream_id'] = (string)$form->get('stream');
        }
        if ($kind === PlaylistKind::Categories) {
            $data['category_ids'] = $form->get('categories');
        } else {
            $data['shuffle'] = (bool)$form->get('shuffle');
            if ($source !== null) {
                $media = $this->copied($source);
                if (count($media) > PlaylistsApi::MAX_ITEMS) {
                    return $this->redirect($this->playlistPath($server->id, $source->playlist->id), t('radio.playlist.error.too_long', ['n' => PlaylistsApi::MAX_ITEMS]), 'error');
                }
                $data['media_ids'] = $media;
            }
        }
        try {
            $created = $this->playlistsApi($server)->create($data)->playlist;
        } catch (TonveilException $e) {
            return $this->redirect($this->path($server->id), $this->failed($server, $e), 'error');
        }
        $this->log('create', $server, $created->name);

        return $this->redirect($this->playlistPath($server->id, $created->id), t('radio.playlist.done.create'));
    }

    public function edit(int $id, string $pid): Response
    {
        $server = $this->reachable($id);
        $detail = $this->find($server, $pid);
        if ($detail instanceof Response) {
            return $detail;
        }
        $categories = $this->categories($server);
        $streams = $this->streamNames($server);

        return $this->editPage($server, $detail, $categories, $streams, $this->settings($server, $detail->playlist, $streams, $categories));
    }

    public function update(int $id, string $pid): Response
    {
        [$server, $detail] = $this->changed($id, $pid);
        if ($detail instanceof Response) {
            return $detail;
        }
        $playlist = $detail->playlist;
        $path = $this->playlistPath($server->id, $playlist->id);
        $categories = $this->categories($server);
        $streams = $this->streamNames($server);
        // Fields which the page did not have must not be read: they would be empty.
        $hadCategories = $this->request->input('has_categories') === '1';
        $hadStream = $this->request->input('has_stream') === '1';
        if ($hadCategories && $categories === null || $hadStream && $streams === null) {
            return $this->redirect($path, t($streams === null && $hadStream ? 'radio.playlist.error.streams' : 'radio.library.error.categories'), 'error');
        }
        $form = $this->settings($server, $playlist, $hadStream ? $streams : null, $hadCategories ? $categories : null)->read($this->request);
        if (!$form->valid) {
            return $this->editPage($server, $detail, $categories, $streams, $form, 422);
        }
        $input = ['name' => (string)$form->get('name')];
        if (isset($form->fields['stream'])) {
            $input['stream'] = (string)$form->get('stream');
        }
        if (isset($form->fields['shuffle'])) {
            $input['shuffle'] = (bool)$form->get('shuffle');
        }
        if (isset($form->fields['categories'])) {
            /** @var list<string> $checked */
            $checked = $form->get('categories');
            $input['categories'] = $checked;
        }
        $changes = PlaylistChanges::read($playlist, $input);
        if ($changes !== []) {
            try {
                $playlist = $this->playlistsApi($server)->update($playlist->id, $changes)->playlist;
            } catch (TonveilException $e) {
                return $this->redirect($path, $this->failed($server, $e), 'error');
            }
            $this->log('edit', $server, $playlist->name);
        }

        return $this->redirect($path, t('saved'));
    }

    public function delete(int $id, string $pid): Response
    {
        [$server, $detail] = $this->changed($id, $pid);
        if ($detail instanceof Response) {
            return $detail;
        }
        try {
            $this->playlistsApi($server)->delete($detail->playlist->id);
        } catch (TonveilException $e) {
            return $this->redirect($this->playlistPath($server->id, $detail->playlist->id), $this->failed($server, $e), 'error');
        }
        $this->log('delete', $server, $detail->playlist->name);

        return $this->redirect($this->path($server->id), t('radio.playlist.done.delete'));
    }

    /**
     * How long playlists and the titles of categories run, for the script of the pages.
     * With "lists", each list of titles too.
     */
    public function durations(int $id): Response
    {
        $server = $this->reachable($id);
        $until = time() + PlaylistRuntime::SECONDS;
        $lists = [];
        $groups = null;
        try {
            if ($this->request->query('lists') === '1') {
                $api = $this->playlistsApi($server);
                $lists = PlaylistRuntime::lists($api, $api->all());
            }
            if ($server->readsMedia()) {
                $media = new MediaApi($this->client($server)->allowing(self::MAX_PAGE_BYTES));
                $groups = PlaylistRuntime::categories($media, seconds: max(0, $until - time()));
            }
        } catch (TonveilException $e) {
            $this->failed($server, $e);
        }

        return Response::json(['groups' => $groups, 'lists' => $lists]);
    }

    private static function amount(string $unit, int|string $number): string
    {
        return t(\sprintf('radio.duration.%s', $unit), ['n' => $number]);
    }

    /** The texts with which the script writes a running time, for one and for many. */
    private function words(): string
    {
        $words = [];
        foreach (array_keys(TimeCode::UNITS) as $unit) {
            $words[$unit] = [self::amount($unit, 1), self::amount($unit, '#')];
        }
        $words['line'] = [t('radio.playlist.runtime.value', ['n' => 1]), t('radio.playlist.runtime.value', ['n' => '#'])];

        return json_encode($words, JSON_THROW_ON_ERROR);
    }

    /** A server on which playlists may be created now. */
    private function creating(int $id): Server
    {
        $server = $this->reachable($id);

        return $server->createsPlaylists() ? $server : throw new HttpException(403);
    }

    private function source(Server $server, string $pid): PlaylistDetail|Response|null
    {
        return $pid === '' ? null : $this->find($server, $pid);
    }

    private function kind(string $value): PlaylistKind
    {
        return PlaylistKind::tryFrom($value) ?? throw new HttpException(404);
    }

    /** @return list<string> the titles a copy gets, without those in the bin */
    private function copied(PlaylistDetail $source): array
    {
        $kept = array_filter($source->entries, static fn(PlaylistEntry $entry): bool => $entry->media->state !== 'removed');

        return array_values(array_map(static fn(PlaylistEntry $entry): string => $entry->media->id, $kept));
    }

    /** @return array<string, Category>|null null if they cannot be asked for */
    private function categories(Server $server): ?array
    {
        if (!$server->readsMedia()) {
            return null;
        }
        try {
            return $this->categoriesApi($server)->all();
        } catch (TonveilException $e) {
            $this->failed($server, $e);

            return null;
        }
    }

    /** @param array<string, Category>|null $categories */
    private function content(Playlist $playlist, ?array $categories): string
    {
        if ($playlist->kind === PlaylistKind::Tracks) {
            return t('radio.playlist.titles', ['n' => $playlist->count]);
        }
        $names = array_map(
            static fn(Category $category): string => $category->name,
            array_filter($categories ?? [], static fn(Category $category): bool => in_array($category->id, $playlist->categoryIds, true)),
        );

        return $names === [] ? '–' : implode(', ', $names);
    }

    /** @param array<string, Category>|null $categories */
    private function isEmpty(Playlist $playlist, ?array $categories): bool
    {
        if ($playlist->kind === PlaylistKind::Tracks) {
            return $playlist->count === 0;
        }

        return $categories !== null && !array_any(
            $categories,
            static fn(Category $category): bool => $category->count > 0 && in_array($category->id, $playlist->categoryIds, true),
        );
    }

    /** @param array<string, string>|null $streams */
    private function owner(Playlist $playlist, ?array $streams): string
    {
        return $playlist->streamId === null ? t('radio.playlist.all_streams') : $streams[$playlist->streamId] ?? t('radio.playlist.one_stream');
    }

    /**
     * @param array<string, string>|null $streams
     * @param array<string, Category>|null $categories
     */
    private function settings(Server $server, Playlist $playlist, ?array $streams, ?array $categories): Form
    {
        return $this->form(
            $server,
            $playlist->kind,
            $streams,
            $categories,
            $playlist->name,
            $playlist->streamId ?? '',
            $playlist->shuffle,
            $playlist->categoryIds,
            true,
        );
    }

    /**
     * Streams and categories which cannot be asked for get no field.
     *
     * @param array<string, string>|null $streams
     * @param array<string, Category>|null $categories
     * @param string $stream "" for all
     * @param list<string> $checked
     */
    private function form(
        Server $server,
        PlaylistKind $kind,
        ?array $streams,
        ?array $categories,
        string $name,
        string $stream,
        bool $shuffle,
        array $checked,
        bool $existing = false,
    ): Form {
        $form = new Form()->add('name', 'text', t('radio.playlist.name'), $name, ['required' => true, 'max' => self::MAX_NAME]);
        if ($streams !== null) {
            $options = $server->writesPlaylist(null) ? ['' => t('radio.playlist.all_streams')] : [];
            $options += array_filter($streams, $server->writesPlaylist(...), ARRAY_FILTER_USE_KEY);
            // A stored stream which is not offered must not be replaced by another one unnoticed.
            if ($options !== [] && (!$existing || isset($options[$stream]))) {
                $form->add('stream', 'select', t('radio.playlist.stream'), isset($options[$stream]) ? $stream : array_key_first($options), ['options' => $options]);
            }
        }
        if ($kind === PlaylistKind::Tracks) {
            $form->add('shuffle', 'bool', t('radio.playlist.shuffle'), $shuffle);
        } elseif ($categories !== null) {
            $form->add('categories', 'checks', t('radio.library.categories'), $checked, [
                'options' => array_map(static fn(Category $category): string => $category->name, $categories),
                'required' => true,
            ]);
        }

        return $form;
    }

    private function createPage(Server $server, PlaylistKind $kind, Form $form, ?PlaylistDetail $source, int $status = 200): Response
    {
        return $this->view('daries.radio-system::admin/playlist-new', [
            'server' => $server,
            'kind' => $kind,
            'form' => $form,
            'source' => $source?->playlist,
            'list' => $this->path($server->id),
            'words' => $this->words(),
        ], $status);
    }

    /**
     * @param array<string, Category>|null $categories
     * @param array<string, string>|null $streams
     */
    private function editPage(
        Server $server,
        PlaylistDetail $detail,
        ?array $categories,
        ?array $streams,
        Form $form,
        int $status = 200,
    ): Response {
        $playlist = $detail->playlist;

        return $this->view('daries.radio-system::admin/playlist', [
            'server' => $server,
            'playlist' => $playlist,
            'content' => $this->content($playlist, $categories),
            'owner' => $this->owner($playlist, $streams),
            'form' => $form,
            'changes' => $this->changes($server, $playlist),
            'creates' => $server->createsPlaylists(),
            'list' => $this->path($server->id),
            'path' => $this->playlistPath($server->id, $playlist->id),
            'runtime' => $playlist->kind === PlaylistKind::Categories && $server->readsMedia(),
            'words' => $this->words(),
        ] + $this->titles($server, $detail), $status);
    }

    /**
     * The titles of a list of titles as the page shows them.
     *
     * @return array<string, mixed>
     */
    private function titles(Server $server, PlaylistDetail $detail): array
    {
        if ($detail->playlist->kind !== PlaylistKind::Tracks) {
            return ['entries' => null];
        }
        $links = $server->readsMedia() && $this->app->user->can(LibraryAccess::MANAGE);
        $changes = $this->changes($server, $detail->playlist);
        $total = TimeCode::total($detail->durationMs());

        return [
            'entries' => array_map(static fn(PlaylistEntry $entry): array => [
                'id' => $entry->id,
                'name' => $entry->media->artist === '' ? $entry->media->title : \sprintf('%s – %s', $entry->media->artist, $entry->media->title),
                'duration' => $entry->media->durationMs > 0 ? TimeCode::format($entry->media->durationMs, tenths: false) : '–',
                'state' => $entry->media->state,
                'url' => $links ? \sprintf('admin/radio/library/%d/title/%s', $server->id, $entry->media->id) : null,
            ], $detail->entries),
            'total' => implode(' ', array_map(self::amount(...), array_keys($total), $total)),
            'adds' => $changes && $server->readsMedia(),
            'sortable' => $changes && count($detail->entries) <= PlaylistsApi::MAX_ITEMS,
            'tooLong' => count($detail->entries) > PlaylistsApi::MAX_ITEMS,
            'max' => PlaylistsApi::MAX_ITEMS,
            'binned' => array_any($detail->entries, static fn(PlaylistEntry $entry): bool => $entry->media->state === 'removed'),
            'base' => PlaylistOrder::fingerprint($detail->entries),
            'order' => implode(',', array_column($detail->entries, 'id')),
        ];
    }
}
