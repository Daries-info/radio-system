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
    public function status(string $id, bool $withNext = false): StreamStatus
    {
        return StreamStatus::fromAnswer($this->client->get($this->path($id, '/status')), $withNext);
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

    /**
     * Skips the title of the AutoDJ, unless another one plays meanwhile.
     *
     * @throws TonveilException
     */
    public function skip(string $id, string $playbackId): void
    {
        $this->act($id, '/autodj/skip', ['playback_id' => $playbackId]);
    }

    /**
     * Puts the waiting DJ on air, unless another one holds the place meanwhile.
     *
     * @throws TonveilException
     */
    public function putOnAir(string $id, string $djId): void
    {
        $this->act($id, '/dj/on-air', ['dj_id' => $djId]);
    }

    /**
     * @param string $djState state the DJ had, only counts whether the DJ waits
     * @param int $block seconds during which the DJ cannot come back
     *
     * @throws TonveilException
     */
    public function disconnect(string $id, string $djId, string $djState, int $block): void
    {
        $this->act($id, '/dj/disconnect', ['dj_id' => $djId, 'dj_state' => $djState, 'block_seconds' => $block]);
    }

    /**
     * @param array<string, int|string> $body
     *
     * @throws TonveilException
     */
    private function act(string $id, string $action, array $body): void
    {
        try {
            $this->client->post($this->path($id, $action), $body);
        } catch (TonveilException $e) {
            // Tonveil acts first and writes its log afterwards, a server error says nothing.
            throw $e->error === TonveilError::Unavailable
                ? new TonveilException($e->error, $e->apiCode, unknown: true)
                : $e;
        }
    }

    /** @throws TonveilException */
    private function path(string $id, string $action = ''): string
    {
        return Stream::isId($id) ? \sprintf('/streams/%s%s', $id, $action) : throw new TonveilException(TonveilError::Refused, 'not_found');
    }
}
