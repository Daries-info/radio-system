/**
 * A card of the crew page in the document.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import type { CardElement } from './card.ts';

export class DomCard implements CardElement {
  private readonly element: HTMLElement;

  constructor(element: HTMLElement) {
    this.element = element;
  }

  write(field: string, text: string): void {
    const target = this.element.querySelector(`[data-field="${field}"]`);
    // Unchanged text stays, so that a selection is not lost.
    if (target !== null && target.textContent !== text) {
      target.textContent = text;
    }
  }

  show(part: string, visible: boolean): void {
    const target = this.element.querySelector<HTMLElement>(`[data-part="${part}"]`);
    if (target !== null) {
      target.hidden = !visible;
    }
  }

  running(running: boolean): void {
    const state = this.element.querySelector('[data-part="state"]');
    state?.classList.toggle('tag-active', running);
    state?.classList.toggle('tag-off', !running);
  }
}
