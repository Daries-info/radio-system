/**
 * The answer of radio/now/…/recent.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { StatusPoller, type Now, type NowCache } from '../player/status.ts';

export interface Play {
  time: string;
  song: string;
}

export interface Recent extends Now {
  /** Null if the station does not show a history. */
  plays: Play[] | null;
}

export class RecentAnswer {
  /** Takes only what has the expected type. */
  static read(data: unknown): Recent {
    const now = StatusPoller.read(data);
    const plays = (data as Record<string, unknown>)['plays'];
    return {
      ...now,
      plays: Array.isArray(plays)
        ? plays.flatMap((play: unknown) => {
            const { time, song } = (play ?? {}) as Record<string, unknown>;
            return typeof time === 'string' && typeof song === 'string' ? [{ time, song }] : [];
          })
        : null,
    };
  }
}

/**
 * Passes "now playing" on to the player bar. Nothing is taken from there:
 * its answers lack the earlier titles.
 */
export class RecentCache implements NowCache<Recent> {
  private readonly shared: NowCache;

  constructor(shared: NowCache) {
    this.shared = shared;
  }

  now(): null {
    return null;
  }

  cacheNow(station: number, { online, artist, title, listeners }: Recent, at: number): void {
    this.shared.cacheNow(station, { online, artist, title, listeners }, at);
  }
}
