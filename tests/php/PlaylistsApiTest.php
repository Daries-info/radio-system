<?php

/**
 * Tests of the playlists in the client, against the fake server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

namespace Daries\Radio\Tests;

use Daries\Radio\Tonveil\CategoriesApi;
use Daries\Radio\Tonveil\FileBody;
use Daries\Radio\Tonveil\Media;
use Daries\Radio\Tonveil\MediaApi;
use Daries\Radio\Tonveil\Playlist;
use Daries\Radio\Tonveil\PlaylistKind;
use Daries\Radio\Tonveil\PlaylistsApi;
use Daries\Radio\Tonveil\Server;
use Daries\Radio\Tonveil\TonveilException;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;

#[RequiresPhpExtension('pdo_sqlite')]
#[RequiresPhpExtension('curl')]
final class PlaylistsApiTest extends TonveilTestCase
{
    private const string FOREIGN = 'f30ec67b-9ac4-493e-af59-a88d2f3b4e51';

    public function testAListOfTitlesIsCreatedFilledSortedAndDeleted(): void
    {
        $api = $this->playlists();
        $first = $this->title('first');
        $second = $this->title('second');

        $list = $api->create(['name' => 'Morning', 'kind' => 'tracks', 'shuffle' => false, 'stream_id' => self::STREAM, 'media_ids' => [$first->id]]);
        self::assertSame(self::STREAM, $list->playlist->streamId);
        self::assertSame(PlaylistKind::Tracks, $list->playlist->kind);
        $list = $api->add($list->playlist->id, [$second->id, $first->id]);
        self::assertSame([$first->id, $second->id, $first->id], $list->mediaIds());

        $sorted = $api->replace($list->playlist->id, [$second->id, $first->id]);
        self::assertSame([$second->id, $first->id], $sorted->mediaIds());

        $api->removeItem($sorted->playlist->id, $sorted->entries[0]->id);
        $left = $api->find($sorted->playlist->id);
        self::assertSame($sorted->entries[1]->id, $left->entries[0]->id);
        self::assertSame(1, $left->playlist->count);

        self::assertSame([], $api->replace($left->playlist->id, [])->entries);
        $api->delete($left->playlist->id);
        self::assertSame(['Default'], array_column($api->all(), 'name'));
    }

    public function testFalseAndNullReachTheServer(): void
    {
        $api = $this->playlists();
        $list = $api->create(['name' => 'Night', 'kind' => 'tracks', 'shuffle' => true, 'stream_id' => self::STREAM]);

        $changed = $api->update($list->playlist->id, ['shuffle' => false, 'stream_id' => null])->playlist;

        self::assertFalse($changed->shuffle);
        self::assertNull($changed->streamId);
    }

    public function testACategoryPlaylistIsShuffled(): void
    {
        $category = new CategoriesApi($this->clients()->for($this->server))->create('Quiet');
        $playlist = $this->playlists()->create(['name' => 'Quiet hours', 'kind' => 'categories', 'category_ids' => [$category->id]])->playlist;

        self::assertTrue($playlist->shuffle);
        self::assertSame([$category->id], $playlist->categoryIds);
    }

    public function testTheDefaultPlaylistAndAPlaylistInUseStay(): void
    {
        $api = $this->playlists();
        $default = $this->standard($api);
        $list = $api->create(['name' => 'Night', 'kind' => 'tracks'])->playlist;
        $this->fake->set(['playlistUsers' => [$list->id => [self::STREAM]]] + $this->fake->state());

        self::assertSame('conflict', $this->refused(fn() => $api->delete($default->id)));
        self::assertSame('conflict', $this->refused(fn() => $api->delete($list->id)));
        self::assertSame('validation_failed', $this->refused(fn() => $api->add($default->id, [$this->title('first')->id])));
    }

    public function testATitleInTheBinIsNotTaken(): void
    {
        $api = $this->playlists();
        $title = $this->title('first');
        new MediaApi($this->clients()->for($this->server))->remove($title->id);
        $list = $api->create(['name' => 'Night', 'kind' => 'tracks'])->playlist;

        self::assertSame('validation_failed', $this->refused(fn() => $api->add($list->id, [$title->id])));
    }

    public function testARestrictedKeyChangesOnlyPlaylistsOfItsStreams(): void
    {
        $this->fake->set(['streams' => [self::STREAM => $this->stream(), self::FOREIGN => $this->stream(['id' => self::FOREIGN])]]);
        $api = new PlaylistsApi($this->clients()->for($this->restricted()));
        $own = $api->create(['name' => 'Own', 'kind' => 'tracks', 'stream_id' => self::FOREIGN])->playlist;

        self::assertSame(['Default', 'Own'], array_column($api->all(), 'name'));
        self::assertSame(self::FOREIGN, $own->streamId);
        self::assertSame('forbidden', $this->code(fn() => $api->create(['name' => 'All', 'kind' => 'tracks'])));
    }

    public function testAPlaylistLongerThanTheUsualLimitIsRead(): void
    {
        $title = $this->title('first');
        $api = $this->playlists();
        $list = $api->create(['name' => 'Long', 'kind' => 'tracks'])->playlist;
        $state = $this->fake->state();
        $state['media'][$title->id]['album'] = str_repeat('x', 500);
        $state['playlists'][$list->id]['items'] = array_map(
            static fn(int $number): array => ['id' => \sprintf('00000000-0000-4000-8000-%012d', $number), 'media_id' => $title->id],
            range(1, PlaylistsApi::MAX_ITEMS),
        );
        $this->fake->set($state);

        self::assertCount(PlaylistsApi::MAX_ITEMS, $api->find($list->id)->entries);
    }

    private function restricted(): Server
    {
        $this->servers->save($this->server->id, [
            'api_key' => $this->crypto->encrypt('restricted'), 'all_streams' => 0, 'stream_ids' => self::FOREIGN,
            'permissions' => 'playlists:read,playlists:write',
        ]);
        $server = $this->servers->find($this->server->id) ?? self::fail('Not stored');
        self::assertTrue($server->writesPlaylist(self::FOREIGN));
        self::assertFalse($server->writesPlaylist(null));
        self::assertFalse($server->writesPlaylist(self::STREAM));

        return $server;
    }

    private function standard(PlaylistsApi $api): Playlist
    {
        return array_find($api->all(), static fn(Playlist $playlist): bool => $playlist->default) ?? self::fail('No default');
    }

    /** @param callable(): mixed $call */
    private function refused(callable $call): string
    {
        try {
            $call();
        } catch (TonveilException $e) {
            return $e->apiCode;
        }
        self::fail('Not refused');
    }

    /** @param callable(): mixed $call */
    private function code(callable $call): string
    {
        try {
            $call();
        } catch (TonveilException $e) {
            return $e->error->value;
        }
        self::fail('Not refused');
    }

    private function title(string $content): Media
    {
        $path = \sprintf('%s/%s', $this->folder(), md5($content));
        file_put_contents($path, $content);

        return new MediaApi($this->clients()->for($this->server))->upload(new FileBody($path, strlen($content)), \sprintf('The Waves - %s.mp3', $content), 'music');
    }

    private function playlists(): PlaylistsApi
    {
        return new PlaylistsApi($this->clients()->for($this->server));
    }
}
