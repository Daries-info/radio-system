<?php

/**
 * The streams of a server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class StreamsApi
{
    public function __construct(private Client $client) {}

    /**
     * @return list<Stream> those the key may see
     *
     * @throws TonveilException
     */
    public function all(): array
    {
        $items = $this->client->get('/streams')['items'] ?? null;
        if (!is_array($items)) {
            throw new TonveilException(TonveilError::Answer);
        }

        return array_values(array_map(
            static fn(mixed $item): Stream => Stream::fromAnswer(is_array($item) ? $item : []),
            $items,
        ));
    }

    /** @throws TonveilException */
    public function find(string $id): Stream
    {
        return Stream::fromAnswer($this->client->get($this->path($id)));
    }

    /**
     * @param array<string, mixed> $data fields of StreamCreate
     *
     * @throws TonveilException
     */
    public function create(array $data): Stream
    {
        return Stream::fromAnswer($this->client->post('/streams', $data));
    }

    /**
     * @param array<string, mixed> $changes fields of StreamUpdate, at least one
     *
     * @throws TonveilException
     */
    public function update(string $id, array $changes): Stream
    {
        return Stream::fromAnswer($this->client->patch($this->path($id), $changes));
    }

    /** @throws TonveilException */
    public function delete(string $id): void
    {
        $this->client->delete($this->path($id));
    }

    /** @throws TonveilException */
    public function status(string $id): StreamStatus
    {
        return StreamStatus::fromAnswer($this->client->get($this->path($id, '/status')));
    }

    /** @throws TonveilException */
    public function start(string $id): StreamStatus
    {
        return StreamStatus::fromAnswer($this->client->post($this->path($id, '/start')));
    }

    /** @throws TonveilException */
    public function stop(string $id): StreamStatus
    {
        return StreamStatus::fromAnswer($this->client->post($this->path($id, '/stop')));
    }

    /** @throws TonveilException */
    public function restart(string $id): StreamStatus
    {
        return StreamStatus::fromAnswer($this->client->post($this->path($id, '/restart')));
    }

    /** @throws TonveilException */
    private function path(string $id, string $action = ''): string
    {
        return Stream::isId($id) ? \sprintf('/streams/%s%s', $id, $action) : throw new TonveilException(TonveilError::Refused, 'not_found');
    }
}
