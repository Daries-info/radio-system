<?php

/**
 * The categories of the library of a server in the admin panel.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Controller\Admin;

use Daries\Radio\Tonveil\Category;
use Daries\Radio\Tonveil\Playlist;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\TonveilException;
use Forenkern\Http\HttpException;
use Forenkern\Http\Response;
use Forenkern\View\Form;

use function Forenkern\t;

final class CategoryController extends LibraryPages
{
    private const int MAX_NAME = 100;

    public function index(int $id): Response
    {
        return $this->listPage($this->server($id), $this->form());
    }

    public function create(int $id): Response
    {
        $server = $this->writable($id);
        $form = $this->form()->read($this->request);
        if ($form->valid) {
            try {
                $category = $this->categoriesApi($server)->create((string)$form->get('name'));
                $this->log('create', $server, $category->name);

                return $this->redirect($this->categoriesPath($server->id), t('radio.category.done.create'));
            } catch (TonveilException $e) {
                if (!$this->refusedName($form, $e)) {
                    return $this->redirect($this->categoriesPath($server->id), $this->failed($server, $e), 'error');
                }
            }
        }

        return $this->listPage($server, $form, 422);
    }

    public function edit(int $id, string $cid): Response
    {
        $server = $this->writable($id);
        $category = $this->find($server, $cid);

        return $category instanceof Response ? $category : $this->editPage($server, $category, $this->form($category->name));
    }

    public function update(int $id, string $cid): Response
    {
        $server = $this->writable($id);
        $category = $this->find($server, $cid);
        if ($category instanceof Response) {
            return $category;
        }
        $form = $this->form($category->name)->read($this->request);
        if ($form->valid) {
            $name = (string)$form->get('name');
            try {
                if ($name !== $category->name) {
                    $this->categoriesApi($server)->rename($category->id, $name);
                    $this->log('rename', $server, \sprintf('%s → %s', $category->name, $name));
                }

                return $this->redirect($this->categoriesPath($server->id), t('saved'));
            } catch (TonveilException $e) {
                if (!$this->refusedName($form, $e)) {
                    return $this->redirect($this->categoriesPath($server->id), $this->failed($server, $e), 'error');
                }
            }
        }

        return $this->editPage($server, $category, $form, 422);
    }

    public function delete(int $id, string $cid): Response
    {
        $server = $this->writable($id);
        $category = $this->find($server, $cid);
        if ($category instanceof Response) {
            return $category;
        }
        try {
            $this->categoriesApi($server)->delete($category->id);
        } catch (TonveilException $e) {
            return $this->redirect($this->categoriesPath($server->id), $this->failed($server, $e), 'error');
        }
        $this->log('delete', $server, $category->name);

        return $this->redirect($this->categoriesPath($server->id), t('radio.category.done.delete'));
    }

    /** The category, or where to go if the server does not tell. */
    private function find(Server $server, string $cid): Category|Response
    {
        try {
            return $this->categoriesApi($server)->all()[$cid] ?? throw new HttpException(404);
        } catch (TonveilException $e) {
            return $this->redirect($this->categoriesPath($server->id), $this->failed($server, $e), 'error');
        }
    }

    private function form(string $name = ''): Form
    {
        return new Form()->add('name', 'text', t('radio.category.name'), $name, ['required' => true, 'max' => self::MAX_NAME]);
    }

    /** Whether the refusal is about the name, which then is told at the field. */
    private function refusedName(Form $form, TonveilException $e): bool
    {
        $error = match (true) {
            $e->unknown => null,
            $e->apiCode === 'conflict' => t('radio.category.error.taken'),
            $e->apiCode === 'validation_failed' => t('radio.category.error.name'),
            default => null,
        };
        $form->error('name', $error);

        return $error !== null;
    }

    private function listPage(Server $server, Form $form, int $status = 200): Response
    {
        $categories = [];
        $problem = $this->problem($server);
        if ($problem === null) {
            try {
                $categories = $this->categoriesApi($server)->all();
            } catch (TonveilException $e) {
                $problem = $this->failed($server, $e);
            }
        }

        return $this->view('daries.radio-system::admin/categories', [
            'server' => $server,
            'categories' => $categories,
            'form' => $form,
            'problem' => $problem,
            'writes' => $server->managesMedia(),
            'library' => $this->path($server->id),
            'path' => $this->categoriesPath($server->id),
        ], $status);
    }

    private function editPage(Server $server, Category $category, Form $form, int $status = 200): Response
    {
        return $this->view('daries.radio-system::admin/category', [
            'server' => $server,
            'category' => $category,
            'form' => $form,
            'list' => $this->categoriesPath($server->id),
            'path' => \sprintf('%s/%s', $this->categoriesPath($server->id), $category->id),
            'warning' => $category->default ? '' : $this->playlistWarning($server, $category),
        ], $status);
    }

    /** Which playlists lose the category, and which of them are empty then. "" if unknown or none. */
    private function playlistWarning(Server $server, Category $category): string
    {
        if (!$server->readsPlaylists()) {
            return '';
        }
        try {
            $playlists = $this->playlistsApi($server)->all();
            $categories = $this->categoriesApi($server)->all();
        } catch (TonveilException $e) {
            $this->failed($server, $e);

            return '';
        }
        $using = array_filter($playlists, static fn(Playlist $playlist): bool => in_array($category->id, $playlist->categoryIds, true));
        if ($using === []) {
            return '';
        }
        $emptied = array_filter($using, static fn(Playlist $playlist): bool => !array_any(
            $categories,
            static fn(Category $other): bool => $other->id !== $category->id && $other->count > 0 && in_array($other->id, $playlist->categoryIds, true),
        ));
        $names = static fn(array $list): string => implode(', ', array_map(static fn(Playlist $playlist): string => $playlist->name, $list));
        $warning = t('radio.category.delete_playlists', ['names' => $names($using)]);

        return $emptied === [] ? $warning : \sprintf('%s %s', $warning, t('radio.category.delete_empty', ['names' => $names($emptied)]));
    }

    private function categoriesPath(int $server): string
    {
        return \sprintf('%s/categories', $this->path($server));
    }

    private function log(string $action, Server $server, string $name): void
    {
        $this->app->adminLog->add(\sprintf('radio.category.%s', $action), \sprintf('%s · %s', $name, $server->name));
    }
}
