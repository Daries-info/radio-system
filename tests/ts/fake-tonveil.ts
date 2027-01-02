/**
 * Answers like Tonveil, for the tests of the client. Development only.
 *
 *   node tests/ts/fake-tonveil.ts <certificate> <key> <log> [health case] [state file]
 *
 * Listens on a free port of 127.0.0.1 and prints it. The API key chooses the answer of
 * /me and of the streams, the health case the one of /health. Each request is noted in the
 * log, streams come from the state file.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { appendFileSync, readFileSync } from 'node:fs';
import type { IncomingMessage, ServerResponse } from 'node:http';
import { createServer } from 'node:https';
import type { AddressInfo } from 'node:net';
import { FakeCategories } from './fake-categories.ts';
import { FakeDjs } from './fake-djs.ts';
import { FakeMedia } from './fake-media.ts';
import { FakePlaylists } from './fake-playlists.ts';
import { FakeRotation } from './fake-rotation.ts';
import { FakeStreams } from './fake-streams.ts';

export class FakeTonveil {
  private readonly log: string;
  private readonly health: string;
  private readonly streams: FakeStreams;
  private readonly djs: FakeDjs;
  private readonly media: FakeMedia;
  private readonly categories: FakeCategories;
  private readonly rotation: FakeRotation;
  private readonly playlists: FakePlaylists;

  constructor(log: string, health = 'ok', state = `${log}.state`) {
    this.log = log;
    this.health = health;
    this.streams = new FakeStreams(state);
    this.djs = new FakeDjs(state);
    this.media = new FakeMedia(state);
    this.categories = new FakeCategories(state);
    this.rotation = new FakeRotation(state);
    this.playlists = new FakePlaylists(state);
  }

  handle(request: IncomingMessage, response: ServerResponse): void {
    const chunks: Buffer[] = [];
    request.on('data', (chunk: Buffer) => chunks.push(chunk));
    request.on('end', () => this.route(request, response, Buffer.concat(chunks)));
  }

  private route(request: IncomingMessage, response: ServerResponse, content: Buffer): void {
    const path = request.url ?? '';
    const method = request.method ?? 'GET';
    const authorization = request.headers.authorization;
    // Files are only noted with their size.
    const file = request.headers['content-type'] === 'application/octet-stream';
    const data = file ? { size: content.length } : content.length === 0 ? {} : (JSON.parse(content.toString()) as Record<string, unknown>);
    appendFileSync(this.log, `${JSON.stringify({ path, method, body: data, authorization: authorization !== undefined })}\n`);
    const key = authorization?.replace('Bearer ', '') ?? '';
    if (path === '/api/v1/health') {
      this.answer(response, this.health, { status: 'ok' });
      return;
    }
    if (path === '/api/v1/me') {
      this.answer(response, key, this.identity(key));
      return;
    }
    if (/^\/api\/v1\/(streams|djs|media|categories|playlists|settings)/.test(path)) {
      const playlists = path.startsWith('/api/v1/playlists');
      // Keys which stand for an error answer these with it too.
      if (key !== 'ok' && !(playlists && key === 'restricted')) {
        this.answer(response, key, {});
        return;
      }
      const url = new URL(path, 'https://localhost');
      // Rotation first: "rotation" is no title id.
      const reply =
        this.playlists.reply(method, url, data, key === 'restricted' ? (this.identity(key)['stream_ids'] as string[]) : null) ??
        this.rotation.reply(method, url, data) ??
        this.categories.reply(method, url, data) ??
        this.media.reply(method, url, content) ??
        this.djs.reply(method, url, data) ??
        this.streams.reply(method, url, data);
      if (reply === undefined) {
        return;
      }
      if (reply !== null) {
        response.writeHead(reply.status, { 'content-type': 'application/json' }).end(reply.status === 204 ? '' : JSON.stringify(reply.body));
        return;
      }
    }
    this.error(response, 404, 'not_found');
  }

  private identity(key: string): Record<string, unknown> {
    const identity: Record<string, unknown> = {
      id: '5f7954e2-8f45-4172-8948-f113c3662cf6',
      name: 'website',
      role: 'manager',
      permissions: ['streams:read', 'streams:write', 'streams:control', 'djs:read', 'djs:write', 'media:read', 'media:write', 'playlists:read', 'playlists:write', 'settings:read'],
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
  const [certificate, key, log, health, state] = process.argv.slice(2);
  if (certificate === undefined || key === undefined || log === undefined) {
    console.error('Usage: node tests/ts/fake-tonveil.ts <certificate> <key> <log> [health case]');
    process.exit(1);
  }
  const fake = new FakeTonveil(log, health, state);
  const server = createServer({ cert: readFileSync(certificate), key: readFileSync(key) }, (request, response) => fake.handle(request, response));
  server.listen(0, '127.0.0.1', () => console.log((server.address() as AddressInfo).port));
}
