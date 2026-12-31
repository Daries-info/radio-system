<?php

/**
 * The DJ accounts of a server. Needs a key which is not restricted to streams.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class DjsApi
{
    public function __construct(private Client $client) {}

    /**
     * @return array<string, Dj> by id
     *
     * @throws TonveilException
     */
    public function all(): array
    {
        $items = $this->client->get('/djs')['items'] ?? null;
        if (!is_array($items)) {
            throw new TonveilException(TonveilError::Answer);
        }
        $djs = [];
        foreach ($items as $item) {
            $dj = Dj::fromAnswer(is_array($item) ? $item : []);
            $djs[$dj->id] = $dj;
        }

        return $djs;
    }

    /** @throws TonveilException */
    public function find(string $id): Dj
    {
        return Dj::fromAnswer($this->client->get($this->path($id)));
    }

    /** @throws TonveilException */
    public function create(string $username, #[\SensitiveParameter] string $password, string $displayName): Dj
    {
        return Dj::fromAnswer($this->client->post('/djs', ['username' => $username, 'password' => $password, 'display_name' => $displayName]));
    }

    /**
     * @param array<string, string> $changes username, display_name or password
     *
     * @throws TonveilException
     */
    public function update(string $id, #[\SensitiveParameter] array $changes): Dj
    {
        return Dj::fromAnswer($this->client->patch($this->path($id), $changes));
    }

    /** @throws TonveilException */
    public function delete(string $id): void
    {
        $this->client->delete($this->path($id));
    }

    /** @throws TonveilException */
    public function grant(string $stream, string $id): void
    {
        $this->client->put($this->grantPath($stream, $id));
    }

    /** @throws TonveilException */
    public function revoke(string $stream, string $id): void
    {
        $this->client->delete($this->grantPath($stream, $id));
    }

    /** @throws TonveilException */
    private function grantPath(string $stream, string $id): string
    {
        return Stream::isId($stream) && Stream::isId($id)
            ? \sprintf('/streams/%s/djs/%s', $stream, $id)
            : throw new TonveilException(TonveilError::Refused, 'not_found');
    }

    /** @throws TonveilException */
    private function path(string $id): string
    {
        return Stream::isId($id) ? \sprintf('/djs/%s', $id) : throw new TonveilException(TonveilError::Refused, 'not_found');
    }
}
