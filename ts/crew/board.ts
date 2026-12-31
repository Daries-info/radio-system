/**
 * All cards of the crew page and the note about trouble.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import type { Card } from './answer.ts';
import type { CardView } from './card.ts';
import type { Trouble } from './poller.ts';

export type Alerts = Record<Trouble | 'changed', string>;

export class CrewBoard {
  private readonly cards: ReadonlyMap<number, CardView>;
  private readonly texts: Alerts;
  private readonly alert: (text: string | null) => void;

  constructor(cards: ReadonlyMap<number, CardView>, texts: Alerts, alert: (text: string | null) => void) {
    this.cards = cards;
    this.texts = texts;
    this.alert = alert;
  }

  show(cards: Card[]): void {
    const changed = cards.length !== this.cards.size || cards.some((card) => !this.cards.has(card.id));
    this.alert(changed ? this.texts.changed : null);
    const answered = new Map(cards.map((card) => [card.id, card]));
    for (const [id, view] of this.cards) {
      const card = answered.get(id);
      view.freeze(card === undefined);
      if (card !== undefined) {
        view.apply(card);
      }
    }
  }

  trouble(trouble: Trouble): void {
    this.alert(this.texts[trouble]);
    for (const view of this.cards.values()) {
      view.freeze(true);
    }
  }
}
