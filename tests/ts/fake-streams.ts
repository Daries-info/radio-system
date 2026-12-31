/**
 * Streams, status and history of the fake Tonveil. A test sets them in a JSON file, which
 * is read on every request and written after changes. Development only.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { randomUUID } from 'node:crypto';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';

export interface Entry {
  id: number;
  source: string;
  media_type: string | null;
  started_at: string;
  [field: string]: unknown;
}

export interface State {
  streams?: Record<string, Record<string, unknown>>;
  status?: Record<string, Record<string, unknown>>;
  history?: Record<string, Entry[]>;
}

export interface Reply {
  status: number;
  body?: unknown;
}

export class FakeStreams {
  private readonly file: string;

  constructor(file: string) {
    this.file = file;
  }

  /** Null if the path is not one of the streams, undefined for no answer at all. */
  reply(method: string, url: URL, body: Record<string, unknown>): Reply | null | undefined {
    const match = /^\/api\/v1\/streams(?:\/(?<id>[^/]+)(?:\/(?<action>[a-z]+))?)?$/.exec(url.pathname);
    if (match === null) {
      return null;
    }
    const state = this.read();
    const streams = (state.streams ??= {});
    const { id, action } = match.groups ?? {};

    if (id === undefined) {
      if (method === 'GET') {
        return { status: 200, body: { items: Object.values(streams) } };
      }
      return this.create(state, body);
    }
    const stream = streams[id];
    if (stream === undefined) {
      return this.error(404, 'not_found');
    }
    if (action === 'history') {
      return { status: 200, body: { items: this.history(state.history?.[id] ?? [], url) } };
    }
    if (action === 'status') {
      return { status: 200, body: this.status(state, id) };
    }
    if (action !== undefined) {
      const running = action !== 'stop';
      state.status = { ...state.status, [id]: { ...this.status(state, id), running, enabled: running, program: running ? 'silence' : 'offline' } };
      stream['restart_required'] = false;
      this.write(state);
      return { status: 200, body: state.status?.[id] };
    }
    if (method === 'DELETE') {
      delete streams[id];
      this.write(state);
      return { status: 204 };
    }
    if (method === 'PATCH') {
      const refusal = this.refusal(body);
      if (refusal !== null) {
        return refusal;
      }
      Object.assign(stream, body);
      this.write(state);
    }
    return { status: 200, body: stream };
  }

  private create(state: State, body: Record<string, unknown>): Reply | undefined {
    // Carried out, but the answer never arrives.
    const silent = body['name'] === 'slow';
    const refusal = this.refusal(body);
    if (refusal !== null) {
      return refusal;
    }
    const id = randomUUID();
    const stream = {
      id,
      description: '',
      timezone: 'UTC',
      dj_port: 8000,
      listener_port: 8001,
      grace_seconds: 60,
      max_wait_seconds: null,
      crossfade_ms: 0,
      dj_buffer_ms: 2000,
      default_bitrate: 128,
      listener_formats: ['mp3', 'aac', 'opus'],
      listener_bitrates: [128, 192, 256, 320],
      opus_titles: false,
      autodj_enabled: false,
      base_playlist_id: null,
      restart_required: false,
      ...body,
    };
    (state.streams ??= {})[id] = stream;
    this.write(state);
    return silent ? undefined : { status: 201, body: stream };
  }

  /** Names which stand for the errors of Tonveil. */
  private refusal(body: Record<string, unknown>): Reply | null {
    switch (body['name']) {
      case 'taken':
        return this.error(409, 'port_in_use', { port: 8001 });
      case 'invalid':
        return this.error(400, 'validation_failed', { field: 'name', rule: 'blank' });
      default:
        return null;
    }
  }

  private status(state: State, id: string): Record<string, unknown> {
    return (
      state.status?.[id] ?? { running: false, enabled: false, program: 'offline', dj: { state: 'none' }, title: '', listeners: 0, restart_required: false }
    );
  }

  /** Newest first, from <= start < to, like Tonveil. */
  private history(entries: Entry[], url: URL): Entry[] {
    const time = (name: string, fallback: number): number => {
      const value = url.searchParams.get(name);
      return value === null ? fallback : this.microseconds(value);
    };
    const to = time('to', this.microseconds(new Date(Date.now() + 1000).toISOString()));
    const from = time('from', to - 86_400_000_000);
    const excluded = (url.searchParams.get('exclude_media_type') ?? '').split(',');
    return entries
      .filter((entry) => {
        const started = this.microseconds(entry.started_at);
        return started >= from && started < to && (entry.media_type === null || !excluded.includes(entry.media_type));
      })
      .sort((a, b) => this.microseconds(b.started_at) - this.microseconds(a.started_at) || b.id - a.id)
      .slice(0, Number(url.searchParams.get('limit') ?? 500));
  }

  private microseconds(time: string): number {
    const fraction = /\.(\d+)/.exec(time)?.[1] ?? '';
    return Math.floor(Date.parse(time) / 1000) * 1_000_000 + Number(fraction.padEnd(6, '0').slice(0, 6));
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
