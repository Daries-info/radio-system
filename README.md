# Radio System

A radio system as a package for [Forenkern](https://forenkern.de). [Tonveil](https://github.com/Daries-info/Tonveil) is the radio server it manages; stations of other radio servers can only be shown.

The package is in early development.

## Features

- Stations with name, description, colour and order, managed in the admin panel under Content
- A stream address per station, with optional addresses for saving data and for high quality
- Visibility per station (everyone, members, guests or selected groups), in addition to the right to see radio stations
- Overview at `radio` and a page per station; with a single visible station `radio` leads straight to it
- Player bar at the bottom of every page, which starts minimised, and a player in a window of its own; both switched and set up in the settings of the admin panel
- Playback goes on after changing the page (with a short gap), and only one tab or window plays at a time
- Listening in external players: M3U file and address to copy
- Current title of stations on Shoutcast 2, Shoutcast 1 and Icecast 2 servers in the player; the number of listeners per station on request
- History of the played titles and numbers of listeners per hour, kept for a set time
- Current title and the last ten on the page of a station, updated without reloading, and a page with the history of the last days; the earlier titles and that page can be switched off per station
- The radio as start page, its pages to assign boxes to, and the current listeners in the statistics box
- Tonveil servers, managed in the admin panel under Content: connection, version, role and rights of the API key
- User interface in English and German

The visibility protects the pages of a station only: whoever knows the stream address can always listen.

### Limits of the player

- A website with HTTPS plays streams with `https://` only. Stations without are offered to external players.
- A stream which redirects to another server or port is blocked by the browser: enter the address it leads to.
- Some browsers do not resume playback by themselves after a page change. The player then offers to continue.

### Title and listeners

Choose the kind of server at a station. The radio system then reads its public status page: `/stats` (Shoutcast 2), `/7.html` (Shoutcast 1) or `/status-json.xsl` (Icecast 2). The title which comes next is never read.

- A server is asked at most every 10 seconds, however many visitors there are. Redirects are not followed.
- The page with the whole history goes back one day (the last 24 hours) unless set otherwise at the station, and never further than the played titles are kept.
- Without a cron job of the server, the history is only recorded while visitors are on the website.
- A server with HTTPS needs a valid certificate.
- Only those who manage stations can enter addresses. Private addresses are allowed, as the radio server often runs on the same machine.

### Tonveil servers

Add a server with the address of its API and an API key of its own for this website. Tonveil 0.9.5 or newer is needed.

- A certificate which browsers trust is accepted as it is. A self-signed one has to be confirmed first: compare the shown fingerprint with `docker compose logs app | grep fingerprint_sha256` on the server. Before that the key is not sent.
- Tonveil renews its own certificate shortly before it expires. The new one has to be confirmed again.
- With a certificate of a public authority, enter the name it is issued for as address.
- The key is stored encrypted and never shown again. A changed address needs the key again.
- The servers are checked every 10 minutes, problems are shown in the overview of the admin panel. After a refused key no further attempt is made until it is changed or checked by hand, as Tonveil blocks an address after failed logins.
- Managing them needs the right to manage Tonveil servers.

## Requirements

- Forenkern 1.0.16 or newer (1.x)
- PHP 8.4 or newer, with the curl extension (libcurl 7.85 or newer) for title, listeners and Tonveil

## Development

Needed: PHP 8.4 with `pdo_sqlite` for the tests, Composer, Node.js 24, `zip`, `unzip` and `openssl`.

```sh
composer install && npm ci
bin/prepare-forenkern.sh /path/to/forenkern   # once per Forenkern version
npm run build                                 # dist/forenkern.daries.radio-system.zip
bin/check.sh                                  # everything, before a pull request
php8.4 bin/install.php /path/to/test/site     # install or update in a test installation
php8.4 bin/demo-data.php /path/to/test/site   # add missing demo stations and servers
node bin/test-stream.ts cert key address port [status port] # test tone and status pages
```

Installing and updating adds the demo data by itself. Deleted demo stations come back, existing ones stay as they are. Demo stations with a history get three days of made-up titles, unless they have an older history already. Their stream addresses are made up (`*.example.org`) and play nothing. With `RADIO_TEST_STREAM=https://host:port` set, a station for the test tone is added as well; the certificate has to be valid for the host name. With `RADIO_TEST_STATUS=http://127.0.0.1:port` in addition, stations for the status pages of the test stream follow. Made-up Tonveil servers in all states are added too; with `RADIO_TEST_TONVEIL` set to a JSON file with `url` and `keys.manager` of a local test Tonveil, that one is connected as well.

The pull request workflow builds the package and checks the syntax only: downloading Forenkern needs an account, so PHPStan, PHPUnit and the package checker of Forenkern run locally.

## License

[Radio System License](LICENSE.md): free for private and commercial use, no changes. Bugs, ideas and pull requests are welcome, see [contributing](CONTRIBUTING.md).
