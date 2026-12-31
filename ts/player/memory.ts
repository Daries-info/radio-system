/**
 * What the player remembers in the browser.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import type { Now } from './status.ts';

export type Quality = 'normal' | 'low' | 'high';

export const qualities: readonly Quality[] = ['normal', 'low', 'high'];

export type Store = Pick<Storage, 'getItem' | 'setItem' | 'removeItem'>;

/**
 * Choices are kept in the local storage, "something is playing" in the session storage
 * of the tab. The base path keeps installations on the same domain apart.
 */
export class Memory {
  /** How long after leaving a page playback goes on by itself. */
  static readonly resumeSeconds = 30;
  static readonly defaultVolume = 80;

  private readonly local: () => Store;
  private readonly session: () => Store;
  private readonly prefix: string;
  private readonly clock: () => number;

  constructor(local: () => Store, session: () => Store, base: string, clock: () => number = Date.now) {
    this.local = local;
    this.session = session;
    this.prefix = `radio:${base}:`;
    this.clock = clock;
  }

  get station(): number | null {
    const id = Number(this.read(this.local, 'station'));
    return Number.isInteger(id) && id > 0 ? id : null;
  }

  set station(id: number) {
    this.write(this.local, 'station', String(id));
  }

  get quality(): Quality {
    const value = this.read(this.local, 'quality');
    return qualities.find((quality) => quality === value) ?? 'normal';
  }

  set quality(quality: Quality) {
    this.write(this.local, 'quality', quality);
  }

  /** 0 to 100. */
  get volume(): number {
    const value = this.read(this.local, 'volume');
    const volume = value === null || value === '' ? NaN : Number(value);
    return volume >= 0 && volume <= 100 ? volume : Memory.defaultVolume;
  }

  set volume(volume: number) {
    this.write(this.local, 'volume', String(volume));
  }

  /** Whether the bar is minimised. The fallback applies until the visitor has chosen. */
  closed(fallback: boolean): boolean {
    const value = this.read(this.local, 'closed');
    return value === '1' || value === '0' ? value === '1' : fallback;
  }

  setClosed(closed: boolean): void {
    this.write(this.local, 'closed', closed ? '1' : '0');
  }

  markPlaying(station: number): void {
    this.write(this.session, 'playing', `${station}:${this.clock()}`);
  }

  forgetPlaying(): void {
    try {
      this.session().removeItem(`${this.prefix}playing`);
    } catch {
      // Without storage there is nothing to forget.
    }
  }

  /** The station which was playing a moment ago in this tab. */
  resumable(): number | null {
    const [station, time] = (this.read(this.session, 'playing') ?? '').split(':').map(Number);
    if (station === undefined || time === undefined || !(station > 0)) {
      return null;
    }
    return this.clock() - time <= Memory.resumeSeconds * 1000 ? station : null;
  }

  /** The last answer about a station, so that the next page can show it at once. */
  now(station: number): { at: number; now: Now } | null {
    try {
      const value = JSON.parse(this.read(this.session, `now:${station}`) ?? 'null') as { at?: unknown; now?: Now } | null;
      return typeof value?.at === 'number' && value.now !== undefined ? { at: value.at, now: value.now } : null;
    } catch {
      return null;
    }
  }

  cacheNow(station: number, now: Now, at: number): void {
    this.write(this.session, `now:${station}`, JSON.stringify({ at, now }));
  }

  /** Browsers throw if storage is blocked. */
  private read(store: () => Store, key: string): string | null {
    try {
      return store().getItem(this.prefix + key);
    } catch {
      return null;
    }
  }

  private write(store: () => Store, key: string, value: string): void {
    try {
      store().setItem(this.prefix + key, value);
    } catch {
      // The player works without, it only forgets.
    }
  }
}
