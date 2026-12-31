/**
 * The live page of the crew: keeps the stations up to date.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { CrewBoard } from './crew/board.ts';
import { CardView } from './crew/card.ts';
import { DomCard } from './crew/dom.ts';
import { CrewPoller } from './crew/poller.ts';

class CrewPage {
  private readonly poller: CrewPoller;

  constructor(root: HTMLElement) {
    const data = root.dataset;
    const cards = new Map(
      [...root.querySelectorAll<HTMLElement>('[data-card]')].map((card) => [Number(card.dataset['card']), new CardView(new DomCard(card))]),
    );
    const note = root.querySelector<HTMLElement>('[data-crew-alert]');
    const board = new CrewBoard(
      cards,
      { lost: data['textLost'] ?? '', stale: data['textStale'] ?? '', changed: data['textChanged'] ?? '' },
      (text) => {
        if (note !== null) {
          note.hidden = text === null;
          const span = note.querySelector('span');
          // Unchanged, so that it is not read out again and again.
          if (span !== null && span.textContent !== (text ?? '')) {
            span.textContent = text ?? '';
          }
        }
      },
    );
    this.poller = new CrewPoller(
      {
        // Never kept anywhere else: what the crew sees is not for the player.
        fetch: (address, signal) =>
          fetch(address, { headers: { Accept: 'application/json' }, signal: AbortSignal.any([signal, AbortSignal.timeout(15_000)]) }),
        clock: Date.now,
        later: (run, milliseconds) => {
          const timer = setTimeout(run, milliseconds);
          return () => clearTimeout(timer);
        },
      },
      data['url'] ?? '',
      (answer) => board.show(answer),
      (trouble) => board.trouble(trouble),
    );
  }

  run(): void {
    document.addEventListener('visibilitychange', () => this.follow());
    window.addEventListener('pagehide', () => this.poller.follow(false));
    window.addEventListener('pageshow', () => this.follow());
    this.follow();
  }

  private follow(): void {
    this.poller.follow(!document.hidden);
  }
}

const root = document.querySelector<HTMLElement>('[data-radio-crew]');
if (root !== null) {
  new CrewPage(root).run();
}
