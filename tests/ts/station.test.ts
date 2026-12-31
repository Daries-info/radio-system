/**
 * Tests of the titles on the page of a station.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';
import type { Now } from '../../ts/player/status.ts';
import { RecentAnswer, RecentCache } from '../../ts/station/recent.ts';

test('takes only titles of the expected type', () => {
  const answer = RecentAnswer.read({ online: true, title: 'Song', plays: [{ time: '14:02', song: 'Before' }, { time: 3 }, null] });

  assert.deepEqual(answer.plays, [{ time: '14:02', song: 'Before' }]);
  assert.equal(RecentAnswer.read({ online: true }).plays, null);
});

test('passes on what is playing, without the earlier titles', () => {
  const written: [number, Now, number][] = [];
  const cache = new RecentCache({ now: () => null, cacheNow: (...entry) => written.push(entry) });

  cache.cacheNow(4, RecentAnswer.read({ online: true, title: 'Song', plays: [] }), 100);

  assert.deepEqual(written, [[4, { online: true, artist: '', title: 'Song', listeners: null }, 100]]);
  assert.equal(cache.now(), null);
});
