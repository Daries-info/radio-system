/**
 * Tests of the live page of the crew.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';
import { CrewAnswer, type Card } from '../../ts/crew/answer.ts';
import { CrewBoard } from '../../ts/crew/board.ts';
import { CardView, type CardElement } from '../../ts/crew/card.ts';
import { CrewPoller, type Trouble } from '../../ts/crew/poller.ts';
import type { Environment } from '../../ts/player/status.ts';

/** A clock which only moves on demand, and a server which answers at once. */
class World implements Environment {
  time = 1_000_000;
  status = 200;
  body = JSON.stringify({ cards: [{ id: 3, running: true, song: 'Song' }] });
  asked = 0;
  readonly shown: Card[][] = [];
  readonly troubles: Trouble[] = [];
  private readonly timers = new Set<{ due: number; run: () => void }>();

  readonly poller = new CrewPoller(
    this,
    'radio/crew/live',
    (cards) => this.shown.push(cards),
    (trouble) => this.troubles.push(trouble),
  );

  fetch(): Promise<Response> {
    this.asked++;
    return Promise.resolve(new Response(this.body, { status: this.status }));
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
}

class FakeCard implements CardElement {
  readonly texts = new Map<string, string>();
  readonly parts = new Map<string, boolean>();
  readonly values = new Map<string, string>();
  on = false;
  used = false;
  dialog = false;
  locked = false;
  asked = '';
  private readonly timers = new Set<() => void>();

  readonly view = new CardView(this, (run) => {
    this.timers.add(run);
    return () => this.timers.delete(run);
  });

  /** All running times are over. */
  wait(): void {
    for (const run of [...this.timers]) {
      this.timers.delete(run);
      run();
    }
  }

  asking(): boolean {
    return this.dialog;
  }

  held(): boolean {
    return this.used;
  }

  read(name: string): string {
    return this.values.get(name) ?? '';
  }

  fill(name: string, value: string): void {
    this.values.set(name, value);
  }

  question(text: string): void {
    this.asked = text;
  }

  lock(locked: boolean): void {
    this.locked = locked;
  }

  write(field: string, text: string): void {
    this.texts.set(field, text);
  }

  show(part: string, visible: boolean): void {
    this.parts.set(part, visible);
  }

  running(running: boolean): void {
    this.on = running;
  }
}

test('asks every five seconds, while the page is seen', async () => {
  const world = new World();

  world.poller.follow(true);
  await world.pass(11);
  world.poller.follow(false);
  await world.pass(60);

  assert.equal(world.asked, 2);
  assert.equal(world.shown[0]?.[0]?.song, 'Song');
});

test('stops asking without access', async () => {
  const world = new World();
  world.status = 401;

  world.poller.follow(true);
  await world.pass(60);

  assert.equal(world.asked, 1);
  assert.deepEqual(world.troubles, ['lost']);
});

test('tells when the answers stay away', async () => {
  const world = new World();
  world.body = '<html>Maintenance</html>';

  world.poller.follow(true);
  await world.pass(29);
  assert.deepEqual(world.troubles, []);
  await world.pass(10);

  assert.equal(world.troubles[0], 'stale');
  assert.equal(world.shown.length, 0);
});

test('takes only cards of the expected type', () => {
  const cards = CrewAnswer.read({ cards: [{ id: 3, running: 'yes', song: 4 }, { id: 'x' }, null] });

  assert.deepEqual(cards, [
    {
      id: 3, running: false, state: '', program: '', song: '', next: '', listeners: '', dj: '', note: '',
      playbackId: '', djId: '', djState: '', skip: false, onAir: false, disconnect: false, confirm: '',
    },
  ]);
  assert.throws(() => CrewAnswer.read({ error: 'no' }));
});

test('writes into the cards and tells that the stations have changed', () => {
  const element = new FakeCard();
  const alerts: (string | null)[] = [];
  const board = new CrewBoard(
    new Map([[3, element.view]]),
    { lost: 'lost', stale: 'stale', changed: 'changed' },
    (text) => alerts.push(text),
  );

  board.show(CrewAnswer.read({ cards: [{ id: 3, running: true, song: 'Song' }] }));
  board.show([]);

  assert.deepEqual([element.texts.get('song'), element.parts.get('song'), element.parts.get('dj'), element.on], ['Song', true, false, true]);
  assert.deepEqual(alerts, [null, 'changed']);
});

const card = (changes: Partial<Card>): Card => ({ ...CrewAnswer.read({ cards: [{ id: 3 }] })[0]!, ...changes });

test('locks the buttons for a moment when they would hit something else', () => {
  const element = new FakeCard();

  element.view.apply(card({ djId: 'one', disconnect: true, confirm: 'Disconnect one?' }));
  assert.deepEqual([element.locked, element.asked, element.parts.get('disconnect')], [true, 'Disconnect one?', true]);
  element.wait();
  assert.equal(element.locked, false);

  element.view.apply(card({ djId: 'one', disconnect: true }));
  assert.equal(element.locked, false);
});

test('leaves a card alone while it is used', () => {
  const element = new FakeCard();
  element.view.apply(card({ djId: 'one' }));
  element.used = true;

  element.view.apply(card({ djId: 'two', song: 'Other' }));

  assert.deepEqual([element.values.get('djId'), element.texts.get('song')], ['one', '']);
});

test('locks everything while the answers stay away', () => {
  const element = new FakeCard();
  const board = new CrewBoard(new Map([[3, element.view]]), { lost: 'lost', stale: 'stale', changed: 'changed' }, () => {});

  board.trouble('stale');
  assert.equal(element.locked, true);
  board.show([card({})]);

  assert.equal(element.locked, false);
});

test('does not stay behind for a focus which is left over', () => {
  const element = new FakeCard();
  element.used = true;

  element.view.apply(card({ song: 'First' }));
  assert.equal(element.texts.get('song'), undefined);
  element.wait();
  element.view.apply(card({ song: 'Second' }));

  assert.equal(element.texts.get('song'), 'Second');
});

test('never changes a card while a question is on screen', () => {
  const element = new FakeCard();
  element.dialog = true;

  element.view.apply(card({ song: 'First' }));
  element.wait();
  element.view.apply(card({ song: 'Second' }));

  assert.equal(element.texts.get('song'), undefined);
});
