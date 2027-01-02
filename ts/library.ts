/**
 * The selection of titles in the library.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { Selection } from './library/selection.ts';

const form = document.querySelector<HTMLFormElement>('form[data-radio-bulk]');
const all = form?.querySelector<HTMLInputElement>('input[data-select-all]');
if (form !== null && all !== undefined && all !== null) {
  new Selection(all, [...form.querySelectorAll<HTMLInputElement>('input[name="ids[]"]')]).run();
}
