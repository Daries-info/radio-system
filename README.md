# Radio System

A radio system as a package for [Forenkern](https://forenkern.de). [Tonveil](https://github.com/Daries-info/Tonveil) is the radio server it manages; stations of other radio servers can only be shown.

The package is in early development.

## Features

- Stations with name, description, colour and order, managed in the admin panel under Radio system; the list shows where each one comes from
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
- Tonveil servers, managed in the admin panel under Radio system: connection, version, role and rights of the API key
- Streams of a Tonveil server in the admin panel: create, change, start, stop, restart and delete them, and make stations of them
- Title, listeners and history of Tonveil stations from the API, and the history of a stream as CSV file
- Library of a Tonveil server in the admin panel: search, edit, remove and restore titles, upload files and replace the file of a title, categories, rotation and changes of several titles at once
- Playlists of a Tonveil server in the admin panel: lists of titles in a fixed or random order and playlists of categories
- A crew area which shows what the streams are doing and lets the crew skip titles, put a waiting DJ on air and disconnect DJs
- DJs: members choose their own password for sending live and find the connection data; the station page shows who is on air
- User interface in English and German

The visibility protects the pages of a station only: whoever knows the stream address can always listen.

### Limits of the player

- A website with HTTPS plays streams with `https://` only. Stations without are offered to external players.
- A stream which redirects to another server or port is blocked by the browser: enter the address it leads to.
- A quality which cannot be played is replaced by the normal one.
- Some browsers do not resume playback by themselves after a page change. The player then offers to continue.

### Title and listeners

Choose the kind of server at a station. The radio system then reads its public status page: `/stats` (Shoutcast 2), `/7.html` (Shoutcast 1) or `/status-json.xsl` (Icecast 2). Visitors are never shown the title which comes next.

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
- Managing them and their streams needs the right to manage Tonveil servers.

### Streams and stations of Tonveil

The streams of a server are managed on its page. What can be done there depends on the role and the rights of the API key; creating needs a key for all streams.

- "Take over as a station" makes a station of a stream, inactive until you switch it on. Its addresses follow the stream: the normal one is `/stream` on the listener port, "high quality" and "save data" are the highest and lowest MP3 bitrate if they differ from the default.
- Browsers play them on a website with HTTPS only if they trust the certificate of the stream. Whether the addresses start with `https://` is set at the server; listeners reach the host given there as public address.
- Title and listeners come from the status of the stream. Jingles and ads are not shown, the title before them stays. Visitors are never shown the title which comes next.
- The history is taken from Tonveil, so nothing is missing after a pause of the website, as far as the played titles are kept. It is read by a task, which needs a cron job of the server to run regularly.
- Deleting a stream or a server here switches off its stations and keeps their history. A stream deleted in Tonveil leaves its station in place, with a warning in the admin panel.
- The export has everything which was on air from one day to another, at most 366 days, with the times in the zone of the stream: start, duration, artist, title, source, type and name of the DJ.

### Library

The titles of a Tonveil server are managed under "Library" in the admin panel. It needs the right "Manage the library of the radio"; the crew area has nothing to do with it. The API key needs `media:read`, and for changes `media:write` and access to all streams, so a key restricted to streams only shows the titles.

- Search by title, artist, album or file name, filtered by type, state and category.
- Change title, artist, album, genre, year, type, start and end point and the categories. There is no preview of the audio yet.
- Categories can be created, renamed and deleted. The default category, into which new music goes, cannot be deleted. Categories cannot be chosen while uploading yet.
- The rotation says how often the AutoDJ plays a music title. A title gets the level low, medium or high for a period; days without an entry are low. "Today" is the day in UTC.
- Up to 50 titles of a page can be changed at once: add them to or remove them from a category, set a rotation plan, change type or genre, add them to a playlist, move them to the bin or restore them.
- "Move to the bin" keeps the file, deleting for good is only possible from there.
- Files are uploaded in parts, so the limits of PHP do not matter. Each lies below `storage/radio-system` until it was handed over to Tonveil, one after the other, and is deleted afterwards. The largest size is set in the settings of the radio (1024 MB at first); the limit of Tonveil applies as well.
- The handover runs after a page request or by cron job. On a web server without PHP-FPM it needs the cron job of the server; without it nothing can be uploaded.
- Replacing the file keeps the details of a title; start and end point are lost.

### Playlists

Playlists are managed under "Playlists" in the admin panel. They need the right "Manage the program of the radio", which is independent of the library. The API key needs `playlists:read`, and for changes `playlists:write`. A key restricted to streams changes only the playlists of its streams.

- A playlist is either a list of titles or takes all titles of some categories; the latter is always shuffled. The kind cannot be changed later.
- It applies to all streams or to one of them.
- Titles are added by searching on the page of the playlist, or by choosing them in the library. They are sorted with the handle and taken out on the page of the playlist; both are saved with one button. A title may be in a list more than once. Sorting and removing need JavaScript.
- A list can have up to 2000 titles.
- Titles in the bin are not played. Saving a new order takes them out of the list.
- The running time is shown for both kinds, in the overview and on the page of a playlist, up to months of 30 days. For categories it counts the titles which are ready to play, each one once, and follows the chosen categories while a playlist is created or changed.
- The playlist "Default" of Tonveil plays all titles of the default category while nothing else is planned. It is only shown.
- Own playlists are not played yet: schedules will be added later.

### Crew area

The page `radio/crew` shows every active Tonveil station, whoever may see it on the website, and updates itself every five seconds. In the header menu it is listed next to the stations below the heading "Radio", which can be changed in the menu settings of the ACP. Two rights, which groups do not have at first: "See the crew area of the radio" and "Control what is on air". Guests never get in.

- **Skip** ends the title of the AutoDJ. It is not offered while a DJ waits, as the DJ would go on air with it.
- **Put on air now** ends the running title for a waiting DJ.
- **Disconnect** removes the DJ and keeps them out of this stream for the chosen time. A block cannot be taken back.
- An action only hits the title or DJ which the page showed: if something else is on air by then, nothing happens. One exception: Tonveil tells only whether a DJ waits or not, so a DJ who had dropped out and just came back is still disconnected.
- What was done, and by whom, is in the log of the admin panel; an action without a clear answer is marked there. Tonveil itself only notes the API key.
- The API key of the server needs the right to control streams (manager or operator). Starting and stopping streams stays in the admin panel.
- "Crew sees the next title" in the settings of the radio shows the title which the AutoDJ plays next, off at first. The German collecting society GVL forbids web radios previews of their program: check what your licences allow.
- Every open crew page asks Tonveil for each station every five seconds; it is meant for a team.

### DJs

DJs send directly to Tonveil; the website manages their accounts. Two rights, which groups do not have at first: "Be a DJ" and "Manage DJs".

- A member needs the right "Be a DJ" and an entry under "DJs" in the admin panel, which names the stations on which they may send. One entry and one account per server.
- The member then chooses user name and password on the page `radio/dj`, linked in the account. The password goes straight to Tonveil and is never stored by the website, which asks for the password of the member again before.
- An account which exists on the server already can be linked when the DJ is added. It is never taken over just because its name matches. Its old password stays valid until the member sets a new one.
- For a managed account the website decides: it sets the name of the member as display name and allows exactly the chosen stations, access to other streams is withdrawn. Without the right, or while banned, the account has no stream at all. Disabling an account in Tonveil stays untouched.
- Removing a DJ or deleting the member deletes the account on the server, later if it cannot be reached. Losing the access ends a running broadcast. In the admin panel this happens at once; bans, deleted members and changed rights of a group take up to five minutes, without a cron job of the server until the next visit.
- After a changed server address, or if an account is gone on the server, nothing happens to it until that is confirmed in the DJ list.
- The API key needs the rights `djs:read` and `djs:write` and must not be restricted to streams (manager or admin).
- Shoutcast and Icecast programs do not work with Tonveil. DJs send with `djclient`.
- The station page shows a DJ who is on air with avatar and profile link, never one who only waits.
- Deleting a server here, or removing the package, leaves the accounts in Tonveil with their access: delete them there if they should not send any more.

## Requirements

- Forenkern 1.0.19 or newer (1.x)
- PHP 8.4 or newer, with the curl extension (libcurl 7.85 or newer) for title, listeners and Tonveil

## Development

Needed: PHP 8.4 with `pdo_sqlite` for the tests, Composer, Node.js 24, `zip`, `unzip` and `openssl`.

```sh
composer install && npm ci
bin/prepare-forenkern.sh /path/to/forenkern   # once per Forenkern version
npm run build                                 # dist/forenkern.daries.radio-system.zip
bin/check.sh                                  # everything, before a pull request
php8.4 bin/install.php /path/to/test/site     # install or update in a test installation
php8.4 bin/demo-data.php /path/to/test/site   # add missing demo stations, servers and titles
node bin/test-stream.ts cert key address port [status port] # test tone and status pages
```

Installing and updating adds the demo data by itself. Deleted demo stations come back, existing ones stay as they are. Demo stations with a history get three days of made-up titles, unless they have an older history already. Their stream addresses are made up (`*.example.org`) and play nothing. With `RADIO_TEST_STREAM=https://host:port` set, a station for the test tone is added as well; the certificate has to be valid for the host name. With `RADIO_TEST_STATUS=http://127.0.0.1:port` in addition, stations for the status pages of the test stream follow. Made-up Tonveil servers in all states are added too; with `RADIO_TEST_TONVEIL` set to a JSON file with `url` and `keys.manager` of a local test Tonveil, that one is connected as well, its certificate confirmed, the stream named in `streamID` taken over as a station and its library filled with short generated recordings and a few playlists.

The pull request workflow builds the package and checks the syntax only: downloading Forenkern needs an account, so PHPStan, PHPUnit and the package checker of Forenkern run locally.

## License

[Radio System License](LICENSE.md): free for private and commercial use, no changes. Bugs, ideas and pull requests are welcome, see [contributing](CONTRIBUTING.md).
