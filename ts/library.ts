/**
 * The selection of titles in the library and the order of a playlist.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { Order } from './library/order.ts';
import { Selection } from './library/selection.ts';

const form = document.querySelector<HTMLFormElement>('form[data-radio-bulk]');
const all = form?.querySelector<HTMLInputElement>('input[data-select-all]');
if (form !== null && all !== undefined && all !== null) {
  new Selection(all, [...form.querySelectorAll<HTMLInputElement>('input[name="ids[]"]')]).run();
}

const sorted = document.querySelector<HTMLFormElement>('form[data-radio-order]');
const rows = sorted?.querySelector<HTMLOListElement>('ol.sort');
const order = sorted?.querySelector<HTMLInputElement>('input[name="order"]');
const emptied = sorted?.querySelector<HTMLInputElement>('input[name="emptied"]');
if (sorted && rows && order && emptied) {
  // "input" makes Forenkern warn before the page is left unsaved.
  new Order(rows as unknown as ConstructorParameters<typeof Order>[0], order, emptied, () => {
    sorted.dispatchEvent(new Event('input'));
  }).run(
    [...rows.querySelectorAll<HTMLLIElement>('li')].flatMap((row) => {
      const button = row.querySelector<HTMLButtonElement>('button[data-remove]');
      return button === null ? [] : [{ button, row }];
    }),
  );
}
