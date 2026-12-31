/**
 * The answer of radio/crew/live.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

/** One station, with its texts in the language of the visitor. */
export interface Card {
  id: number;
  running: boolean;
  state: string;
  program: string;
  song: string;
  next: string;
  listeners: string;
  dj: string;
  note: string;
  playbackId: string;
  djId: string;
  djState: string;
  skip: boolean;
  onAir: boolean;
  disconnect: boolean;
  /** The question before a disconnect, with {block} for the chosen duration. */
  confirm: string;
}

export class CrewAnswer {
  static readonly texts = ['state', 'program', 'song', 'next', 'listeners', 'dj', 'note'] as const;
  static readonly values = ['playbackId', 'djId', 'djState'] as const;
  static readonly flags = ['running', 'skip', 'onAir', 'disconnect'] as const;

  /** Takes only what has the expected type. */
  static read(data: unknown): Card[] {
    const cards = (data as Record<string, unknown> | null)?.['cards'];
    if (!Array.isArray(cards)) {
      throw new Error('No cards.');
    }
    return cards.flatMap((card: unknown) => {
      const values = (card ?? {}) as Record<string, unknown>;
      const id = values['id'];
      if (typeof id !== 'number') {
        return [];
      }
      const text = (name: string): string => (typeof values[name] === 'string' ? (values[name] as string) : '');
      const read = Object.fromEntries([
        ...[...CrewAnswer.texts, ...CrewAnswer.values, 'confirm'].map((name) => [name, text(name)]),
        ...CrewAnswer.flags.map((name) => [name, values[name] === true]),
      ]) as Omit<Card, 'id'>;
      return [{ id, ...read }];
    });
  }
}
