/**
 * The requests of the upload to the website.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

/** The answer of the website, or why there is none. */
export type Reply = { status: number; body: Record<string, unknown> } | 'session' | 'network';

export type Fetch = (url: string, init: RequestInit) => Promise<Response>;

export class UploadApi {
  private readonly fetch: Fetch;
  private readonly url: string;
  private readonly token: string;

  constructor(fetch: Fetch, url: string, token: string) {
    this.fetch = fetch;
    this.url = url;
    this.token = token;
  }

  start(name: string, size: number, type: string, media: string): Promise<Reply> {
    const form = new FormData();
    form.set('name', name);
    form.set('size', String(size));
    form.set('type', type);
    form.set('media', media);
    return this.send(this.url, form);
  }

  position(upload: string): Promise<Reply> {
    return this.send(`${this.url}/${upload}`, null);
  }

  part(upload: string, offset: number, part: Blob): Promise<Reply> {
    const form = new FormData();
    form.set('offset', String(offset));
    form.set('chunk', part, 'part');
    return this.send(`${this.url}/${upload}`, form);
  }

  /** What the list under the form shows now. */
  state(url: string): Promise<Reply> {
    return this.send(url, null);
  }

  private async send(url: string, form: FormData | null): Promise<Reply> {
    try {
      const response = await this.fetch(url, {
        method: form === null ? 'GET' : 'POST',
        body: form,
        headers: { Accept: 'application/json', 'X-CSRF-Token': this.token },
        // The sign-in of the admin panel answers with a redirect.
        redirect: 'manual',
      });
      if (response.type === 'opaqueredirect' || [301, 302, 303, 401, 403].includes(response.status)) {
        return 'session';
      }
      const body: unknown = await response.json().catch(() => ({}));
      return { status: response.status, body: typeof body === 'object' && body !== null ? (body as Record<string, unknown>) : {} };
    } catch {
      return 'network';
    }
  }
}
