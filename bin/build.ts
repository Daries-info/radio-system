/**
 * Compiles the browser scripts and packs the package ZIP.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Daries.info - Free License <https://daries.info/license/free.html>
 */

import { execFileSync } from 'node:child_process';
import { existsSync, mkdirSync, readdirSync, rmSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { build } from 'esbuild';

export class PackageBuilder {
  static readonly zipName = 'forenkern.daries.radio-system.zip';

  private readonly root: string;

  constructor(root: string) {
    this.root = root;
  }

  /** Returns the path of the ZIP. */
  async run(): Promise<string> {
    await this.compile();
    return this.pack();
  }

  /** Every ts/*.ts becomes one classic script. No source maps: Forenkern refuses them. */
  private async compile(): Promise<void> {
    const out = join(this.root, 'package/assets/js');
    rmSync(out, { recursive: true, force: true });

    const source = join(this.root, 'ts');
    const entryPoints = existsSync(source)
      ? readdirSync(source)
          .filter((file) => file.endsWith('.ts') && !file.endsWith('.d.ts'))
          .map((file) => join(source, file))
      : [];
    if (entryPoints.length > 0) {
      await build({ entryPoints, outdir: out, bundle: true, minify: true, format: 'iife', target: 'es2022' });
    }
  }

  private pack(): string {
    const zip = join(this.root, 'dist', PackageBuilder.zipName);
    mkdirSync(join(this.root, 'dist'), { recursive: true });
    rmSync(zip, { force: true });
    execFileSync('zip', ['-q', '-r', '-X', zip, '.', '-x', '.*', '*/.*'], { cwd: join(this.root, 'package') });
    execFileSync('zip', ['-q', '-j', '-X', zip, join(this.root, 'LICENSE.md')]);
    return zip;
  }
}

if (import.meta.main) {
  const zip = await new PackageBuilder(resolve(import.meta.dirname, '..')).run();
  console.log(zip);
}
