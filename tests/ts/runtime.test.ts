/**
 * Tests of the running time of categories.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';
import { Runtime, type Words } from '../../ts/library/runtime.ts';

const words: Words = {
  mo: ['1 mo', '# mos'],
  w: ['1 w', '# ws'],
  d: ['1 d', '# ds'],
  h: ['# h', '# h'],
  m: ['# m', '# m'],
  s: ['# s', '# s'],
  line: ['{time} (1 title)', '{time} (# titles)'],
};

test('names the two largest units, like PHP does', () => {
  const runtime = new Runtime([], words);
  const samples = [0, 82, 3599, 3600, 86400, 93784, 604800, 788400, 2591999, 2592000, 5875200];
  assert.deepEqual(
    samples.map((seconds) => runtime.written(seconds * 1000)),
    ['0 s', '1 m 22 s', '59 m 59 s', '1 h', '1 d', '1 d 2 h', '1 w', '1 w 2 ds', '4 ws 1 d', '1 mo', '2 mos 1 w'],
  );
});

test('counts a title of several chosen categories once', () => {
  const runtime = new Runtime([[['music'], 2, 120000], [['music', 'morning'], 1, 30000], [[], 5, 900000]], words);
  assert.equal(runtime.line(['morning']), '30 s (1 title)');
  assert.equal(runtime.line(['music', 'morning']), '2 m 30 s (3 titles)');
  assert.equal(runtime.line([]), '0 s (0 titles)');
});
