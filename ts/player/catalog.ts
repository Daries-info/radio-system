/**
 * The stations of the player and their addresses.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

import { qualities, type Quality } from './memory.ts';

export interface Station {
  id: number;
  title: string;
  color: string;
  page: string;
  /** Where to ask for the title, empty if the server cannot be asked. */
  status?: string;
  addresses: Partial<Record<Quality, string>>;
}

export class Catalog {
  readonly stations: readonly Station[];

  /** An HTTPS page refuses audio over HTTP, stations without a usable address are left out. */
  constructor(stations: readonly Station[], secure: boolean) {
    this.stations = stations
      .map((station) => ({
        ...station,
        addresses: Object.fromEntries(
          Object.entries(station.addresses).filter(([, address]) => !secure || /^https:/i.test(address)),
        ) as Station['addresses'],
      }))
      .filter((station) => Object.keys(station.addresses).length > 0);
  }

  find(id: number | null): Station | undefined {
    return this.stations.find((station) => station.id === id);
  }

  /** Qualities of the station, the normal one first. */
  qualities(station: Station): Quality[] {
    return qualities.filter((quality) => station.addresses[quality] !== undefined);
  }

  /** The wanted quality, else the normal or the first one. */
  quality(station: Station, wanted: Quality): Quality {
    const offered = this.qualities(station);
    return offered.includes(wanted) ? wanted : (offered[0] ?? 'normal');
  }

  address(station: Station, wanted: Quality): string {
    return station.addresses[this.quality(station, wanted)] ?? '';
  }
}
