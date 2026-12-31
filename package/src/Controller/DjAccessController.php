<?php

/**
 * The page on which DJs set their password and find the connection data.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller;

use Daries\Radio\Dj\DjAccount;
use Daries\Radio\Dj\DjAccounts;
use Daries\Radio\Dj\DjPassword;
use Daries\Radio\Dj\DjResult;
use Daries\Radio\Dj\DjSync;
use Daries\Radio\Site\RadioPage;
use Daries\Radio\Station\Stations;
use Daries\Radio\Tonveil\Certificate;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\Transport;
use Daries\Radio\Tonveil\Trust;
use Forenkern\Controller\Controller;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;

use function Forenkern\t;

/** Only ever the accounts of the member who is logged in, no request names one. */
final class DjAccessController extends Controller
{
    private const string PATH = 'radio/dj';

    private DjAccounts $accounts { get => new DjAccounts($this->app->db); }

    private Servers $servers { get => new Servers($this->app->db); }

    public function index(): Response
    {
        RadioPage::of($this->app)->show();
        $cards = [];
        foreach ($this->accounts->ofUser($this->app->user->id) as $account) {
            $server = $this->servers->find($account->serverId);
            if ($server !== null) {
                $cards[] = $this->card($account, $server);
            }
        }

        return $this->view('daries.radio-system::dj', ['cards' => $cards, 'min' => DjPassword::MIN_LENGTH, 'max' => DjPassword::MAX_LENGTH]);
    }

    public function save(int $id): Response
    {
        $server = $this->found($this->servers->find($id));
        $account = $this->accounts->ofMember($server->id, $this->app->user->id) ?? throw new HttpException(404);
        $username = $account->djId === null ? $this->request->input('username') : '';
        $password = $this->request->raw('password');
        if ($account->djId === null && !DjPassword::usernameValid($username)) {
            return $this->redirect(self::PATH, t('radio.dj.error.username'), 'error');
        }
        if (!DjPassword::passwordValid($password)) {
            return $this->redirect(self::PATH, t('radio.dj.error.password', ['min' => DjPassword::MIN_LENGTH, 'max' => DjPassword::MAX_LENGTH]), 'error');
        }
        if (!$this->app->throttle->allow('daries.radio-system.dj', 10, 600)) {
            return $this->redirect(self::PATH, t('radio.crew.slow'), 'error');
        }
        $setter = new DjPassword($this->accounts, $this->servers, new Clients($this->app->crypto, new Transport()));
        $result = $setter->set($server, $account, $username, $password);
        if ($result !== DjResult::Saved) {
            return $this->redirect(self::PATH, t(\sprintf('radio.dj.error.%s', $result->value)), 'error');
        }
        $this->app->adminLog->add('radio.dj.password', $server->name);
        // Gives the new account its name and stations at once.
        if (!DjSync::of($this->app)->server($server)) {
            $this->app->jobs->add(DjSync::JOB, delay: 60, key: 'djs');
        }

        return $this->redirect(self::PATH, t('radio.dj.password_saved'));
    }

    /** @return array<string, mixed> */
    private function card(DjAccount $account, Server $server): array
    {
        $stations = new Stations($this->app->db);
        $list = [];
        foreach ($this->accounts->stationIds($account->id) as $id) {
            $station = $stations->find($id);
            if ($station?->serverId === $server->id && $station->streamId !== null) {
                $list[] = [
                    'id' => $station->id,
                    'title' => $station->title,
                    // Unknown until the stream has been read once.
                    'address' => $station->djPort > 0 ? \sprintf('wss://%s:%d/live', $server->streamHost(), $station->djPort) : '',
                ];
            }
        }

        return [
            'server' => $server->id,
            'name' => $server->name,
            'username' => $account->username,
            'exists' => $account->djId !== null,
            'available' => $account->address === $server->address()->label() && DjSync::usable($server, time()),
            'stations' => $list,
            // A certificate of a public authority needs no comparison.
            'fingerprint' => $server->trust === Trust::Pinned ? Certificate::fromPem($server->certificate)->fingerprint ?? '' : '',
        ];
    }
}
