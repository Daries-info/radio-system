/**
 * Keeps the order of a playlist in the one field which is sent.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

export interface Row {
  dataset: { entry?: string };
  remove(): void;
}

export interface Rows {
  readonly children: Iterable<Row>;
  addEventListener(type: 'change', listener: () => void): void;
}

export interface Button {
  hidden: boolean | string;
  addEventListener(type: 'click', listener: () => void): void;
}

export interface Field {
  value: string;
}

export class Order {
  private readonly rows: Rows;
  private readonly order: Field;
  private readonly emptied: Field;
  private readonly changed: () => void;

  constructor(rows: Rows, order: Field, emptied: Field, changed: () => void) {
    this.rows = rows;
    this.order = order;
    this.emptied = emptied;
    this.changed = changed;
  }

  /** The handle of Forenkern moves a row and tells it with "change". */
  run(removers: { button: Button; row: Row }[]): void {
    this.rows.addEventListener('change', () => this.update());
    for (const { button, row } of removers) {
      // Hidden without the script, as it would do nothing.
      button.hidden = false;
      button.addEventListener('click', () => {
        row.remove();
        this.update();
      });
    }
  }

  private update(): void {
    // The marker of the drop position is a row without an entry.
    const entries = [...this.rows.children].flatMap((row) => row.dataset.entry ?? []);
    this.order.value = entries.join(',');
    // An empty field alone would not say that all were taken out.
    this.emptied.value = entries.length === 0 ? '1' : '';
    this.changed();
  }
}
