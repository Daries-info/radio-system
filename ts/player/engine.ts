/**
 * Plays a live stream.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

export type State = 'idle' | 'connecting' | 'playing' | 'blocked' | 'failed';

export class Engine {
  private static readonly retries: readonly number[] = [2000, 4000, 8000];
  /** Browsers go on trying for minutes before they report a lost stream. */
  private static readonly patience = 10000;

  private readonly audio: HTMLAudioElement;
  private readonly changed: (state: State) => void;
  private readonly interrupted: () => void;

  private address = '';
  /** Tried once if the address fails before it has played. */
  private fallback = '';
  private attempt = 0;
  private timer: ReturnType<typeof setTimeout> | undefined;
  private watchdog: ReturnType<typeof setTimeout> | undefined;
  /** Between two attempts the element is empty and paused. */
  private retrying = false;

  /** Whether sound is wanted, also while the connection is still being made. */
  wanted = false;

  constructor(audio: HTMLAudioElement, changed: (state: State) => void, interrupted: () => void) {
    this.audio = audio;
    this.changed = changed;
    this.interrupted = interrupted;
    audio.preload = 'none';
    audio.addEventListener('playing', () => {
      clearTimeout(this.watchdog);
      this.attempt = 0;
      this.fallback = '';
      this.report('playing');
    });
    audio.addEventListener('waiting', () => {
      this.report('connecting');
      this.watch();
    });
    audio.addEventListener('error', () => this.broken());
    audio.addEventListener('ended', () => this.lost());
    audio.addEventListener('pause', () => {
      // Paused from outside, for example when the headphones are pulled out.
      if (this.wanted && !this.retrying && audio.paused && audio.error === null && !audio.ended) {
        this.interrupted();
      }
    });
  }

  start(address: string, fallback = ''): void {
    this.release();
    this.wanted = true;
    this.address = address;
    this.fallback = fallback === address ? '' : fallback;
    this.attempt = 0;
    this.connect();
  }

  /** Stops the sound and drops the address, else the browser goes on loading. */
  release(): void {
    this.wanted = false;
    this.retrying = false;
    clearTimeout(this.timer);
    clearTimeout(this.watchdog);
    this.drop();
    this.changed('idle');
  }

  private drop(): void {
    this.audio.pause();
    if (this.audio.hasAttribute('src')) {
      this.audio.removeAttribute('src');
      this.audio.load();
    }
  }

  private watch(): void {
    clearTimeout(this.watchdog);
    if (this.wanted && !this.retrying) {
      this.watchdog = setTimeout(() => this.lost(), Engine.patience);
    }
  }

  private connect(): void {
    this.retrying = false;
    this.changed('connecting');
    this.watch();
    this.audio.src = this.address;
    this.audio.play().catch((error: unknown) => {
      // Other failures are reported by the error event.
      if (this.wanted && error instanceof DOMException && error.name === 'NotAllowedError') {
        this.release();
        this.changed('blocked');
      }
    });
  }

  private report(state: State): void {
    if (this.wanted) {
      this.changed(state);
    }
  }

  /** The server may refuse a quality, the normal address is tried instead. */
  private broken(): void {
    if (!this.wanted || this.retrying || this.fallback === '') {
      this.lost();
      return;
    }
    this.address = this.fallback;
    this.fallback = '';
    this.changed('connecting');
    this.retrying = true;
    this.drop();
    this.connect();
  }

  private lost(): void {
    if (!this.wanted || this.retrying) {
      return;
    }
    const delay = Engine.retries[this.attempt++];
    if (delay === undefined) {
      this.release();
      this.changed('failed');
      return;
    }
    this.changed('connecting');
    this.retrying = true;
    clearTimeout(this.watchdog);
    this.drop();
    this.timer = setTimeout(() => this.connect(), delay);
  }
}
