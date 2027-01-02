/**
 * Playlists of the fake Tonveil, with the rules of the server. Development only.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { randomUUID } from 'node:crypto';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { FakeCategories } from './fake-categories.ts';
import { FakeMedia } from './fake-media.ts';
import type { Reply, State } from './fake-streams.ts';

export interface StoredPlaylist {
  id: string;
  name: string;
  stream_id: string | null;
  kind: string;
  shuffle: boolean;
  category_ids: string[];
  items: { id: string; media_id: string }[];
  is_default: boolean;
}

export class FakePlaylists {
  static readonly defaultId = 'ea709264-3174-431f-853f-630f548455aa';

  private static readonly maxItems = 2000;

  private readonly file: string;

  constructor(file: string) {
    this.file = file;
  }

  /** The playlists of the state, with the default one which always exists. */
  static of(state: State): Record<string, StoredPlaylist> {
    return (state.playlists ??= {
      [FakePlaylists.defaultId]: {
        id: FakePlaylists.defaultId,
        name: 'Default',
        stream_id: null,
        kind: 'categories',
        shuffle: true,
        category_ids: [FakeCategories.defaultId],
        items: [],
        is_default: true,
      },
    });
  }

  /** Null if the path is not one of the playlists. With own streams the key is restricted to them. */
  reply(method: string, url: URL, body: Record<string, unknown>, own: string[] | null): Reply | null {
    const match = /^\/api\/v1\/playlists(?:\/(?<id>[^/]+)(?<items>\/items(?:\/(?<item>[^/]+))?)?)?$/.exec(url.pathname);
    if (match === null) {
      return null;
    }
    const state = this.read();
    const playlists = FakePlaylists.of(state);
    const { id, items, item } = match.groups ?? {};
    if (id === undefined) {
      return method === 'GET' ? this.list(state, own) : this.create(state, body, own);
    }
    const playlist = playlists[id];
    if (playlist === undefined || !this.visible(playlist.stream_id, own)) {
      return this.error(404, 'not_found');
    }
    if (method === 'GET') {
      return { status: 200, body: this.detail(state, playlist) };
    }
    if (own !== null && playlist.stream_id === null) {
      return this.error(403, 'forbidden');
    }
    if (items !== undefined) {
      return this.entries(state, playlist, method, item, body);
    }
    return method === 'DELETE' ? this.delete(state, playlist) : this.update(state, playlist, body, own);
  }

  private list(state: State, own: string[] | null): Reply {
    const items = Object.values(FakePlaylists.of(state))
      .filter((playlist) => this.visible(playlist.stream_id, own))
      .sort((a, b) => a.name.toLowerCase().localeCompare(b.name.toLowerCase()))
      .map((playlist) => this.shown(state, playlist));
    return { status: 200, body: { items } };
  }

  private create(state: State, body: Record<string, unknown>, own: string[] | null): Reply {
    const kind = String(body['kind'] ?? '');
    const media = (body['media_ids'] ?? []) as string[];
    const categories = (body['category_ids'] ?? []) as string[];
    const playlist: StoredPlaylist = {
      id: randomUUID(),
      name: String(body['name'] ?? '').trim(),
      stream_id: (body['stream_id'] ?? null) as string | null,
      kind,
      shuffle: kind === 'categories' || body['shuffle'] === true,
      category_ids: categories,
      items: [],
      is_default: false,
    };
    if (!this.named(playlist.name) || (kind !== 'tracks' && kind !== 'categories')) {
      return this.error(400, 'validation_failed');
    }
    const refusal = this.owner(state, playlist.stream_id, own);
    if (refusal !== null) {
      return refusal;
    }
    const otherKind = kind === 'categories' ? media.length > 0 || body['shuffle'] === false : categories.length > 0;
    if (otherKind || this.unknownCategory(state, categories) || media.length > FakePlaylists.maxItems) {
      return this.error(400, 'validation_failed');
    }
    const unusable = this.unusable(state, media);
    if (unusable !== null) {
      return unusable;
    }
    playlist.items = media.map((mediaId) => ({ id: randomUUID(), media_id: mediaId }));
    FakePlaylists.of(state)[playlist.id] = playlist;
    this.write(state);
    return { status: 201, body: this.detail(state, playlist) };
  }

  private update(state: State, playlist: StoredPlaylist, body: Record<string, unknown>, own: string[] | null): Reply {
    if (Object.keys(body).length === 0) {
      return this.error(400, 'validation_failed');
    }
    const categories = body['category_ids'] as string[] | undefined;
    const stream = 'stream_id' in body ? (body['stream_id'] as string | null) : playlist.stream_id;
    if (
      playlist.is_default &&
      (stream !== null || (categories !== undefined && !categories.includes(FakeCategories.defaultId)))
    ) {
      return this.error(409, 'conflict');
    }
    const name = 'name' in body ? String(body['name']).trim() : playlist.name;
    const shuffle = 'shuffle' in body ? body['shuffle'] === true : playlist.shuffle;
    const otherKind = playlist.kind === 'categories' ? !shuffle : (categories?.length ?? 0) > 0;
    if (!this.named(name) || otherKind || this.unknownCategory(state, categories ?? [])) {
      return this.error(400, 'validation_failed');
    }
    if ('stream_id' in body) {
      const refusal = this.owner(state, stream, own);
      if (refusal !== null) {
        return refusal;
      }
      if (stream !== null && this.users(state, playlist.id).some((user) => user !== stream)) {
        return this.error(409, 'conflict');
      }
    }
    Object.assign(playlist, { name, shuffle, stream_id: stream, category_ids: categories ?? playlist.category_ids });
    this.write(state);
    return { status: 200, body: this.detail(state, playlist) };
  }

  private delete(state: State, playlist: StoredPlaylist): Reply {
    if (playlist.is_default || this.users(state, playlist.id).length > 0) {
      return this.error(409, 'conflict');
    }
    delete FakePlaylists.of(state)[playlist.id];
    this.write(state);
    return { status: 204 };
  }

  private entries(
    state: State,
    playlist: StoredPlaylist,
    method: string,
    item: string | undefined,
    body: Record<string, unknown>,
  ): Reply {
    if (playlist.kind !== 'tracks') {
      return this.error(400, 'validation_failed');
    }
    if (method === 'DELETE') {
      const left = playlist.items.filter((entry) => entry.id !== item);
      if (left.length === playlist.items.length) {
        return this.error(404, 'not_found');
      }
      playlist.items = left;
      this.write(state);
      return { status: 204 };
    }
    const media = body['media_ids'] as string[] | undefined;
    if (media === undefined || media.length > FakePlaylists.maxItems || (method === 'POST' && media.length === 0)) {
      return this.error(400, 'validation_failed');
    }
    const unusable = this.unusable(state, media);
    if (unusable !== null) {
      return unusable;
    }
    // Every entry gets a new id, also those which only move.
    const added = media.map((mediaId) => ({ id: randomUUID(), media_id: mediaId }));
    playlist.items = method === 'PUT' ? added : [...playlist.items, ...added];
    this.write(state);
    return { status: 200, body: this.detail(state, playlist) };
  }

  private shown(state: State, playlist: StoredPlaylist): Record<string, unknown> {
    const { items, category_ids: categories, ...shown } = playlist;
    const known = FakeCategories.of(state);
    return {
      ...shown,
      category_ids: categories.filter((id) => known[id] !== undefined),
      // Entries of titles which are deleted for good are gone.
      item_count: items.filter((entry) => state.media?.[entry.media_id] !== undefined).length,
      created_at: '2027-01-02T10:00:00Z',
      updated_at: '2027-01-02T10:00:00Z',
    };
  }

  private detail(state: State, playlist: StoredPlaylist): Record<string, unknown> {
    const items = playlist.items.flatMap((entry) => {
      const title = state.media?.[entry.media_id];
      return title === undefined ? [] : [{ id: entry.id, media: FakeMedia.shown(state, title) }];
    });
    return { ...this.shown(state, playlist), items };
  }

  private visible(stream: string | null, own: string[] | null): boolean {
    return own === null || stream === null || own.includes(stream);
  }

  /** Refusals for the stream a playlist shall belong to. */
  private owner(state: State, stream: string | null, own: string[] | null): Reply | null {
    if (stream === null) {
      return own === null ? null : this.error(403, 'forbidden');
    }
    if (!this.visible(stream, own)) {
      return this.error(404, 'not_found');
    }
    return state.streams?.[stream] === undefined ? this.error(400, 'validation_failed') : null;
  }

  private users(state: State, playlist: string): string[] {
    const base = Object.entries(state.streams ?? {})
      .filter(([, stream]) => stream['base_playlist_id'] === playlist)
      .map(([id]) => id);
    return [...base, ...(state.playlistUsers?.[playlist] ?? [])];
  }

  private named(name: string): boolean {
    return name !== '' && [...name].length <= 100;
  }

  private unknownCategory(state: State, ids: string[]): boolean {
    const known = FakeCategories.of(state);
    return ids.some((id) => known[id] === undefined);
  }

  private unusable(state: State, ids: string[]): Reply | null {
    const id = ids.find((each) => state.media?.[each] === undefined || state.media[each].state === 'removed');
    return id === undefined ? null : this.error(400, 'validation_failed', { media_id: id });
  }

  private error(status: number, code: string, details?: Record<string, unknown>): Reply {
    return { status, body: { error: { code, message: code, ...(details === undefined ? {} : { details }) } } };
  }

  private read(): State {
    return existsSync(this.file) ? (JSON.parse(readFileSync(this.file, 'utf8')) as State) : {};
  }

  private write(state: State): void {
    writeFileSync(this.file, JSON.stringify(state));
  }
}
