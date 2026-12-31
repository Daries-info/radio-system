/**
 * Tests of the engine of the player, with a made-up audio element.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import assert from 'node:assert/strict';
import { beforeEach, mock, test } from 'node:test';
import { Engine, type State } from '../../ts/player/engine.ts';

class FakeAudio extends EventTarget {
  preload = '';
  paused = true;
  ended = false;
  error: null = null;
  /** Every address the element has been told to load. */
  readonly loaded: string[] = [];
  refusal: DOMException | null = null;
  private address = '';

  get src(): string {
    return this.address;
  }

  set src(address: string) {
    this.address = address;
    this.loaded.push(address);
  }

  play(): Promise<void> {
    this.paused = false;
    return this.refusal === null ? Promise.resolve() : Promise.reject(this.refusal);
  }

  pause(): void {
    this.paused = true;
  }

  load(): void {}

  hasAttribute(): boolean {
    return this.address !== '';
  }

  removeAttribute(): void {
    this.address = '';
  }

  fire(event: string): void {
    this.dispatchEvent(new Event(event));
  }
}

let audio: FakeAudio;
let engine: Engine;
let states: State[];

mock.timers.enable({ apis: ['setTimeout'] });

beforeEach(() => {
  audio = new FakeAudio();
  states = [];
  engine = new Engine(audio as unknown as HTMLAudioElement, (state) => states.push(state), () => assert.fail('interrupted'));
});

/** Lets all further attempts fail. */
function exhaust(): void {
  for (const delay of [2000, 4000, 8000]) {
    audio.fire('error');
    mock.timers.tick(delay);
  }
  audio.fire('error');
}

test('falls back to the normal address if a quality cannot be loaded', () => {
  engine.start('high', 'normal');
  audio.fire('error');
  assert.deepEqual(audio.loaded, ['high', 'normal']);
  audio.fire('playing');
  assert.equal(states.at(-1), 'playing');
  engine.release();
});

test('falls back only once', () => {
  engine.start('high', 'normal');
  audio.fire('error');
  exhaust();
  assert.deepEqual(audio.loaded, ['high', 'normal', 'normal', 'normal', 'normal']);
  assert.equal(states.at(-1), 'failed');
});

test('stays with a quality which has played', () => {
  engine.start('high', 'normal');
  audio.fire('playing');
  audio.fire('error');
  mock.timers.tick(2000);
  assert.deepEqual(audio.loaded, ['high', 'high']);
  engine.release();
});

test('does not fall back for a stream which ends', () => {
  engine.start('high', 'normal');
  audio.fire('ended');
  mock.timers.tick(2000);
  assert.deepEqual(audio.loaded, ['high', 'high']);
  engine.release();
});

test('does not fall back if the browser does not allow to play', async () => {
  audio.refusal = new DOMException('', 'NotAllowedError');
  engine.start('high', 'normal');
  await Promise.resolve();
  await Promise.resolve();
  assert.deepEqual(audio.loaded, ['high']);
  assert.equal(states.at(-1), 'blocked');
});

test('forgets the fallback of the station before', () => {
  engine.start('high', 'normal');
  engine.start('other');
  audio.fire('error');
  mock.timers.tick(2000);
  assert.deepEqual(audio.loaded, ['high', 'other', 'other']);
  engine.release();
  audio.fire('error');
  assert.equal(states.at(-1), 'idle');
});
