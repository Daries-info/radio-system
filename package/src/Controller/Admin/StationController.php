<?php

/**
 * Stations in the admin panel.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Dj\DjSync;
use Daries\Radio\Source\SourceType;
use Daries\Radio\Source\StatusAddress;
use Daries\Radio\Source\StatusHttp;
use Daries\Radio\Station\Quality;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Daries\Radio\Station\StreamAddress;
use Daries\Radio\Status\Status;
use Daries\Radio\Status\StatusRefresher;
use Daries\Radio\Status\StatusStore;
use Daries\Radio\Status\TonveilReader;
use Daries\Radio\Tonveil\Servers;
use Forenkern\Controller\Controller;
use Forenkern\Http\Response;
use Forenkern\User\Audience;
use Forenkern\User\Groups;
use Forenkern\View\Form;
use Forenkern\View\Grid;
use Forenkern\View\Html;

use function Forenkern\datetime;
use function Forenkern\e;
use function Forenkern\icon;
use function Forenkern\t;

/** List, create, edit and delete stations. */
final class StationController extends Controller
{
    private const string PATH = 'admin/radio/stations';

    private Stations $stations { get => new Stations($this->app->db); }

    private StatusStore $statuses { get => new StatusStore($this->app->db); }

    public function index(): Response
    {
        $from = '{radio_stations} s LEFT JOIN {radio_servers} v ON v.id = s.server_id';
        $grid = new Grid($this->app, self::PATH, $from, 's.*, v.name AS server')
            ->column('sort', 'radio.admin.sort', 's.sort')
            ->column('title', 'radio.admin.name', 's.title', fn(array $row): Html => new Html(\sprintf(
                '<a href="%s">%s</a>',
                e($this->app->url(\sprintf('%s/%d', self::PATH, $row['id']))),
                e($row['title']),
            )))
            ->column('source', 'radio.admin.origin', 's.source', static fn(array $row): Html => self::origin($row))
            ->column('audience', 'audience.title', render: fn(array $row): string => $this->audienceLabel((string)$row['audience']))
            ->column('active', 'radio.admin.state', 's.active', static fn(array $row): Html => new Html(\sprintf(
                '<span class="tag tag-%s">%s</span>',
                $row['active'] ? 'active' : 'off',
                e(t($row['active'] ? 'radio.admin.active' : 'radio.admin.inactive')),
            )))
            ->column('listeners', 'radio.admin.listeners', render: fn(array $row): string => (string)($this->statuses->read((int)$row['id'], time())->listeners ?? '–'))
            ->column('updated_at', 'radio.admin.changed', 's.updated_at', static fn(array $row): string => datetime((int)$row['updated_at']))
            ->search('s.title')
            ->filter(
                'state',
                'radio.admin.state',
                ['active' => t('radio.admin.active'), 'inactive' => t('radio.admin.inactive')],
                static fn(string $state): array => ['s.active = ?', [$state === 'active' ? 1 : 0]],
            )
            ->sort('sort')
            ->actions(fn(array $row): Html => new Html(\sprintf(
                '<a class="btn btn-quiet btn-icon" href="%1$s" title="%2$s" aria-label="%2$s">%3$s</a>',
                e($this->app->url(Station::fromRow($row)->path())),
                e(t('radio.admin.view')),
                icon('external-link', 16),
            )))
            ->load($this->request);

        return $this->view('daries.radio-system::admin/stations', ['grid' => $grid]);
    }

    /**
     * Where the station comes from: a stream of Tonveil is marked, with the name of its server.
     *
     * @param array<string, mixed> $row
     */
    private static function origin(array $row): Html
    {
        // Shorter than in the form, the column is narrow.
        $label = e(t($row['source'] === SourceType::Url->value ? 'radio.admin.origin_url' : \sprintf('radio.source.%s', $row['source'])));

        return new Html($row['source'] === SourceType::Tonveil->value
            ? \sprintf('<span class="tag">%s</span> %s', $label, e((string)$row['server']))
            : $label);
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
        $station = $this->found($this->stations->find($id));

        return $this->page($station, $this->form($station));
    }

    public function update(int $id): Response
    {
        return $this->write($this->found($this->stations->find($id)));
    }

    public function delete(int $id): Response
    {
        $station = $this->found($this->stations->find($id));
        $this->stations->delete($station->id);
        $this->app->adminLog->add('radio.station.delete', $station->title);
        $server = $station->serverId === null ? null : new Servers($this->app->db)->find($station->serverId);
        if ($server !== null) {
            DjSync::of($this->app)->server($server);
        }

        return $this->redirect(self::PATH, t('deleted'));
    }

    private function write(?Station $station): Response
    {
        $form = $this->form($station)->read($this->request);
        $audience = Audience::read($form);
        // The addresses and the source of a stream come from Tonveil.
        $linked = $station?->source === SourceType::Tonveil;
        foreach ($linked ? [] : Quality::cases() as $quality) {
            $field = \sprintf('url_%s', $quality->value);
            $address = (string)$form->get($field);
            $error = $address === '' ? null : StreamAddress::error($address);
            if ($error !== null) {
                $form->error($field, t($error->value));
            }
        }
        $source = $linked ? SourceType::Tonveil : SourceType::tryFrom((string)$form->get('source')) ?? SourceType::Url;
        $server = $linked ? '' : (string)$form->get('status_url');
        $streams = $linked ? [] : StatusAddress::streams($source, (string)$form->get('status_streams'));
        if (!$linked && $source->hasStatus()) {
            if ($server !== '' && !StatusAddress::isServer($server)) {
                $form->error('status_url', t('radio.admin.status_url_invalid'));
            }
            if ($streams === null) {
                $form->error('status_streams', t('radio.admin.status_streams_invalid'));
            }
        }
        if (!$form->valid) {
            return $this->page($station, $form, 422);
        }

        $title = (string)$form->get('title');
        $data = [
            'title' => $title,
            'description' => (string)$form->get('description'),
            'color' => strtolower((string)$form->get('color')),
            'show_listeners' => (int)$form->get('show_listeners'),
            'show_history' => (int)$form->get('show_history'),
            'history_days' => (int)$form->get('history_days'),
            'audience' => $audience,
            'sort' => (int)$form->get('sort'),
            'active' => (int)$form->get('active'),
        ];
        if (!$linked) {
            $data += [
                'url_normal' => (string)$form->get('url_normal'),
                'url_low' => (string)$form->get('url_low'),
                'url_high' => (string)$form->get('url_high'),
                'source' => $source->value,
                'status_url' => $server,
                'status_streams' => implode(',', $streams ?? []),
            ];
        }
        $this->stations->save($station?->id, $data);
        // After saving: a request which is under way with the old settings loses its reservation too.
        if ($station !== null && !$linked && $this->asksElsewhere($station, $data)) {
            $this->statuses->forget($station->id);
        }
        $this->app->adminLog->add($station === null ? 'radio.station.create' : 'radio.station.update', $title);

        return $this->redirect(self::PATH, t('saved'));
    }

    private function form(?Station $station): Form
    {
        $address = ['max' => StreamAddress::MAX_LENGTH, 'placeholder' => 'https://'];
        $form = new Form()
            ->add('title', 'text', t('radio.admin.name'), $station->title ?? '', ['required' => true, 'max' => 100])
            ->add('description', 'textarea', t('radio.admin.description'), $station->description ?? '', ['max' => 1000, 'rows' => 4, 'help' => t('radio.admin.description_help')])
            ->add('color', 'color', t('radio.admin.color'), $station->color ?? Station::DEFAULT_COLOR, ['required' => true]);
        if ($station?->source !== SourceType::Tonveil) {
            $this->addresses($form, $station, $address);
        }
        $form
            ->add('show_listeners', 'bool', t('radio.admin.show_listeners'), $station->showListeners ?? false)
            ->add('show_history', 'bool', t('radio.admin.show_history'), $station->showHistory ?? true, ['help' => t('radio.admin.show_history_help')])
            ->add('history_days', 'int', t('radio.admin.history_days'), $station->historyDays ?? 1, ['required' => true, 'min' => 1, 'max' => 3650, 'help' => t('radio.admin.history_days_help')]);

        return Audience::fields($this->app, $form, $station->audience ?? 'all')
            ->add('sort', 'int', t('radio.admin.sort'), $station->sort ?? $this->stations->nextSort(), ['required' => true, 'min' => 0, 'max' => 999999, 'help' => t('radio.admin.sort_help')])
            ->add('active', 'bool', t('radio.admin.active'), $station->active ?? true);
    }

    /**
     * Stream addresses and the server to ask, for stations without Tonveil.
     *
     * @param array<string, int|string> $address extras of an address field
     */
    private function addresses(Form $form, ?Station $station, array $address): void
    {
        $form
            ->add('url_normal', 'text', t('radio.admin.url_normal'), $station->urlNormal ?? '', ['required' => true, 'help' => t('radio.admin.url_help')] + $address)
            ->add('url_low', 'text', t('radio.admin.url_low'), $station->urlLow ?? '', ['help' => t('radio.admin.url_optional')] + $address)
            ->add('url_high', 'text', t('radio.admin.url_high'), $station->urlHigh ?? '', ['help' => t('radio.admin.url_optional')] + $address);

        $sources = [];
        foreach (SourceType::cases() as $source) {
            // Tonveil stations are made from a stream.
            if ($source !== SourceType::Tonveil) {
                $sources[$source->value] = t(\sprintf('radio.source.%s', $source->value));
            }
        }
        $form
            ->add('source', 'select', t('radio.admin.source'), ($station->source ?? SourceType::Url)->value, ['options' => $sources, 'help' => t('radio.admin.source_help')])
            ->add('status_url', 'text', t('radio.admin.status_url'), $station->statusUrl ?? '', ['help' => t('radio.admin.status_url_help')] + $address)
            ->add('status_streams', 'text', t('radio.admin.status_streams'), $station->statusStreams ?? '', ['max' => 250, 'help' => t('radio.admin.status_streams_help')]);
    }

    private function page(?Station $station, Form $form, int $status = 200): Response
    {
        return $this->view('daries.radio-system::admin/station', ['station' => $station, 'form' => $form, 'playing' => $this->playing($station)], $status);
    }

    /** What the server says, asked now if it is due. Null without a server to ask. */
    private function playing(?Station $station): ?Status
    {
        if ($station === null || !$station->source->hasStatus()) {
            return null;
        }
        if (StatusHttp::available()) {
            new StatusRefresher($this->stations, $this->statuses, new StatusHttp(), TonveilReader::of($this->app))
                ->refresh([$station->id], time());
        }

        return $this->statuses->read($station->id, time());
    }

    /**
     * Whether the change makes the stored status wrong.
     *
     * @param array<string, int|string> $data
     */
    private function asksElsewhere(Station $station, array $data): bool
    {
        return [$station->source->value, $station->statusUrl, $station->statusStreams, $station->urlNormal]
            !== [$data['source'], $data['status_url'], $data['status_streams'], $data['url_normal']];
    }

    private function audienceLabel(string $audience): string
    {
        if (!str_starts_with($audience, 'groups:')) {
            return in_array($audience, ['all', 'members', 'guests'], true) ? t(\sprintf('audience.%s', $audience)) : '';
        }
        $groups = $this->app->users->groups->all();
        $names = [];
        foreach (explode(',', substr($audience, 7)) as $id) {
            if (isset($groups[(int)$id])) {
                $names[] = Groups::label($groups[(int)$id]);
            }
        }

        return implode(', ', $names);
    }
}
