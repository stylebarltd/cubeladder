<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Utility\Text;

/**
 * The competitive ladder: games on the clan match servers
 * (Ladder.competitive.servers), which we have no logs of - only what the
 * live view sees. The live loop calls tick() every few seconds; this keeps
 * the game each server is in (comp_running) and saves it when it ends.
 *
 * A game is kept (comp_games) when it is a team mode that started with even
 * teams of 2 or more; it counts for the Elo when it was a game of
 * Ladder.competitive.minutes (15) seen from its first minute to its end - the
 * server shows the final scoreboard for 10 seconds after the game
 * (minremain 0), polling every 5 s always catches it - and both teams
 * finished with their full line-up: as many players as the game started
 * with, each there for FULL_SHARE of it and at the end - on the final
 * scoreboard, or still playing in the game's last minute (who quits when the
 * game is over, before or while the scoreboard shows, finished it). When the
 * next map comes without the final scoreboard being seen, a game seen into its
 * last minute still ends there: it counts when the teams are UNSEEN_LEAD flags
 * or more apart and carries UNSEEN_NOTE (new games from 2026-12-24, older ones
 * are not judged again); its players can report the result and an admin
 * decides (CompetitiveDisputes). A player who leaves
 * (a sub does not repair that) makes the game count for nobody; a short
 * disconnect with a rejoin is not leaving, also under another name: names of
 * one player (CompetitiveIdentity) in one team that followed each other are
 * one player of the game (joinRenames), and the numbers from before a rejoin
 * under the same name are kept (update()). Match mode
 * doesn't matter for counting; it only hides damage / accuracy, which are
 * kept when the server shows them (null otherwise).
 *
 * A player's share of a game is measured in game minutes, not in polls: the
 * minutes (values of minremain) the player was seen in, out of the minutes
 * the game was seen in. Clan games are paused when somebody drops and go on
 * when the player is back; the server does not say that it is paused, but
 * its clock stands still, so the whole pause falls into one minute and
 * costs the returning player nothing.
 *
 * Players are names + the first three parts of their IP (CompetitiveIdentity).
 *
 * A game that counts is posted to the Discord results channel with its match
 * card when it ends (CompetitiveResultPost).
 *
 * While a game that started with even teams runs, a message in the on-air
 * channels links to it on the live page; it is deleted when the game ends.
 * The channels: Ladder.competitive.onair_webhook (default the "cubeladder"
 * live feed's webhook) and the "competitive" live feed's webhook.
 */
class CompetitiveTracker
{
    /** Seconds without seeing a server's game before it is closed (not counted) */
    public const LOST_AFTER = 300;
    /** The start's team sizes are taken from the first this-many seconds */
    public const START_WINDOW = 120;
    /** Part of the game a player must have played to win / lose rating */
    public const MIN_SHARE = 0.5;
    /**
     * Part of the game a player must have been there to be one of the full
     * line-up: joining within START_WINDOW, or about two minutes away in a
     * 15-minute game, still is.
     */
    public const FULL_SHARE = 0.85;
    /** Start of the reason of a game that does not count because of the line-up rule */
    public const LEFT_REASON = 'a player left';
    /** comp_games.note of a game whose final scoreboard was not seen (its last look was in the final minute) */
    public const UNSEEN_NOTE = 'final scoreboard not seen: the result is the last look, in the final minute';
    /** such a game counts from this many flags between the teams: a flag of the last seconds cannot turn it */
    public const UNSEEN_LEAD = 2;
    public const UNSEEN_REASON = 'final scoreboard not seen and under 2 flags apart';
    /** Not there at the end after at least this share of the game: the player left it (shown on the ladder) */
    public const LEFT_SHARE = 0.1;
    /** Competitive games on MyS are always CTF: other modes are only casual (not saved, not announced) */
    public const MODES = [5];

    public static function servers(): array
    {
        return (array)(Configure::read('Ladder.competitive.servers') ?? ['mys-1111', 'mys-2222', 'mys-3333']);
    }

    /** After a poll: is a counted-size game in its last minute, its final scoreboard not seen yet? */
    private bool $closing = false;

    /**
     * True while a game is about to end: the caller polls faster then and
     * does not stop (DiscordLiveCommand), so the 10-second final scoreboard
     * is not missed.
     */
    public function closing(): bool
    {
        return $this->closing;
    }

    /** Polls the competitive servers and moves their games on */
    public function tick(?int $now = null): void
    {
        $all = Configure::read('Ladder.servers') ?: [];
        $targets = array_intersect_key($all, array_flip(self::servers()));
        if (!$targets) {
            return;
        }
        // names as played: the identities (comp_aliases) are built on them
        $ext = new AcExtInfoService(1.5, false);
        $result = $ext->queryMany($targets);
        // UDP drops player packets now and then: ask again when some are missing
        $retry = array_filter($targets, fn($t, $k) => !empty($result[$k]['online'])
            && count($result[$k]['players']) < (int)$result[$k]['numplayers'], ARRAY_FILTER_USE_BOTH);
        if ($retry) {
            foreach ($ext->queryMany($retry) as $key => $info) {
                if (!empty($info['online']) && count($info['players']) > count($result[$key]['players'])) {
                    $result[$key] = $info;
                }
            }
        }
        $this->observe($result, $now ?? time());
    }

    /**
     * One poll of the servers (AcExtInfoService results by server key).
     * Public for tests.
     */
    public function observe(array $servers, int $now): void
    {
        $conn = ConnectionManager::get('default');
        $running = [];
        foreach ($conn->execute('SELECT server_name, state FROM comp_running')->fetchAll('assoc') as $r) {
            $running[$r['server_name']] = json_decode($r['state'], true) ?: null;
        }

        $this->closing = false;
        foreach (self::servers() as $key) {
            $s = $servers[$key] ?? null;
            $game = $running[$key] ?? null;
            $seen = $s && !empty($s['online']) && !empty($s['map']) && $s['mode'] !== null;

            if (!$seen) {
                if ($game && $now - $game['last_poll'] > self::LOST_AFTER) {
                    $this->finish($key, $game, 'lost');
                    $game = null;
                }
            } else {
                $min = (int)$s['minremain'];
                $new = !$game || $game['map'] !== $s['map'] || $game['mode'] !== (int)$s['mode']
                    || $min > $game['last_min'] || $now - $game['last_poll'] > self::LOST_AFTER;
                if ($new) {
                    if ($game) {
                        $this->finish($key, $game, 'next');
                    }
                    $game = ['map' => $s['map'], 'mode' => (int)$s['mode'], 'started' => $now, 'first_min' => $min,
                        'last_min' => $min, 'last_poll' => $now, 'polls' => 0, 'start' => ['CLA' => 0, 'RVSF' => 0],
                        'players' => [], 'final' => null];
                }
                $this->update($game, $s, $now);
                $this->announce($key, $game, $s);
            }

            if ($game && $game['final'] === null && $game['last_min'] <= 1 && $game['first_min'] > 1 && $game['start']['CLA'] >= 2) {
                $this->closing = true;
            }
            if ($game) {
                $conn->execute('REPLACE INTO comp_running (server_name, state, updated_at) VALUES (?, ?, ?)',
                    [$key, json_encode($game, JSON_UNESCAPED_UNICODE), gmdate('Y-m-d H:i:s', $now)]);
            } else {
                $conn->execute('DELETE FROM comp_running WHERE server_name = ?', [$key]);
            }
        }
    }

    /**
     * A game that started with even teams of 2+ (and was seen from its
     * start): one message in the on-air channel, with a link to watch it.
     */
    private function announce(string $key, array &$game, array $s): void
    {
        $minutes = (int)(Configure::read('Ladder.competitive.minutes') ?? 15);
        if (!empty($game['onair_ids']) || !empty($game['onair_id']) || !empty($game['onair_tried']) || $game['start']['CLA'] < 2
            || $game['first_min'] !== $minutes || (int)$s['minremain'] === 0
            || !in_array($game['mode'], self::MODES, true)) {
            return;
        }
        $game['onair_tried'] = true; // once per game, also when Discord fails
        $webhooks = $this->onAirWebhooks();
        if (!$webhooks) {
            return;
        }
        $site = rtrim((string)(Configure::read('Ladder.discord.site') ?: 'https://cubeladder.ovh'), '/');
        $names = ['CLA' => [], 'RVSF' => []];
        foreach ($s['players'] as $p) {
            $team = strtoupper((string)$p['team']);
            if (isset($names[$team])) {
                $names[$team][] = str_replace(['*', '_', '`', '|', '~'], ['\*', '\_', '\`', '\|', '\~'], (string)$p['name']);
            }
        }
        $serverName = Configure::read('Ladder.servers.' . $key . '.name') ?: $key;
        $text = sprintf("⚔️ **Competitive game** on **%s** — %dv%d · %s · %s
🔴 %s
🔵 %s
[▶ Watch now](%s/live#%s)",
            $serverName, $game['start']['CLA'], $game['start']['RVSF'], $s['map'], AcExtInfoService::MODES[$game['mode']] ?? '',
            implode(', ', $names['CLA']) ?: '–', implode(', ', $names['RVSF']) ?: '–', $site, rawurlencode($key));
        // one message per channel; onair_ids: channel => message id
        foreach ($webhooks as $channel => $webhook) {
            try {
                $res = (new \Cake\Http\Client(['timeout' => 5]))->post($webhook . '?wait=true', json_encode([
                    'username' => 'cubeLadder Live',
                    'content' => $text,
                    'allowed_mentions' => ['parse' => []],
                ]), ['type' => 'json']);
                if ($res->isOk()) {
                    $game['onair_ids'][$channel] = (string)($res->getJson()['id'] ?? '');
                } else {
                    \Cake\Log\Log::warning('competitive: on-air message (' . $channel . ') failed: HTTP ' . $res->getStatusCode());
                }
            } catch (\Throwable $e) {
                \Cake\Log\Log::warning('competitive: on-air message (' . $channel . ') failed: ' . $e->getMessage());
            }
        }
    }

    /** @param array<string, string> $ids channel => message id */
    private function deleteOnAir(array $ids): void
    {
        $webhooks = $this->onAirWebhooks();
        foreach ($ids as $channel => $id) {
            $webhook = $webhooks[$channel] ?? null;
            if (!$webhook || (string)$id === '') {
                continue;
            }
            try {
                (new \Cake\Http\Client(['timeout' => 5]))->delete($webhook . '/messages/' . $id);
            } catch (\Throwable $e) {
                \Cake\Log\Log::warning('competitive: deleting the on-air message (' . $channel . ') failed: ' . $e->getMessage());
            }
        }
    }

    /**
     * The on-air channels: 'onair' (Ladder.competitive.onair_webhook, default
     * the "cubeladder" live feed's webhook) and 'competitive' (that live
     * feed's webhook), each only when set and only once.
     *
     * @return array<string, string> channel => webhook URL
     */
    private function onAirWebhooks(): array
    {
        $out = [];
        $main = Configure::read('Ladder.competitive.onair_webhook') ?: Configure::read('Ladder.discord.feeds.cubeladder.webhook');
        if ($main) {
            $out['onair'] = (string)$main;
        }
        $comp = Configure::read('Ladder.discord.feeds.competitive.webhook');
        if ($comp && !in_array((string)$comp, $out, true)) {
            $out['competitive'] = (string)$comp;
        }

        return $out;
    }

    /** Adds one poll to the running game */
    private function update(array &$game, array $s, int $now): void
    {
        $min = (int)$s['minremain'];
        $game['last_min'] = min($game['last_min'], $min);
        $game['last_poll'] = $now;
        $game['polls']++;

        // the game minute this poll is in (0 = the final scoreboard, no game time)
        if ($min > 0) {
            $game['mins'][$min] = 1;
        }

        $teams = ['CLA' => 0, 'RVSF' => 0];
        $rows = [];
        foreach ($s['players'] as $p) {
            $team = strtoupper((string)$p['team']);
            if (!isset($teams[$team]) || !empty($p['is_spectator'])) {
                continue;
            }
            $teams[$team]++;
            $name = (string)$p['name'];
            $pl = $game['players'][$name] ?? ['teams' => [], 'seen' => 0, 'ip3' => null];
            $pl['teams'][$team] = ($pl['teams'][$team] ?? 0) + 1;
            $pl['seen']++;
            if ($min > 0) {
                $pl['mins'][$min] = 1;
            }
            $pl['ip3'] = $p['ip3'] ?? $pl['ip3'];
            $row = ['team' => $team, 'flags' => (int)$p['flags'], 'frags' => (int)$p['frags'],
                'deaths' => (int)$p['deaths'], 'tk' => (int)$p['teamkills'],
                // match mode sends 0 for both: unknown, not a miss
                'dmg' => (int)($p['shotdamage'] ?? 0) > 0 ? (int)$p['damage'] : null,
                'shot' => (int)($p['shotdamage'] ?? 0) > 0 ? (int)$p['shotdamage'] : null];
            // back after a disconnect under the same name: the server starts the player at 0 again and
            // keeps the numbers from before in a "DISC" line of its scoreboard, where they still count
            // for the team. Deaths and flags never go down otherwise, so a drop is such a restart and
            // the numbers from before are kept (ac_gothic 2026-12-25: 10:6 was saved as 5:6).
            $raw = $pl['raw'] ?? $pl['last'] ?? null;
            if ($raw !== null && $raw['team'] !== $team) {
                unset($pl['before']);
            } elseif ($raw !== null && ($row['deaths'] < $raw['deaths'] || $row['flags'] < $raw['flags'])) {
                $pl['before'] = $this->addRows($pl['before'] ?? null, $raw);
            }
            $pl['raw'] = $row;
            $pl['last'] = $this->addRows($pl['before'] ?? null, $row);
            $game['players'][$name] = $pl;
            $rows[$name] = $pl['last'];
        }
        // the team sizes it started with: the largest even line-up of the first seconds
        if ($now - $game['started'] <= self::START_WINDOW && $teams['CLA'] === $teams['RVSF'] && $teams['CLA'] > $game['start']['CLA']) {
            $game['start'] = $teams;
        }
        // game over: the server shows the final scoreboard (minremain 0)
        if ($min === 0 && $game['first_min'] > 0) {
            $game['final'] = $rows;
        }
    }

    /**
     * A player's numbers from before a reconnect plus the ones since (see update()).
     * Damage stays unknown (null) when one of the two is.
     */
    private function addRows(?array $before, array $row): array
    {
        if ($before === null) {
            return $row;
        }
        foreach (['flags', 'frags', 'deaths', 'tk'] as $k) {
            $row[$k] += $before[$k];
        }
        foreach (['dmg', 'shot'] as $k) {
            $row[$k] = $row[$k] === null || $before[$k] === null ? null : $row[$k] + $before[$k];
        }

        return $row;
    }

    /**
     * The part of the game a player was there: game minutes seen in, out of
     * the game's minutes seen (see the class comment). Polls for a game that
     * was already running when the minutes were introduced.
     */
    private function share(array $game, array $pl): float
    {
        if (empty($game['mins'])) {
            return min(1.0, $pl['seen'] / max(1, $game['polls']));
        }

        return count(array_intersect_key($pl['mins'] ?? [], $game['mins'])) / count($game['mins']);
    }

    /**
     * A server's game is over ($how: "next" - the next game began, "lost" -
     * not seen for LOST_AFTER): saved when it started with even teams of 2+.
     */
    private function finish(string $server, array $game, string $how): void
    {
        // onair_id: a game announced before there were several channels
        $onAir = (array)($game['onair_ids'] ?? []) + (!empty($game['onair_id']) ? ['onair' => (string)$game['onair_id']] : []);
        if ($onAir) {
            $this->deleteOnAir($onAir);
        }
        $modeCode = AcExtInfoService::MODE_CODES[$game['mode']] ?? null;
        $size = (int)$game['start']['CLA'];
        if (!in_array($game['mode'], self::MODES, true) || $size < 2 || !$game['players']) {
            return;
        }
        $minutes = (int)(Configure::read('Ladder.competitive.minutes') ?? 15);
        // the next map came while the game was in its last minute and the final scoreboard was never seen
        // (it shows for 10 seconds; a poll can miss it): the last look is taken as the end, see UNSEEN_NOTE
        $unseenEnd = $game['final'] === null && $how === 'next' && $game['first_min'] === $minutes && isset($game['mins'][1]);
        $reason = match (true) {
            $game['first_min'] < $minutes => sprintf('seen from minute %d', max(1, $minutes - $game['first_min'] + 1)),
            $game['first_min'] > $minutes => sprintf('a %d-minute game', $game['first_min']),
            $game['final'] === null && !$unseenEnd => $how === 'lost' ? 'server gone before the end' : 'ended early (map changed)',
            default => null,
        };

        // final numbers: the end scoreboard, else each player's last poll
        $final = $game['final'] ?? [];
        $identity = new CompetitiveIdentity();
        // the last game minute seen: who played in it was there until the end
        $lastMin = ($final !== [] || $unseenEnd) && !empty($game['mins']) ? min(array_keys($game['mins'])) : null;
        $players = [];
        foreach ($game['players'] as $name => $pl) {
            arsort($pl['teams']);
            $team = (string)array_key_first($pl['teams']);
            $row = ($final[$name] ?? null) ?: $pl['last'];
            $players[] = ['name' => (string)$name, 'ip3' => $pl['ip3'], 'team' => $team, 'row' => $row,
                'mins' => $pl['mins'] ?? [], 'seen' => $pl['seen'],
                'at_end' => isset($final[$name]) || ($lastMin !== null && isset($pl['mins'][$lastMin])),
                'who' => $identity->resolve((string)$name, $pl['ip3'])];
        }
        $players = array_map(fn($p) => $p + ['share' => $this->share($game, $p)], $this->joinRenames($players));
        // a full game needs both full line-ups: nobody left, a sub is not the same game
        if ($reason === null) {
            foreach (['CLA', 'RVSF'] as $t) {
                $full = count(array_filter($players, fn($p) => $p['team'] === $t && $p['at_end'] && $p['share'] >= self::FULL_SHARE));
                if ($full < $size) {
                    $reason = sprintf('%s: %s finished with %d of %d', self::LEFT_REASON, $t, $full, $size);
                    break;
                }
            }
        }
        // the team score as in the game: the players there at the end
        $scores = ['CLA' => ['flags' => 0, 'frags' => 0], 'RVSF' => ['flags' => 0, 'frags' => 0]];
        foreach ($players as $p) {
            if ($p['at_end'] || ($final === [] && !$unseenEnd)) {
                $scores[$p['row']['team']]['flags'] += $p['row']['flags'];
                $scores[$p['row']['team']]['frags'] += $p['row']['frags'];
            }
        }
        $flagMode = in_array($modeCode, ['ctf', 'htf', 'tktf'], true);
        // flag modes: the flags decide, and level on flags is a draw whoever has more frags (Pola, 2026-12-30)
        $points = fn($t) => $flagMode ? $scores[$t]['flags'] : $scores[$t]['frags'];
        $cmp = $points('CLA') <=> $points('RVSF');
        $winner = $cmp > 0 ? 'CLA' : ($cmp < 0 ? 'RVSF' : null);
        // without the final scoreboard a flag of the last seconds may be missing: the game counts only when
        // that could not change the winner (UNSEEN_LEAD flags or more apart), and says so (comp_games.note)
        $note = $unseenEnd ? self::UNSEEN_NOTE : null;
        if ($unseenEnd && $reason === null
            && (!$flagMode || abs($scores['CLA']['flags'] - $scores['RVSF']['flags']) < self::UNSEEN_LEAD)) {
            $reason = self::UNSEEN_REASON;
        }

        $conn = ConnectionManager::get('default');
        $id = Text::uuid();
        $conn->execute(
            'INSERT INTO comp_games (id, server_name, source, map, mode, started_at, ended_at, duration_minutes, team_size, team_scores, winner, counted, reason, note)
             VALUES (?, ?, \'live\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$id, $server, $game['map'], $modeCode ?? (string)$game['mode'], gmdate('Y-m-d H:i:s', $game['started']),
             gmdate('Y-m-d H:i:s', $game['last_poll']), $game['first_min'], $size . 'v' . $size, json_encode($scores),
             $winner, $reason === null ? 1 : 0, $reason, $note]);
        foreach ($players as $p) {
            $who = $p['who'];
            $conn->execute(
                'INSERT INTO comp_player_stats (comp_game_id, player_key, player_id, name, team, flags, frags, deaths, teamkills, damage, shot_damage, share, at_end)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$id, $who['key'], $who['player_id'], $p['name'], $p['team'], $p['row']['flags'], $p['row']['frags'],
                 $p['row']['deaths'], $p['row']['tk'], $p['row']['dmg'] ?? null, $p['row']['shot'] ?? null, round($p['share'], 3), (int)$p['at_end']]);
        }
        if ($reason === null) {
            (new CompetitiveRatings())->recalculate();
            // the match card in the Discord results channel; never in the way of the tracker
            try {
                $posted = (new CompetitiveResultPost())->post($id);
                if ($posted !== 'posted' && !str_starts_with($posted, 'no results webhook')) {
                    \Cake\Log\Log::warning('competitive: result of ' . $id . ' not posted: ' . $posted);
                }
            } catch (\Throwable $e) {
                \Cake\Log\Log::warning('competitive: result of ' . $id . ' not posted: ' . $e->getMessage());
            }
        }
    }

    /**
     * One player under two names in a game - renamed, or back after a
     * disconnect as "name1" (the server keeps the score) - is one player of
     * it: entries of the same identity and team whose game minutes follow
     * each other (at most the minute of the change in common; two names
     * playing at the same time are two people) become one, with the minutes
     * of both, the numbers of the later one (the one at the end) and the name
     * played under for longer - a name first seen on the final scoreboard
     * (ZZ|PERROS -> dog) has no game minutes at all.
     * Without this each name was there for a part only and the game did not
     * count ("a player left"), 2026-12-21.
     *
     * @param list<array> $players entries of finish()
     * @return list<array>
     */
    private function joinRenames(array $players): array
    {
        $later = fn(array $p) => [(int)$p['at_end'], $p['row']['frags'] + $p['row']['deaths']];
        $out = [];
        foreach ($players as $p) {
            foreach ($out as $i => $o) {
                if ($o['who']['key'] !== $p['who']['key'] || $o['team'] !== $p['team']
                    || count(array_intersect_key($o['mins'], $p['mins'])) > 1) {
                    continue;
                }
                $keep = $later($p) > $later($o) ? $p : $o;
                $keep['name'] = count($p['mins']) > count($o['mins']) ? $p['name'] : $o['name'];
                $keep['mins'] = $o['mins'] + $p['mins'];
                $keep['seen'] = $o['seen'] + $p['seen'];
                $keep['at_end'] = $o['at_end'] || $p['at_end'];
                $out[$i] = $keep;
                continue 2;
            }
            $out[] = $p;
        }

        return $out;
    }

}
