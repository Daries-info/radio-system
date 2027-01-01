/**
 * Sends one file part by part, and goes on after troubles.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import type { Reply, UploadApi } from './api.ts';

export type Outcome =
  | { kind: 'received' }
  | { kind: 'refused'; message: string }
  /** Choosing the file again goes on with it. */
  | { kind: 'interrupted' }
  | { kind: 'session' };

export class FileSender {
  /** Troubles in a row after which the file is given up. */
  static readonly TRIES = 5;
  static readonly SMALLEST_PART = 65_536;

  private readonly api: UploadApi;
  private readonly wait: (milliseconds: number) => Promise<void>;

  constructor(api: UploadApi, wait: (milliseconds: number) => Promise<void>) {
    this.api = api;
    this.wait = wait;
  }

  async send(file: Blob & { name: string }, type: string, media: string, progress: (sent: number) => void): Promise<Outcome> {
    let reply: Reply = 'network';
    for (let failures = 0; failures <= FileSender.TRIES; failures++) {
      await this.wait(failures * 2000);
      reply = await this.api.start(file.name, file.size, type, media);
      if (reply !== 'network' && (reply === 'session' || reply.status < 500)) {
        break;
      }
    }
    if (reply === 'session') {
      return { kind: 'session' };
    }
    if (reply === 'network' || reply.status >= 500) {
      return { kind: 'interrupted' };
    }
    if (reply.status !== 200) {
      return { kind: 'refused', message: String(reply.body['error'] ?? reply.status) };
    }
    const upload = String(reply.body['token']);
    return this.parts(file, upload, Number(reply.body['position']), Number(reply.body['part']), progress);
  }

  private async parts(file: Blob, upload: string, start: number, size: number, progress: (sent: number) => void): Promise<Outcome> {
    let position = start;
    let part = size;
    let failures = 0;
    progress(position);
    while (position < file.size) {
      let reply = await this.api.part(upload, position, file.slice(position, position + part));
      if (reply === 'session') {
        return { kind: 'session' };
      }
      // Too large for the web server: smaller parts.
      if (reply !== 'network' && reply.status === 413 && part > FileSender.SMALLEST_PART) {
        part = Math.max(FileSender.SMALLEST_PART, Math.floor(part / 2));
        continue;
      }
      if (reply !== 'network' && reply.status === 200) {
        const next = Number(reply.body['position']);
        failures = next > position ? 0 : failures + 1;
        position = next;
      } else {
        if (reply !== 'network' && reply.status === 404) {
          return { kind: 'interrupted' };
        }
        failures++;
        await this.wait(failures * 2000);
        reply = await this.api.position(upload);
        if (reply === 'session') {
          return { kind: 'session' };
        }
        if (reply !== 'network' && reply.status === 200) {
          position = Number(reply.body['position']);
        }
      }
      if (failures > FileSender.TRIES) {
        return { kind: 'interrupted' };
      }
      progress(position);
    }
    return { kind: 'received' };
  }
}
