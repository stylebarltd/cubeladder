<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Client;
use Cake\Utility\Text;

/**
 * Inter Games from the logs of the clan match servers that give us theirs
 * (Ladder.competitive.logs in app_local.php: server key => ['url' => the
 * folder's address, 'tz' => the time zone the server logs in, 'match' => part
 * of the file names to take]). The folder is a plain web listing of
 * serverlog_*.txt files.
 *
 * A game of the log that the live tracker saved (same server and map, started
 * within MATCH_SECONDS) gets the log's numbers added: login keys, headshots,
 * gibs, knife kills, streaks, flag events, weapons, who killed whom
 * (comp_kills) and the scoreboard of every minute (comp_timelines). Its result
 * and Elo stay as the tracker saved them.
 *
 * A game the tracker never saw (server not reachable, not on the list yet) is
 * saved from the log alone, source 'log', by the tracker's rules: a CTF game
 * of Ladder.competitive.minutes that started with even teams of 2 or more and
 * ended with both full line-ups counts; it has no damage / accuracy. Not
 * before CREATE_AFTER seconds have passed since its end, so the tracker saves
 * its own game first.
 *
 * Nothing of this touches the public ladder: only comp_* tables are written.
 */
class CompetitiveLogImport
{
    /** a log game and a live game of the same server and map are the same game when they started this close */
    public const MATCH_SECONDS = 300;
    /** a game only the log has is saved this long after its end (CompetitiveTracker::LOST_AFTER and a margin) */
    public const CREATE_AFTER = 900;
    /** the icon of a weapon (webroot/img/weapons/<name>.svg) and its name, in the order they are listed */
    public const WEAPONS = ['assault' => ['rifle', 'Assault rifle'], 'smg' => ['smg', 'Submachine gun'], 'sniper' => ['sniper', 'Sniper rifle'],
        'carbine' => ['carabine', 'Carbine'], 'shotgun' => ['shotgun', 'Shotgun'], 'pistol' => ['pistol', 'Pistol / akimbo'],
        'grenade' => ['grenade', 'Grenade'], 'knife' => ['knife', 'Knife']];
    /** the newest files of a folder are fetched again on every run: the server still writes them */
    private const REFRESH = 2;

    /** @return array<string, array{url: string, tz?: string, match?: string}> */
    public static function sources(): array
    {
        return (array)(Configure::read('Ladder.competitive.logs') ?? []);
    }

    public static function dir(string $server): string
    {
        return TMP . 'comp_logs' . DS . $server . DS;
    }

    /**
     * Downloads the files of a server's folder that we do not have, and the
     * newest ones again.
     *
     * @return array{files: int, fetched: int, error: ?string}
     */
    public function fetch(string $server): array
    {
        $cfg = self::sources()[$server] ?? null;
        if (!$cfg || empty($cfg['url'])) {
            return ['files' => 0, 'fetched' => 0, 'error' => 'no log folder configured'];
        }
        $url = rtrim((string)$cfg['url'], '/') . '/';
        $http = new Client(['timeout' => 30, 'redirect' => 2]);
        try {
            $index = $http->get($url);
        } catch (\Throwable $e) {
            return ['files' => 0, 'fetched' => 0, 'error' => 'listing failed: ' . get_class($e)];
        }
        if (!$index->isOk()) {
            return ['files' => 0, 'fetched' => 0, 'error' => 'listing failed: HTTP ' . $index->getStatusCode()];
        }
        preg_match_all('~href="(serverlog_[^"/]+\.txt)"~', $index->getStringBody(), $m);
        $names = array_values(array_unique(array_map('rawurldecode', $m[1])));
        if (!empty($cfg['match'])) {
            $names = array_values(array_filter($names, fn($n) => str_contains($n, (string)$cfg['match'])));
        }
        sort($names);
        $dir = self::dir($server);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $fetched = 0;
        foreach ($names as $i => $name) {
            // only names of this shape reach the disk
            if (!preg_match('~^serverlog_[\w.#-]+\.txt$~', $name)) {
                continue;
            }
            $file = $dir . str_replace('#', '_', $name);
            if (is_file($file) && $i < count($names) - self::REFRESH) {
                continue;
            }
            try {
                $res = $http->get($url . rawurlencode($name));
            } catch (\Throwable $e) {
                continue;
            }
            if ($res->isOk() && (!is_file($file) || filesize($file) !== strlen($res->getStringBody()))) {
                file_put_contents($file, $res->getStringBody());
                $fetched++;
            }
        }

        return ['files' => count($names), 'fetched' => $fetched, 'error' => null];
    }

    /**
     * Reads the files of a server that are new or have grown, and stores their games.
     *
     * @param bool $all read every file again
     * @return array{games: int, attached: int, created: int, counted: int, waiting: int, notes: list<string>}
     */
    public function import(string $server, bool $all = false): array
    {
        $out = ['games' => 0, 'attached' => 0, 'created' => 0, 'counted' => 0, 'waiting' => 0, 'notes' => []];
        $dir = self::dir($server);
        $stateFile = $dir . 'imported.json';
        $state = is_file($stateFile) ? (json_decode((string)file_get_contents($stateFile), true) ?: []) : [];
        $tz = new \DateTimeZone((string)(self::sources()[$server]['tz'] ?? 'UTC'));
        $files = glob($dir . 'serverlog_*.txt') ?: [];
        sort($files);
        foreach ($files as $path) {
            $name = basename($path);
            $size = filesize($path);
            if (!$all && ($state[$name] ?? null) === $size) {
                continue;
            }
            $waiting = 0;
            foreach ((new CompetitiveLogParser())->parse((string)file_get_contents($path), $name, $tz) as $game) {
                $out['games']++;
                $how = $this->store($server, $game, $out['notes']);
                if ($how === 'waiting') {
                    $waiting++;
                } elseif ($how !== null) {
                    $out[$how === 'counted' ? 'created' : $how]++;
                    $out['counted'] += (int)($how === 'counted');
                }
            }
            $out['waiting'] += $waiting;
            // a file with a game that waits for the tracker is read again next time
            if ($waiting === 0) {
                $state[$name] = $size;
            }
        }
        if ($files) {
            file_put_contents($stateFile, json_encode($state));
        }
        if ($out['counted'] > 0) {
            (new CompetitiveRatings())->recalculate();
        }

        return $out;
    }

    /**
     * @param array $g a game of CompetitiveLogParser
     * @param list<string> $notes things for the admin to look at
     * @return ?string 'attached' (a saved game got the log's numbers), 'created' / 'counted' (saved from the
     *  log alone), 'waiting' (too fresh to save without the tracker), null (not an Inter Games game)
     */
    public function store(string $server, array $g, array &$notes = []): ?string
    {
        if ($g['mode'] !== 'ctf' || !$g['final'] || !$g['started'] || count($g['snapshots']) < 2) {
            return null;
        }
        $conn = ConnectionManager::get('default');
        $ref = $g['file'] . '#' . $g['seq'];
        $id = $conn->execute('SELECT id FROM comp_games WHERE log_file = ? AND server_name = ?', [$ref, $server])->fetchColumn(0);
        if (!$id) {
            $id = $conn->execute(
                'SELECT id FROM comp_games WHERE server_name = ? AND map = ? AND log_file IS NULL
                   AND ABS(TIMESTAMPDIFF(SECOND, started_at, ?)) <= ?
                 ORDER BY ABS(TIMESTAMPDIFF(SECOND, started_at, ?)) LIMIT 1',
                [$server, $g['map'], gmdate('Y-m-d H:i:s', $g['started']), self::MATCH_SECONDS, gmdate('Y-m-d H:i:s', $g['started'])])->fetchColumn(0);
        }
        $how = 'attached';
        if (!$id) {
            // the teams the game started with: its first scoreboard
            $start = $g['snapshots'][0]['t'];
            $size = (int)($start['CLA'][0] ?? 0);
            if ($size < 2 || $size !== (int)($start['RVSF'][0] ?? 0)) {
                return null;
            }
            if ($g['ended'] > time() - self::CREATE_AFTER) {
                return 'waiting';
            }
            [$id, $counted] = $this->create($server, $g, $size, $ref);
            $how = $counted ? 'counted' : 'created';
        }
        $this->attach((string)$id, $g, $ref, $notes);

        return $how;
    }

    /**
     * Saves a game that only the log has, as CompetitiveTracker::finish() would have.
     *
     * @return array{0: string, 1: bool} its id, and whether it counts
     */
    private function create(string $server, array $g, int $size, string $ref): array
    {
        $minutes = (int)(Configure::read('Ladder.competitive.minutes') ?? 15);
        $reason = $g['minutes'] !== $minutes ? sprintf('a %d-minute game', $g['minutes']) : null;
        $final = array_column(array_filter($g['final'], fn($r) => in_array($r['team'], ['CLA', 'RVSF'], true)), null, 'n');
        $blocks = count($g['snapshots']);
        $identity = new CompetitiveIdentity();
        $players = [];
        foreach ($g['players'] as $name => $p) {
            if ($p['mins'] === 0) {
                continue; // named in a kill line only (never on a scoreboard)
            }
            $row = $final[$name] ?? null;
            $ip3 = $p['ip'] && substr_count((string)$p['ip'], '.') === 3 ? implode('.', array_slice(explode('.', (string)$p['ip']), 0, 3)) : null;
            $players[] = ['name' => (string)$name, 'team' => $row['team'] ?? $p['team'], 'row' => $row,
                'share' => min(1.0, $p['mins'] / $blocks), 'at_end' => $row !== null, 'who' => $identity->resolve((string)$name, $ip3)];
        }
        if ($reason === null) {
            foreach (['CLA', 'RVSF'] as $t) {
                $full = count(array_filter($players, fn($p) => $p['team'] === $t && $p['at_end'] && $p['share'] >= CompetitiveTracker::FULL_SHARE));
                if ($full < $size) {
                    $reason = sprintf('%s: %s finished with %d of %d', CompetitiveTracker::LEFT_REASON, $t, $full, $size);
                    break;
                }
            }
        }
        $scores = ['CLA' => ['flags' => 0, 'frags' => 0], 'RVSF' => ['flags' => 0, 'frags' => 0]];
        foreach ($final as $row) {
            $scores[$row['team']]['flags'] += (int)$row['fl'];
            $scores[$row['team']]['frags'] += $row['fr'];
        }
        // the flags decide; level on flags is a draw (as in the tracker)
        $cmp = $scores['CLA']['flags'] <=> $scores['RVSF']['flags'];
        $winner = $cmp > 0 ? 'CLA' : ($cmp < 0 ? 'RVSF' : null);

        $conn = ConnectionManager::get('default');
        $id = Text::uuid();
        $conn->execute(
            'INSERT INTO comp_games (id, server_name, source, map, mode, started_at, ended_at, duration_minutes, team_size, team_scores, winner, counted, reason, log_file)
             VALUES (?, ?, \'log\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $server, $g['map'], $g['mode'], gmdate('Y-m-d H:i:s', $g['started']), gmdate('Y-m-d H:i:s', $g['ended']),
             $g['minutes'], $size . 'v' . $size, json_encode($scores), $winner, $reason === null ? 1 : 0, $reason, $ref]);
        foreach ($players as $p) {
            $conn->execute(
                'INSERT INTO comp_player_stats (comp_game_id, player_key, player_id, name, team, flags, frags, deaths, teamkills, share, at_end)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $p['who']['key'], $p['who']['player_id'], $p['name'], $p['team'], (int)($p['row']['fl'] ?? 0), (int)($p['row']['fr'] ?? 0),
                 (int)($p['row']['d'] ?? 0), (int)($p['row']['tk'] ?? 0), round($p['share'], 3), (int)$p['at_end']]);
        }

        return [$id, $reason === null];
    }

    /** Adds the log's numbers to a saved game (again and again: the rows are replaced) */
    private function attach(string $id, array $g, string $ref, array &$notes): void
    {
        $conn = ConnectionManager::get('default');
        $rows = $conn->execute('SELECT id, player_key, player_id, name FROM comp_player_stats WHERE comp_game_id = ?', [$id])->fetchAll('assoc');
        // a log player's row: by a name played in this game, else by the similar name (the tracker
        // keeps the name played longest)
        $byName = [];
        foreach ($rows as $r) {
            $byName[$r['name']] = $r;
        }
        $keyOf = [];
        $pubkeys = $conn->execute('SELECT pubkey, player_id FROM player_pubkeys')->fetchAll('assoc');
        $owner = array_column($pubkeys, 'player_id', 'pubkey');
        foreach ($g['players'] as $name => $p) {
            $row = null;
            foreach (array_merge([(string)$name], $p['names']) as $n) {
                $row ??= $byName[$n] ?? null;
            }
            if (!$row) {
                $keyOf[$name] = 'name:' . $name;
                continue;
            }
            $keyOf[$name] = $row['player_key'];
            $conn->execute(
                'UPDATE comp_player_stats SET pubkey = ?, headshots = ?, gibs = ?, knife = ?, suicides = ?, streak = ?,
                        stolen = ?, returned = ?, flag_lost = ?, weapons = ? WHERE id = ?',
                [$p['pubkey'], $p['headshots'], $p['gibs'], $p['knife'], $p['suicides'], $p['streak'],
                 $p['stolen'], $p['returned'], $p['lost'], json_encode($p['weapons']), $row['id']]);
            // the login key knows a ladder profile the row is not linked to: for the admin (Admin -> Competitive)
            $profile = $p['pubkey'] ? ($owner[$p['pubkey']] ?? null) : null;
            if ($profile && $profile !== $row['player_id']) {
                $notes[] = sprintf('%s: login key of ladder profile %s, the game row is %s', $name, $profile, $row['player_key']);
            }
        }
        $conn->execute('DELETE FROM comp_kills WHERE comp_game_id = ?', [$id]);
        foreach ($g['kills'] as $k) {
            $conn->execute('INSERT INTO comp_kills (comp_game_id, killer_key, victim_key, weapon, teamkill, kills) VALUES (?, ?, ?, ?, ?, ?)',
                [$id, $keyOf[$k['killer']] ?? 'name:' . $k['killer'], $keyOf[$k['victim']] ?? 'name:' . $k['victim'],
                 $k['weapon'], (int)$k['teamkill'], $k['kills']]);
        }
        // the minute scoreboards, in the public timeline's shape (element game_timeline); players by key
        $timeline = [];
        foreach ($g['snapshots'] as $s) {
            $p = [];
            foreach ($s['p'] as $r) {
                if ($r['team'] === 'CLA' || $r['team'] === 'RVSF') {
                    $p[] = ['k' => $keyOf[$r['n']] ?? null, 'n' => $r['n'], 'team' => $r['team'], 'fl' => $r['fl'],
                        'fr' => $r['fr'], 'd' => $r['d'], 'ping' => $r['ping']];
                }
            }
            $timeline[] = ['s' => $s['s'], 't' => $s['t'], 'p' => $p];
        }
        $conn->execute('REPLACE INTO comp_timelines (comp_game_id, timeline) VALUES (?, ?)',
            [$id, json_encode($timeline, JSON_UNESCAPED_UNICODE)]);
        $conn->execute('UPDATE comp_games SET log_file = ? WHERE id = ?', [$ref, $id]);
    }
}
