/**
 * Categories of the fake Tonveil. Development only.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { randomUUID } from 'node:crypto';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import type { Reply, State } from './fake-streams.ts';

export interface Category {
  id: string;
  name: string;
  is_default: boolean;
}

export class FakeCategories {
  static readonly defaultId = '628ece52-7bd8-4ee1-badf-29f16744f69b';

  private readonly file: string;

  constructor(file: string) {
    this.file = file;
  }

  /** The categories of the state, with the default one which always exists. */
  static of(state: State): Record<string, Category> {
    return (state.categories ??= {
      [FakeCategories.defaultId]: { id: FakeCategories.defaultId, name: 'Default', is_default: true },
    });
  }

  /** Null if the path is not one of the categories. */
  reply(method: string, url: URL, body: Record<string, unknown>): Reply | null {
    const match = /^\/api\/v1\/categories(?:\/(?<id>[^/]+)(?<media>\/media)?)?$/.exec(url.pathname);
    if (match === null) {
      return null;
    }
    const state = this.read();
    const categories = FakeCategories.of(state);
    const { id, media } = match.groups ?? {};
    if (id === undefined) {
      if (method === 'GET') {
        const items = Object.values(categories)
          .sort((a, b) => a.name.toLowerCase().localeCompare(b.name.toLowerCase()))
          .map((category) => this.shown(state, category));
        return { status: 200, body: { items } };
      }
      return this.save(state, { id: randomUUID(), name: '', is_default: false }, body, 201);
    }
    const category = categories[id];
    if (category === undefined) {
      return this.error(404, 'not_found');
    }
    if (media !== undefined) {
      return this.assign(state, category, body);
    }
    if (method === 'PATCH') {
      return this.save(state, category, body, 200);
    }
    if (category.is_default) {
      return this.error(409, 'conflict');
    }
    delete categories[id];
    for (const title of Object.values(state.media ?? {})) {
      title.category_ids = title.category_ids.filter((each) => each !== id);
    }
    this.write(state);
    return { status: 204 };
  }

  private save(state: State, category: Category, body: Record<string, unknown>, status: number): Reply {
    const name = String(body['name'] ?? '').trim();
    if (name === '' || [...name].length > 100) {
      return this.error(400, 'validation_failed', { field: 'name' });
    }
    const categories = FakeCategories.of(state);
    if (Object.values(categories).some((other) => other.id !== category.id && other.name.toLowerCase() === name.toLowerCase())) {
      return this.error(409, 'conflict');
    }
    category.name = name;
    categories[category.id] = category;
    this.write(state);
    return { status, body: this.shown(state, category) };
  }

  private assign(state: State, category: Category, body: Record<string, unknown>): Reply {
    const add = (body['add'] ?? []) as string[];
    const remove = (body['remove'] ?? []) as string[];
    const titles = state.media ?? {};
    const unknown = add.find((id) => titles[id] === undefined || titles[id].state === 'removed');
    if (unknown !== undefined) {
      return this.error(400, 'validation_failed', { media_id: unknown });
    }
    for (const title of Object.values(titles)) {
      if (add.includes(title.id) && !title.category_ids.includes(category.id)) {
        title.category_ids.push(category.id);
      }
      if (remove.includes(title.id)) {
        title.category_ids = title.category_ids.filter((each) => each !== category.id);
      }
    }
    this.write(state);
    return { status: 200, body: this.shown(state, category) };
  }

  private shown(state: State, category: Category): Record<string, unknown> {
    const count = Object.values(state.media ?? {}).filter(
      (title) => title.state !== 'removed' && title.category_ids.includes(category.id),
    ).length;
    return { ...category, media_count: count };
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
