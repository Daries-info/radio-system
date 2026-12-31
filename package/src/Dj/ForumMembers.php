<?php

/**
 * The members as Forenkern knows them.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Dj;

use Forenkern\App;

final readonly class ForumMembers implements Members
{
    public function __construct(private App $app) {}

    public function find(int $id): ?Member
    {
        $user = $this->app->users->find($id);

        return $user === null
            ? null
            : new Member($user->name, !$user->isBanned && $user->status !== 'pending' && $user->can(DjAccount::RIGHT));
    }
}
