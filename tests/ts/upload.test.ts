/**
 * Tests of sending files to the website, with a fake website.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import assert from 'node:assert/strict';
import test from 'node:test';
import { UploadApi } from '../../ts/upload/api.ts';
import { UploadQueue } from '../../ts/upload/queue.ts';
import { FileSender, type Outcome } from '../../ts/upload/sender.ts';

type Trouble = 'network' | 'lost' | 'session' | number;

/** Keeps the bytes like the website; troubles happen to the requests in their order. */
class FakeSite {
  received = 0;
  readonly parts: number[] = [];
  troubles: (Trouble | null)[] = [];
  part = 200_000;

  readonly fetch = async (url: string, init: RequestInit): Promise<Response> => {
    const trouble = this.troubles.shift() ?? null;
    if (trouble === 'network') {
      throw new TypeError('offline');
    }
    if (trouble === 'session') {
      return new Response(null, { status: 403 });
    }
    if (typeof trouble === 'number') {
      return Response.json({ error: 'nope' }, { status: trouble });
    }
    const form = init.body as FormData | null;
    if (form === null) {
      return Response.json({ position: this.received });
    }
    if (!url.endsWith('/abc')) {
      return Response.json({ token: 'abc', position: this.received, part: this.part });
    }
    const chunk = new Uint8Array(await (form.get('chunk') as Blob).arrayBuffer());
    this.parts.push(chunk.length);
    if (Number(form.get('offset')) === this.received) {
      this.received += chunk.length;
    }
    // Stored, but the answer does not arrive.
    if (trouble === 'lost') {
      throw new TypeError('offline');
    }
    return Response.json({ position: this.received });
  };
}

const file = (size: number): File => new File([new Uint8Array(size).fill(7)], 'a.mp3');

const send = (site: FakeSite, size: number): Promise<Outcome> =>
  new FileSender(new UploadApi(site.fetch, '/upload', 'csrf'), () => Promise.resolve()).send(file(size), 'music', '', () => {});

test('a file is sent in parts', async () => {
  const site = new FakeSite();
  assert.deepEqual(await send(site, 500_000), { kind: 'received' });
  assert.deepEqual(site.parts, [200_000, 200_000, 100_000]);
});

test('parts which the web server refuses get smaller', async () => {
  const site = new FakeSite();
  site.troubles = [null, 413];
  assert.deepEqual(await send(site, 250_000), { kind: 'received' });
  assert.deepEqual(site.parts, [100_000, 100_000, 50_000]);
});

test('after a lost answer it goes on where the website is', async () => {
  const site = new FakeSite();
  site.troubles = [null, 'lost'];
  assert.deepEqual(await send(site, 500_000), { kind: 'received' });
  assert.equal(site.received, 500_000);
  assert.deepEqual(site.parts, [200_000, 200_000, 100_000]);
});

test('a website which stays away ends the file', async () => {
  const site = new FakeSite();
  site.troubles = [null, ...Array<Trouble>(20).fill('network')];
  assert.deepEqual(await send(site, 500_000), { kind: 'interrupted' });
});

test('parts without progress end the file', async () => {
  const site = new FakeSite();
  const answer = site.fetch;
  let calls = 0;
  const api = new UploadApi((url, init) => (calls++ === 0 ? answer(url, init) : Promise.resolve(Response.json({ position: 0 }))), '/upload', 'csrf');
  assert.deepEqual(await new FileSender(api, () => Promise.resolve()).send(file(10), 'music', '', () => {}), { kind: 'interrupted' });
});

test('a refusal is told', async () => {
  const site = new FakeSite();
  site.troubles = [422];
  assert.deepEqual(await send(site, 10), { kind: 'refused', message: 'nope' });
});

test('an ended session stops the whole queue', async () => {
  const site = new FakeSite();
  site.troubles = [null, 'session'];
  const queue = new UploadQueue();
  const outcomes: string[] = [];
  const job = { run: () => send(site, 10), done: (outcome: Outcome) => outcomes.push(outcome.kind) };

  await queue.add([job, job, job]);

  assert.deepEqual(outcomes, ['session', 'session', 'session']);
  assert.equal(queue.busy, false);
});
