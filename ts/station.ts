/**
 * The page of a station: keeps the titles up to date.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { Memory } from './player/memory.ts';
import { StatusPoller, type Target } from './player/status.ts';
import { RecentAnswer, RecentCache, type Recent } from './station/recent.ts';
import { StationView } from './station/view.ts';

class StationPage {
  private readonly poller: StatusPoller<Recent>;
  private readonly target: Target;

  constructor(panel: HTMLElement) {
    const data = panel.dataset;
    this.target = { station: Number(data['radioLive']), address: data['url'] ?? '' };
    const view = new StationView(document, panel);
    this.poller = new StatusPoller<Recent>(
      {
        fetch: (address, signal) =>
          fetch(address, { headers: { Accept: 'application/json' }, signal: AbortSignal.any([signal, AbortSignal.timeout(15_000)]) }),
        clock: Date.now,
        later: (run, milliseconds) => {
          const timer = setTimeout(run, milliseconds);
          return () => clearTimeout(timer);
        },
      },
      new RecentCache(new Memory(() => localStorage, () => sessionStorage, data['base'] ?? '')),
      // The page is there to watch the title: the same pause with and without sound.
      { seconds: Number(data['poll']) || 20, idleSeconds: 0, read: RecentAnswer.read },
      (answer) => view.show(answer),
    );
  }

  run(): void {
    document.addEventListener('visibilitychange', () => this.follow());
    window.addEventListener('pagehide', () => this.poller.stop());
    window.addEventListener('pageshow', () => this.follow());
    this.follow();
  }

  private follow(): void {
    this.poller.follow(this.target, document.hidden ? 'off' : 'idle');
  }
}

const panel = document.querySelector<HTMLElement>('[data-radio-live]');
if (panel !== null) {
  new StationPage(panel).run();
}
