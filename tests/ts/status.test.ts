/**
 * Tests of asking for the current title.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';
import { StatusPages } from '../../bin/test-stream.ts';
import { Memory, type Store } from '../../ts/player/memory.ts';
import { StatusPoller, type Environment, type Now } from '../../ts/player/status.ts';

class MapStore implements Store {
  readonly values = new Map<string, string>();

  getItem(key: string): string | null {
    return this.values.get(key) ?? null;
  }

  setItem(key: string, value: string): void {
    this.values.set(key, value);
  }

  removeItem(key: string): void {
    this.values.delete(key);
  }
}

/** A clock which only moves on demand, and a server which answers at once. */
class World implements Environment {
  time = 1_000_000;
  status = 200;
  title = 'Song';
  readonly asked: string[] = [];
  readonly shown: (string | null)[] = [];
  private readonly timers = new Set<{ due: number; run: () => void }>();
  readonly session = new MapStore();

  fetch(address: string): Promise<Response> {
    this.asked.push(address);
    return Promise.resolve(new Response(JSON.stringify({ online: true, artist: '', title: this.title, listeners: 2 }), { status: this.status }));
  }

  clock(): number {
    return this.time;
  }

  later(run: () => void, milliseconds: number): () => void {
    const timer = { due: this.time + milliseconds, run };
    this.timers.add(timer);
    return () => this.timers.delete(timer);
  }

  async pass(seconds: number): Promise<void> {
    const end = this.time + seconds * 1000;
    for (;;) {
      await new Promise((resolve) => setImmediate(resolve));
      const next = [...this.timers].sort((a, b) => a.due - b.due)[0];
      if (next === undefined || next.due > end) {
        break;
      }
      this.timers.delete(next);
      this.time = next.due;
      next.run();
    }
    this.time = end;
  }

  poller(): StatusPoller {
    const memory = new Memory(() => new MapStore(), () => this.session, '', () => this.time);
    return new StatusPoller(this, memory, { seconds: 20, read: StatusPoller.read }, (now: Now | null) => this.shown.push(now?.title ?? null));
  }
}

const target = { station: 1, address: '/radio/now/1' };

test('asks at once, then by the mode', async () => {
  const world = new World();
  const poller = world.poller();

  poller.follow(target, 'playing');
  await world.pass(59);
  assert.equal(world.asked.length, 3);

  poller.follow(target, 'idle');
  await world.pass(60);
  assert.equal(world.asked.length, 4);

  poller.follow(target, 'off');
  await world.pass(600);
  assert.equal(world.asked.length, 4);
  assert.deepEqual(world.shown.at(-1), 'Song');
});

test('the next page shows the last answer and waits for its turn', async () => {
  const world = new World();
  const first = world.poller();
  first.follow(target, 'playing');
  await world.pass(5);
  first.stop();
  const next = world.poller();
  next.follow(target, 'playing');

  assert.equal(world.shown.at(-1), 'Song');
  await world.pass(14);
  assert.equal(world.asked.length, 1);
  await world.pass(1);
  assert.equal(world.asked.length, 2);
});

test('drops an old title when the player comes back', async () => {
  const world = new World();
  const poller = world.poller();
  poller.follow(target, 'playing');
  await world.pass(1);
  poller.follow(target, 'off');
  await world.pass(400);
  world.title = 'New';
  poller.follow(target, 'playing');

  assert.equal(world.shown.at(-1), null);
  await world.pass(1);
  assert.equal(world.shown.at(-1), 'New');
});

test('waits longer after failures and stops for a refused station', async () => {
  const world = new World();
  world.status = 503;
  const poller = world.poller();
  poller.follow(target, 'playing');
  await world.pass(100);
  // At 0, 40 and 120 seconds.
  assert.equal(world.asked.length, 2);

  world.status = 404;
  poller.follow({ station: 2, address: '/radio/now/2' }, 'playing');
  await world.pass(1000);
  assert.equal(world.asked.length, 3);
});

test('takes the answer of somebody else in the tab instead of asking', async () => {
  const world = new World();
  const memory = new Memory(() => new MapStore(), () => world.session, '', () => world.time);
  const poller = world.poller();
  poller.follow(target, 'playing');
  await world.pass(1);

  // Somebody else asks every 20 seconds, as the page of a station does.
  for (let i = 1; i <= 3; i++) {
    await world.pass(i === 1 ? 14 : 20);
    memory.cacheNow(1, { online: true, artist: '', title: `Other ${i}`, listeners: null }, world.time);
  }
  await world.pass(10);
  assert.equal(world.asked.length, 1);
  assert.equal(world.shown.at(-1), 'Other 3');

  await world.pass(30);
  assert.equal(world.asked.length, 2);
});

test('takes only values of the expected type', () => {
  assert.deepEqual(StatusPoller.read({ online: 'yes', title: 5, listeners: '3' }), { online: null, artist: '', title: '', listeners: null });
  assert.throws(() => StatusPoller.read('text'));
});

test('the made-up status pages change the title', () => {
  let time = 0;
  const pages = new StatusPages(() => time);
  const first = pages.answer('/7.html');
  time = StatusPages.songSeconds * 1000;

  assert.notEqual(pages.answer('/7.html'), first);
  assert.equal(pages.answer('/other'), null);
});
