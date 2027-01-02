/**
 * Titles of the fake Tonveil, in the same state file as the streams. Development only.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { createHash, randomUUID } from 'node:crypto';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { FakeCategories } from './fake-categories.ts';
import { FakeRotation } from './fake-rotation.ts';
import type { Reply, State } from './fake-streams.ts';

export interface Title {
  id: string;
  path: string;
  original_name: string;
  size: number;
  type: string;
  state: string;
  title: string;
  artist: string;
  category_ids: string[];
  /** Stands for the audio, not part of the answers. */
  hash: string;
  [field: string]: unknown;
}

export class FakeMedia {
  static readonly formats = ['mp3', 'aac', 'm4a', 'm4b', 'mp4', 'flac', 'wav', 'aif', 'aiff', 'ogg', 'oga', 'opus'];

  private readonly file: string;

  constructor(file: string) {
    this.file = file;
  }

  /** Null if the path is not one of the titles. */
  reply(method: string, url: URL, content: Buffer): Reply | null {
    if (url.pathname === '/api/v1/settings') {
      return { status: 200, body: { max_upload_mb: this.read().maxUploadMb ?? 1024 } };
    }
    const match = /^\/api\/v1\/media(?:\/(?<id>[^/]+)(?:\/(?<action>file|restore))?)?$/.exec(url.pathname);
    if (match === null) {
      return null;
    }
    const state = this.read();
    const titles = (state.media ??= {});
    const { id, action } = match.groups ?? {};
    if (id === undefined) {
      return method === 'GET' ? this.list(state, url) : this.upload(state, url, content);
    }
    const title = titles[id];
    if (title === undefined) {
      return this.error(404, 'not_found');
    }
    const failure = method === 'GET' ? undefined : state.failTitles?.[title.id];
    if (failure !== undefined) {
      return failure === 'garbled' ? { status: 200, body: 'garbled' } : this.error(500, failure);
    }
    if (action === 'file') {
      return this.replace(state, title, url, content);
    }
    if (action === 'restore') {
      if (title.state !== 'removed') {
        return this.error(409, 'conflict');
      }
      title.state = 'ready';
    } else if (method === 'DELETE') {
      if (url.searchParams.get('delete_file') === 'true') {
        delete titles[id];
        delete state.rotation?.[id];
      } else {
        title.state = 'removed';
      }
      this.write(state);
      return { status: 204 };
    } else if (method === 'PATCH') {
      const changes = JSON.parse(content.toString()) as Record<string, unknown>;
      if (changes['title'] === 'invalid') {
        return this.error(400, 'validation_failed', { field: 'title' });
      }
      const categories = changes['category_ids'] as string[] | undefined;
      if (categories?.some((each) => FakeCategories.of(state)[each] === undefined)) {
        return this.error(400, 'validation_failed');
      }
      // As Tonveil: only without given categories does a new type move into or out of the default one.
      if (categories === undefined && typeof changes['type'] === 'string' && changes['type'] !== title.type) {
        this.standard(title, changes['type'] === 'music', title.type === 'music');
      }
      Object.assign(title, changes, { updated_at: new Date().toISOString() });
    }
    this.write(state);
    return { status: 200, body: FakeMedia.shown(state, title) };
  }

  private list(state: State, url: URL): Reply {
    const [q, type, wanted, category] = ['q', 'type', 'state', 'category_id'].map((name) => url.searchParams.get(name));
    const found = Object.values(state.media ?? {})
      .filter((title) => category === null || title.category_ids.includes(category ?? ''))
      .filter((title) => (wanted === null ? title.state !== 'removed' : title.state === wanted))
      .filter((title) => type === null || title.type === type)
      .filter(
        (title) =>
          q === null ||
          [title.title, title.artist, title['album'], title.path, title.original_name].join(' ').toLowerCase().includes((q ?? '').toLowerCase()),
      )
      .sort((a, b) => a.artist.localeCompare(b.artist) || a.title.localeCompare(b.title));
    const offset = Number(url.searchParams.get('offset') ?? 0);
    const items = found.slice(offset, offset + Number(url.searchParams.get('limit') ?? 100)).map((title) => FakeMedia.shown(state, title));
    return { status: 200, body: { items, total: found.length } };
  }

  private upload(state: State, url: URL, content: Buffer): Reply {
    const name = url.searchParams.get('filename') ?? '';
    const refusal = this.refusal(state, name, content);
    if (refusal !== null) {
      return refusal;
    }
    const hash = this.hash(content);
    const titles = (state.media ??= {});
    const same = Object.values(titles).find((title) => title.hash === hash);
    if (same !== undefined && same.state !== 'missing') {
      return this.error(409, 'duplicate', { media_id: same.id });
    }
    const id = same?.id ?? randomUUID();
    const [artist, title] = this.fromName(name);
    const now = new Date().toISOString();
    const entry: Title = same ?? {
      id,
      location_id: '742cc1cb-e8e1-4e64-b60b-817575030940',
      path: `${id}.${this.extension(name)}`,
      original_name: name,
      size: content.length,
      type: url.searchParams.get('type') ?? 'music',
      state: 'pending',
      title,
      artist,
      album: '',
      genre: '',
      year: null,
      duration_ms: 0,
      start_cut_ms: null,
      end_cut_ms: null,
      audio_start_ms: null,
      audio_end_ms: null,
      error: '',
      missing_fields: [],
      category_ids: [],
      created_at: now,
      updated_at: now,
      hash,
    };
    entry.state = 'pending';
    if (same === undefined) {
      this.standard(entry, entry.type === 'music', false);
    }
    titles[id] = entry;
    this.write(state);
    return state.failUpload === 'stored' ? this.error(500, 'internal') : { status: 201, body: FakeMedia.shown(state, entry) };
  }

  private replace(state: State, title: Title, url: URL, content: Buffer): Reply {
    if (title.state === 'removed') {
      return this.error(409, 'conflict');
    }
    const name = url.searchParams.get('filename') ?? '';
    const refusal = this.refusal(state, name, content);
    if (refusal !== null) {
      return refusal;
    }
    const hash = this.hash(content);
    const other = Object.values(state.media ?? {}).find((each) => each.hash === hash && each.id !== title.id);
    if (other !== undefined) {
      return this.error(409, 'duplicate', { media_id: other.id });
    }
    const version = Number(/~(\d+)\./.exec(title.path)?.[1] ?? 0) + 1;
    Object.assign(title, {
      hash,
      size: content.length,
      original_name: name,
      path: `${title.id}~${version}.${this.extension(name)}`,
      start_cut_ms: null,
      end_cut_ms: null,
    });
    this.write(state);
    return state.failUpload === 'stored' ? this.error(500, 'internal') : { status: 200, body: FakeMedia.shown(state, title) };
  }

  /** What is refused before anything is stored. */
  private refusal(state: State, name: string, content: Buffer): Reply | null {
    switch (state.failUpload) {
      case 'busy':
        return this.error(503, 'busy');
      case 'no_space':
        return this.error(507, 'no_space');
      case 'no_location':
        return this.error(409, 'no_location');
      case 'internal':
        return this.error(500, 'internal');
    }
    if (!FakeMedia.formats.includes(this.extension(name)) || content.toString('latin1', 0, 6) === 'BROKEN') {
      return this.error(415, 'unsupported_format');
    }
    return content.length > (state.maxUploadMb ?? 1024) * 1024 * 1024 ? this.error(413, 'too_large') : null;
  }

  /** A title as the API answers it. */
  static shown(state: State, title: Title): Record<string, unknown> {
    const { hash, ...shown } = title;
    return { ...shown, rotation_level: FakeRotation.level(state, title.id) };
  }

  private standard(title: Title, add: boolean, remove: boolean): void {
    const id = FakeCategories.defaultId;
    if (add && !title.category_ids.includes(id)) {
      title.category_ids.push(id);
    } else if (!add && remove) {
      title.category_ids = title.category_ids.filter((each) => each !== id);
    }
  }

  private hash(content: Buffer): string {
    return createHash('sha256').update(content).digest('hex');
  }

  private extension(name: string): string {
    return name.slice(name.lastIndexOf('.') + 1).toLowerCase();
  }

  /** "Artist - Title.ext" */
  private fromName(name: string): [string, string] {
    const stem = name.slice(0, name.lastIndexOf('.'));
    const split = stem.indexOf(' - ');
    return split < 0 ? ['', stem] : [stem.slice(0, split), stem.slice(split + 3)];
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
