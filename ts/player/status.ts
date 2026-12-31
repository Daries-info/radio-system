/**
 * Asks what the chosen station is playing.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

/** The answer of radio/now. */
export interface Now {
  /** Null if the server has not answered for a while. */
  online: boolean | null;
  artist: string;
  title: string;
  listeners: number | null;
}

/** How much the visitor can see or hear of the title. */
export type Mode = 'off' | 'idle' | 'playing';

export interface Target {
  station: number;
  address: string;
}

/** Keeps the last answer per station, for the next page and the other scripts of the tab. */
export interface NowCache<T extends Now = Now> {
  now(station: number): { at: number; now: T } | null;
  cacheNow(station: number, now: T, at: number): void;
}

export interface PollerOptions<T extends Now = Now> {
  /** Pause while somebody listens. */
  seconds: number;
  /** The shortest pause without sound. */
  idleSeconds?: number;
  read(data: unknown): T;
}

export interface Environment {
  fetch(address: string, signal: AbortSignal): Promise<Response>;
  clock(): number;
  /** Returns how to cancel. */
  later(run: () => void, milliseconds: number): () => void;
}

export class StatusPoller<T extends Now = Now> {
  /** Without sound the player asks less often. */
  static readonly idleSeconds = 60;
  /** How long somebody who has answered is given to answer again. */
  static readonly graceSeconds = 2;
  /** The longest pause after failures. */
  static readonly maxSeconds = 300;
  /** Older answers are not shown. */
  static readonly staleSeconds = 300;

  private readonly environment: Environment;
  private readonly cache: NowCache<T>;
  private readonly options: PollerOptions<T>;
  private readonly show: (now: T | null) => void;
  /** Stations which this visitor may not ask for. */
  private readonly refused = new Set<number>();

  private target: Target | null = null;
  private mode: Mode = 'off';
  private cancel: (() => void) | null = null;
  private running: AbortController | null = null;
  private asked: number | null = null;
  private answered: number | null = null;
  private failures = 0;

  constructor(environment: Environment, cache: NowCache<T>, options: PollerOptions<T>, show: (now: T | null) => void) {
    this.environment = environment;
    this.cache = cache;
    this.options = options;
    this.show = show;
  }

  /** Takes over the station and the mode, asks when it is time. */
  follow(target: Target | null, mode: Mode): void {
    const changed = target?.station !== this.target?.station;
    if (!changed && mode === this.mode) {
      return;
    }
    if (changed) {
      this.abort();
      this.target = target;
      this.failures = 0;
      // What another page has heard a moment ago.
      const cached = target === null ? null : this.cache.now(target.station);
      this.asked = this.answered = cached?.at ?? null;
      this.show(cached === null || this.isStale() ? null : cached.now);
    }
    this.mode = mode;
    if (mode === 'off') {
      this.abort();
    }
    this.plan();
  }

  /** The page is left. */
  stop(): void {
    this.mode = 'off';
    this.abort();
    this.plan();
  }

  private abort(): void {
    this.running?.abort();
    this.running = null;
  }

  private plan(): void {
    this.cancel?.();
    this.cancel = null;
    const target = this.target;
    // A running request plans the next one when it is done.
    if (target === null || this.mode === 'off' || this.running !== null || this.refused.has(target.station)) {
      return;
    }
    if (this.answered !== null && this.isStale()) {
      this.show(null);
    }
    const idle = this.options.idleSeconds ?? StatusPoller.idleSeconds;
    const seconds = this.mode === 'playing' ? this.options.seconds : Math.max(this.options.seconds, idle);
    const pause = Math.min(seconds * 2 ** this.failures, StatusPoller.maxSeconds) * 1000;
    const wait = this.asked === null ? 0 : Math.max(0, this.asked + pause - this.environment.clock());
    this.cancel = this.environment.later(() => {
      if (!this.adopt(target)) {
        void this.ask(target);
      }
    }, wait);
  }

  /** Takes an answer which somebody else in the tab has got since the last one. */
  private adopt(target: Target): boolean {
    const cached = this.cache.now(target.station);
    if (cached === null || cached.at <= (this.answered ?? 0)) {
      return false;
    }
    this.answered = cached.at;
    // A little later than the other one, so that it is first again.
    this.asked = cached.at + StatusPoller.graceSeconds * 1000;
    this.failures = 0;
    this.show(this.isStale() ? null : cached.now);
    this.plan();
    return true;
  }

  private async ask(target: Target): Promise<void> {
    const controller = new AbortController();
    this.running = controller;
    this.asked = this.environment.clock();
    try {
      const response = await this.environment.fetch(target.address, controller.signal);
      if ([401, 403, 404].includes(response.status)) {
        this.refused.add(target.station);
      }
      if (!response.ok) {
        throw new Error(`Status ${response.status}`);
      }
      const now = this.options.read(await response.json());
      // An answer for a station which is not chosen any more is dropped.
      if (!controller.signal.aborted) {
        this.failures = 0;
        this.answered = this.environment.clock();
        this.cache.cacheNow(target.station, now, this.answered);
        this.show(now);
      }
    } catch {
      if (!controller.signal.aborted) {
        this.failures++;
        if (this.refused.has(target.station) || this.isStale()) {
          this.show(null);
        }
      }
    } finally {
      if (this.running === controller) {
        this.running = null;
        this.plan();
      }
    }
  }

  private isStale(): boolean {
    return this.answered === null || this.environment.clock() - this.answered > StatusPoller.staleSeconds * 1000;
  }

  /** Takes only what has the expected type. */
  static read(data: unknown): Now {
    if (typeof data !== 'object' || data === null) {
      throw new Error('No status.');
    }
    const { online, artist, title, listeners } = data as Record<string, unknown>;
    return {
      online: typeof online === 'boolean' ? online : null,
      artist: typeof artist === 'string' ? artist : '',
      title: typeof title === 'string' ? title : '',
      listeners: typeof listeners === 'number' ? listeners : null,
    };
  }
}
