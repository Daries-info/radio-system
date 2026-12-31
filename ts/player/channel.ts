/**
 * Keeps one sound at a time across tabs and windows.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

export interface Transport {
  onmessage: ((event: MessageEvent) => void) | null;
  postMessage(message: unknown): void;
  close(): void;
}

interface Message {
  type: 'claim' | 'ask' | 'here';
  id: string;
  since: number;
}

/**
 * The player which was started last wins. It tells the others once it can be heard,
 * so that a window which the browser does not let play leaves the bar playing.
 */
export class Channel {
  private readonly create: () => Transport | null;
  private readonly id: string;
  private readonly takenOver: () => void;

  private transport: Transport | null = null;
  private since: number | null = null;
  private answered: (() => void) | null = null;

  constructor(create: () => Transport | null, id: string, takenOver: () => void) {
    this.create = create;
    this.id = id;
    this.takenOver = takenOver;
    this.open();
  }

  open(): void {
    if (this.transport !== null) {
      return;
    }
    this.transport = this.create();
    if (this.transport !== null) {
      this.transport.onmessage = (event) => this.receive(event.data as Message);
    }
  }

  close(): void {
    this.since = null;
    this.transport?.close();
    this.transport = null;
  }

  /** Playback was started, but there is no sound yet. */
  intend(since: number): void {
    this.since = since;
  }

  /** The sound is there: the others stop. */
  claim(): void {
    if (this.since !== null) {
      this.post('claim', this.since);
    }
  }

  release(): void {
    this.since = null;
  }

  /** Whether another tab or window is playing. */
  othersPlay(wait = 300): Promise<boolean> {
    if (this.transport === null) {
      return Promise.resolve(false);
    }
    return new Promise((resolve) => {
      const timer = setTimeout(() => {
        this.answered = null;
        resolve(false);
      }, wait);
      this.answered = () => {
        clearTimeout(timer);
        this.answered = null;
        resolve(true);
      };
      this.post('ask', 0);
    });
  }

  private receive(message: Message): void {
    if (message.type === 'here') {
      this.answered?.();
    } else if (this.since !== null && message.type === 'ask') {
      this.post('here', this.since);
    } else if (this.since !== null && message.type === 'claim') {
      if (message.since > this.since || (message.since === this.since && message.id > this.id)) {
        this.since = null;
        this.takenOver();
      }
    }
  }

  private post(type: Message['type'], since: number): void {
    this.transport?.postMessage({ type, id: this.id, since } satisfies Message);
  }
}
