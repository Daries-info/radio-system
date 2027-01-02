<?php

/**
 * The titles of the servers in the admin panel.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Closure;
use Daries\Radio\Library\BulkAction;
use Daries\Radio\Library\LibraryAccess;
use Daries\Radio\Library\LibraryFilter;
use Daries\Radio\Library\RotationPlan;
use Daries\Radio\Library\TimeCode;
use Daries\Radio\Library\TitleChanges;
use Daries\Radio\Library\UploadLimits;
use Daries\Radio\Program\ProgramAccess;
use Daries\Radio\Library\Uploads;
use Daries\Radio\Tonveil\Category;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\MediaApi;
use Daries\Radio\Tonveil\RotationRange;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\TonveilException;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;
use Forenkern\View\Form;

use function Forenkern\t;

/** Search, change and remove the titles of a server. */
final class LibraryController extends LibraryPages
{
    /** With a single server its titles at once. */
    public function index(): Response
    {
        $servers = $this->readable();

        return count($servers) === 1
            ? $this->redirect($this->path($servers[0]->id))
            : $this->view('daries.radio-system::admin/library-servers', ['servers' => $servers]);
    }

    public function show(int $id): Response
    {
        $server = $this->server($id);
        $filter = LibraryFilter::read($this->request->query(...));
        $items = [];
        $total = 0;
        $problem = $this->problem($server);
        $categories = [];
        if ($problem === null) {
            try {
                $categories = $this->categoriesApi($server)->all();
                $page = $this->api($server)->page($filter->search, $filter->type, $filter->state, LibraryFilter::PER_PAGE, $filter->offset(), $filter->category);
                $total = $page->total;
                // Also after a change of several titles left fewer pages.
                if ($filter->page > $filter->pages($total)) {
                    return $this->redirect($this->listPath($server->id, $filter, $filter->pages($total)));
                }
                $items = array_map(static fn(Media $media): array => [
                    'media' => $media,
                    'duration' => $media->durationMs > 0 ? TimeCode::format($media->durationMs, tenths: false) : '–',
                    'categories' => self::names($media, $categories),
                ], $page->items);
            } catch (TonveilException $e) {
                $problem = $this->failed($server, $e);
            }
        }

        return $this->view('daries.radio-system::admin/library', [
            'server' => $server,
            'others' => count($this->readable()) > 1,
            'filter' => $filter,
            'items' => $items,
            'total' => $total,
            'pages' => $filter->pages($total),
            'problem' => $problem,
            'path' => $this->path($server->id),
            'types' => Media::TYPES,
            'states' => Media::STATES,
            'categories' => $categories,
            'actions' => $this->actions($server, $filter),
            'hidden' => $filter->query($filter->page),
        ]);
    }

    /** @return list<BulkAction> what may be done with several titles of this list */
    private function actions(Server $server, LibraryFilter $filter): array
    {
        if (!$server->managesMedia()) {
            return [];
        }
        $plans = $this->app->user->can(ProgramAccess::MANAGE) && $server->writesPlaylist(null);

        return array_values(array_filter(
            BulkAction::forState($filter->state),
            static fn(BulkAction $action): bool => $plans || $action !== BulkAction::AddPlaylist,
        ));
    }

    public function title(int $id, string $mid): Response
    {
        $server = $this->server($id);
        if ($this->problem($server) !== null) {
            return $this->redirect($this->path($id));
        }
        try {
            $media = $this->api($server)->find($mid);
        } catch (TonveilException $e) {
            return $this->lost($server, $e);
        }

        $categories = $this->categories($server);

        return $this->titlePage($server, $media, $this->form($media, $categories), $categories);
    }

    public function update(int $id, string $mid): Response
    {
        $server = $this->writable($id);
        try {
            $media = $this->api($server)->find($mid);
        } catch (TonveilException $e) {
            return $this->lost($server, $e);
        }
        $path = $this->titlePath($server->id, $media->id);
        $categories = $this->categories($server);
        // Without the list the checked ones cannot be read: nothing must be lost unnoticed.
        if ($categories === null && $this->request->input('has_categories') === '1') {
            return $this->redirect($path, t('radio.library.error.categories'), 'error');
        }
        if ($this->request->input('base') !== TitleChanges::fingerprint($media)) {
            return $this->titlePage($server, $media, $this->form($media, $categories), $categories, t('radio.library.changed'), 409);
        }
        // A form which came without the categories must not get them: none would be checked.
        $form = $this->form($media, $this->request->input('has_categories') === '1' ? $categories : null)->read($this->request);
        $input = [];
        $checked = null;
        foreach ($form->fields as $name => $field) {
            if ($name === 'categories') {
                /** @var list<string> $checked */
                $checked = $field['value'];
            } else {
                $input[$name] = (string)$field['value'];
            }
        }
        $standard = array_find($categories ?? [], static fn(Category $category): bool => $category->default);
        $changes = TitleChanges::read($media, $input, $checked, $standard->id ?? '');
        foreach ($changes->errors as $field => $key) {
            $form->error($field, t($key));
        }
        if (!$form->valid) {
            return $this->titlePage($server, $media, $form, $categories, status: 422);
        }
        if ($changes->changes !== []) {
            try {
                $media = $this->api($server)->update($media->id, $changes->changes);
            } catch (TonveilException $e) {
                return $this->redirect($path, $this->failed($server, $e), 'error');
            }
            $this->logTitle('edit', $server, $media);
        }

        return $this->redirect($path, t('saved'));
    }

    /** Into the bin: the file stays. */
    public function remove(int $id, string $mid): Response
    {
        return $this->change($id, $mid, 'remove', static fn(MediaApi $api) => $api->remove($mid));
    }

    public function restore(int $id, string $mid): Response
    {
        return $this->change($id, $mid, 'restore', static fn(MediaApi $api) => $api->restore($mid));
    }

    /** For good, only out of the bin. */
    public function delete(int $id, string $mid): Response
    {
        return $this->change($id, $mid, 'delete', static fn(MediaApi $api) => $api->delete($mid));
    }

    /** @param Closure(MediaApi): mixed $run */
    private function change(int $id, string $mid, string $action, Closure $run): Response
    {
        $server = $this->writable($id);
        try {
            $api = $this->api($server);
            $media = $api->find($mid);
            if ($action === 'delete' && $media->state !== 'removed') {
                return $this->redirect($this->titlePath($id, $media->id), t('radio.library.error.not_removed'), 'error');
            }
            $run($api);
        } catch (TonveilException $e) {
            return $this->lost($server, $e);
        }
        if ($action === 'restore') {
            new Uploads($this->app->db)->restored($server->id, $media->id);
        }
        $this->logTitle($action, $server, $media);

        return $this->redirect(
            $action === 'restore' ? $this->titlePath($id, $media->id) : $this->path($id),
            t(\sprintf('radio.library.done.%s', $action)),
        );
    }

    /** @return array<string, Category>|null null if they cannot be asked for */
    private function categories(Server $server): ?array
    {
        try {
            return $this->categoriesApi($server)->all();
        } catch (TonveilException $e) {
            $this->failed($server, $e);

            return null;
        }
    }

    /**
     * @param array<string, Category> $categories
     * @return list<string> names of those of the title
     */
    private static function names(Media $media, array $categories): array
    {
        return array_values(array_map(
            static fn(Category $category): string => $category->name,
            array_filter($categories, static fn(Category $category): bool => in_array($category->id, $media->categoryIds, true)),
        ));
    }

    /** @param array<string, Category>|null $categories */
    private function form(Media $media, ?array $categories): Form
    {
        $values = TitleChanges::values($media);
        $types = [];
        foreach (Media::TYPES as $type) {
            $types[$type] = t(\sprintf('radio.library.type.%s', $type));
        }
        $form = new Form();
        $form->add('title', 'text', t('radio.library.field.title'), $values['title'], ['required' => true, 'max' => 500]);
        foreach (['artist' => 500, 'album' => 500, 'genre' => 100] as $field => $max) {
            $form->add($field, 'text', t(\sprintf('radio.library.field.%s', $field)), $values[$field], ['max' => $max]);
        }
        $form->add('year', 'text', t('radio.library.field.year'), $values['year'], ['max' => 4]);
        $form->add('type', 'select', t('radio.library.field.type'), $values['type'], ['options' => $types]);
        foreach (['start' => $media->audioStartMs, 'end' => $media->audioEndMs] as $field => $found) {
            $form->add($field, 'text', t(\sprintf('radio.library.field.%s', $field)), $values[$field], [
                'max' => 12,
                'placeholder' => 'm:ss,d',
                'help' => t('radio.library.cut_help', ['time' => $found === null ? '–' : TimeCode::format($found)]),
            ]);
        }

        if ($categories !== null && $categories !== []) {
            $form->add('categories', 'checks', t('radio.library.categories'), $media->categoryIds, [
                'options' => array_map(static fn(Category $category): string => $category->name, $categories),
            ]);
        }

        return $form;
    }

    /** @param array<string, Category>|null $categories */
    private function titlePage(Server $server, Media $media, Form $form, ?array $categories, string $note = '', int $status = 200): Response
    {
        $rotation = [];
        $unknownRotation = '';
        if ($media->type === 'music') {
            try {
                $date = static fn(string $day): string => RotationPlan::date($day)->format(t('format.date'));
                $rotation = array_map(static fn(RotationRange $range): array => [
                    'from' => $range->from,
                    'to' => $range->to,
                    'shown' => \sprintf('%s – %s', $date($range->from), $date($range->to)),
                    'level' => $range->level->value,
                ], $this->rotationApi($server)->of($media->id)->ranges);
            } catch (TonveilException $e) {
                $unknownRotation = $this->failed($server, $e);
            }
        }

        return $this->view('daries.radio-system::admin/library-title', [
            'rotation' => $rotation,
            'rotationProblem' => $unknownRotation,
            'rotationForm' => $this->rotationForm(),
            'server' => $server,
            'media' => $media,
            'form' => $form,
            'note' => $note,
            'categories' => self::names($media, $categories ?? []),
            'base' => TitleChanges::fingerprint($media),
            'writes' => $server->managesMedia(),
            'path' => $this->titlePath($server->id, $media->id),
            'list' => $this->path($server->id),
            'duration' => $media->durationMs > 0 ? TimeCode::format($media->durationMs) : '–',
            'size' => \sprintf('%s MB', number_format($media->size / 1_048_576, 1, t('format.decimal'), '')),
            'available' => $this->available,
            'formats' => UploadLimits::extensions(),
        ], $status);
    }

    /** A title which is gone is not found, other failures are told on the list. */
    private function lost(Server $server, TonveilException $e): Response
    {
        if ($e->apiCode === 'not_found' && !$e->unknown) {
            throw new HttpException(404);
        }

        return $this->redirect($this->path($server->id), $this->failed($server, $e), 'error');
    }
}
