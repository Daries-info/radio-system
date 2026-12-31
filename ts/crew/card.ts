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
  write(field: string, text: string): void;
  show(part: string, visible: boolean): void;
  running(running: boolean): void;
}

export class CardView {
  private readonly element: CardElement;

  constructor(element: CardElement) {
    this.element = element;
  }

  apply(card: Card): void {
    for (const name of CrewAnswer.texts) {
      this.element.write(name, card[name]);
    }
    for (const part of ['state', 'song', 'dj', 'note'] as const) {
      this.element.show(part, card[part] !== '');
    }
    this.element.running(card.running);
  }
}
