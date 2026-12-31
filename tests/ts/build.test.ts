/**
 * Tests of the package builder.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Daries.info - Free License <https://daries.info/license/free.html>
 */

import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { after, test } from 'node:test';
import { PackageBuilder } from '../../bin/build.ts';

const root = mkdtempSync(join(tmpdir(), 'radio-build-'));
after(() => rmSync(root, { recursive: true, force: true }));

test('the ZIP has the manifest at the top and classic scripts without source maps', async () => {
  mkdirSync(join(root, 'package'));
  mkdirSync(join(root, 'ts'));
  writeFileSync(join(root, 'package/package.json'), '{}');
  writeFileSync(join(root, 'package/.hidden'), '');
  writeFileSync(join(root, 'LICENSE.md'), 'licence');
  writeFileSync(join(root, 'ts/hello.ts'), 'const greeting: string = "hello";\nconsole.log(greeting);\n');

  const zip = await new PackageBuilder(root).run();

  const files = execFileSync('unzip', ['-Z1', zip], { encoding: 'utf8' })
    .split('\n')
    .filter((name) => name !== '' && !name.endsWith('/'));
  assert.deepEqual(files.sort(), ['LICENSE.md', 'assets/js/hello.js', 'package.json']);
  assert.match(readFileSync(join(root, 'package/assets/js/hello.js'), 'utf8'), /^\(\(\)=>\{/);
});
