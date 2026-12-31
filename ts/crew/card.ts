/**
 * Writes the answer into the card of a station.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { CrewAnswer, type Card } from './answer.ts';

/** The card on the page, see dom.ts. */
export interface CardElement {
  /** A question is on screen. */
  asking(): boolean;
  /** One of its forms has the focus or the pointer. */
  held(): boolean;
  write(field: string, text: string): void;
  show(part: string, visible: boolean): void;
  running(running: boolean): void;
  /** A hidden field of the forms. */
  read(name: string): string;
  fill(name: string, value: string): void;
  question(text: string): void;
  lock(locked: boolean): void;
}

export type Later = (run: () => void, milliseconds: number) => () => void;

export class CardView {
  /** Buttons stay locked this long after they would hit something else. */
  static readonly lockSeconds = 2;
  /** Focus and pointer can stay behind, they do not stop the card for longer. */
  static readonly heldSeconds = 30;

  private readonly element: CardElement;
  private readonly later: Later;
  private frozen = false;
  private cancel: (() => void) | null = null;
  private patience: (() => void) | null = null;
  private overdue = false;

  constructor(element: CardElement, later: Later) {
    this.element = element;
    this.later = later;
  }

  /** Ids, names and the question change together, or not at all. */
  apply(card: Card): void {
    if (this.element.asking() || this.waits()) {
      return;
    }
    if (card.playbackId !== this.element.read('playbackId') || card.djId !== this.element.read('djId')) {
      this.hold();
    }
    for (const name of CrewAnswer.texts) {
      this.element.write(name, card[name]);
    }
    for (const name of CrewAnswer.values) {
      this.element.fill(name, card[name]);
    }
    for (const part of ['state', 'song', 'next', 'dj', 'note'] as const) {
      this.element.show(part, card[part] !== '');
    }
    for (const part of ['skip', 'onAir', 'disconnect'] as const) {
      this.element.show(part, card[part]);
    }
    this.element.question(card.confirm);
    this.element.running(card.running);
  }

  /** While the answers cannot be trusted nothing can be done. */
  freeze(frozen: boolean): void {
    this.frozen = frozen;
    this.lock();
  }

  /** Whether the card is left alone because somebody is about to use it. */
  private waits(): boolean {
    if (!this.element.held()) {
      this.patience?.();
      this.patience = null;
      this.overdue = false;
      return false;
    }
    this.patience ??= this.later(() => (this.overdue = true), CardView.heldSeconds * 1000);
    return !this.overdue;
  }

  private hold(): void {
    this.cancel?.();
    this.cancel = this.later(() => {
      this.cancel = null;
      this.lock();
    }, CardView.lockSeconds * 1000);
    this.lock();
  }

  private lock(): void {
    this.element.lock(this.frozen || this.cancel !== null);
  }
}
