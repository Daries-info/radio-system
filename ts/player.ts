/**
 * The player page, in the bar and in a window of its own.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { Catalog, type Station } from './player/catalog.ts';
import { Channel } from './player/channel.ts';
import { Controls } from './player/controls.ts';
import { Engine, type State } from './player/engine.ts';
import { Memory, type Quality } from './player/memory.ts';

/** What the page around the bar may call. */
export interface PlayerApi {
  play(station: number): void;
}

declare global {
  interface Window {
    radioPlayer?: PlayerApi;
  }
}

class PlayerPage implements PlayerApi {
  private readonly controls: Controls;
  private readonly catalog: Catalog;
  private readonly memory: Memory;
  private readonly channel: Channel;
  private readonly engine: Engine;
  private readonly audio = new Audio();
  private readonly base: string;

  private station: Station | undefined;

  constructor() {
    const data = document.body.dataset;
    this.base = data['base'] ?? '';
    this.controls = new Controls(document);
    this.catalog = new Catalog(this.controls.stations(), location.protocol === 'https:');
    this.memory = new Memory(() => localStorage, () => sessionStorage, this.base);
    this.channel = new Channel(
      () => ('BroadcastChannel' in window ? new BroadcastChannel(`radio:${this.base}`) : null),
      `${Date.now()}-${Math.random()}`,
      () => this.stop(),
    );
    this.engine = new Engine(this.audio, (state) => this.changed(state), () => this.stop());
  }

  run(): void {
    const data = document.body.dataset;
    const requested = data['requested'] === '1';
    const autoplay = data['autoplay'] === '1';
    const wanted = requested ? this.controls.serverChoice : this.memory.station;
    this.controls.offer(this.catalog);
    this.restore(wanted);
    this.bind();

    if (autoplay) {
      // A reload follows the rules of resuming, not the address.
      const address = new URL(location.href);
      address.searchParams.delete('play');
      history.replaceState(null, '', address);
    }
    if (autoplay && this.station?.id === wanted) {
      this.start();
    } else {
      void this.resume();
    }
  }

  play(station: number): void {
    if (this.select(station)) {
      this.close(false);
      this.start();
    }
  }

  private bind(): void {
    this.controls.play.addEventListener('click', () => (this.engine.wanted ? this.stop() : this.start()));
    this.controls.onStation((id) => {
      if (this.select(id) && this.engine.wanted) {
        this.start();
      }
    });
    this.controls.onQuality((quality: Quality) => {
      this.memory.quality = quality;
      if (this.engine.wanted) {
        this.start();
      }
    });
    this.controls.onVolume((volume) => {
      this.memory.volume = volume;
      this.audio.volume = volume / 100;
    });
    this.controls.onClick('.rs-minimize', () => this.close(true));
    this.controls.onClick('.rs-expand', () => this.close(false));
    this.controls.onClick('.rs-popout', () => this.popout());

    setInterval(() => this.mark(), 5000);
    window.addEventListener('pagehide', () => this.suspend());
    window.addEventListener('pageshow', (event) => {
      if (event.persisted) {
        this.channel.open();
        // Other pages may have changed the choices in the meantime.
        this.restore(this.memory.station);
        void this.resume();
      }
    });
    navigator.mediaSession?.setActionHandler('play', () => this.start());
    navigator.mediaSession?.setActionHandler('pause', () => this.stop());
  }

  /** Takes over what the visitor has chosen. */
  private restore(wanted: number | null): void {
    this.station = this.catalog.find(wanted) ?? this.station ?? this.catalog.stations[0];
    this.show();
    this.volume();
    // The window of its own cannot be minimised.
    if (!document.body.classList.contains('is-window')) {
      const closed = this.memory.closed(window.frameElement?.getAttribute('data-open') === '0');
      this.controls.setClosed(closed);
      window.parent.postMessage({ radio: 'closed', closed }, location.origin);
    }
  }

  private select(id: number): boolean {
    const station = this.catalog.find(id);
    if (station === undefined) {
      return false;
    }
    this.station = station;
    this.memory.station = station.id;
    this.show();
    return true;
  }

  private show(): void {
    if (this.station !== undefined) {
      this.controls.show(this.catalog, this.station, this.memory.quality);
    }
  }

  private start(): void {
    if (this.station === undefined) {
      return;
    }
    this.channel.intend(Date.now());
    this.engine.start(this.catalog.address(this.station, this.memory.quality));
    this.memory.station = this.station.id;
    this.mark();
  }

  /** Stopped by the visitor or by another player: nothing to resume. */
  private stop(): void {
    this.memory.forgetPlaying();
    this.channel.release();
    this.engine.release();
  }

  /** The page is left: the next one goes on. */
  private suspend(): void {
    this.mark();
    this.engine.release();
    this.channel.close();
  }

  /** Goes on where this tab was a moment ago, unless another one plays by now. */
  private async resume(): Promise<void> {
    const station = this.memory.resumable();
    if (station === null || this.catalog.find(station) === undefined || (await this.channel.othersPlay())) {
      return;
    }
    // The visitor may have started something while the others were asked.
    if (!this.engine.wanted && this.select(station)) {
      this.start();
    }
  }

  private mark(): void {
    if (this.engine.wanted && this.station !== undefined) {
      this.memory.markPlaying(this.station.id);
    }
  }

  private changed(state: State): void {
    if (state === 'playing') {
      this.channel.claim();
      this.mark();
      if (this.station !== undefined && 'mediaSession' in navigator) {
        navigator.mediaSession.metadata = new MediaMetadata({ title: this.station.title });
      }
    } else if (state === 'blocked' || state === 'failed') {
      this.channel.release();
      if (state === 'failed') {
        this.memory.forgetPlaying();
      }
    }
    this.controls.render(state, this.engine.wanted);
  }

  private volume(): void {
    const volume = this.memory.volume;
    this.audio.volume = volume / 100;
    // Some phones ignore the volume of a page, the slider would do nothing there.
    this.controls.setVolume(volume, Math.abs(this.audio.volume - volume / 100) < 0.01);
  }

  private close(closed: boolean): void {
    if (document.body.classList.contains('is-window')) {
      return;
    }
    this.memory.setClosed(closed);
    this.controls.setClosed(closed);
    window.parent.postMessage({ radio: 'closed', closed }, location.origin);
  }

  /** The bar goes on until the window says that it plays. */
  private popout(): void {
    const address = new URL(document.body.dataset['window'] ?? '', location.href);
    if (this.station !== undefined) {
      address.searchParams.set('station', String(this.station.id));
    }
    if (this.engine.wanted) {
      address.searchParams.set('play', '1');
    }
    window.open(address, 'radio-player', 'popup,width=420,height=420');
  }
}

const page = new PlayerPage();
window.radioPlayer = page;
page.run();
window.parent.postMessage({ radio: 'ready' }, location.origin);
