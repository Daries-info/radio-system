<?php

/**
 * What the list of titles is limited to, as it stands in the address.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

use Closure;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\Stream;

final readonly class LibraryFilter
{
    public const int PER_PAGE = 50;

    public function __construct(
        public string $search = '',
        public string $type = '',
        /** Without one, removed titles are left out. */
        public string $state = '',
        public int $page = 1,
        public string $category = '',
    ) {}

    /** @param Closure(string): string $query */
    public static function read(Closure $query): self
    {
        $type = $query('type');
        $state = $query('state');
        $category = $query('category');

        return new self(
            mb_substr(trim($query('q')), 0, 200),
            in_array($type, Media::TYPES, true) ? $type : '',
            in_array($state, Media::STATES, true) ? $state : '',
            max(1, min(1_000_000, (int)$query('page'))),
            Stream::isId($category) ? strtolower($category) : '',
        );
    }

    public function offset(): int
    {
        return ($this->page - 1) * self::PER_PAGE;
    }

    public function pages(int $total): int
    {
        return max(1, (int)ceil($total / self::PER_PAGE));
    }

    /** @return array<string, string|int> for the address of a page */
    public function query(int $page): array
    {
        return array_filter(
            ['q' => $this->search, 'type' => $this->type, 'state' => $this->state, 'category' => $this->category, 'page' => $page > 1 ? $page : ''],
            static fn(string|int $value): bool => $value !== '',
        );
    }
}
