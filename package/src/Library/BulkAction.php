<?php

/**
 * What can be done with several titles at once.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Library;

enum BulkAction: string
{
    case AddCategory = 'add_category';
    case RemoveCategory = 'remove_category';
    case Rotation = 'rotation';
    case AddPlaylist = 'add_playlist';
    case Type = 'type';
    case Genre = 'genre';
    case Remove = 'remove';
    case Restore = 'restore';

    /**
     * @param string $state the state the list is filtered by
     * @return list<self> what the titles of this list allow
     */
    public static function forState(string $state): array
    {
        return $state === 'removed' ? [self::Restore] : array_filter(self::cases(), static fn(self $action): bool => $action !== self::Restore);
    }
}
