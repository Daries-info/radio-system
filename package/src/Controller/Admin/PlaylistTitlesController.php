<?php

/**
 * Adds titles to a playlist, sorts them and takes them out.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Library\BulkRun;
use Daries\Radio\Library\LibraryFilter;
use Daries\Radio\Library\PlaylistOrder;
use Daries\Radio\Library\TimeCode;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\PlaylistDetail;
use Daries\Radio\Tonveil\PlaylistKind;
use Daries\Radio\Tonveil\PlaylistsApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\Stream;
use Daries\Radio\Tonveil\TonveilException;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;

use function Forenkern\t;

final class PlaylistTitlesController extends PlaylistPages
{
    /** Saves the order and what was taken out. */
    public function save(int $id, string $pid): Response
    {
        [$server, $detail] = $this->titled($id, $pid);
        if ($detail instanceof Response) {
            return $detail;
        }
        $path = $this->playlistPath($server->id, $detail->playlist->id);
        if (count($detail->entries) > PlaylistsApi::MAX_ITEMS) {
            return $this->redirect($path, t('radio.playlist.error.too_long', ['n' => PlaylistsApi::MAX_ITEMS]), 'error');
        }
        $order = $this->request->input('base') === PlaylistOrder::fingerprint($detail->entries)
            ? PlaylistOrder::read($detail->entries, $this->request->input('order'), $this->request->input('emptied') === '1')
            : null;
        if ($order === null) {
            return $this->redirect($path, t('radio.playlist.changed'), 'error');
        }
        if (!$order->changed()) {
            return $this->redirect($path, t('saved'));
        }
        $api = $this->playlistsApi($server);
        if ($order->onlyRemoves()) {
            $playlist = $detail->playlist->id;
            $result = new BulkRun()->each($order->removed, static fn(string $entry) => $api->removeItem($playlist, $entry));
            if ($result->done !== [] || $result->unclear > 0) {
                $this->log('titles', $server, $detail->playlist->name);
            }

            return $result->refused + $result->unclear + $result->skipped === 0
                ? $this->redirect($path, t('saved'))
                : $this->redirect($path, $this->report($server, $result), 'error');
        }
        try {
            $api->replace($detail->playlist->id, $order->mediaIds());
        } catch (TonveilException $e) {
            return $this->redirect($path, $this->failed($server, $e), 'error');
        }
        $this->log('titles', $server, $detail->playlist->name);

        return $this->redirect($path, t('saved'));
    }

    /** The search for titles to add. */
    public function page(int $id, string $pid): Response
    {
        [$server, $detail] = $this->titled($id, $pid);
        if ($detail instanceof Response) {
            return $detail;
        }
        $path = $this->playlistPath($server->id, $detail->playlist->id);
        if (!$server->readsMedia()) {
            return $this->redirect($path, t('radio.server.hint.forbidden'), 'error');
        }
        $filter = $this->filter($this->request->query(...));
        try {
            $page = $this->api($server)->page($filter->search, $filter->type, '', LibraryFilter::PER_PAGE, $filter->offset(), $filter->category);
            $categories = $this->categoriesApi($server)->all();
        } catch (TonveilException $e) {
            return $this->redirect($path, $this->failed($server, $e), 'error');
        }
        if ($filter->page > $filter->pages($page->total)) {
            return $this->redirect($this->addPath($path, $filter, $filter->pages($page->total)));
        }
        $contained = array_flip($detail->mediaIds());

        return $this->view('daries.radio-system::admin/playlist-add', [
            'server' => $server,
            'playlist' => $detail->playlist,
            'filter' => $filter,
            'items' => array_map(static fn(Media $media): array => [
                'media' => $media,
                'duration' => $media->durationMs > 0 ? TimeCode::format($media->durationMs, tenths: false) : '–',
                'contained' => isset($contained[$media->id]),
            ], $page->items),
            'total' => $page->total,
            'pages' => $filter->pages($page->total),
            'types' => Media::TYPES,
            'categories' => $categories,
            'hidden' => $filter->query($filter->page),
            'path' => \sprintf('%s/add', $path),
            'back' => $path,
        ]);
    }

    public function add(int $id, string $pid): Response
    {
        [$server, $detail] = $this->titled($id, $pid);
        if ($detail instanceof Response) {
            return $detail;
        }
        if (!$server->readsMedia()) {
            throw new HttpException(403);
        }
        $filter = $this->filter(fn(string $key): string => $this->request->input(\sprintf('filter_%s', $key)));
        $path = $this->playlistPath($server->id, $detail->playlist->id);
        $back = $this->addPath($path, $filter, $filter->page);
        $ids = array_values(array_unique(array_map(strtolower(...), array_filter($this->request->list('ids'), Stream::isId(...)))));
        if ($ids === [] || count($ids) > LibraryFilter::PER_PAGE) {
            return $this->redirect($back, t('radio.playlist.error.choose'), 'error');
        }
        if (count($detail->entries) + count($ids) > PlaylistsApi::MAX_ITEMS) {
            return $this->redirect($back, t('radio.playlist.error.full', ['n' => PlaylistsApi::MAX_ITEMS]), 'error');
        }
        try {
            $this->playlistsApi($server)->add($detail->playlist->id, $ids);
        } catch (TonveilException $e) {
            return $this->redirect($back, $this->failed($server, $e), 'error');
        }
        $this->log('titles', $server, $detail->playlist->name);

        return $this->redirect($back, t('radio.playlist.done.add', ['n' => count($ids)]));
    }

    /**
     * A list of titles which the key may change.
     *
     * @return array{Server, PlaylistDetail|Response}
     */
    private function titled(int $id, string $pid): array
    {
        [$server, $detail] = $this->changed($id, $pid);
        if ($detail instanceof PlaylistDetail && $detail->playlist->kind !== PlaylistKind::Tracks) {
            throw new HttpException(404);
        }

        return [$server, $detail];
    }

    /**
     * Without a state: Tonveil takes no title from the bin.
     *
     * @param \Closure(string): string $input
     */
    private function filter(\Closure $input): LibraryFilter
    {
        $filter = LibraryFilter::read($input);

        return new LibraryFilter($filter->search, $filter->type, '', $filter->page, $filter->category);
    }

    private function addPath(string $playlist, LibraryFilter $filter, int $page): string
    {
        $query = $filter->query($page);

        return $query === [] ? \sprintf('%s/add', $playlist) : \sprintf('%s/add?%s', $playlist, http_build_query($query));
    }
}
