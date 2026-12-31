/**
 * The elements of the player page.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import type { Catalog, Station } from './catalog.ts';
import type { State } from './engine.ts';
import { qualities, type Quality } from './memory.ts';
import type { Now } from './status.ts';

export class Controls {
  private readonly body: HTMLElement;
  private readonly stationSelect: HTMLSelectElement;
  private readonly qualitySelect: HTMLSelectElement;
  private readonly volume: HTMLElement;
  private readonly level: HTMLInputElement;

  readonly play: HTMLButtonElement;

  constructor(document: Document) {
    this.body = document.body;
    this.play = this.element<HTMLButtonElement>('.rs-play');
    this.stationSelect = this.element<HTMLSelectElement>('.rs-stations');
    this.qualitySelect = this.element<HTMLSelectElement>('.rs-qualities');
    this.volume = this.element('.rs-volume');
    this.level = this.element<HTMLInputElement>('.rs-level');
  }

  /** The stations as the server has written them. */
  stations(): Station[] {
    return Array.from(this.stationSelect.options, (option) => ({
      id: Number(option.value),
      title: option.dataset['title'] ?? '',
      color: option.dataset['color'] ?? '',
      page: option.dataset['page'] ?? '',
      status: option.dataset['status'] ?? '',
      addresses: Object.fromEntries(
        qualities.flatMap((quality) => {
          const address = option.dataset[quality];
          return address === undefined ? [] : [[quality, address]];
        }),
      ),
    }));
  }

  /** The station which the server has chosen. */
  get serverChoice(): number {
    return Number(Array.from(this.stationSelect.options).find((option) => option.defaultSelected)?.value);
  }

  /** Leaves out what this browser cannot play. */
  offer(catalog: Catalog): void {
    for (const option of Array.from(this.stationSelect.options)) {
      if (catalog.find(Number(option.value)) === undefined) {
        option.remove();
      }
    }
    this.pick(this.stationSelect).hidden = catalog.stations.length < 2;
    this.play.disabled = catalog.stations.length === 0;
  }

  show(catalog: Catalog, station: Station, quality: Quality): void {
    this.stationSelect.value = String(station.id);
    this.body.style.setProperty('--rs-color', station.color);
    for (const link of this.body.querySelectorAll<HTMLAnchorElement>('.rs-name, .rs-details')) {
      link.href = station.page;
    }
    this.element('.rs-name').textContent = station.title;

    const offered = catalog.qualities(station);
    this.qualitySelect.replaceChildren(
      ...offered.map((value) => new Option(this.qualitySelect.dataset[value] ?? value, value)),
    );
    this.qualitySelect.value = catalog.quality(station, quality);
    this.pick(this.qualitySelect).hidden = offered.length < 2;
  }

  render(state: State, wanted: boolean): void {
    const text = (name: string): string => this.body.dataset[`text${name}`] ?? '';
    const states: Record<State, string> = {
      idle: '',
      connecting: text('Connecting'),
      playing: text('Playing'),
      blocked: text('Resume'),
      failed: text('Failed'),
    };
    this.element('.rs-state').textContent = states[state];
    this.body.classList.toggle('is-on', wanted);
    this.body.classList.toggle('is-failed', state === 'failed');
    // A message about the connection takes the place of the title.
    this.body.classList.toggle('is-busy', state === 'connecting' || state === 'blocked' || state === 'failed');
    this.play.setAttribute('aria-label', text(wanted ? 'Stop' : state === 'blocked' ? 'Resume' : 'Play'));
  }

  /** Title and listeners of the station, as far as they are known. */
  track(now: Now | null): void {
    let song = '';
    let count = '';
    if (now?.online === false) {
      song = this.body.dataset['textOffline'] ?? '';
    } else if (now?.online === true) {
      song = [now.artist, now.title].filter(Boolean).join(' – ');
      if (now.listeners !== null) {
        count = (this.body.dataset['textListeners'] ?? '').replace('{n}', String(now.listeners));
      }
    }
    const element = this.element('.rs-song');
    element.textContent = song;
    element.title = song;
    this.element('.rs-count').textContent = count;
    this.body.classList.toggle('has-track', song !== '' || count !== '');
  }

  setVolume(volume: number, settable: boolean): void {
    this.level.value = String(volume);
    this.volume.hidden = !settable;
  }

  setClosed(closed: boolean): void {
    this.body.classList.toggle('is-closed', closed);
  }

  onStation(handler: (id: number) => void): void {
    this.stationSelect.addEventListener('change', () => handler(Number(this.stationSelect.value)));
  }

  onQuality(handler: (quality: Quality) => void): void {
    this.qualitySelect.addEventListener('change', () => handler(this.qualitySelect.value as Quality));
  }

  onVolume(handler: (volume: number) => void): void {
    this.level.addEventListener('input', () => handler(Number(this.level.value)));
  }

  /** The buttons exist in the bar only. */
  onClick(selector: string, handler: () => void): void {
    this.body.querySelector(selector)?.addEventListener('click', handler);
  }

  private pick(select: HTMLSelectElement): HTMLElement {
    return select.closest<HTMLElement>('.rs-pick') ?? select;
  }

  private element<T extends HTMLElement = HTMLElement>(selector: string): T {
    const element = this.body.querySelector<T>(selector);
    if (element === null) {
      throw new Error(`Player element ${selector} is missing.`);
    }
    return element;
  }
}
