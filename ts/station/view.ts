/**
 * The titles on the page of a station.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import type { Dj, Play, Recent } from './recent.ts';

export class StationView {
  private readonly panel: HTMLElement;
  private readonly list: HTMLElement | null;
  private readonly empty: HTMLElement | null;
  private shown = false;
  /** The avatar of the DJ which was written last, the browser rewrites the markup. */
  private avatar: string | null = null;

  constructor(document: Document, panel: HTMLElement) {
    this.panel = panel;
    this.list = document.querySelector<HTMLElement>('.rs-plays');
    this.empty = document.querySelector<HTMLElement>('.rs-none');
  }

  show(answer: Recent | null): void {
    // Until the first answer the page keeps what the server has written.
    if (answer === null && !this.shown) {
      return;
    }
    this.shown = true;
    this.write('.rs-song', this.song(answer));
    this.dj(answer?.dj ?? null);
    const listeners = answer?.listeners ?? null;
    this.write('.rs-count', listeners === null ? '' : this.text('Listeners').replace('{n}', String(listeners)));
    if (answer?.plays) {
      this.plays(answer.plays);
    }
  }

  private song(answer: Recent | null): string {
    if (answer?.online === false) {
      return this.text('Offline');
    }
    const song = answer?.online === true && answer.title !== '' ? [answer.artist, answer.title].filter(Boolean).join(' - ') : '';
    return song || this.text('Unknown');
  }

  private dj(dj: Dj | null): void {
    const line = this.panel.querySelector<HTMLElement>('.rs-dj');
    if (line === null) {
      return;
    }
    line.hidden = dj === null;
    if (dj === null) {
      return;
    }
    const avatar = line.querySelector('.rs-dj-avatar');
    // HTML of the website itself, from the same request as the page.
    if (avatar !== null && this.avatar !== dj.avatar) {
      avatar.innerHTML = this.avatar = dj.avatar;
    }
    const link = line.querySelector('.rs-dj-name');
    if (dj.url === '') {
      link?.removeAttribute('href');
    } else {
      link?.setAttribute('href', dj.url);
    }
    this.write('.rs-dj-name', dj.name);
  }

  private plays(plays: Play[]): void {
    this.list?.replaceChildren(
      ...plays.map((play) => {
        const item = this.panel.ownerDocument.createElement('li');
        item.append(this.span('rs-time muted', play.time), this.span('rs-played', play.song));
        return item;
      }),
    );
    if (this.empty !== null) {
      this.empty.hidden = plays.length > 0;
    }
  }

  private span(name: string, text: string): HTMLElement {
    const span = this.panel.ownerDocument.createElement('span');
    span.className = name;
    span.textContent = text;
    return span;
  }

  private write(selector: string, text: string): void {
    const element = this.panel.querySelector(selector);
    // Unchanged text stays, so that a selection of the visitor is not lost.
    if (element !== null && element.textContent?.trim() !== text) {
      element.textContent = text;
    }
  }

  private text(name: string): string {
    return this.panel.dataset[`text${name}`] ?? '';
  }
}
