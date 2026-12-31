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

use Daries\Radio\Station\Quality;
use Daries\Radio\Station\Station;
use Daries\Radio\Station\Stations;
use Daries\Radio\Station\StreamAddress;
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

    public function index(): Response
    {
        $grid = new Grid($this->app, self::PATH, '{radio_stations} s', 's.*')
            ->column('sort', 'radio.admin.sort', 's.sort')
            ->column('title', 'radio.admin.name', 's.title', fn(array $row): Html => new Html(\sprintf(
                '<a href="%s">%s</a>',
                e($this->app->url(\sprintf('%s/%d', self::PATH, $row['id']))),
                e($row['title']),
            )))
            ->column('audience', 'audience.title', render: fn(array $row): string => $this->audienceLabel((string)$row['audience']))
            ->column('active', 'radio.admin.state', 's.active', static fn(array $row): Html => new Html(\sprintf(
                '<span class="tag tag-%s">%s</span>',
                $row['active'] ? 'active' : 'off',
                e(t($row['active'] ? 'radio.admin.active' : 'radio.admin.inactive')),
            )))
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

        return $this->redirect(self::PATH, t('deleted'));
    }

    private function write(?Station $station): Response
    {
        $form = $this->form($station)->read($this->request);
        $audience = Audience::read($form);
        foreach (Quality::cases() as $quality) {
            $field = \sprintf('url_%s', $quality->value);
            $address = (string)$form->get($field);
            $error = $address === '' ? null : StreamAddress::error($address);
            if ($error !== null) {
                $form->error($field, t($error->value));
            }
        }
        if (!$form->valid) {
            return $this->page($station, $form, 422);
        }

        $title = (string)$form->get('title');
        $this->stations->save($station?->id, [
            'title' => $title,
            'description' => (string)$form->get('description'),
            'color' => strtolower((string)$form->get('color')),
            'url_normal' => (string)$form->get('url_normal'),
            'url_low' => (string)$form->get('url_low'),
            'url_high' => (string)$form->get('url_high'),
            'audience' => $audience,
            'sort' => (int)$form->get('sort'),
            'active' => (int)$form->get('active'),
        ]);
        $this->app->adminLog->add($station === null ? 'radio.station.create' : 'radio.station.update', $title);

        return $this->redirect(self::PATH, t('saved'));
    }

    private function form(?Station $station): Form
    {
        $address = ['max' => StreamAddress::MAX_LENGTH, 'placeholder' => 'https://'];
        $form = new Form()
            ->add('title', 'text', t('radio.admin.name'), $station->title ?? '', ['required' => true, 'max' => 100])
            ->add('description', 'textarea', t('radio.admin.description'), $station->description ?? '', ['max' => 1000, 'rows' => 4, 'help' => t('radio.admin.description_help')])
            ->add('color', 'color', t('radio.admin.color'), $station->color ?? Station::DEFAULT_COLOR, ['required' => true])
            ->add('url_normal', 'text', t('radio.admin.url_normal'), $station->urlNormal ?? '', ['required' => true, 'help' => t('radio.admin.url_help')] + $address)
            ->add('url_low', 'text', t('radio.admin.url_low'), $station->urlLow ?? '', ['help' => t('radio.admin.url_optional')] + $address)
            ->add('url_high', 'text', t('radio.admin.url_high'), $station->urlHigh ?? '', ['help' => t('radio.admin.url_optional')] + $address);

        return Audience::fields($this->app, $form, $station->audience ?? 'all')
            ->add('sort', 'int', t('radio.admin.sort'), $station->sort ?? $this->stations->nextSort(), ['required' => true, 'min' => 0, 'max' => 999999, 'help' => t('radio.admin.sort_help')])
            ->add('active', 'bool', t('radio.admin.active'), $station->active ?? true);
    }

    private function page(?Station $station, Form $form, int $status = 200): Response
    {
        return $this->view('daries.radio-system::admin/station', ['station' => $station, 'form' => $form], $status);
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
