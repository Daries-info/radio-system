<?php

/**
 * The categories of a server. Changes need a key which is not restricted to streams.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class CategoriesApi
{
    public function __construct(private Client $client) {}

    /**
     * @return array<string, Category> by id, in the order of the server (by name)
     *
     * @throws TonveilException
     */
    public function all(): array
    {
        $items = $this->client->get('/categories')['items'] ?? null;
        if (!is_array($items)) {
            throw new TonveilException(TonveilError::Answer);
        }
        $categories = [];
        foreach ($items as $item) {
            $category = Category::fromAnswer(is_array($item) ? $item : []);
            $categories[$category->id] = $category;
        }

        return $categories;
    }

    /** @throws TonveilException */
    public function create(string $name): Category
    {
        return Category::fromAnswer($this->client->post('/categories', ['name' => $name]));
    }

    /** @throws TonveilException */
    public function rename(string $id, string $name): Category
    {
        return Category::fromAnswer($this->client->patch($this->path($id), ['name' => $name]));
    }

    /** Its titles stay. @throws TonveilException */
    public function delete(string $id): void
    {
        $this->client->delete($this->path($id));
    }

    /**
     * Adds titles and takes others out, all or nothing.
     *
     * @param list<string> $add
     * @param list<string> $remove
     *
     * @throws TonveilException
     */
    public function assign(string $id, array $add = [], array $remove = []): Category
    {
        $body = array_filter(['add' => $add, 'remove' => $remove]);

        return Category::fromAnswer($this->client->post($this->path($id, '/media'), $body));
    }

    /** @throws TonveilException */
    private function path(string $id, string $rest = ''): string
    {
        return Stream::isId($id) ? \sprintf('/categories/%s%s', $id, $rest) : throw new TonveilException(TonveilError::Refused, 'not_found');
    }
}
