<?php

/**
 * Entry point of the radio system package.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio;

use Daries\Radio\Controller\Admin\BulkController;
use Daries\Radio\Controller\Admin\CategoryController;
use Daries\Radio\Controller\Admin\DjController;
use Daries\Radio\Controller\Admin\LibraryController;
use Daries\Radio\Controller\Admin\PlaylistController;
use Daries\Radio\Controller\Admin\PlaylistTitlesController;
use Daries\Radio\Controller\Admin\RotationController;
use Daries\Radio\Controller\Admin\ServerController;
use Daries\Radio\Controller\Admin\StationController as AdminStationController;
use Daries\Radio\Controller\Admin\StreamController;
use Daries\Radio\Controller\Admin\UploadController;
use Daries\Radio\Controller\CrewController;
use Daries\Radio\Controller\DjAccessController;
use Daries\Radio\Controller\NowController;
use Daries\Radio\Controller\PlayerController;
use Daries\Radio\Controller\StationController;
use Daries\Radio\Crew\CrewAccess;
use Daries\Radio\Crew\LivePayload;
use Daries\Radio\Dj\DjAccount;
use Daries\Radio\Dj\DjAccounts;
use Daries\Radio\Dj\DjState;
use Daries\Radio\Dj\DjSync;
use Daries\Radio\Dj\ForumMembers;
use Daries\Radio\Library\LibraryAccess;
use Daries\Radio\Library\UploadCleanup;
use Daries\Radio\Library\UploadLimits;
use Daries\Radio\Library\UploadRun;
use Daries\Radio\Library\Uploads;
use Daries\Radio\Library\UploadStore;
use Daries\Radio\Player\PlayerBar;
use Daries\Radio\Program\ProgramAccess;
use Daries\Radio\Site\Boxes;
use Daries\Radio\Site\HeaderMenu;
use Daries\Radio\Site\RadioPage;
use Daries\Radio\Source\SourceError;
use Daries\Radio\Source\StatusHttp;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Daries\Radio\Station\StreamSync;
use Daries\Radio\Status\Collector;
use Daries\Radio\Status\History;
use Daries\Radio\Status\StatusStore;
use Daries\Radio\Status\TonveilReader;
use Daries\Radio\Tonveil\Clients;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\ServerCheck;
use Daries\Radio\Tonveil\Servers;
use Daries\Radio\Tonveil\Transport;
use Forenkern\App;
use Forenkern\Event\UserDeleting;
use Forenkern\Event\UserGroupsChanged;
use Forenkern\Event\UserUpdated;
use Forenkern\Http\Route;
use Forenkern\Package\Lifecycle;
use Forenkern\Package\Registrar;
use Forenkern\Settings\Setting;
use Forenkern\Support\Files;
use Forenkern\View\Html;
use Forenkern\User\Permission;
use Forenkern\User\User;

use function Forenkern\t;

final class Plugin implements \Forenkern\Package\Plugin, Lifecycle
{
    /** Runs on every request: register only, no database queries. */
    public function boot(Registrar $register): void
    {
        $register->permission(new Permission('daries.radio-system.view', 'radio', guests: true, members: true));
        $register->permission(new Permission('daries.radio-system.stations', 'admin'));
        $register->permission(new Permission(Server::MANAGE, 'admin'));
        $register->permission(new Permission(CrewAccess::VIEW, 'radio'));
        $register->permission(new Permission(CrewAccess::CONTROL, 'radio'));
        $register->permission(new Permission(DjAccount::RIGHT, 'radio'));
        $register->permission(new Permission(DjAccount::MANAGE, 'admin'));
        $register->permission(new Permission(LibraryAccess::MANAGE, 'admin'));
        $register->permission(new Permission(ProgramAccess::MANAGE, 'admin'));

        $register->provide(static fn(): RadioPage => new RadioPage());

        $this->website($register, $register->app);
        $this->player($register, $register->app);
        $this->crew($register, $register->app);
        $this->status($register, $register->app);
        $this->administration($register, $register->app);
        $this->servers($register, $register->app);
        $this->djs($register, $register->app);
        $this->library($register);
        $this->uploads($register, $register->app);
        $this->playlists($register);
    }

    public function installed(App $app): void
    {
        new HeaderMenu($app->menus)->create();
    }

    public function updated(App $app, string $from): void {}

    public function removing(App $app): void
    {
        new HeaderMenu($app->menus)->remove();
        Files::remove(\sprintf('%s/storage/radio-system', $app->root));
    }

    private function website(Registrar $register, App $app): void
    {
        // No right on the routes: the controller answers members without access with "not found".
        $register->get('radio', [StationController::class, 'index']);
        $register->get('radio/station/{slug}', [StationController::class, 'show']);
        $register->get('radio/station/{id}/history', [StationController::class, 'history']);
        $register->get('radio/station/{id}/listen.m3u', [StationController::class, 'listen']);
        $register->get('radio/now/{id}', [NowController::class, 'show']);
        $register->get('radio/now/{id}/recent', [NowController::class, 'recent']);
        $register->menu('header', 'radio.menu.stations', 'radio', Station::VIEW);
        $register->home('radio.title', [StationController::class, 'home'], Station::VIEW, 'radio');
        new Boxes($app)->register($register);
        $register->css('radio.css', when: static fn(): bool => RadioPage::of($app)->shown);

        $register->place('~^radio$~', static fn(string $_, User $viewer): ?array => $viewer->can(Station::VIEW)
            ? ['text' => t('radio.place.index'), 'path' => 'radio']
            : null);
        $register->place('~^radio/station/(\d{1,18})(?:-[a-z0-9-]*)?$~', static function (string $id, User $viewer) use ($app): ?array {
            $station = new Stations($app->db)->find((int)$id);

            return $station !== null && $station->visibleTo($viewer)
                ? ['text' => t('radio.place.station'), 'title' => $station->title, 'path' => $station->path()]
                : null;
        });
        $register->place('~^radio/station/(\d{1,18})/history$~', static function (string $id, User $viewer) use ($app): ?array {
            $station = new Stations($app->db)->find((int)$id);

            return $station !== null && $station->visibleTo($viewer) && $station->hasHistory()
                ? ['text' => t('radio.place.history'), 'title' => $station->title, 'path' => $station->historyPath()]
                : null;
        });
        $register->sitemap(static function () use ($app): iterable {
            $stations = new Stations($app->db)->visibleTo(User::guest($app));
            // With a single station the overview only redirects.
            if (count($stations) > 1) {
                yield ['radio', 0];
            }
            foreach ($stations as $station) {
                yield [$station->path(), $station->updatedAt];
            }
        });
    }

    private function player(Registrar $register, App $app): void
    {
        $bar = new PlayerBar($app);
        $register->setting(new Setting(PlayerBar::ENABLED, 'radio', 'bool', true));
        $register->setting(new Setting(PlayerBar::OPEN, 'radio', 'bool', false));
        $register->setting(new Setting(PlayerBar::POLL, 'radio', 'int', 20, min: 10, max: 120));
        $register->get('radio/player', [PlayerController::class, 'show']);
        $register->hook('page.footer', static fn(): Html => new Html($bar->html()));
        $register->css('bar.css', when: $bar->shown(...));
        // The play button of a station needs the script without a bar too.
        $register->js('js/bar.js', when: static fn(): bool => $bar->shown() || RadioPage::of($app)->station);
        $register->js('js/station.js', when: static fn(): bool => RadioPage::of($app)->station);
    }

    private function crew(Registrar $register, App $app): void
    {
        $register->setting(new Setting(LivePayload::NEXT_TITLE, 'radio', 'bool', false));
        $register->get('radio/crew', [CrewController::class, 'index'], CrewAccess::VIEW, login: true);
        // Checked in the controller, see there.
        $register->get('radio/crew/live', [CrewController::class, 'live']);
        foreach (['skip' => 'skip', 'on-air' => 'onAir', 'disconnect' => 'disconnect'] as $path => $action) {
            $register->post(\sprintf('radio/crew/{id}/%s', $path), [CrewController::class, $action], CrewAccess::VIEW, login: true);
        }
        $register->menu('header', 'radio.crew', 'radio/crew', CrewAccess::VIEW);
        $register->js('js/crew.js', when: static fn(): bool => RadioPage::of($app)->crew);
    }

    /** Titles and listeners of the servers of the stations. */
    private function status(Registrar $register, App $app): void
    {
        $register->setting(new Setting(History::KEEP_PLAYS, 'radio', 'int', 90, min: 1, max: 3650));
        $register->setting(new Setting(History::KEEP_LISTENERS, 'radio', 'int', 730, min: 1, max: 3650));
        $register->task('status', 1, static function () use ($app): void {
            // The dashboard tells that curl is missing, a failing task would fill the log every minute.
            if (StatusHttp::available()) {
                new Collector(new Stations($app->db), new StatusStore($app->db), new History($app->db), new StatusHttp(), TonveilReader::of($app))
                    ->run(time(), (int)$app->settings->get(History::KEEP_PLAYS));
            }
        });
        $register->task('cleanup', 1440, static fn() => new History($app->db)->cleanup(
            (int)$app->settings->get(History::KEEP_PLAYS),
            (int)$app->settings->get(History::KEEP_LISTENERS),
            time(),
        ));
        $register->check(static function () use ($app): ?array {
            if (!$app->user->can(Station::MANAGE) || new Stations($app->db)->withStatus() === []) {
                return null;
            }
            if (!StatusHttp::available()) {
                return ['text' => t('radio.check.no_curl'), 'type' => 'danger'];
            }

            return $app->settings->get('system.cron') === 'server' ? null : ['text' => t('radio.check.no_cron'), 'path' => 'admin/tasks'];
        });
        $register->check(static function () use ($app): ?array {
            if (!$app->user->can(Station::MANAGE)) {
                return null;
            }
            $titles = $app->db->column(
                'SELECT s.title FROM {radio_stations} s JOIN {radio_status} st ON st.station_id = s.id
                    WHERE s.active = 1 AND st.error = ? ORDER BY s.title',
                [SourceError::Stream->value],
            );

            return $titles === [] ? null : ['text' => t('radio.check.stream_gone', ['names' => implode(', ', $titles)]), 'path' => 'admin/radio/stations'];
        });
    }

    private function administration(Registrar $register, App $app): void
    {
        $manage = Station::MANAGE;
        $register->adminSection('radio', 'admin.section.radio', 'music');
        $register->adminMenu('radio', 'radio/stations', 'radio.stations', 'music', $manage);
        $register->adminGet('radio/stations', [AdminStationController::class, 'index'], $manage);
        $register->adminGet('radio/stations/new', [AdminStationController::class, 'create'], $manage);
        $register->adminPost('radio/stations/new', [AdminStationController::class, 'store'], $manage);
        $register->adminGet('radio/stations/{id}', [AdminStationController::class, 'edit'], $manage);
        $register->adminPost('radio/stations/{id}', [AdminStationController::class, 'update'], $manage);
        $register->adminPost('radio/stations/{id}/delete', [AdminStationController::class, 'delete'], $manage);
        $register->check(static fn(): ?array => $app->user->can($manage) && new Stations($app->db)->activeCount() === 0
            ? ['text' => t('radio.check.no_station'), 'path' => 'admin/radio/stations']
            : null);
    }

    /** Tonveil servers: admin pages, regular check and the hint in the overview. */
    private function servers(Registrar $register, App $app): void
    {
        $manage = Server::MANAGE;
        $register->task('servers', 10, static function () use ($app): void {
            $servers = new Servers($app->db);
            new ServerCheck($servers, $app->crypto, new Transport())->due(time());
            new StreamSync(new Stations($app->db), $servers, new Clients($app->crypto, new Transport()))->all();
        });
        // Reads the stored results only, the overview must not wait for a server.
        $register->check(static function () use ($app, $manage): ?array {
            if (!$app->user->can($manage)) {
                return null;
            }
            $names = array_map(
                static fn(Server $server): string => $server->name,
                array_filter(new Servers($app->db)->all(), static fn(Server $server): bool => $server->needsAttention()),
            );

            return $names === [] ? null : ['text' => t('radio.check.servers', ['names' => implode(', ', $names)]), 'path' => 'admin/radio/servers'];
        });
        $register->adminMenu('radio', 'radio/servers', 'radio.servers', 'cpu', $manage);
        $register->adminGet('radio/servers', [ServerController::class, 'index'], $manage);
        $register->adminGet('radio/servers/new', [ServerController::class, 'create'], $manage);
        $register->adminPost('radio/servers/new', [ServerController::class, 'store'], $manage);
        $register->adminGet('radio/servers/{id}', [ServerController::class, 'edit'], $manage);
        $register->adminPost('radio/servers/{id}', [ServerController::class, 'update'], $manage);
        $register->adminPost('radio/servers/{id}/check', [ServerController::class, 'check'], $manage);
        $register->adminPost('radio/servers/{id}/trust', [ServerController::class, 'trust'], $manage);
        $register->adminPost('radio/servers/{id}/delete', [ServerController::class, 'delete'], $manage);
        $this->streams($register, $manage);
    }

    /** DJ accounts on the Tonveil servers. The listeners only write locally. */
    private function djs(Registrar $register, App $app): void
    {
        $register->job('djs', static function () use ($app): void {
            if (!DjSync::of($app)->all()) {
                $app->jobs->add(DjSync::JOB, delay: 60, key: 'djs');
            }
        });
        // Also for what no event tells: ended bans and changed rights of a group.
        $register->task('djs', 5, static fn() => DjSync::of($app)->all());
        $changed = static function (UserGroupsChanged|UserUpdated $event) use ($app): void {
            if (new DjAccounts($app->db)->ofUser($event->userId) !== []) {
                $app->jobs->add(DjSync::JOB, key: 'djs');
            }
        };
        $register->on(UserGroupsChanged::class, $changed);
        $register->on(UserUpdated::class, $changed);
        // An exception here would stop the deletion of the member.
        $register->on(UserDeleting::class, static function (UserDeleting $event) use ($app): void {
            if (new DjAccounts($app->db)->removeMember($event->userId) > 0) {
                $app->jobs->add(DjSync::JOB, key: 'djs');
            }
        });
        $this->djPages($register, $app);
        $this->djAccess($register, $app);
        $register->personalData('daries.radio-system.djs', static fn(int $user): array => $app->db->all(
            'SELECT v.name AS radio_server, d.username, s.title AS radio_station, d.created_at
                FROM {radio_djs} d
                JOIN {radio_servers} v ON v.id = d.server_id
                LEFT JOIN {radio_dj_stations} a ON a.account_id = d.id
                LEFT JOIN {radio_stations} s ON s.id = a.station_id
                WHERE d.user_id = ? ORDER BY v.name, s.title',
            [$user],
        ));
    }

    /** The page of the DJs themselves. A private page, so it has no place(). */
    private function djAccess(Registrar $register, App $app): void
    {
        // Through the router: the registrar cannot ask for the password again.
        foreach ([['GET', 'radio/dj', 'index'], ['POST', 'radio/dj/{id}', 'save']] as [$method, $path, $action]) {
            $app->router->add(new Route($method, $path, [DjAccessController::class, $action], DjAccount::RIGHT, login: true, confirm: true));
        }
        $register->hook('account.panels', static fn(): Html => new Html(
            $app->user->can(DjAccount::RIGHT) && new DjAccounts($app->db)->ofUser($app->user->id) !== []
                ? $app->view->partial('daries.radio-system::dj-panel')
                : '',
        ));
    }

    /** Admin pages of the DJs and the hint in the overview. */
    private function djPages(Registrar $register, App $app): void
    {
        $manage = DjAccount::MANAGE;
        $register->adminMenu('radio', 'radio/djs', 'radio.djs', 'users', $manage);
        $register->adminGet('radio/djs', [DjController::class, 'index'], $manage);
        $register->adminGet('radio/djs/new/{id}', [DjController::class, 'create'], $manage);
        $register->adminPost('radio/djs/new/{id}', [DjController::class, 'store'], $manage);
        $register->adminGet('radio/djs/{id}', [DjController::class, 'edit'], $manage);
        $register->adminPost('radio/djs/{id}', [DjController::class, 'update'], $manage);
        foreach (['delete', 'reset', 'accept'] as $action) {
            $register->adminPost(\sprintf('radio/djs/{id}/%s', $action), [DjController::class, $action], $manage);
        }
        // Reads what is stored only, the overview must not wait for a server.
        $register->check(static function () use ($app, $manage): ?array {
            if (!$app->user->can($manage)) {
                return null;
            }
            $servers = new Servers($app->db);
            $members = new ForumMembers($app);
            $names = [];
            foreach (new DjAccounts($app->db)->all() as $account) {
                $server = $servers->find($account->serverId);
                if ($server === null) {
                    continue;
                }
                $member = $account->userId === null ? null : $members->find($account->userId);
                $state = DjState::of($account, $server->address()->label(), $member);
                // A deletion is only worth a hint if it hangs for a while.
                if (!$server->managesDjs() || in_array($state, [DjState::Moved, DjState::Missing, DjState::Error], true)
                    || ($state === DjState::Removing && $account->updatedAt < time() - 3600)
                ) {
                    $names[$server->name] = true;
                }
            }

            return $names === [] ? null : ['text' => t('radio.check.djs', ['names' => implode(', ', array_keys($names))]), 'path' => 'admin/radio/djs'];
        });
    }

    /** The titles of the servers in the admin panel. */
    private function library(Registrar $register): void
    {
        $manage = LibraryAccess::MANAGE;
        $register->adminMenu('radio', 'radio/library', 'radio.library', 'list', $manage);
        $register->adminGet('radio/library', [LibraryController::class, 'index'], $manage);
        $register->adminGet('radio/library/{id}', [LibraryController::class, 'show'], $manage);
        $register->adminPost('radio/library/{id}/bulk', [BulkController::class, 'confirm'], $manage);
        $register->adminPost('radio/library/{id}/bulk/run', [BulkController::class, 'run'], $manage);
        $register->adminGet('radio/library/{id}/categories', [CategoryController::class, 'index'], $manage);
        $register->adminPost('radio/library/{id}/categories', [CategoryController::class, 'create'], $manage);
        $register->adminGet('radio/library/{id}/categories/{cid}', [CategoryController::class, 'edit'], $manage);
        $register->adminPost('radio/library/{id}/categories/{cid}', [CategoryController::class, 'update'], $manage);
        $register->adminPost('radio/library/{id}/categories/{cid}/delete', [CategoryController::class, 'delete'], $manage);
        $register->adminGet('radio/library/{id}/title/{mid}', [LibraryController::class, 'title'], $manage);
        $register->adminPost('radio/library/{id}/title/{mid}', [LibraryController::class, 'update'], $manage);
        $register->adminPost('radio/library/{id}/title/{mid}/rotation', [RotationController::class, 'add'], $manage);
        $register->adminPost('radio/library/{id}/title/{mid}/rotation/delete', [RotationController::class, 'remove'], $manage);
        foreach (['remove', 'restore', 'delete'] as $action) {
            $register->adminPost(\sprintf('radio/library/{id}/title/{mid}/%s', $action), [LibraryController::class, $action], $manage);
        }
    }

    /** The playlists of the servers in the admin panel. */
    private function playlists(Registrar $register): void
    {
        $manage = ProgramAccess::MANAGE;
        $register->adminMenu('radio', 'radio/playlists', 'radio.playlists', 'list-ordered', $manage);
        $register->adminGet('radio/playlists', [PlaylistController::class, 'index'], $manage);
        $register->adminGet('radio/playlists/{id}', [PlaylistController::class, 'show'], $manage);
        // "new" and "durations" before {pid}, which would match them too.
        $register->adminGet('radio/playlists/{id}/new', [PlaylistController::class, 'create'], $manage);
        $register->adminPost('radio/playlists/{id}/new', [PlaylistController::class, 'store'], $manage);
        $register->adminGet('radio/playlists/{id}/durations', [PlaylistController::class, 'durations'], $manage);
        $register->adminGet('radio/playlists/{id}/{pid}', [PlaylistController::class, 'edit'], $manage);
        $register->adminPost('radio/playlists/{id}/{pid}', [PlaylistController::class, 'update'], $manage);
        $register->adminPost('radio/playlists/{id}/{pid}/delete', [PlaylistController::class, 'delete'], $manage);
        $register->adminPost('radio/playlists/{id}/{pid}/titles', [PlaylistTitlesController::class, 'save'], $manage);
        $register->adminGet('radio/playlists/{id}/{pid}/add', [PlaylistTitlesController::class, 'page'], $manage);
        $register->adminPost('radio/playlists/{id}/{pid}/add', [PlaylistTitlesController::class, 'add'], $manage);
    }

    /** Files for the library: the pages, the job which hands them over and what forgets them. */
    private function uploads(Registrar $register, App $app): void
    {
        $manage = LibraryAccess::MANAGE;
        $register->setting(new Setting(UploadLimits::SETTING, 'radio', 'int', UploadLimits::DEFAULT_MB, min: 1, max: UploadLimits::MAX_MB));
        $register->adminGet('radio/library/{id}/upload', [UploadController::class, 'page'], $manage);
        $register->adminPost('radio/library/{id}/upload', [UploadController::class, 'start'], $manage);
        $register->adminGet('radio/library/{id}/upload/{token}', [UploadController::class, 'position'], $manage);
        $register->adminPost('radio/library/{id}/upload/{token}', [UploadController::class, 'part'], $manage);
        $register->adminGet('radio/library/{id}/uploads', [UploadController::class, 'state'], $manage);
        foreach (['retry', 'cancel'] as $action) {
            $register->adminPost(\sprintf('radio/library/{id}/uploads/{upload}/%s', $action), [UploadController::class, $action], $manage);
        }
        $pages = static fn(): bool => str_starts_with($app->request->path, 'admin/radio/library/')
            || str_starts_with($app->request->path, 'admin/radio/playlists/');
        $register->js('js/upload.js', admin: true, when: $pages);
        $register->js('js/library.js', admin: true, when: $pages);
        $register->css('library.css', admin: true, when: $pages);
        $register->job('upload', static function () use ($app): void {
            if (!UploadRun::possible()) {
                return;
            }
            set_time_limit(0);
            ignore_user_abort(true);
            $wait = UploadRun::of($app)->run();
            if ($wait !== null) {
                // An own key, so that a delayed job never holds back one which can run now.
                $app->jobs->add(UploadRun::JOB, delay: $wait, key: $wait > 0 ? 'upload-later' : 'upload');
            }
        });
        // Also starts the job again if a run died.
        $register->task('uploads', 5, static function () use ($app): void {
            $uploads = new Uploads($app->db);
            new UploadCleanup($uploads, UploadStore::of($app->root))->run(time());
            if ($uploads->waiting(time())) {
                $app->jobs->add(UploadRun::JOB, key: 'upload');
            }
        });
        // An exception here would stop the deletion of the member.
        $register->on(UserDeleting::class, static function (UserDeleting $event) use ($app): void {
            $uploads = new Uploads($app->db);
            $store = UploadStore::of($app->root);
            foreach ($uploads->forgetMember($event->userId) as $upload) {
                $uploads->delete($upload->id);
                try {
                    $store->delete($upload->token);
                } catch (\Throwable) {
                    // The cleanup removes files without an entry.
                }
            }
        });
        $register->personalData('daries.radio-system.uploads', static fn(int $user): array => $app->db->all(
            'SELECT v.name AS radio_server, u.name AS file_name, u.state, u.created_at
                FROM {radio_uploads} u JOIN {radio_servers} v ON v.id = u.server_id
                WHERE u.user_id = ? ORDER BY u.id',
            [$user],
        ));
        $register->check(static fn(): ?array => $app->user->can($manage) && !UploadRun::available((string)$app->settings->get('system.cron'))
            && array_any(new Servers($app->db)->all(), static fn(Server $server): bool => $server->managesMedia())
            ? ['text' => t('radio.check.upload_cron'), 'path' => 'admin/tasks']
            : null);
    }

    private function streams(Registrar $register, string $manage): void
    {
        $path = 'radio/servers/{id}/streams';
        $register->adminGet($path, [StreamController::class, 'index'], $manage);
        // Before {sid}, which would match "new" too.
        $register->adminGet(\sprintf('%s/new', $path), [StreamController::class, 'create'], $manage);
        $register->adminPost(\sprintf('%s/new', $path), [StreamController::class, 'store'], $manage);
        $register->adminGet(\sprintf('%s/{sid}', $path), [StreamController::class, 'edit'], $manage);
        $register->adminPost(\sprintf('%s/{sid}', $path), [StreamController::class, 'update'], $manage);
        $register->adminGet(\sprintf('%s/{sid}/history', $path), [StreamController::class, 'history'], $manage);
        $register->adminPost(\sprintf('%s/{sid}/history', $path), [StreamController::class, 'export'], $manage);
        foreach (['start', 'stop', 'restart', 'delete', 'adopt'] as $action) {
            $register->adminPost(\sprintf('%s/{sid}/%s', $path, $action), [StreamController::class, $action], $manage);
        }
    }
}
