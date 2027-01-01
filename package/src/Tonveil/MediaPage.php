<?php

/**
 * One page of the titles of a server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

final readonly class MediaPage
{
    /**
     * @param list<Media> $items
     * @param int $total matching titles over all pages
     */
    public function __construct(public array $items, public int $total) {}
}
