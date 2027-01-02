<?php

/**
 * What a playlist is made of. It is chosen when the playlist is created and stays.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tonveil;

enum PlaylistKind: string
{
    /** A list of titles. */
    case Tracks = 'tracks';
    /** All titles of some categories, always shuffled. */
    case Categories = 'categories';
}
