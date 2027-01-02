<?php

/**
 * Fills the local test Tonveil with playlists of the demo titles and categories. Only once,
 * so that changes by hand stay. Development only, not part of the package.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

use Daries\Radio\Library\LibraryAccess;
use Daries\Radio\Tonveil\CategoriesApi;
use Daries\Radio\Tonveil\Category;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\MediaApi;
use Daries\Radio\Tonveil\Playlist;
use Daries\Radio\Tonveil\PlaylistsApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\StreamsApi;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use Forenkern\App;

final class DemoPlaylists
{
    public function __construct(private readonly App $app) {}

    /** Number of added playlists. */
    public function run(): int
    {
        $server = array_find(new Servers($this->app->db)->all(), static fn(Server $server): bool => $server->name === 'Test-Tonveil');
        if ($server === null || LibraryAccess::problem($server) !== null || !$server->writesPlaylist(null)) {
            return 0;
        }
        $client = new Clients($this->app->crypto, new Transport())->for($server);
        try {
            $api = new PlaylistsApi($client);
            $playlists = $this->playlists(new MediaApi($client), new CategoriesApi($client), new StreamsApi($client));
            $existing = array_column(array_values($api->all()), 'name');
            if (array_intersect($existing, array_column($playlists, 'name')) !== []) {
                return 0;
            }
            foreach ($playlists as $playlist) {
                $api->create($playlist);
            }

            return count($playlists);
        } catch (TonveilException $e) {
            throw new RuntimeException(\sprintf('The demo playlists cannot be added: %s', $e->getMessage()), previous: $e);
        }
    }

    /** @return list<array<string, mixed>> */
    private function playlists(MediaApi $media, CategoriesApi $categories, StreamsApi $streams): array
    {
        $music = array_column($media->page(type: 'music', state: 'ready', limit: 200)->items, 'id');
        $spots = array_column(
            array_filter($media->page(state: 'ready', limit: 200)->items, static fn(Media $title): bool => $title->type !== 'music'),
            'id',
        );
        $ids = array_column(array_values(array_filter(
            $categories->all(),
            static fn(Category $category): bool => in_array($category->name, ['Morgenprogramm', 'Neuvorstellungen'], true),
        )), 'id');
        $playlists = [
            ['name' => 'Nachtfahrt', 'kind' => 'tracks', 'shuffle' => true, 'media_ids' => array_slice($music, 0, 14)],
            ['name' => 'Wunschkonzert', 'kind' => 'tracks'],
        ];
        if ($ids !== []) {
            $playlists[] = ['name' => 'Frühstart am Hafen', 'kind' => 'categories', 'category_ids' => $ids];
        }
        $stream = $streams->all()[0] ?? null;
        if ($stream !== null) {
            $playlists[] = ['name' => 'Vinylstunde', 'kind' => 'tracks', 'stream_id' => $stream->id, 'media_ids' => array_slice($music, 14, 9)];
        }
        if ($spots !== []) {
            // A title may be in a list more than once.
            $playlists[] = ['name' => 'Jingles und Spots', 'kind' => 'tracks', 'media_ids' => [...$spots, $spots[0]]];
        }

        return $playlists;
    }
}
