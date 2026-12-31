/**
 * Tests of the parts of the player which work without a browser.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';
import { Catalog } from '../../ts/player/catalog.ts';
import { Channel, type Transport } from '../../ts/player/channel.ts';
import { Memory, type Store } from '../../ts/player/memory.ts';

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

/** Delivers to all others, like a BroadcastChannel. */
class Bus {
  private readonly members = new Set<Transport>();

  join(): Transport {
    const member: Transport = {
      onmessage: null,
      postMessage: (message) => {
        for (const other of this.members) {
          if (other !== member) {
            queueMicrotask(() => other.onmessage?.({ data: message } as MessageEvent));
          }
        }
      },
      close: () => void this.members.delete(member),
    };
    this.members.add(member);
    return member;
  }
}

class Tab {
  stopped = 0;
  readonly channel: Channel;

  constructor(bus: Bus, id: string) {
    this.channel = new Channel(() => bus.join(), id, () => this.stopped++);
  }

  start(since: number): void {
    this.channel.intend(since);
    this.channel.claim();
  }
}

const settle = (): Promise<void> => new Promise((resolve) => setImmediate(resolve));

test('playback is resumed for a short time only', () => {
  let now = 1000;
  const session = new MapStore();
  const memory = new Memory(() => new MapStore(), () => session, '/site', () => now);
  memory.markPlaying(7);

  now += Memory.resumeSeconds * 1000;
  assert.equal(memory.resumable(), 7);
  now += 1;
  assert.equal(memory.resumable(), null);
  memory.forgetPlaying();
  assert.equal(session.values.size, 0);
});

test('broken or blocked storage falls back to the defaults', () => {
  const local = new MapStore();
  local.setItem('radio::station', 'x');
  local.setItem('radio::quality', 'best');
  local.setItem('radio::volume', '900');
  local.setItem('radio::closed', 'maybe');
  const blocked = (): Store => {
    throw new Error('SecurityError');
  };

  for (const memory of [new Memory(() => local, () => local, ''), new Memory(blocked, blocked, '')]) {
    memory.forgetPlaying();
    assert.equal(memory.station, null);
    assert.equal(memory.quality, 'normal');
    assert.equal(memory.volume, Memory.defaultVolume);
    assert.equal(memory.closed(true), true);
    assert.equal(memory.resumable(), null);
  }
});

test('the choice of the visitor beats the setting for the bar', () => {
  const local = new MapStore();
  const memory = new Memory(() => local, () => local, '');
  memory.setClosed(false);

  assert.equal(memory.closed(true), false);
});

test('a secure page leaves out HTTP addresses and empty stations', () => {
  const station = { title: '', color: '', page: '' };
  const catalog = new Catalog(
    [
      { ...station, id: 1, addresses: { normal: 'http://a', high: 'HTTPS://a' } },
      { ...station, id: 2, addresses: { normal: 'http://b' } },
    ],
    true,
  );

  const first = catalog.find(1);
  assert.ok(first);
  assert.equal(catalog.find(2), undefined);
  assert.deepEqual(catalog.qualities(first), ['high']);
  assert.equal(catalog.address(first, 'normal'), 'HTTPS://a');
});

test('the player started last wins', async () => {
  const bus = new Bus();
  const bar = new Tab(bus, 'a');
  const window = new Tab(bus, 'b');

  bar.start(100);
  await settle();
  window.start(200);
  await settle();

  assert.deepEqual([bar.stopped, window.stopped], [1, 0]);
});

test('two players started at once do not stop each other', async () => {
  const bus = new Bus();
  const first = new Tab(bus, 'a');
  const second = new Tab(bus, 'b');

  first.start(100);
  second.start(100);
  await settle();

  assert.deepEqual([first.stopped, second.stopped], [1, 0]);
});

test('a slow player which was started earlier gives way', async () => {
  const bus = new Bus();
  const slow = new Tab(bus, 'a');
  const fast = new Tab(bus, 'b');
  slow.channel.intend(100);
  fast.start(200);
  await settle();

  assert.equal(slow.stopped, 1);
});

test('a new tab learns whether another one plays', async () => {
  const bus = new Bus();
  const playing = new Tab(bus, 'a');
  const asking = new Tab(bus, 'b');

  assert.equal(await asking.channel.othersPlay(10), false);
  playing.start(100);
  assert.equal(await asking.channel.othersPlay(10), true);
  playing.channel.release();
  assert.equal(await asking.channel.othersPlay(10), false);
});
