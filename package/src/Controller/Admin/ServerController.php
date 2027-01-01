<?php

/**
 * Tonveil servers in the admin panel.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Dj\DjAccounts;
use Daries\Radio\HostName;
use Daries\Radio\Library\Uploads;
use Daries\Radio\Library\UploadStore;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Daries\Radio\Station\StreamSync;
use Daries\Radio\Tonveil\Certificate;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerAddress;
use Daries\Radio\Tonveil\ServerCheck;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\TonveilException;
use Daries\Radio\Tonveil\Transport;
use Forenkern\Controller\Controller;
use Forenkern\Http\Response;
use Forenkern\View\Form;
use Forenkern\View\Grid;
use Forenkern\View\Html;

use function Forenkern\datetime;
use function Forenkern\e;
use function Forenkern\t;

/** List, create, edit, check and delete servers. */
final class ServerController extends Controller
{
    private const string PATH = 'admin/radio/servers';

    private Servers $servers { get => new Servers($this->app->db); }

    private ServerCheck $check { get => new ServerCheck($this->servers, $this->app->crypto, new Transport()); }
    private Stations $stations { get => new Stations($this->app->db); }

    public function index(): Response
    {
        $grid = new Grid($this->app, self::PATH, '{radio_servers} s', 's.*')
            ->column('name', 'radio.server.name', 's.name', fn(array $row): Html => new Html(\sprintf(
                '<a href="%s">%s</a>',
                e($this->app->url($this->path((int)$row['id']))),
                e($row['name']),
            )))
            ->column('host', 'radio.server.address', 's.host', static fn(array $row): string => Server::fromRow($row)->address()->label())
            ->column('state', 'radio.server.state', render: static function (array $row): Html {
                $state = Server::fromRow($row)->state();

                return new Html(\sprintf(
                    '<span class="tag tag-%s">%s</span>',
                    $state === 'connected' ? 'active' : 'off',
                    e(t(\sprintf('radio.server.state.%s', $state))),
                ));
            })
            ->column('version', 'radio.server.version', 's.version', static fn(array $row): string => (string)$row['version'] ?: '–')
            ->column('checked_at', 'radio.server.checked', 's.checked_at', static fn(array $row): string => datetime((int)$row['checked_at']))
            ->search('s.name', 's.host')
            ->sort('name')
            ->load($this->request);

        return $this->view('daries.radio-system::admin/servers', ['grid' => $grid]);
    }

    public function create(): Response
    {
        return $this->page(null, $this->form(null));
    }

    public function store(): Response
    {
        return $this->write(null);
    }

    public function edit(int $id): Response
    {
        $server = $this->found($this->servers->find($id));

        return $this->page($server, $this->form($server));
    }

    public function update(int $id): Response
    {
        return $this->write($this->found($this->servers->find($id)));
    }

    public function check(int $id): Response
    {
        $this->check->run($this->found($this->servers->find($id)), time());
        $this->sync($id);

        return $this->redirect($this->path($id), t('radio.server.checked_done'));
    }

    public function trust(int $id): Response
    {
        $server = $this->found($this->servers->find($id));
        try {
            $trusted = $this->check->confirm($server, $this->request->input('fingerprint'), time());
        } catch (TonveilException $e) {
            return $this->redirect($this->path($id), t(\sprintf('radio.server.hint.%s', $e->error->value), ['version' => ServerCheck::MINIMUM_VERSION]), 'error');
        }
        if (!$trusted) {
            return $this->redirect($this->path($id), t('radio.server.other_certificate'), 'error');
        }
        $this->app->adminLog->add('radio.server.trust', $server->name);

        return $this->redirect($this->path($id), t('radio.server.trusted'));
    }

    public function delete(int $id): Response
    {
        $server = $this->found($this->servers->find($id));
        foreach ($this->stations->ofServer($server->id) as $station) {
            $this->stations->detach($station);
        }
        // Read before the rows go with the server.
        $uploads = new Uploads($this->app->db)->ofServer($server->id, all: true);
        $this->servers->delete($server->id);
        $store = UploadStore::of($this->app->root);
        foreach ($uploads as $upload) {
            $store->delete($upload->token);
        }
        $this->app->adminLog->add('radio.server.delete', $server->name);

        return $this->redirect(self::PATH, t('deleted'));
    }

    private function write(?Server $server): Response
    {
        $form = $this->form($server)->read($this->request);
        $address = ServerAddress::parse((string)$form->get('address'));
        if ($address === null && $form->get('address') !== '') {
            $form->error('address', t('radio.server.address_invalid'));
        }
        $public = strtolower((string)$form->get('public_host'));
        if ($public !== '' && !HostName::isValid($public)) {
            $form->error('public_host', t('radio.server.public_host_invalid'));
        }
        // The stored key is never sent to another address.
        $moved = $server !== null && $address !== null && $address->label() !== $server->address()->label();
        $key = trim((string)$form->get('key'));
        if ($key === '') {
            if ($server === null) {
                $form->error('key', t('form.required'));
            } elseif ($moved) {
                $form->error('key', t('radio.server.key_again'));
            }
        } elseif (preg_match('/^[\x21-\x7e]{1,200}\z/', $key) !== 1) {
            $form->error('key', t('radio.server.key_invalid'));
        }
        if (!$form->valid || $address === null) {
            return $this->page($server, $form, 422);
        }

        $name = (string)$form->get('name');
        $data = [
            'name' => $name, 'host' => $address->host, 'port' => $address->port, 'public_host' => $public,
            'stream_https' => (int)$form->get('stream_https'),
        ];
        if ($key !== '') {
            $data['api_key'] = $this->app->crypto->encrypt($key);
        }
        if ($moved) {
            $data += ['trust' => '', 'certificate' => null, 'pending_certificate' => null];
        }
        $reset = $moved || $key !== '';
        if ($reset) {
            $data += ['version' => '', 'role' => '', 'permissions' => '', 'all_streams' => 0, 'stream_ids' => '', 'env_key' => 0,
                'checked_at' => 0, 'ok_at' => 0, 'failures' => 0, 'error' => '', 'next_check_at' => 0];
        }
        $id = $this->servers->save($server?->id, $data);
        $this->app->adminLog->add($server === null ? 'radio.server.create' : 'radio.server.update', $name);
        $saved = $this->servers->find($id);
        if ($reset && $saved !== null) {
            $this->check->run($saved, time());
        }
        // The addresses for listeners depend on the settings of the server.
        $this->sync($id);

        return $this->redirect($this->path($id), t('saved'));
    }

    private function form(?Server $server): Form
    {
        return new Form()
            ->add('name', 'text', t('radio.server.name'), $server->name ?? '', ['required' => true, 'max' => 100])
            ->add('address', 'text', t('radio.server.address'), $server?->address()->label() ?? '', [
                'required' => true, 'max' => 300, 'placeholder' => 'radio.example.org:9443', 'help' => t('radio.server.address_help'),
            ])
            ->add('public_host', 'text', t('radio.server.public_host'), $server->publicHost ?? '', ['max' => 253, 'help' => t('radio.server.public_host_help')])
            ->add('stream_https', 'bool', t('radio.server.stream_https'), $server->streamHttps ?? true, ['help' => t('radio.server.stream_https_help')])
            // "new-password": otherwise the browser may fill in the password of the administrator.
            ->add('key', 'password', t('radio.server.key'), '', [
                'required' => $server === null, 'autocomplete' => 'new-password',
                'help' => t($server === null ? 'radio.server.key_help' : 'radio.server.key_keep'),
            ]);
    }

    private function page(?Server $server, Form $form, int $status = 200): Response
    {
        return $this->view('daries.radio-system::admin/server', [
            'server' => $server,
            'form' => $form,
            'pending' => $server === null ? null : Certificate::fromPem($server->pendingCertificate),
            'certificate' => $server === null ? null : Certificate::fromPem($server->certificate),
            'minimum' => ServerCheck::MINIMUM_VERSION,
            'djs' => $server === null ? 0 : count(new DjAccounts($this->app->db)->ofServer($server->id)),
            'stations' => $server === null ? [] : array_map(
                static fn(Station $station): string => $station->title,
                $this->stations->ofServer($server->id),
            ),
        ], $status);
    }

    private function sync(int $id): void
    {
        $server = $this->servers->find($id);
        if ($server !== null) {
            new StreamSync($this->stations, $this->servers, new Clients($this->app->crypto, new Transport()))->server($server);
        }
    }

    private function path(int $id): string
    {
        return \sprintf('%s/%d', self::PATH, $id);
    }
}
