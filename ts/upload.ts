/**
 * Uploads files into the library of a radio server.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { UploadForm } from './upload/form.ts';

const form = document.querySelector<HTMLFormElement>('form[data-radio-upload]');
if (form !== null) {
  new UploadForm(form).run();
}
