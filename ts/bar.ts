/**
 * The page around the player bar.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { Memory } from './player/memory.ts';
import type { PlayerApi } from './player.ts';

/** Shows the bar and passes the play buttons of the page on to it. */
class Bar {
  private readonly frame = document.querySelector<HTMLIFrameElement>('.rs-bar');
  private waiting: number | null = null;

  run(): void {
    if (this.frame !== null) {
      this.show(this.frame);
    }
    document.addEventListener('click', (event) => this.clicked(event));
  }

  private show(frame: HTMLIFrameElement): void {
    const memory = new Memory(() => localStorage, () => sessionStorage, frame.dataset['base'] ?? '');
    this.close(frame, memory.closed(frame.dataset['open'] === '0'));
    frame.hidden = false;

    window.addEventListener('message', (event: MessageEvent<{ radio?: string; closed?: boolean }>) => {
      if (event.origin !== location.origin || event.source !== frame.contentWindow) {
        return;
      }
      if (event.data.radio === 'closed') {
        this.close(frame, event.data.closed === true);
      } else if (event.data.radio === 'ready' && this.waiting !== null) {
        this.api(frame)?.play(this.waiting);
        this.waiting = null;
      }
    });
  }

  private close(frame: HTMLIFrameElement, closed: boolean): void {
    frame.classList.toggle('is-closed', closed);
  }

  private api(frame: HTMLIFrameElement): PlayerApi | undefined {
    return frame.contentWindow?.radioPlayer;
  }

  private clicked(event: MouseEvent): void {
    const link = event.target instanceof Element ? event.target.closest<HTMLAnchorElement>('a[data-radio-play]') : null;
    if (link === null || event.ctrlKey || event.metaKey || event.shiftKey) {
      return;
    }
    const station = Number(link.dataset['radioPlay']);
    if (this.frame === null) {
      // Without a bar the player gets a window of its own.
      if (window.open(link.href, 'radio-player', 'popup,width=420,height=420') !== null) {
        event.preventDefault();
      }
      return;
    }
    event.preventDefault();
    // Called directly: browsers count the click for the sound only this way.
    const api = this.api(this.frame);
    if (api === undefined) {
      this.waiting = station;
    } else {
      api.play(station);
    }
  }
}

new Bar().run();
