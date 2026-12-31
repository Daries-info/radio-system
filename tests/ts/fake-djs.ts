/**
 * DJ accounts of the fake Tonveil, in the same state file as the streams. Development only.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { randomUUID } from 'node:crypto';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import type { Reply, State } from './fake-streams.ts';

export interface Account {
  id: string;
  username: string;
  display_name: string;
  enabled: boolean;
  stream_ids: string[];
  password: string;
}

export class FakeDjs {
  private readonly file: string;

  constructor(file: string) {
    this.file = file;
  }

  /** Null if the path is not one of the DJs. */
  reply(method: string, url: URL, body: Record<string, unknown>): Reply | null {
    const grant = /^\/api\/v1\/streams\/([^/]+)\/djs\/([^/]+)$/.exec(url.pathname);
    if (grant !== null) {
      return this.grant(method, grant[1] ?? '', grant[2] ?? '');
    }
    const match = /^\/api\/v1\/djs(?:\/([^/]+))?$/.exec(url.pathname);
    if (match === null) {
      return null;
    }
    const state = this.read();
    const djs = (state.djs ??= {});
    const id = match[1];
    if (id === undefined) {
      return method === 'GET' ? { status: 200, body: { items: Object.values(djs).map((dj) => this.shown(dj)) } } : this.create(state, body);
    }
    const dj = djs[id];
    if (dj === undefined) {
      return this.error(404, 'not_found');
    }
    if (method === 'DELETE') {
      delete djs[id];
      this.write(state);
      return { status: 204 };
    }
    if (method === 'PATCH') {
      if (typeof body['username'] === 'string' && this.taken(state, body['username'], id)) {
        return this.error(409, 'conflict');
      }
      Object.assign(dj, body);
      this.write(state);
    }
    return { status: 200, body: this.shown(dj) };
  }

  /** A user name which starts with "lost" is created, but answered with an error. */
  private create(state: State, body: Record<string, unknown>): Reply {
    const username = String(body['username']);
    if (this.taken(state, username)) {
      return this.error(409, 'conflict');
    }
    const dj: Account = {
      id: randomUUID(),
      username,
      display_name: String(body['display_name'] ?? ''),
      enabled: body['enabled'] !== false,
      stream_ids: [],
      password: String(body['password']),
    };
    (state.djs ??= {})[dj.id] = dj;
    this.write(state);
    return username.startsWith('lost') ? this.error(500, 'internal') : { status: 201, body: this.shown(dj) };
  }

  private grant(method: string, stream: string, id: string): Reply {
    const state = this.read();
    const dj = state.djs?.[id];
    if (dj === undefined || state.streams?.[stream] === undefined) {
      return this.error(404, 'not_found');
    }
    dj.stream_ids = dj.stream_ids.filter((other) => other !== stream);
    if (method === 'PUT') {
      dj.stream_ids.push(stream);
    }
    this.write(state);
    return { status: 204 };
  }

  private taken(state: State, username: string, except = ''): boolean {
    return Object.values(state.djs ?? {}).some((dj) => dj.id !== except && dj.username.toLowerCase() === username.toLowerCase());
  }

  private shown({ password: _, ...dj }: Account): Record<string, unknown> {
    return { ...dj, created_at: '2026-12-31T12:00:00Z', updated_at: '2026-12-31T12:00:00Z' };
  }

  private error(status: number, code: string): Reply {
    return { status, body: { error: { code, message: code } } };
  }

  private read(): State {
    return existsSync(this.file) ? (JSON.parse(readFileSync(this.file, 'utf8')) as State) : {};
  }

  private write(state: State): void {
    writeFileSync(this.file, JSON.stringify(state));
  }
}
