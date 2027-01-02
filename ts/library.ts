/**
 * The selection of titles in the library, the order of a playlist and the running time of categories.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { Order } from './library/order.ts';
import { Runtime } from './library/runtime.ts';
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

// Asked for after the page: a large library takes a while to read.
const lines = [...document.querySelectorAll<HTMLElement>('[data-rs-runtime]')];
const source = lines[0]?.dataset['rsRuntime'];
if (source !== undefined) {
  void fetch(source, { headers: { Accept: 'application/json' }, redirect: 'manual' })
    .then((response) => response.json() as Promise<{ groups?: ConstructorParameters<typeof Runtime>[0] | null; lists?: Record<string, number> }>)
    .catch(() => ({ groups: null, lists: undefined }))
    .then(({ groups, lists }) => {
      for (const line of lines) {
        const words = JSON.parse(line.dataset['words'] ?? '') as ConstructorParameters<typeof Runtime>[1];
        const playlist = line.dataset['playlist'];
        if (playlist !== undefined) {
          const milliseconds = lists?.[playlist];
          line.textContent = milliseconds === undefined ? (line.dataset['failed'] ?? '') : new Runtime([], words).written(milliseconds);
          continue;
        }
        if (!Array.isArray(groups)) {
          line.textContent = line.dataset['failed'] ?? '';
          continue;
        }
        const runtime = new Runtime(groups, words);
        // Without stored categories the line follows the checkboxes of its form.
        const stored = line.dataset['categories'];
        const form = line.closest('form');
        const checked = (): string[] => [...(form?.querySelectorAll<HTMLInputElement>('input[name="categories[]"]:checked') ?? [])].map((box) => box.value);
        const show = (): void => {
          line.textContent = runtime.line(stored === undefined ? checked() : stored.split(','));
        };
        show();
        if (stored === undefined) {
          form?.addEventListener('change', show);
        }
      }
    });
}
