<?php

/**
 * German texts.
 *
 * @author Marco Daries
 * @copyright 2018-2026 Daries.info
 * @license Radio System License, see LICENSE.md
 */

declare(strict_types=1);

return [
    'radio.title' => 'Radio',
    'radio.address.invalid' => 'Gib eine vollständige Adresse an, die mit http:// oder https:// beginnt, ohne Benutzername, Passwort und #. Umlaut-Domains schreibst du als xn--…',
    'radio.address.playlist' => 'Das ist eine Playlist-Datei. Trage die Adresse des Streams ein, die darin steht.',
    'radio.stations' => 'Radiosender',
    'radio.admin.intro' => 'Sender, die auf der Webseite erscheinen.',
    'radio.admin.new' => 'Neuer Sender',
    'radio.admin.view' => 'Auf der Webseite ansehen',
    'radio.admin.name' => 'Name',
    'radio.admin.description' => 'Beschreibung',
    'radio.admin.description_help' => 'Einfacher Text, höchstens 1000 Zeichen.',
    'radio.admin.color' => 'Farbe',
    'radio.admin.url_normal' => 'Stream-Adresse',
    'radio.admin.url_low' => 'Stream-Adresse zum Datensparen',
    'radio.admin.url_high' => 'Stream-Adresse in hoher Qualität',
    'radio.admin.url_help' => 'Adresse des Streams, nicht die einer Playlist-Datei. Adressen mit http:// laufen nur in externen Programmen, nicht im Browser. Umlaut-Domains schreibst du als xn--…',
    'radio.admin.url_optional' => 'Freiwillig.',
    'radio.admin.sort' => 'Reihenfolge',
    'radio.admin.sort_help' => 'Kleinere Zahlen stehen vorn.',
    'radio.admin.active' => 'Aktiv',
    'radio.admin.inactive' => 'Inaktiv',
    'radio.admin.state' => 'Status',
    'radio.admin.changed' => 'Geändert',
    'radio.admin.audience_note' => '„Sichtbar für“ schützt nur die Seiten des Senders. Wer die Stream-Adresse kennt, kann immer hören.',
    'radio.admin.delete_confirm' => 'Den Sender „{name}“ löschen?',
    'radio.check.no_station' => 'Das Radio hat keinen aktiven Sender.',
    'perm.daries.radio-system.view' => 'Radiosender sehen',
    'perm.daries.radio-system.stations' => 'Radiosender verwalten',
    'permcat.radio' => 'Radio',
    'log.radio.station.create' => 'Sender angelegt',
    'log.radio.station.update' => 'Sender geändert',
    'log.radio.station.delete' => 'Sender gelöscht',
    'radio.all' => 'Alle Sender',
    'radio.empty' => 'Es gibt noch keine Sender.',
    'radio.preview' => 'Vorschau: Ohne das Recht, Sender zu verwalten, sähst du diesen Sender nicht.',
    'radio.place.index' => 'Beim Radio',
    'radio.place.station' => 'Beim Sender',
    'radio.listen' => 'Im eigenen Player hören',
    'radio.no_address' => 'Dieser Sender hat keine brauchbare Stream-Adresse.',
    'radio.quality.normal' => 'Normale Qualität',
    'radio.quality.low' => 'Datensparend',
    'radio.quality.high' => 'Hohe Qualität',
    'radio.copy' => 'Adresse kopieren',
    'radio.copied' => 'Kopiert',
    'radio.m3u' => 'M3U-Datei',
    'radio.player.title' => 'Radio-Player',
    'radio.player.play' => 'Abspielen',
    'radio.player.external_only' => 'Dieser Sender sendet ohne HTTPS und lässt sich nicht auf der Webseite abspielen. Nutze einen externen Player.',
    'radio.player.stop' => 'Stopp',
    'radio.player.resume' => 'Weiterhören',
    'radio.player.connecting' => 'Verbinde …',
    'radio.player.playing' => 'Auf Sendung',
    'radio.player.failed' => 'Nicht abspielbar.',
    'radio.player.details' => 'Anders anhören',
    'radio.player.station' => 'Sender',
    'radio.player.quality' => 'Qualität',
    'radio.player.volume' => 'Lautstärke',
    'radio.player.window' => 'In eigenem Fenster weiterhören',
    'radio.player.minimize' => 'Player einklappen',
    'radio.player.expand' => 'Player anzeigen',
];
