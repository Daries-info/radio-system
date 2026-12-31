/**
 * Endless test tone over HTTPS, to try the player with. Development only.
 *
 *   node bin/test-stream.ts <certificate> <key> <address> <port> [status port]
 *
 * /normal, /low and /high sound different, so that a change of quality can be heard.
 * With a status port, made-up status pages of Shoutcast 2, Shoutcast 1 and Icecast are
 * served over HTTP on 127.0.0.1, with a title which changes every 30 seconds.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { readFileSync } from 'node:fs';
import { createServer as createStatusServer, type IncomingMessage, type ServerResponse } from 'node:http';
import { createServer } from 'node:https';

export class ToneStream {
  static readonly rate = 22050;
  /** Sent at once, like the burst of a radio server: browsers wait for it before they start. */
  static readonly burstSeconds = 5;

  private readonly pitch: number;
  private position = 0;

  constructor(pitch: number) {
    this.pitch = pitch;
  }

  /** WAV header for 16 bit mono with a length which never ends in practice. */
  static header(): Buffer {
    const header = Buffer.alloc(44);
    header.write('RIFF', 0);
    header.writeUInt32LE(0x7fffffff, 4);
    header.write('WAVEfmt ', 8);
    header.writeUInt32LE(16, 16);
    header.writeUInt16LE(1, 20);
    header.writeUInt16LE(1, 22);
    header.writeUInt32LE(ToneStream.rate, 24);
    header.writeUInt32LE(ToneStream.rate * 2, 28);
    header.writeUInt16LE(2, 32);
    header.writeUInt16LE(16, 34);
    header.write('data', 36);
    header.writeUInt32LE(0x7fffffdb, 40);
    return header;
  }

  /** A quiet beep once a second. */
  next(seconds: number): Buffer {
    const samples = Math.round(ToneStream.rate * seconds);
    const data = Buffer.alloc(samples * 2);
    for (let i = 0; i < samples; i++, this.position++) {
      const on = this.position % ToneStream.rate < ToneStream.rate / 4;
      const wave = on ? Math.sin((2 * Math.PI * this.pitch * this.position) / ToneStream.rate) : 0;
      data.writeInt16LE(Math.round(wave * 3000), i * 2);
    }
    return data;
  }
}

export class ToneServer {
  private static readonly pitches: Record<string, number> = { '/normal': 440, '/low': 330, '/high': 550 };

  handle(request: IncomingMessage, response: ServerResponse): void {
    const pitch = ToneServer.pitches[request.url?.split('?')[0] ?? ''];
    if (pitch === undefined) {
      response.writeHead(404).end();
      return;
    }
    response.writeHead(200, { 'content-type': 'audio/wav', 'cache-control': 'no-store' });
    if (request.method === 'HEAD') {
      response.end();
      return;
    }
    const tone = new ToneStream(pitch);
    response.write(ToneStream.header());
    response.write(tone.next(ToneStream.burstSeconds));
    const timer = setInterval(() => response.write(tone.next(0.5)), 500);
    response.on('close', () => clearInterval(timer));
  }
}

export class StatusPages {
  static readonly songSeconds = 30;

  private static readonly songs = ['Daft Punk - Around the World', 'Björk - Jóga', 'Nena - 99 Luftballons, live', 'Station jingle'];
  private static readonly mounts = ['/normal', '/low', '/high'];

  private readonly clock: () => number;

  constructor(clock: () => number = Date.now) {
    this.clock = clock;
  }

  /** The status page at this address, null for any other. */
  answer(address: string): string | null {
    const url = new URL(address, 'http://localhost');
    const turn = Math.floor(this.clock() / 1000 / StatusPages.songSeconds);
    const song = StatusPages.songs[turn % StatusPages.songs.length] ?? '';
    const listeners = 3 + (turn % 5);
    switch (url.pathname) {
      case '/stats':
        return JSON.stringify({ streamstatus: 1, currentlisteners: listeners, songtitle: song, nexttitle: 'Never shown' });
      case '/7.html':
        return `<html><body>${listeners},1,20,100,${listeners},128,${song}</body></html>`;
      case '/status-json.xsl':
        return JSON.stringify({
          icestats: {
            source: StatusPages.mounts.map((mount) => ({ listenurl: `http://localhost:8000${mount}`, listeners, title: song })),
          },
        });
      default:
        return null;
    }
  }

  handle(request: IncomingMessage, response: ServerResponse): void {
    const body = this.answer(request.url ?? '/');
    response.writeHead(body === null ? 404 : 200, { 'cache-control': 'no-store' }).end(body ?? '');
  }
}

if (import.meta.main) {
  const [certificate, key, address, port, statusPort] = process.argv.slice(2);
  if (certificate === undefined || key === undefined || address === undefined || port === undefined) {
    console.error('Usage: node bin/test-stream.ts <certificate> <key> <address> <port> [status port]');
    process.exit(1);
  }
  const server = new ToneServer();
  createServer({ cert: readFileSync(certificate), key: readFileSync(key) }, (request, response) => server.handle(request, response))
    .listen(Number(port), address, () => console.log(`Test tone on https://${address}:${port}/normal`));
  if (statusPort !== undefined) {
    const pages = new StatusPages();
    createStatusServer((request, response) => pages.handle(request, response))
      .listen(Number(statusPort), '127.0.0.1', () => console.log(`Status pages on http://127.0.0.1:${statusPort}`));
  }
}
