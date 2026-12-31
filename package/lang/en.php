<?php

/**
 * English texts.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

return [
    'radio.title' => 'Radio',
    'radio.address.invalid' => 'Enter a full address which starts with http:// or https://, without user name, password and #. Write domains with umlauts as xn--…',
    'radio.address.playlist' => 'This is a playlist file. Enter the address of the stream which is listed in it.',
    'radio.stations' => 'Radio stations',
    'radio.admin.intro' => 'Stations which are shown on the website.',
    'radio.admin.new' => 'New station',
    'radio.admin.view' => 'View on the website',
    'radio.admin.name' => 'Name',
    'radio.admin.description' => 'Description',
    'radio.admin.description_help' => 'Plain text, at most 1000 characters.',
    'radio.admin.color' => 'Colour',
    'radio.admin.url_normal' => 'Stream address',
    'radio.admin.url_low' => 'Stream address for saving data',
    'radio.admin.url_high' => 'Stream address in high quality',
    'radio.admin.url_help' => 'Address of the stream, not of a playlist file. Addresses with http:// only play in external programs, not in the browser. Write domains with umlauts as xn--…',
    'radio.admin.url_optional' => 'Optional.',
    'radio.admin.sort' => 'Order',
    'radio.admin.sort_help' => 'Smaller numbers come first.',
    'radio.admin.active' => 'Active',
    'radio.admin.inactive' => 'Inactive',
    'radio.admin.state' => 'Status',
    'radio.admin.changed' => 'Changed',
    'radio.admin.audience_note' => '“Visible to” only protects the pages of the station. Whoever knows the stream address can always listen.',
    'radio.admin.delete_confirm' => 'Delete the station “{name}”?',
    'radio.check.no_station' => 'The radio has no active station.',
    'perm.daries.radio-system.view' => 'See radio stations',
    'perm.daries.radio-system.stations' => 'Manage radio stations',
    'permcat.radio' => 'Radio',
    'log.radio.station.create' => 'Station created',
    'log.radio.station.update' => 'Station changed',
    'log.radio.station.delete' => 'Station deleted',
    'radio.all' => 'All stations',
    'radio.empty' => 'There are no stations yet.',
    'radio.preview' => 'Preview: without the right to manage stations you would not see this station.',
    'radio.place.index' => 'At the radio',
    'radio.place.station' => 'At the station',
    'radio.listen' => 'Listen in your player',
    'radio.no_address' => 'This station has no usable stream address.',
    'radio.quality.normal' => 'Normal quality',
    'radio.quality.low' => 'Saving data',
    'radio.quality.high' => 'High quality',
    'radio.copy' => 'Copy address',
    'radio.copied' => 'Copied',
    'radio.m3u' => 'M3U file',
    'radio.player.title' => 'Radio player',
    'radio.player.play' => 'Play',
    'radio.player.external_only' => 'This station sends without HTTPS and cannot be played on the website. Use an external player.',
    'radio.player.stop' => 'Stop',
    'radio.player.resume' => 'Continue listening',
    'radio.player.connecting' => 'Connecting …',
    'radio.player.playing' => 'On air',
    'radio.player.failed' => 'Cannot be played.',
    'radio.player.details' => 'Listen in another way',
    'radio.player.station' => 'Station',
    'radio.player.quality' => 'Quality',
    'radio.player.volume' => 'Volume',
    'radio.player.window' => 'Continue in a window of its own',
    'radio.player.minimize' => 'Minimise player',
    'radio.player.expand' => 'Show player',
];
