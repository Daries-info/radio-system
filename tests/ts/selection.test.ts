/**
 * Tests of selecting the titles of a page.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';
import { Selection, type Box } from '../../ts/library/selection.ts';

class FakeBox implements Box {
  checked = false;
  indeterminate = false;
  hidden = true;
  private changed = (): void => {};

  addEventListener(_type: 'change', listener: () => void): void {
    this.changed = listener;
  }

  click(): void {
    this.checked = !this.checked;
    this.changed();
  }
}

test('the box of all follows the single ones and sets them', () => {
  const all = new FakeBox();
  const boxes = [new FakeBox(), new FakeBox()];
  new Selection(all, boxes).run();
  assert.equal(all.hidden, false);

  boxes[0]?.click();
  assert.deepEqual([all.checked, all.indeterminate], [false, true]);
  boxes[1]?.click();
  assert.deepEqual([all.checked, all.indeterminate], [true, false]);

  all.click();
  assert.deepEqual(boxes.map((box) => box.checked), [false, false]);
});
