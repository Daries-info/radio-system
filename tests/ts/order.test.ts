/**
 * Tests of the order of a playlist.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import assert from 'node:assert/strict';
import { test } from 'node:test';
import { Order, type Button, type Row, type Rows } from '../../ts/library/order.ts';

class FakeRows implements Rows {
  readonly children: Row[] = [];
  private changed = (): void => {};

  add(entry?: string): Row {
    const row: Row = {
      dataset: entry === undefined ? {} : { entry },
      remove: () => {
        this.children.splice(this.children.indexOf(row), 1);
      },
    };
    this.children.push(row);
    return row;
  }

  addEventListener(_type: 'change', listener: () => void): void {
    this.changed = listener;
  }

  /** As the handle does: moves a row and tells it. */
  moveToTop(row: Row): void {
    this.children.splice(this.children.indexOf(row), 1);
    this.children.unshift(row);
    this.changed();
  }
}

class FakeButton implements Button {
  hidden = true;
  click = (): void => {};

  addEventListener(_type: 'click', listener: () => void): void {
    this.click = listener;
  }
}

test('moved and removed rows are in the one field', () => {
  const rows = new FakeRows();
  const [first, second] = [rows.add('a'), rows.add('b')];
  // The marker of the drop position has no entry.
  rows.add();
  const button = new FakeButton();
  const order = { value: 'a,b' };
  const emptied = { value: '' };
  let told = 0;
  new Order(rows, order, emptied, () => told++).run([{ button, row: first }]);
  assert.equal(button.hidden, false);

  rows.moveToTop(second);
  assert.equal(order.value, 'b,a');
  button.click();
  assert.deepEqual([order.value, emptied.value, told], ['b', '', 2]);
});

test('taking out all says so', () => {
  const rows = new FakeRows();
  const row = rows.add('a');
  const button = new FakeButton();
  const order = { value: 'a' };
  const emptied = { value: '' };
  new Order(rows, order, emptied, () => {}).run([{ button, row }]);

  button.click();

  assert.deepEqual([order.value, emptied.value], ['', '1']);
});
