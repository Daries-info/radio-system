<?php

/**
 * The playlists of a server. A key restricted to streams changes only those of its streams.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class PlaylistsApi
{
    /** The most titles Tonveil takes in one request, and the most a list may hold here. */
    public const int MAX_ITEMS = 2000;

    /** A playlist is answered with all its titles, also after a change. */
    private const int MAX_BYTES = 4_194_304;

    private Client $client;

    public function __construct(Client $client)
    {
        $this->client = $client->allowing(self::MAX_BYTES);
    }

    /**
     * @return array<string, Playlist> by id, in the order of the server (by name)
     *
     * @throws TonveilException
     */
    public function all(): array
    {
        $items = $this->client->get('/playlists')['items'] ?? null;
        if (!is_array($items)) {
            throw new TonveilException(TonveilError::Answer);
        }
        $playlists = [];
        foreach ($items as $item) {
            $playlist = Playlist::fromAnswer(is_array($item) ? $item : []);
            $playlists[$playlist->id] = $playlist;
        }

        return $playlists;
    }

    /** @throws TonveilException */
    public function find(string $id): PlaylistDetail
    {
        return PlaylistDetail::fromAnswer($this->client->get($this->path($id)));
    }

    /**
     * @param array<string, mixed> $playlist fields of PlaylistCreate
     *
     * @throws TonveilException
     */
    public function create(array $playlist): PlaylistDetail
    {
        return PlaylistDetail::fromAnswer($this->client->post('/playlists', $playlist));
    }

    /**
     * @param non-empty-array<string, mixed> $changes fields of PlaylistUpdate
     *
     * @throws TonveilException
     */
    public function update(string $id, array $changes): PlaylistDetail
    {
        return PlaylistDetail::fromAnswer($this->client->patch($this->path($id), $changes));
    }

    /** Its titles stay. @throws TonveilException */
    public function delete(string $id): void
    {
        $this->client->delete($this->path($id));
    }

    /**
     * Puts titles at the end, all or nothing.
     *
     * @param non-empty-list<string> $media
     *
     * @throws TonveilException
     */
    public function add(string $id, array $media): PlaylistDetail
    {
        return PlaylistDetail::fromAnswer($this->client->post($this->path($id, '/items'), ['media_ids' => $media]));
    }

    /**
     * Sets all entries anew, each gets a new id. An empty list empties the playlist.
     *
     * @param list<string> $media
     *
     * @throws TonveilException
     */
    public function replace(string $id, array $media): PlaylistDetail
    {
        return PlaylistDetail::fromAnswer($this->client->put($this->path($id, '/items'), ['media_ids' => $media]));
    }

    /** The other entries keep their ids. @throws TonveilException */
    public function removeItem(string $id, string $entry): void
    {
        $this->client->delete($this->path($id, \sprintf('/items/%s', $this->checked($entry))));
    }

    /** @throws TonveilException */
    private function path(string $id, string $rest = ''): string
    {
        return \sprintf('/playlists/%s%s', $this->checked($id), $rest);
    }

    /** @throws TonveilException */
    private function checked(string $id): string
    {
        return Stream::isId($id) ? $id : throw new TonveilException(TonveilError::Refused, 'not_found');
    }
}
