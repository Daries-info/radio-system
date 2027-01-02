/**
 * How long the titles of the chosen categories run.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

/** Categories which titles are in together, their number and duration. */
export type Group = readonly [categories: readonly string[], titles: number, milliseconds: number];

/** Texts of the page for one and for many. "#" stands for the number, "{time}" for the duration. */
export type Words = Readonly<Record<'mo' | 'w' | 'd' | 'h' | 'm' | 's' | 'line', readonly [string, string]>>;

/** Seconds of each unit, a month has 30 days. The same split as TimeCode in PHP. */
const UNITS = [['mo', 2592000], ['w', 604800], ['d', 86400], ['h', 3600], ['m', 60], ['s', 1]] as const;

export class Runtime {
  private readonly groups: readonly Group[];
  private readonly words: Words;

  constructor(groups: readonly Group[], words: Words) {
    this.groups = groups;
    this.words = words;
  }

  /** The largest unit and the one below it, if that is not zero. */
  written(milliseconds: number): string {
    const seconds = Math.floor((milliseconds + 500) / 1000);
    const found = UNITS.findIndex(([, size]) => seconds >= size);
    const first = found === -1 ? UNITS.length - 1 : found;
    const [unit, size] = UNITS[first]!;
    const parts = [this.word(unit, Math.floor(seconds / size))];
    const next = UNITS[first + 1];
    const rest = next === undefined ? 0 : Math.floor((seconds % size) / next[1]);
    if (next !== undefined && rest > 0) {
      parts.push(this.word(next[0], rest));
    }
    return parts.join(' ');
  }

  /** Every title which is in one of the categories, each once. */
  line(categories: readonly string[]): string {
    let titles = 0;
    let milliseconds = 0;
    for (const [own, number, duration] of this.groups) {
      if (own.some((category) => categories.includes(category))) {
        titles += number;
        milliseconds += duration;
      }
    }
    return this.word('line', titles).replace('{time}', this.written(milliseconds));
  }

  private word(key: keyof Words, number: number): string {
    return this.words[key][number === 1 ? 0 : 1].replace('#', String(number));
  }
}
