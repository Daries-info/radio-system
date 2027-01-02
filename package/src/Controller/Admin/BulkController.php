<?php

/**
 * Changes the titles chosen in the list at once.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Library\BulkAction;
use Daries\Radio\Library\BulkResult;
use Daries\Radio\Library\BulkRun;
use Daries\Radio\Library\LibraryFilter;
use Daries\Radio\Library\PlaylistAddition;
use Daries\Radio\Library\RotationPlan;
use Daries\Radio\Library\Uploads;
use Daries\Radio\Program\ProgramAccess;
use Daries\Radio\Tonveil\Category;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\Playlist;
use Daries\Radio\Tonveil\PlaylistKind;
use Daries\Radio\Tonveil\PlaylistsApi;
use Daries\Radio\Tonveil\RotationLevel;
use Daries\Radio\Tonveil\RotationSegment;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\Stream;
use Daries\Radio\Tonveil\TonveilException;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;
use Forenkern\View\Form;

use function Forenkern\t;

final class BulkController extends LibraryPages
{
    private const int PHASES = 3;

    /** The page which names the titles and asks what exactly to do. */
    public function confirm(int $id): Response
    {
        return $this->handle($id, false);
    }

    public function run(int $id): Response
    {
        return $this->handle($id, true);
    }

    private function handle(int $id, bool $run): Response
    {
        $server = $this->writable($id);
        $filter = LibraryFilter::read(fn(string $key): string => $this->request->input(\sprintf('filter_%s', $key)));
        $back = $this->listPath($server->id, $filter, $filter->page);
        $action = BulkAction::tryFrom($this->request->input('action'));
        $ids = array_values(array_unique(array_map(strtolower(...), array_filter($this->request->list('ids'), Stream::isId(...)))));
        if ($action === null || !in_array($action, BulkAction::forState($filter->state), true) || $ids === [] || count($ids) > LibraryFilter::PER_PAGE) {
            return $this->redirect($back, t('radio.bulk.error.none'), 'error');
        }
        // The route asks for the right of the library only.
        if ($action === BulkAction::AddPlaylist && (!$this->app->user->can(ProgramAccess::MANAGE) || !$server->writesPlaylist(null))) {
            throw new HttpException(403);
        }
        try {
            $page = $this->api($server)->page($filter->search, $filter->type, $filter->state, LibraryFilter::PER_PAGE, $filter->offset(), $filter->category);
            $categories = in_array($action, [BulkAction::AddCategory, BulkAction::RemoveCategory], true) ? $this->categoriesApi($server)->all() : [];
        } catch (TonveilException $e) {
            return $this->redirect($back, $this->failed($server, $e), 'error');
        }
        $titles = array_values(array_filter($page->items, static fn(Media $media): bool => in_array($media->id, $ids, true)));
        $missing = count($ids) - count($titles);
        $other = 0;
        if ($action === BulkAction::Rotation) {
            // Only music follows the rotation, a plan must not wait for a change of the type.
            $music = array_values(array_filter($titles, static fn(Media $media): bool => $media->type === 'music'));
            $other = count($titles) - count($music);
            $titles = $music;
        }
        if ($titles === []) {
            return $this->redirect($back, t($other > 0 ? 'radio.bulk.error.no_music' : 'radio.bulk.error.gone'), 'error');
        }
        $playlists = [];
        if ($action === BulkAction::AddPlaylist) {
            try {
                $playlists = array_filter($this->playlistsApi($server)->all(), static fn(Playlist $playlist): bool => $playlist->kind === PlaylistKind::Tracks);
            } catch (TonveilException $e) {
                return $this->redirect($back, $this->failed($server, $e, 'radio.playlist.error'), 'error');
            }
            if ($playlists === []) {
                return $this->redirect($back, t('radio.bulk.error.no_playlist'), 'error');
            }
        }
        $form = $this->form($action, $categories, $playlists);
        if (!$run) {
            return $this->confirmPage($server, $filter, $action, $titles, $form, $missing, $other);
        }
        $form->read($this->request);
        $segments = $action === BulkAction::Rotation ? $this->segments($form) : [];
        if (!$form->valid) {
            return $this->confirmPage($server, $filter, $action, $titles, $form, $missing, $other, 422);
        }

        return $action === BulkAction::AddPlaylist
            ? $this->toPlaylist($server, $titles, (string)$form->get('target'), $back)
            : $this->apply($server, $action, $titles, $form, $segments, $back);
    }

    /** @param non-empty-list<Media> $titles */
    private function toPlaylist(Server $server, array $titles, string $target, string $back): Response
    {
        $contained = 0;
        try {
            $api = $this->playlistsApi($server);
            $addition = PlaylistAddition::of($api->find($target), array_column($titles, 'id'));
            $contained = $addition->contained;
            if ($addition->tooMany) {
                return $this->redirect($back, t('radio.playlist.error.full', ['n' => PlaylistsApi::MAX_ITEMS]), 'error');
            }
            if ($addition->media !== []) {
                $api->add($target, $addition->media);
                $this->logBulk($server, BulkAction::AddPlaylist, count($addition->media));
            }
        } catch (TonveilException $e) {
            return $this->redirect($back, $this->failed($server, $e, 'radio.playlist.error'), 'error');
        }
        $message = t('radio.bulk.done', ['n' => count($addition->media)]);

        return $this->redirect($back, $contained === 0 ? $message : \sprintf('%s %s', $message, t('radio.bulk.contained', ['n' => $contained])));
    }

    private function logBulk(Server $server, BulkAction $action, int $number): void
    {
        $this->app->adminLog->add('radio.library.bulk', \sprintf('%s · %d · %s', t(\sprintf('radio.bulk.action.%s', $action->value)), $number, $server->name));
    }

    /**
     * @param non-empty-list<Media> $titles
     * @param list<RotationSegment> $segments
     */
    private function apply(Server $server, BulkAction $action, array $titles, Form $form, array $segments, string $back): Response
    {
        $api = $this->api($server);
        $ids = array_column($titles, 'id');
        $value = static fn(string $field): string => (string)$form->get($field);
        $once = static function (callable $request) use ($titles): BulkResult {
            $request();

            return new BulkResult($titles, 0, 0, 0);
        };
        $each = static fn(callable $change): BulkResult => new BulkRun()->each($titles, $change(...));
        try {
            $result = match ($action) {
                BulkAction::AddCategory => $once(fn() => $this->categoriesApi($server)->assign($value('target'), add: $ids)),
                BulkAction::RemoveCategory => $once(fn() => $this->categoriesApi($server)->assign($value('target'), remove: $ids)),
                BulkAction::Rotation => $once(fn() => $this->rotationApi($server)->replaceMany($ids, $value('start'), $segments)),
                BulkAction::Type => $each(fn(Media $media) => $api->update($media->id, ['type' => $value('value')])),
                BulkAction::Genre => $each(fn(Media $media) => $api->update($media->id, ['genre' => $value('value')])),
                BulkAction::Remove => $each(fn(Media $media) => $api->remove($media->id)),
                BulkAction::Restore => $each(fn(Media $media) => $api->restore($media->id)),
                // Handled by toPlaylist().
                BulkAction::AddPlaylist => throw new HttpException(400),
            };
        } catch (TonveilException $e) {
            return $this->redirect($back, $this->failed($server, $e), 'error');
        }
        if ($action === BulkAction::Restore) {
            $uploads = new Uploads($this->app->db);
            foreach ($result->done as $media) {
                $uploads->restored($server->id, $media->id);
            }
        }
        if ($result->done !== [] || $result->unclear > 0) {
            $this->logBulk($server, $action, count($result->done) + $result->unclear);
        }

        return $this->redirect($back, $this->report($server, $result), $result->refused + $result->unclear + $result->skipped === 0 ? 'ok' : 'error');
    }

    /**
     * @param array<string, Category> $categories
     * @param array<string, Playlist> $playlists
     */
    private function form(BulkAction $action, array $categories, array $playlists): Form
    {
        $form = new Form();
        $choose = ['' => t('radio.bulk.choose')];
        if ($action === BulkAction::AddCategory || $action === BulkAction::RemoveCategory) {
            $options = $choose + array_map(static fn(Category $category): string => $category->name, $categories);
            $form->add('target', 'select', t('radio.library.categories'), '', ['options' => $options, 'required' => true]);
        } elseif ($action === BulkAction::AddPlaylist) {
            $options = $choose + array_map(static fn(Playlist $playlist): string => $playlist->name, $playlists);
            $form->add('target', 'select', t('radio.bulk.playlist'), '', ['options' => $options, 'required' => true]);
        } elseif ($action === BulkAction::Type) {
            $types = $choose;
            foreach (Media::TYPES as $type) {
                $types[$type] = t(\sprintf('radio.library.type.%s', $type));
            }
            $form->add('value', 'select', t('radio.library.field.type'), '', ['options' => $types, 'required' => true]);
        } elseif ($action === BulkAction::Genre) {
            $form->add('value', 'text', t('radio.library.field.genre'), '', ['required' => true, 'max' => 100]);
        } elseif ($action === BulkAction::Rotation) {
            $today = gmdate('Y-m-d');
            $form->add('start', 'date', t('radio.bulk.start'), $today, ['required' => true, 'min' => $today, 'max' => RotationPlan::add($today, 3650)]);
            $levels = [];
            foreach (RotationLevel::cases() as $level) {
                $levels[$level->value] = t(\sprintf('radio.rotation.level.%s', $level->value));
            }
            $defaults = [RotationLevel::High, RotationLevel::Medium, RotationLevel::Low];
            for ($phase = 1; $phase <= self::PHASES; $phase++) {
                $form->add(\sprintf('days%d', $phase), 'int', t('radio.bulk.days', ['n' => $phase]), '', ['min' => 1, 'max' => 3660]);
                $form->add(\sprintf('level%d', $phase), 'select', t('radio.bulk.level', ['n' => $phase]), $defaults[$phase - 1]->value, ['options' => $levels]);
            }
        }

        return $form;
    }

    /**
     * The phases of the rotation, one after the other. At least one, none left out in between.
     *
     * @return list<RotationSegment>
     */
    private function segments(Form $form): array
    {
        if (!$form->valid) {
            return [];
        }
        $segments = [];
        for ($phase = 1; $phase <= self::PHASES; $phase++) {
            $days = $form->number(\sprintf('days%d', $phase));
            $level = RotationLevel::tryFrom((string)$form->get(\sprintf('level%d', $phase)));
            if ($days === null || $level === null) {
                continue;
            }
            if (count($segments) < $phase - 1) {
                $form->error(\sprintf('days%d', count($segments) + 1), t('radio.bulk.error.gap'));
            }
            $segments[] = new RotationSegment($days, $level);
        }
        if ($segments === []) {
            $form->error('days1', t('radio.bulk.error.phases'));
        }

        return $segments;
    }

    /** @param list<Media> $titles */
    private function confirmPage(
        Server $server,
        LibraryFilter $filter,
        BulkAction $action,
        array $titles,
        Form $form,
        int $missing,
        int $other,
        int $status = 200,
    ): Response {
        return $this->view('daries.radio-system::admin/library-bulk', [
            'server' => $server,
            'action' => $action,
            'titles' => $titles,
            'form' => $form,
            'missing' => $missing,
            'other' => $other,
            'hidden' => $filter->query($filter->page),
            'path' => $this->path($server->id),
            'back' => $this->listPath($server->id, $filter, $filter->page),
        ], $status);
    }
}
