/**
 * The chosen files, sent one after the other.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import type { Outcome } from './sender.ts';

export interface Job {
  run: () => Promise<Outcome>;
  done: (outcome: Outcome) => void;
}

export class UploadQueue {
  private readonly jobs: Job[] = [];
  private running = false;

  get busy(): boolean {
    return this.running;
  }

  add(jobs: Job[]): Promise<void> {
    this.jobs.push(...jobs);
    return this.running ? Promise.resolve() : this.work();
  }

  private async work(): Promise<void> {
    this.running = true;
    try {
      for (let job = this.jobs.shift(); job !== undefined; job = this.jobs.shift()) {
        const outcome = await job.run();
        job.done(outcome);
        // Without a session no further file can be sent.
        if (outcome.kind === 'session') {
          for (const waiting of this.jobs.splice(0)) {
            waiting.done(outcome);
          }
        }
      }
    } finally {
      this.running = false;
    }
  }
}
