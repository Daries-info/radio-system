<?php

/**
 * The DJ of a station as visitors see them.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Dj;

use Daries\Radio\Station\Station;
use Daries\Radio\Status\Status;
use Forenkern\App;

use function Forenkern\avatar;

final readonly class OnAirDj
{
    public function __construct(private App $app) {}

    /**
     * A member with avatar and profile, an account without member with its display name only.
     *
     * @return array{name: string, url: string, avatar: string}|null the avatar is HTML of Forenkern
     */
    public function of(Station $station, Status $status): ?array
    {
        if ($status->djId === '') {
            return null;
        }
        $account = $station->serverId === null ? null : new DjAccounts($this->app->db)->ofDj($station->serverId, strtolower($status->djId));
        $user = $account?->userId === null ? null : $this->app->users->find($account->userId);
        if ($user !== null) {
            return [
                'name' => $user->name,
                'url' => $this->app->user->can('user.profile.view') ? $this->app->url(\sprintf('members/%d', $user->id)) : '',
                'avatar' => avatar($user->name, 40, $user->avatar)->html,
            ];
        }

        // An account which is just being set up has no name yet.
        return $status->djName === '' || DjAccount::isToken($status->djName) ? null : ['name' => $status->djName, 'url' => '', 'avatar' => ''];
    }
}
