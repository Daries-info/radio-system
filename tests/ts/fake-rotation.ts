/**
 * Rotation plans of the fake Tonveil, days in UTC. Development only.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import type { Reply, State } from './fake-streams.ts';

export interface Range {
  from: string;
  to: string;
  level: string;
}

interface Segment {
  days: number;
  level: string;
}

export class FakeRotation {
  private readonly file: string;

  constructor(file: string) {
    this.file = file;
  }

  static today(): string {
    return new Date().toISOString().slice(0, 10);
  }

  static addDays(day: string, days: number): string {
    return new Date(Date.parse(day) + days * 86_400_000).toISOString().slice(0, 10);
  }

  /** The level today, low without a plan. */
  static level(state: State, id: string): string {
    const today = FakeRotation.today();
    return state.rotation?.[id]?.find((range) => range.from <= today && range.to >= today)?.level ?? 'low';
  }

  /** Null if the path is not one of the rotation. */
  reply(method: string, url: URL, body: Record<string, unknown>): Reply | null {
    const match = /^\/api\/v1\/media\/(?:(?<id>[^/]+)\/)?rotation$/.exec(url.pathname);
    if (match === null) {
      return null;
    }
    const state = this.read();
    const id = match.groups?.['id'];
    if (id === undefined) {
      const ids = (body['media_ids'] ?? []) as string[];
      return this.set(state, ids, body) ?? { status: 204 };
    }
    if (state.media?.[id] === undefined) {
      return this.error(404, 'not_found');
    }
    if (method === 'PUT') {
      const refusal = this.set(state, [id], body);
      if (refusal !== null) {
        return refusal;
      }
    }
    return { status: 200, body: this.shown(state, id) };
  }

  /** Replaces the plans from the start day on, earlier days stay. Returns the refusal, if any. */
  private set(state: State, ids: string[], body: Record<string, unknown>): Reply | null {
    const unknown = ids.find((id) => state.media?.[id] === undefined || state.media[id].state === 'removed');
    if (unknown !== undefined) {
      return this.error(400, 'validation_failed', { media_id: unknown });
    }
    const segments = (body['segments'] ?? []) as Segment[];
    if (ids.length === 0 || segments.length > 200 || segments.some((segment) => segment.days < 1 || segment.days > 3660)) {
      return this.error(400, 'validation_failed');
    }
    const start = (body['start_date'] as string | undefined) ?? FakeRotation.today();
    const before = FakeRotation.addDays(start, -1);
    const rotation = (state.rotation ??= {});
    for (const id of ids) {
      const plan = (rotation[id] ?? []).filter((range) => range.from < start);
      for (const range of plan) {
        range.to = range.to < before ? range.to : before;
      }
      let day = start;
      for (const segment of segments) {
        const next = FakeRotation.addDays(day, segment.days);
        if (segment.level !== 'low') {
          plan.push({ from: day, to: FakeRotation.addDays(next, -1), level: segment.level });
        }
        day = next;
      }
      rotation[id] = plan;
    }
    this.write(state);
    return null;
  }

  private shown(state: State, id: string): Record<string, unknown> {
    const today = FakeRotation.today();
    const ranges = (state.rotation?.[id] ?? [])
      .filter((range) => range.to >= today)
      .map((range) => (range.from < today ? { ...range, from: today } : range));
    return { level: FakeRotation.level(state, id), ranges };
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
