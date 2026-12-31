/**
 * Asks every few seconds what the streams of the crew are doing.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import type { Environment } from '../player/status.ts';
import { CrewAnswer, type Card } from './answer.ts';

/** "lost" without access any more, "stale" without an answer for a while. */
export type Trouble = 'lost' | 'stale';

export class CrewPoller {
  /** The next request starts this long after an answer. */
  static readonly seconds = 5;
  static readonly staleSeconds = 30;

  private readonly environment: Environment;
  private readonly address: string;
  private readonly show: (cards: Card[]) => void;
  private readonly trouble: (trouble: Trouble) => void;

  private visible = false;
  private lost = false;
  private cancel: (() => void) | null = null;
  private running: AbortController | null = null;
  private answered: number;
  private asked: number;

  constructor(environment: Environment, address: string, show: (cards: Card[]) => void, trouble: (trouble: Trouble) => void) {
    this.environment = environment;
    this.address = address;
    this.show = show;
    this.trouble = trouble;
    // The page has just been written by the server.
    this.answered = this.asked = environment.clock();
  }

  /** Asks while the page is seen. */
  follow(visible: boolean): void {
    this.visible = visible;
    if (!visible) {
      this.running?.abort();
      this.running = null;
    } else {
      this.checkAge();
    }
    this.plan();
  }

  private plan(): void {
    this.cancel?.();
    this.cancel = null;
    // A running request plans the next one when it is done.
    if (!this.visible || this.lost || this.running !== null) {
      return;
    }
    const wait = Math.max(0, this.asked + CrewPoller.seconds * 1000 - this.environment.clock());
    this.cancel = this.environment.later(() => void this.ask(), wait);
  }

  private async ask(): Promise<void> {
    const controller = new AbortController();
    this.running = controller;
    try {
      const response = await this.environment.fetch(this.address, controller.signal);
      if (response.status === 401 || response.status === 403) {
        this.lost = true;
        this.trouble('lost');
        return;
      }
      if (!response.ok) {
        throw new Error(`Status ${response.status}`);
      }
      const cards = CrewAnswer.read(await response.json());
      if (!controller.signal.aborted) {
        this.answered = this.environment.clock();
        this.show(cards);
      }
    } catch {
      if (!controller.signal.aborted) {
        this.checkAge();
      }
    } finally {
      if (this.running === controller) {
        this.running = null;
        this.asked = this.environment.clock();
        this.plan();
      }
    }
  }

  private checkAge(): void {
    if (!this.lost && this.environment.clock() - this.answered > CrewPoller.staleSeconds * 1000) {
      this.trouble('stale');
    }
  }
}
