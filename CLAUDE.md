# cubeLadder (cubeladder.ovh)

<!-- This repo is PUBLIC (github.com/stylebarltd/cubeladder). Keep this file
     public-safe: no hostnames, logins, paths on the server or unreleased features.
     Server and deploy details live in Claude's per-machine memory. -->

## What this is
Rankings, Hall of Fame, maps and live games for the AssaultCube community, live at
https://cubeladder.ovh. Every number comes from the game servers' own log files;
nothing is entered by hand. The code is public so players can check how games are
counted (see the table in `README.md`).

## Stack & architecture
- CakePHP 5.2 + Tailwind CSS 4 (CLI build). Local: DDEV project `CubeLadder`
  (https://cubeladder.ddev.site).
- Pipeline: `process_logs.sh` fetches the game-server logs and runs the `bin/cake`
  chain (ProcessLogs → CleanUp → GeoPlayers → PlacementBonus → link_live_stats → …).
  `src/Service/AcLogParser.php` turns logs into games and per-player stats; ratings,
  milestones and achievements build on those; pages and Discord posts read them.
- A server can also push its log to us: `PUT /upload/<server>/<file>/<offset>-<end>.part`
  (`UploadController`, `LogUpload`), one token per server. Only the token's SHA-256 is
  stored, in `Ladder.upload` in `config/app_local.php`; `bin/cake upload_token <server>`
  makes one. Pushed logs land in `tmp/uploads/<server>/`, `fetch_upload_logs.sh` imports them.
- Players are identified by their AssaultCube login (pubkey), not their name.
- Discord: live server feeds, results, Hall of Fame changes, achievements, welcome
  message, via webhooks configured only in `config/app_local.php`.

## Commands
```bash
ddev start && ddev composer install
cp config/app_local.example.php config/app_local.php   # DB, Discord webhooks, Ladder.admins
cp .env.local.example .env.local                        # game-server SFTP logins for process_logs*.sh
ddev exec bin/cake migrations migrate
npm install
npx @tailwindcss/cli -i ./webroot/css/app.css -o ./webroot/css/tailwind.css --watch
ddev exec bin/cake calculate_ratings      # after each import
ddev exec bin/cake map_thumbs             # after adding map screenshots
```
Other commands in `src/Command/`: achievements, milestones, Discord feeds,
merge players, mark a game inaccurate. Read the source before running one.

## Folder layout
- `src/Service/AcLogParser.php`: log parsing and the points map
- `src/Service/`: ratings, milestones, player cards, live status, Discord
- `src/Command/`: imports, calculations, Discord posting, maintenance
- `config/app.php`: `Ladder.*` rules (min players, games to rank, feature flags)
- `config/changelog.php`: the player-facing "What's new" box

## Gotchas
- **Never commit secrets.** SFTP logins live in `.env.local`, webhooks and admins in
  `config/app_local.php`, keys outside git; all gitignored. Check `git status` before
  every commit.
- **Commit identity** is the repo-local `pola|ZZ <295557460+stylebarltd@users.noreply.github.com>`.
  Keep commits on it.
- **Production has no git** and sometimes runs changes not in the repo. Compare files
  with prod before deploying (details in memory).
- **Every player-visible change gets a dated entry** at the top of `config/changelog.php`,
  written for players.
- **Longest streak:** only recorded for new games, no backfill. The banner is gated by
  `Ladder.streakBanner`.
- GeoLite2 databases and `webroot/img/players|maps` are not in git (licence / size).
- **QR hunt unlocks** are decided in `QrHunt::UNLOCKS` (level = codes found). The explorer avatars
  (`img/players/explorer-NN.jpg`, level 5) and the last avatars (`legend-NN.jpg`, level 10) are built
  by `bin/cake explorer_avatars` from `img/illustrated_players` and `img/legend_players` (their own folder); both
  folders are outside git, so run it
  on every machine. Uploaded pictures (level 7) are `img/players/upload-<random>.jpg`, re-encoded by
  `AvatarUpload`; `QrHunt::isHuntAvatar()` keeps all three out of the plain avatar list and random backgrounds.
- **Cave lighting in the 3D viewer** (`webroot/map3d/light.js`): a map config line `darkzone x0 y0 x1 y1 ambient top`
  makes the SPACE cubes in it dark, lit by LIGHT entities (per-vertex tint on floors, walls and models). Only big maps
  (>= 512) use it, today cl_lost's cave and the inside of cl_cube; every other map renders as before.
- **Map panels and sound** (browser maps only): `webroot/map3d/displays.js` draws `display` lines of a map config
  from `/run/halls` (Hall of Fame top 3 per list + the visitor's own card); `ambience.js` plays `mapsound`/SOUND,
  `synth` and `soundzone` lines (Web Audio, 3D). `tools/map3d/assets.mjs` copies the map's ambience files.
  `stars.js` draws a `stardome` line as a sky of players from `/run/stars` (cached in `rankings`, cleared on import;
  per star only country, games, rating; names only for the top 10 and the visitor). `lidzone` lines mark a stone layer
  (cl_cube's star chamber over its maze) that light and sound do not pass.
- **Flag run fair play** (`FlagRun::checkTrace`): minimum time = straight line flag to flag and back at
  `ROUTE_SPEED`, not the walk-grid route (good players beat that; a valid sub-9 s ac_favela run was refused,
  2026-11-10). The path must not stand in or cross solid cubes: `webroot/map3d/maps/flagrun-walls.json`, built by
  `node tools/flagrun/walls.mjs`; re-run it after adding or changing a flag map. Like the maps folder it is not in
  git: upload it with the deploy (without it the wall check is skipped).
- **Blacklist** (`src/Service/Blacklist.php`, admin box on a player's page, Admin -> Blacklist): `players.admin_status`
  'untracked' (track = 0, locked) or 'blacklisted' (cheater = 1 + track = 0, locked, pubkeys in `blacklist`).
  `bin/cake blacklist` after ProcessLogs blacklists any profile with a listed pubkey; a listed IP only reports
  matches for the admin to decide (IPs are shared). Filters still use `track`/`cheater`, nothing else to check.
- **Protected clan tags** (`src/Service/ClanTags.php`, `Ladder.protectedTags`, today `ZZ`): `players.name` is the name the
  site shows, without the tag unless the admin ticked "ZZ member" on the player's page (`players.clan_tag`);
  `players.game_name` keeps the name as played while the two differ, and every lookup by in-game name must check both.
  Live names lose the tag in `AcExtInfoService` unless a member profile has exactly that name; the Inter Games tracker
  gets the names as played. `bin/cake clan_tags` lists members and re-applies the rule.
- **Inter Games clans** (`src/Service/CompetitiveClans.php`, `/competitive/clans`): nothing is stored. The clans are the
  tags in `Ladder.competitive.clans`; a player (by `player_key`, profile or not) is a member from the first game
  they wear the tag until they wear another clan's tag. A protected tag (ZZ) needs the admin's "member" tick. A clan
  match = every player of each team is a member of one clan, two different clans; the record takes counted games, plus uncounted
  ones that ended without a final scoreboard (any lead) or that a player left (all dates; player ratings are not touched),
  and games under 14 minutes are not clan matches at all.
  The page shows clan cards (record, and against each opponent) and the matches with names as played; no rosters, and only clans that played a clan match (Pola, 2026-12-24).
- **Inter Games without a final scoreboard** (`CompetitiveTracker::finish`, from 2026-12-24, old games are not judged again):
  the next map came while the game was in its last minute. It counts when the teams are 2 flags or more apart and carries
  `comp_games.note`; closer games stay uncounted. A player of such a counted game can report the result on its page
  (`CompetitiveDisputes`, `comp_disputes`); the admin decides under Admin -> Competitive (keep, or uncount + Elo recalculated).
- **Inter Games from server logs** (`CompetitiveLogParser`, `CompetitiveLogImport`, `bin/cake competitive_logs`, run by
  `process_logs.sh`): clan match servers that give us their logs are listed in `Ladder.competitive.logs` in
  `config/app_local.php` (the folder address holds an access token: never commit it; `tz` = the server's log time zone,
  zzgang EU logs in UTC, zzgang US in America/Chicago). Only `comp_*` tables are written, never the public ladder, and no
  chat. A log game that the live tracker saved (same server and map, start within 5 minutes) only gets the log numbers
  added (`comp_player_stats` log columns, `comp_kills`, `comp_timelines`, `comp_games.log_file`); result and Elo stay the
  tracker's. A game only the log has is saved as source `log` by the tracker's rules, without damage / accuracy and
  without a Discord result post. Files are kept in `tmp/comp_logs/<server>/`; `--all` reads them again.
- **The production webhost blocks outgoing connections** unless the port is on its firewall allowlist (at most
  30 entries, kept by Pola). A new game server needs one UDP line: its info port = game port + 1
  (`AcExtInfoService`); the game port itself is never contacted. Logs over FTP (`fetch_ftp_logs.sh`) need TCP
  lines for the FTP control port AND every passive data port the server hands out (tested 2026-12-23: without
  the data ports the listing fails, and curl still names the control port in the error). A missing line shows
  as `FTP listing failed ... Failed to connect` in `logs/logfile_server_processor.log` on every import, or as a
  server that is always offline on `/live`. The
  firewall applies to ssh sessions too, so a test over ssh is a valid test. The current list is in memory.
- **PHPUnit doesn't run** (checked 2026-10-19): the test bootstrap migrates the SQLite
  test DB and fails in `CreateWebVisits` ("no such table: main.players"). Verify
  changes in the browser until that's fixed.

## Reference docs
- `README.md`: how games are counted and ranked, with code pointers
- `/about` on the live site: rules and points for players
