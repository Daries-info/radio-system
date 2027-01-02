/**
 * The checkbox which selects all titles of a page.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

export interface Box {
  checked: boolean;
  indeterminate: boolean;
  hidden: boolean | string;
  addEventListener(type: 'change', listener: () => void): void;
}

export class Selection {
  private readonly all: Box;
  private readonly boxes: Box[];

  constructor(all: Box, boxes: Box[]) {
    this.all = all;
    this.boxes = boxes;
  }

  run(): void {
    // Hidden without the script, as it would do nothing.
    this.all.hidden = false;
    this.all.addEventListener('change', () => {
      for (const box of this.boxes) {
        box.checked = this.all.checked;
      }
    });
    for (const box of this.boxes) {
      box.addEventListener('change', () => this.update());
    }
    this.update();
  }

  private update(): void {
    const chosen = this.boxes.filter((box) => box.checked).length;
    this.all.checked = chosen > 0 && chosen === this.boxes.length;
    this.all.indeterminate = chosen > 0 && chosen < this.boxes.length;
  }
}
