/**
 * The upload form of the library and the list under it.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { UploadApi } from './api.ts';
import { UploadQueue, type Job } from './queue.ts';
import { FileSender, type Outcome } from './sender.ts';

export class UploadForm {
  private static readonly POLL = 4000;
  /** The list is asked for at most this long, as asking keeps the session of the admin panel open. */
  private static readonly WATCH = 30 * 60_000;

  private readonly form: HTMLFormElement;
  private readonly api: UploadApi;
  private readonly sender: FileSender;
  private readonly queue = new UploadQueue();
  private timer: ReturnType<typeof setTimeout> | undefined;
  private until = 0;

  constructor(form: HTMLFormElement) {
    this.form = form;
    const token = form.querySelector<HTMLInputElement>('input[name="_token"]')?.value ?? '';
    this.api = new UploadApi((url, init) => fetch(url, init), form.dataset['radioUpload'] ?? '', token);
    this.sender = new FileSender(this.api, (milliseconds) => new Promise((resolve) => setTimeout(resolve, milliseconds)));
  }

  run(): void {
    this.form.addEventListener('submit', (event) => {
      event.preventDefault();
      this.submit();
    });
    window.addEventListener('beforeunload', (event) => {
      if (this.queue.busy) {
        event.preventDefault();
      }
    });
    this.watch();
  }

  private submit(): void {
    const input = this.form.querySelector<HTMLInputElement>('input[type="file"]');
    const files = [...(input?.files ?? [])];
    const question = this.form.dataset['textConfirm'];
    if (files.length === 0 || (question !== undefined && !window.confirm(question))) {
      return;
    }
    const type = this.form.querySelector<HTMLSelectElement>('select[name="type"]')?.value ?? 'music';
    const media = this.form.dataset['media'] ?? '';
    void this.queue.add(files.map((file) => this.job(file, type, media)));
    if (input !== null) {
      input.value = '';
    }
  }

  /** A line in the queue and what fills it. */
  private job(file: File, type: string, media: string): Job {
    const line = document.createElement('li');
    const name = document.createElement('span');
    const bar = document.createElement('progress');
    const note = document.createElement('span');
    name.textContent = file.name;
    bar.max = file.size;
    bar.value = 0;
    bar.setAttribute('aria-label', file.name);
    note.className = 'muted';
    line.append(name, ' ', bar, ' ', note);
    this.form.querySelector('[data-upload-queue]')?.append(line);
    return {
      run: () => {
        note.textContent = this.form.dataset['textSending'] ?? '';
        return this.sender.send(file, type, media, (sent) => (bar.value = sent));
      },
      done: (outcome) => {
        note.textContent = this.text(outcome);
        if (outcome.kind === 'session') {
          this.alert(note.textContent);
        } else {
          this.watch();
        }
      },
    };
  }

  private text(outcome: Outcome): string {
    switch (outcome.kind) {
      case 'received':
        return this.form.dataset['textDone'] ?? '';
      case 'refused':
        return outcome.message;
      case 'interrupted':
        return this.form.dataset['textFailed'] ?? '';
      case 'session':
        return this.form.dataset['textSession'] ?? '';
    }
  }

  private alert(text: string): void {
    const note = this.form.querySelector<HTMLElement>('[data-upload-alert]');
    if (note !== null) {
      note.textContent = text;
      note.hidden = false;
    }
  }

  /** Follows the list as long as something is on its way to the radio server. */
  private watch(): void {
    this.until = Date.now() + UploadForm.WATCH;
    clearTimeout(this.timer);
    void this.refresh();
  }

  private async refresh(): Promise<void> {
    const reply = await this.api.state(this.form.dataset['state'] ?? '');
    if (reply === 'session') {
      this.alert(this.form.dataset['textSession'] ?? '');
      return;
    }
    let busy = true;
    if (reply !== 'network' && reply.status === 200) {
      const list = document.querySelector('[data-upload-list]');
      if (list !== null) {
        // Rendered by the website, which escapes what it shows.
        list.innerHTML = String(reply.body['html'] ?? '');
      }
      busy = reply.body['busy'] === true;
    }
    if (busy && Date.now() < this.until) {
      clearTimeout(this.timer);
      this.timer = setTimeout(() => void this.refresh(), UploadForm.POLL);
    }
  }
}
