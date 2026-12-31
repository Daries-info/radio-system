<?php

/**
 * Who may use the crew area.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Crew;

use Forenkern\User\User;

/** Guests are never admitted, whatever their group is allowed. */
final class CrewAccess
{
    /** Right to see the crew area. */
    public const string VIEW = 'daries.radio-system.crew';

    /** Right to skip titles and to act on DJs. */
    public const string CONTROL = 'daries.radio-system.live';

    public static function admits(bool $guest, bool $right): bool
    {
        return !$guest && $right;
    }

    public static function mayView(User $user): bool
    {
        return self::admits($user->isGuest, $user->can(self::VIEW));
    }

    public static function mayControl(User $user): bool
    {
        return self::mayView($user) && $user->can(self::CONTROL);
    }
}
