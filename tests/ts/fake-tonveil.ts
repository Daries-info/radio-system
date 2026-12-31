/**
 * Answers like Tonveil, for the tests of the client. Development only.
 *
 *   node tests/ts/fake-tonveil.ts <certificate> <key> <log> [health case]
 *
 * Listens on a free port of 127.0.0.1 and prints it. The API key chooses the answer of
 * /me, the health case the one of /health. Each request is noted in the log.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { appendFileSync, readFileSync } from 'node:fs';
import type { IncomingMessage, ServerResponse } from 'node:http';
import { createServer } from 'node:https';
import type { AddressInfo } from 'node:net';

export class FakeTonveil {
  private readonly log: string;
  private readonly health: string;

  constructor(log: string, health = 'ok') {
    this.log = log;
    this.health = health;
  }

  handle(request: IncomingMessage, response: ServerResponse): void {
    const path = request.url ?? '';
    const authorization = request.headers.authorization;
    appendFileSync(this.log, `${JSON.stringify({ path, authorization: authorization !== undefined })}\n`);
    if (path === '/api/v1/health') {
      this.answer(response, this.health, { status: 'ok' });
    } else if (path === '/api/v1/me') {
      const key = authorization?.replace('Bearer ', '') ?? '';
      this.answer(response, key, this.identity(key));
    } else {
      this.error(response, 404, 'not_found');
    }
  }

  private identity(key: string): Record<string, unknown> {
    const identity: Record<string, unknown> = {
      id: '5f7954e2-8f45-4172-8948-f113c3662cf6',
      name: 'website',
      role: 'manager',
      permissions: ['streams:read', 'streams:write', 'djs:write', 'media:read'],
      all_streams: true,
      stream_ids: [],
      server_version: '0.9.5',
    };
    switch (key) {
      case 'envkey':
        delete identity.id;
        break;
      case 'restricted':
        identity.all_streams = false;
        identity.stream_ids = ['f30ec67b-9ac4-493e-af59-a88d2f3b4e51'];
        break;
      case 'old':
        identity.server_version = '0.9.4';
        break;
      case 'noversion':
        delete identity.server_version;
        break;
      case 'dev':
        identity.server_version = 'dev';
        break;
      case 'norole':
        delete identity.role;
        break;
    }
    return identity;
  }

  private answer(response: ServerResponse, name: string, body: Record<string, unknown>): void {
    switch (name) {
      case 'silent':
        return;
      case 'html':
        response.writeHead(200, { 'content-type': 'text/html' }).end('<html>Welcome</html>');
        return;
      case 'big':
        response.writeHead(200).end(`{"name":"${'x'.repeat(2 * 1024 * 1024)}"}`);
        return;
      case 'redirect':
        response.writeHead(302, { location: 'https://example.org/' }).end();
        return;
      case 'forbidden':
        this.error(response, 403, 'forbidden');
        return;
      case 'rate':
        this.error(response, 429, 'rate_limited', { 'retry-after': '120' });
        return;
      case 'unavailable':
        this.error(response, 503, 'unavailable');
        return;
    }
    if (['ok', 'envkey', 'restricted', 'old', 'noversion', 'dev', 'norole'].includes(name)) {
      response.writeHead(200, { 'content-type': 'application/json' }).end(JSON.stringify(body));
    } else {
      this.error(response, 401, 'unauthorized');
    }
  }

  private error(response: ServerResponse, status: number, code: string, headers: Record<string, string> = {}): void {
    response.writeHead(status, { 'content-type': 'application/json', ...headers }).end(JSON.stringify({ error: { code, message: code } }));
  }
}

if (import.meta.main) {
  const [certificate, key, log, health] = process.argv.slice(2);
  if (certificate === undefined || key === undefined || log === undefined) {
    console.error('Usage: node tests/ts/fake-tonveil.ts <certificate> <key> <log> [health case]');
    process.exit(1);
  }
  const fake = new FakeTonveil(log, health);
  const server = createServer({ cert: readFileSync(certificate), key: readFileSync(key) }, (request, response) => fake.handle(request, response));
  server.listen(0, '127.0.0.1', () => console.log((server.address() as AddressInfo).port));
}
