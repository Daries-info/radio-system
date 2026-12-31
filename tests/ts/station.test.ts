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
import { StationView } from '../../ts/station/view.ts';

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

class Element {
  hidden = false;
  textContent = '';
  innerHTML = '';
  href: string | null = null;
  setAttribute(_: string, value: string): void {
    this.href = value;
  }
  removeAttribute(): void {
    this.href = null;
  }
}

class Panel {
  readonly dataset = {};
  readonly elements = new Map(['.rs-song', '.rs-dj', '.rs-dj-avatar', '.rs-dj-name'].map((name) => [name, new Element()]));
  querySelector(name: string): Element | null {
    return name === '.rs-dj' ? Object.assign(this.get(name), { querySelector: (child: string) => this.get(child) }) : (this.elements.get(name) ?? null);
  }
  get(name: string): Element {
    return this.elements.get(name) as Element;
  }
}

test('shows the DJ only while there is one', () => {
  const panel = new Panel();
  const view = new StationView({ querySelector: () => null } as unknown as Document, panel as unknown as HTMLElement);
  const dj = { name: 'Mia', url: '/members/7', avatar: '<span>M</span>' };

  view.show(RecentAnswer.read({ online: true, title: 'Song', dj }));
  assert.equal(panel.get('.rs-dj').hidden, false);
  assert.deepEqual([panel.get('.rs-dj-name').textContent, panel.get('.rs-dj-name').href], ['Mia', '/members/7']);
  assert.equal(panel.get('.rs-dj-avatar').innerHTML, dj.avatar);

  view.show(RecentAnswer.read({ online: true, title: 'Song', dj: { name: 'Guest', url: '', avatar: '' } }));
  assert.deepEqual([panel.get('.rs-dj-name').textContent, panel.get('.rs-dj-name').href, panel.get('.rs-dj-avatar').innerHTML], ['Guest', null, '']);

  view.show(RecentAnswer.read({ online: true, title: 'Song' }));
  assert.equal(panel.get('.rs-dj').hidden, true);
});
