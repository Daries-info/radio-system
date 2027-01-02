<?php

/**
 * The library of a server. Changes need a key which is not restricted to streams.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class MediaApi
{
    /** Refusals which say that nothing was stored. */
    private const array NOT_STORED = ['busy', 'no_space'];

    public function __construct(private Client $client) {}

    /**
     * @param string $state without it removed titles are left out
     *
     * @throws TonveilException
     */
    public function page(string $search = '', string $type = '', string $state = '', int $limit = 50, int $offset = 0, string $category = ''): MediaPage
    {
        $query = array_filter(
            ['q' => $search, 'type' => $type, 'state' => $state, 'category_id' => $category, 'limit' => $limit, 'offset' => $offset],
            static fn(string|int $value): bool => $value !== '',
        );
        $answer = $this->client->get(\sprintf('/media?%s', http_build_query($query, '', '&', PHP_QUERY_RFC3986)));
        if (!is_array($answer['items'] ?? null) || !is_int($answer['total'] ?? null)) {
            throw new TonveilException(TonveilError::Answer);
        }

        return new MediaPage(
            array_values(array_map(static fn(mixed $item): Media => Media::fromAnswer(is_array($item) ? $item : []), $answer['items'])),
            $answer['total'],
        );
    }

    /** @throws TonveilException */
    public function find(string $id): Media
    {
        return Media::fromAnswer($this->client->get($this->path($id)));
    }

    /**
     * @param array<string, int|string|list<string>|null> $changes fields of MediaUpdate, at least one
     *
     * @throws TonveilException
     */
    public function update(string $id, array $changes): Media
    {
        return Media::fromAnswer($this->client->patch($this->path($id), $changes));
    }

    /** Takes the title out of the library, the file stays. @throws TonveilException */
    public function remove(string $id): void
    {
        $this->client->delete($this->path($id));
    }

    /** @throws TonveilException */
    public function restore(string $id): Media
    {
        return Media::fromAnswer($this->client->post($this->path($id, '/restore')));
    }

    /** Deletes file and entry for good. @throws TonveilException */
    public function delete(string $id): void
    {
        $this->client->delete($this->path($id, '?delete_file=true'));
    }

    /** @throws TonveilException */
    public function upload(FileBody $file, string $name, string $type): Media
    {
        return $this->send('POST', \sprintf('/media?filename=%s&type=%s', rawurlencode($name), rawurlencode($type)), $file);
    }

    /** @throws TonveilException */
    public function replace(string $id, FileBody $file, string $name): Media
    {
        return $this->send('PUT', $this->path($id, \sprintf('/file?filename=%s', rawurlencode($name))), $file);
    }

    /**
     * The largest file the server takes, null if the key may not read the settings.
     *
     * @throws TonveilException
     */
    public function maxUploadMb(): ?int
    {
        try {
            $value = $this->client->get('/settings')['max_upload_mb'] ?? null;
        } catch (TonveilException $e) {
            if ($e->error === TonveilError::Forbidden) {
                return null;
            }
            throw $e;
        }

        return is_int($value) ? $value : null;
    }

    /** @throws TonveilException */
    private function send(string $method, string $path, FileBody $file): Media
    {
        try {
            return Media::fromAnswer($this->client->upload($method, $path, $file));
        } catch (TonveilException $e) {
            // After a server error or an unreadable answer the file may be stored all the same.
            $unclear = $e->error === TonveilError::Answer
                || $e->error === TonveilError::Unavailable && !in_array($e->apiCode, self::NOT_STORED, true);
            throw $unclear ? new TonveilException($e->error, $e->apiCode, unknown: true) : $e;
        }
    }

    /** @throws TonveilException */
    private function path(string $id, string $rest = ''): string
    {
        return Stream::isId($id) ? \sprintf('/media/%s%s', $id, $rest) : throw new TonveilException(TonveilError::Refused, 'not_found');
    }
}
