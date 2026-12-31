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
    element.querySelector('select')?.addEventListener('change', () => this.ask());
  }

  asking(): boolean {
    return this.element.ownerDocument.querySelector('dialog[open]') !== null;
  }

  held(): boolean {
    return this.element.querySelector('form:focus-within, form:hover') !== null;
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

  read(name: string): string {
    return this.element.querySelector<HTMLInputElement>(`[data-value="${name}"]`)?.value ?? '';
  }

  fill(name: string, value: string): void {
    for (const input of this.element.querySelectorAll<HTMLInputElement>(`[data-value="${name}"]`)) {
      input.value = value;
    }
  }

  question(text: string): void {
    const form = this.form();
    if (form !== null) {
      form.dataset['question'] = text;
      this.ask();
    }
  }

  lock(locked: boolean): void {
    for (const button of this.element.querySelectorAll('button')) {
      button.disabled = locked;
    }
  }

  /** A question which was confirmed before the page was left is asked again. */
  reset(): void {
    delete this.form()?.dataset['confirmed'];
  }

  private ask(): void {
    const form = this.form();
    const label = form?.querySelector('select')?.selectedOptions[0]?.textContent?.trim() ?? '';
    const question = form?.dataset['question'] ?? '';
    const at = question.lastIndexOf('{block}');
    if (form !== null && at >= 0) {
      form.dataset['confirm'] = question.slice(0, at) + label + question.slice(at + '{block}'.length);
    }
  }

  private form(): HTMLFormElement | null {
    return this.element.querySelector<HTMLFormElement>('[data-part="disconnect"]');
  }
}
