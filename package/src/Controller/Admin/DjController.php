<?php

/**
 * The DJs in the admin panel.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Dj\DjAccount;
use Daries\Radio\Dj\DjAccounts;
use Daries\Radio\Dj\DjState;
use Daries\Radio\Dj\DjSync;
use Daries\Radio\Dj\ForumMembers;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Dj;
use Daries\Radio\Tonveil\DjsApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\StreamsApi;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use Forenkern\Controller\Controller;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;
use Forenkern\View\Form;
use Forenkern\View\Grid;
use Forenkern\View\Html;

use function Forenkern\e;
use function Forenkern\t;

/** List, add, change and remove DJs. */
final class DjController extends Controller
{
    private const string PATH = 'admin/radio/djs';

    private DjAccounts $accounts { get => new DjAccounts($this->app->db); }

    private Servers $servers { get => new Servers($this->app->db); }

    private Stations $stations { get => new Stations($this->app->db); }

    public function index(): Response
    {
        $from = '{radio_djs} d JOIN {radio_servers} v ON v.id = d.server_id LEFT JOIN {users} u ON u.id = d.user_id';
        $grid = new Grid($this->app, self::PATH, $from, 'd.*, v.name AS server, u.username AS member')
            ->column('member', 'radio.dj.member', 'u.username', fn(array $row): Html => new Html(\sprintf(
                '<a href="%s">%s</a>',
                e($this->app->url($this->path((int)$row['id']))),
                e($row['member'] ?? t('radio.dj.member_gone')),
            )))
            ->column('server', 'radio.dj.server', 'v.name', static fn(array $row): string => (string)$row['server'])
            ->column('username', 'radio.dj.username', 'd.username', static fn(array $row): string => (string)$row['username'] ?: '–')
            ->column('stations', 'radio.stations', render: fn(array $row): string => implode(', ', $this->titles((int)$row['id'])) ?: '–')
            ->column('state', 'radio.dj.state', render: fn(array $row): Html => $this->tag(DjAccount::fromRow($row)))
            ->search('u.username', 'd.username')
            ->sort('member')
            ->load($this->request);
        $servers = $this->servers->all();

        return $this->view('daries.radio-system::admin/djs', [
            'grid' => $grid,
            'servers' => array_filter($servers, static fn(Server $server): bool => $server->managesDjs()),
            'refused' => array_map(
                static fn(Server $server): string => $server->name,
                array_filter($servers, static fn(Server $server): bool => $server->role !== '' && !$server->managesDjs()),
            ),
        ]);
    }

    public function create(int $server): Response
    {
        $server = $this->server($server);
        $remote = $this->linkable($server);

        return $this->add($server, $this->form($server, null, $remote), $remote !== null);
    }

    public function store(int $server): Response
    {
        $server = $this->server($server);
        $remote = $this->linkable($server);
        $form = $this->form($server, null, $remote)->read($this->request);
        $name = trim((string)$form->get('member'), " \t,");
        $user = $name === '' ? null : $this->app->users->byName($name);
        if ($user === null) {
            $form->error('member', t('radio.dj.member_unknown'));
        } elseif ($this->accounts->ofMember($server->id, $user->id) !== null) {
            $form->error('member', t('radio.dj.member_taken'));
        }
        // Not taken from the form: it has no such field if the server cannot be asked now.
        $chosen = $this->request->input('account');
        $dj = $remote[$chosen] ?? null;
        if ($chosen !== '' && $dj === null) {
            $form->error(isset($form->fields['account']) ? 'account' : 'member', t('radio.dj.account_gone'));
        }
        if (!$form->valid || $user === null) {
            return $this->add($server, $form, $remote !== null, 422);
        }

        $id = $this->accounts->add($server->id, $user->id, $server->address()->label(), $dj?->id, $dj->username ?? '');
        $this->accounts->setStations($id, $this->chosen($form));
        $this->app->adminLog->add('radio.dj.create', $this->subject($user->name, $server));
        $this->sync($server->id);

        return $this->redirect($this->path($id), t('saved'));
    }

    public function edit(int $id): Response
    {
        $account = $this->account($id);
        $server = $this->found($this->servers->find($account->serverId));
        $state = $this->state($account, $server);

        return $this->view('daries.radio-system::admin/dj', [
            'account' => $account,
            'server' => $server,
            'state' => $state,
            'name' => $this->name($account),
            'manages' => $server->managesDjs(),
            'form' => $account->userId === null ? null : $this->form($server, $account, null),
        ]);
    }

    public function update(int $id): Response
    {
        $account = $this->account($id);
        $server = $this->found($this->servers->find($account->serverId));
        if ($account->userId === null) {
            throw new HttpException(404);
        }
        $this->accounts->setStations($id, $this->chosen($this->form($server, $account, null)->read($this->request)));
        $this->app->adminLog->add('radio.dj.update', $this->subject($this->name($account), $server));
        $this->sync($server->id);

        return $this->redirect($this->path($id), t('saved'));
    }

    public function delete(int $id): Response
    {
        $account = $this->account($id);
        $server = $this->found($this->servers->find($account->serverId));
        if ($account->userId === null) {
            throw new HttpException(404);
        }
        $subject = $this->subject($this->name($account), $server);
        $this->accounts->remove($id);
        $this->app->adminLog->add('radio.dj.delete', $subject);
        $this->sync($server->id);

        return $this->redirect(self::PATH, t('deleted'));
    }

    /** Forgets the account on the server: the member sets up a new one, a removal is dropped. */
    public function reset(int $id): Response
    {
        $account = $this->account($id);
        $server = $this->found($this->servers->find($account->serverId));
        if (!in_array($this->state($account, $server), [DjState::Missing, DjState::Moved], true)) {
            throw new HttpException(404);
        }
        $this->app->adminLog->add('radio.dj.reset', $this->subject($this->name($account), $server));
        if ($account->userId === null) {
            $this->accounts->delete($id);

            return $this->redirect(self::PATH, t('deleted'));
        }
        $this->accounts->update($id, [
            'dj_id' => null, 'username' => '', 'password_set_at' => 0, 'claimed_at' => 0, 'token' => DjAccount::newToken(),
            'sync_error' => '', 'address' => $server->address()->label(),
        ]);

        return $this->redirect($this->path($id), t('saved'));
    }

    /** Confirms that the account belongs to the server under its new address. */
    public function accept(int $id): Response
    {
        $account = $this->account($id);
        $server = $this->found($this->servers->find($account->serverId));
        if ($this->state($account, $server) !== DjState::Moved) {
            throw new HttpException(404);
        }
        $this->accounts->update($id, ['address' => $server->address()->label()]);
        $this->app->adminLog->add('radio.dj.accept', $this->subject($this->name($account), $server));
        $this->sync($server->id);

        return $this->redirect(self::PATH, t('saved'));
    }

    private function account(int $id): DjAccount
    {
        return $this->found($this->accounts->find($id));
    }

    /** A server on which DJs can be added. */
    private function server(int $id): Server
    {
        $server = $this->found($this->servers->find($id));

        return $server->managesDjs() ? $server : throw new HttpException(404);
    }

    /**
     * Accounts of the server which belong to no member yet. Null if the server cannot be asked.
     *
     * @return array<string, Dj>|null
     */
    private function linkable(Server $server): ?array
    {
        if (!DjSync::usable($server, time())) {
            return null;
        }
        try {
            $all = new DjsApi($this->clients()->for($server))->all();
        } catch (TonveilException) {
            return null;
        }

        return array_filter($all, fn(Dj $dj): bool => !DjAccount::isToken($dj->displayName) && $this->accounts->ofDj($server->id, $dj->id) === null);
    }

    /**
     * @param array<string, Dj>|null $remote accounts which can be linked, for a new DJ
     */
    private function form(Server $server, ?DjAccount $account, ?array $remote): Form
    {
        $stations = [];
        foreach ($this->stations->ofServer($server->id) as $station) {
            if ($station->streamId !== null) {
                $stations[$station->id] = $station->title;
            }
        }
        $form = new Form();
        if ($account === null) {
            $form->add('member', 'people', t('radio.dj.member'), '', ['required' => true, 'help' => t('radio.dj.member_help')]);
            if ($remote !== null && $remote !== []) {
                $form->add('account', 'select', t('radio.dj.account'), '', [
                    'options' => ['' => t('radio.dj.account.new')] + $this->labels($server, $remote),
                    'help' => t('radio.dj.account_help'),
                ]);
            }
        }

        return $form->add('stations', 'checks', t('radio.stations'), array_map(strval(...), $account === null ? [] : $this->accounts->stationIds($account->id)), [
            'options' => $stations,
            'help' => $stations === [] ? t('radio.dj.no_station') : t('radio.dj.stations_help'),
        ]);
    }

    /**
     * Each account with the streams it may use now, also those without a station.
     *
     * @param array<string, Dj> $remote
     * @return array<string, string>
     */
    private function labels(Server $server, array $remote): array
    {
        try {
            $streams = array_column(new StreamsApi($this->clients()->for($server))->all(), 'name', 'id');
        } catch (TonveilException) {
            $streams = [];
        }
        $titles = array_column($this->stations->ofServer($server->id), 'title', 'streamId');

        return array_map(static function (Dj $dj) use ($streams, $titles): string {
            $allowed = array_map(
                static fn(string $id): string => $titles[$id] ?? t('radio.dj.stream_only', ['name' => $streams[$id] ?? $id]),
                $dj->streamIds,
            );
            $label = $dj->displayName === '' ? $dj->username : \sprintf('%s – %s', $dj->username, $dj->displayName);

            return $allowed === [] ? $label : \sprintf('%s (%s)', $label, implode(', ', $allowed));
        }, $remote);
    }

    private function clients(): Clients
    {
        return new Clients($this->app->crypto, new Transport());
    }

    /** @return list<int> the checked stations */
    private function chosen(Form $form): array
    {
        /** @var list<string> $values */
        $values = $form->get('stations');

        return array_map(intval(...), $values);
    }

    private function add(Server $server, Form $form, bool $asked, int $status = 200): Response
    {
        return $this->view('daries.radio-system::admin/dj-new', ['server' => $server, 'form' => $form, 'asked' => $asked], $status);
    }

    private function sync(int $id): void
    {
        $server = $this->servers->find($id);
        if ($server !== null && !DjSync::of($this->app)->server($server)) {
            $this->app->jobs->add(DjSync::JOB, delay: 60, key: 'djs');
        }
    }

    private function state(DjAccount $account, Server $server): DjState
    {
        $member = $account->userId === null ? null : new ForumMembers($this->app)->find($account->userId);

        return DjState::of($account, $server->address()->label(), $member);
    }

    private function tag(DjAccount $account): Html
    {
        $server = $this->servers->find($account->serverId);
        $state = $server === null ? DjState::Error : $this->state($account, $server);

        return new Html(\sprintf(
            '<span class="tag tag-%s">%s</span>',
            $state === DjState::Active ? 'active' : 'off',
            e(t(\sprintf('radio.dj.state.%s', $state->value))),
        ));
    }

    /** @return list<string> */
    private function titles(int $account): array
    {
        return array_values(array_filter(array_map(
            fn(int $id): ?string => $this->stations->find($id)?->title,
            $this->accounts->stationIds($account),
        )));
    }

    /** Name of the member, else the user name of the account. */
    private function name(DjAccount $account): string
    {
        $user = $account->userId === null ? null : $this->app->users->find($account->userId);

        return $user->name ?? ($account->username === '' ? t('radio.dj.member_gone') : $account->username);
    }

    private function subject(string $name, Server $server): string
    {
        return \sprintf('%s · %s', $name, $server->name);
    }

    private function path(int $id): string
    {
        return \sprintf('%s/%d', self::PATH, $id);
    }
}
