<?php
declare(strict_types=1);

namespace App\Service;

use App\Controller\CompetitiveController;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;

/**
 * One player's Inter Games profile (/competitive/player/<token>): everything
 * is worked out from comp_games / comp_player_stats / comp_ratings, nothing
 * is stored. Apart from the ladder profile (/players/view): only the games of
 * the clan match servers, and it exists for players without a ladder profile
 * too (player_key "name:<name>").
 *
 * "Rated game" below = a counted game the player got an Elo change for
 * (CompetitiveRatings: at least CompetitiveTracker::MIN_SHARE of it played).
 * All numbers come from rated games, so they add up to the ranking's.
 *
 * No page (null) for a player who opted out of the ladder or is banned: they
 * are "Anonymous" on the game pages. Other players who are closed that way,
 * and the ones an admin took off the ranking (comp_hidden), are left out of
 * the team mates and opponents.
 */
class CompetitiveProfile
{
    /** Team mates, opponents and maps need this many games together to be named best / worst */
    public const MIN_TOGETHER = 3;
    /** A close game: flag modes, decided by this many flags or fewer */
    public const CLOSE_FLAGS = 1;
    /** Weeks of the activity strip */
    public const WEEKS = 16;
    private const FLAG_MODES = ['ctf', 'htf', 'tktf'];

    private Connection $conn;

    public function __construct(?Connection $conn = null)
    {
        $this->conn = $conn ?? ConnectionManager::get('default');
    }

    /** The key in a URL: a ladder id as it is, any other key ("name:HrC|K") as "n-<base64url>" */
    public static function token(string $key): string
    {
        return preg_match('~^[0-9a-f-]{36}$~', $key) ? $key : 'n-' . rtrim(strtr(base64_encode($key), '+/', '-_'), '=');
    }

    public static function keyOf(string $token): ?string
    {
        if (preg_match('~^[0-9a-f-]{36}$~', $token)) {
            return $token;
        }
        if (!str_starts_with($token, 'n-')) {
            return null;
        }
        $key = base64_decode(strtr(substr($token, 2), '-_', '+/'), true);

        return $key !== false && $key !== '' ? $key : null;
    }

    public static function url(string $key): string
    {
        return '/competitive/player/' . self::token($key);
    }

    /** Best / worst map, partner and opponent are named from this many games: 3, more for a player with many games (10 from 250 on) */
    public static function need(int $games): int
    {
        return max(self::MIN_TOGETHER, min(10, (int)round($games / 25)));
    }

    /** Has this ladder player a rated Inter Game? For the button on the ladder profile. */
    public static function has(string $playerId): bool
    {
        return CompetitiveController::isPublic() && (bool)ConnectionManager::get('default')
            ->execute('SELECT 1 FROM comp_ratings WHERE player_key = ? AND NOT EXISTS (SELECT 1 FROM comp_hidden h WHERE h.player_key = comp_ratings.player_key)', [$playerId])
            ->fetchColumn(0);
    }

    /**
     * @param bool $admin an admin also sees a player who is off the ranking (comp_hidden)
     * @return array<string, mixed>|null
     */
    public function build(string $key, bool $admin = false): ?array
    {
        $me = $this->conn->execute(
            'SELECT r.*, p.name profile_name, p.country, p.picture, p.track, p.cheater, p.clan_tag,
                    EXISTS (SELECT 1 FROM comp_hidden h WHERE h.player_key = r.player_key) hidden
             FROM comp_ratings r LEFT JOIN players p ON p.id = r.player_id WHERE r.player_key = ?', [$key])->fetch('assoc');
        if (!$me || ($me['player_id'] !== null && $me['track'] !== null && ((int)$me['track'] !== 1 || (int)$me['cheater'] !== 0))
            || ($me['hidden'] && !$admin)) {
            return null;
        }
        $me['display'] = (string)($me['profile_name'] ?? $me['name']);

        $rows = $this->conn->execute(
            'SELECT s.*, g.server_name, g.map, g.mode, g.started_at, g.ended_at, g.team_size, g.team_scores, g.winner, g.counted, g.reason, g.note
             FROM comp_player_stats s INNER JOIN comp_games g ON g.id = s.comp_game_id
             WHERE s.player_key = ? ORDER BY g.ended_at, g.id', [$key])->fetchAll('assoc');

        $games = [];   // every game, oldest first
        $rated = [];   // the rated ones
        foreach ($rows as $r) {
            $sc = json_decode((string)$r['team_scores'], true) ?: [];
            $flagMode = in_array($r['mode'], self::FLAG_MODES, true);
            $what = $flagMode ? 'flags' : 'frags';
            $other = $r['team'] === 'CLA' ? 'RVSF' : 'CLA';
            $isRated = (int)$r['counted'] === 1 && $r['expected'] !== null && $r['rating_after'] !== null;
            $g = [
                'id' => $r['comp_game_id'], 'map' => (string)$r['map'], 'mode' => (string)$r['mode'], 'size' => (string)$r['team_size'],
                'server' => (string)$r['server_name'], 'ended_at' => (string)$r['ended_at'], 'team' => (string)$r['team'],
                'name' => (string)$r['name'], 'flag_mode' => $flagMode,
                'own' => (int)($sc[$r['team']][$what] ?? 0), 'opp' => (int)($sc[$other][$what] ?? 0),
                'flags' => (int)$r['flags'], 'frags' => (int)$r['frags'], 'deaths' => (int)$r['deaths'], 'teamkills' => (int)$r['teamkills'],
                'damage' => (int)$r['damage'], 'shot' => (int)$r['shot_damage'],
                'at_end' => (int)$r['at_end'] === 1, 'share' => (float)$r['share'],
                'rated' => $isRated, 'counted' => (int)$r['counted'] === 1, 'reason' => $r['reason'], 'note' => $r['note'],
                'result' => null, 'delta' => null, 'before' => null, 'after' => null, 'expected' => null, 'ind' => null,
                'opp_rating' => null,
                // from the server's log (CompetitiveLogImport), null when the game has none
                'log' => $r['weapons'] === null ? null : [
                    'headshots' => (int)$r['headshots'], 'gibs' => (int)$r['gibs'], 'knife' => (int)$r['knife'],
                    'suicides' => (int)$r['suicides'], 'streak' => (int)$r['streak'], 'stolen' => (int)$r['stolen'],
                    'returned' => (int)$r['returned'], 'lost' => (int)$r['flag_lost'],
                    'weapons' => json_decode((string)$r['weapons'], true) ?: []],
            ];
            if ($isRated) {
                $g['result'] = $r['winner'] === null ? 'D' : ($r['winner'] === $r['team'] ? 'W' : 'L');
                $g['before'] = (float)$r['rating_before'];
                $g['after'] = (float)$r['rating_after'];
                $g['delta'] = $g['after'] - $g['before'];
                $g['expected'] = (float)$r['expected'];
                $g['opp_rating'] = $r['opp_rating'] !== null ? (float)$r['opp_rating'] : null;
                $g['ind'] = $r['ind_rating'] !== null ? (float)$r['ind_rating'] : null;
                $rated[] = $g;
            }
            $games[] = $g;
        }
        if (!$rated) {
            return null;
        }

        return [
            'player' => $me,
            'key' => $key,
            'hidden' => (bool)$me['hidden'],
            'clan' => $this->clan($rows, $me['clan_tag'] ?? null),
            'standing' => $this->standing($me),
            'first_game_at' => $rated[0]['ended_at'],
            'history' => array_map(fn($g) => ['id' => $g['id'], 'at' => $g['ended_at'], 'rating' => $g['after'], 'delta' => $g['delta'],
                'map' => $g['map'], 'result' => $g['result']], $rated),
            'peak_at' => $this->peakAt($rated),
            'month' => $this->monthChange($rated, (float)$me['rating']),
            'form' => $this->form($rated),
            'totals' => $this->totals($rated, $games),
            'odds' => $this->odds($rated),
            'maps' => $this->group($rated, fn($g) => $g['map']),
            'sizes' => $this->group($rated, fn($g) => $g['size']),
            'sides' => $this->group($rated, fn($g) => $g['team']),
            'servers' => $this->group($rated, fn($g) => $g['server']),
            'people' => $this->people($key, $rated),
            'records' => $this->records($rated),
            'weeks' => $this->weeks($rated),
            'log' => $this->logStats($key, $rated),
            'games' => array_reverse($games),
        ];
    }

    /**
     * What the servers' logs add, over the rated games that have one (CompetitiveLogImport): weapons,
     * headshots, gibs, knife kills, the best streak, the flag work and the duels (who the player killed and
     * was killed by, teamkills left out). Null when no rated game has a log.
     */
    private function logStats(string $key, array $rated): ?array
    {
        $with = array_values(array_filter($rated, fn($g) => $g['log'] !== null));
        if (!$with) {
            return null;
        }
        $out = ['games' => count($with), 'of' => count($rated), 'kills' => 0, 'frags' => 0, 'flags' => 0, 'headshots' => 0, 'gibs' => 0,
            'knife' => 0, 'suicides' => 0, 'stolen' => 0, 'returned' => 0, 'lost' => 0, 'weapons' => [], 'streak' => null, 'duels' => []];
        foreach ($with as $g) {
            foreach (['headshots', 'gibs', 'knife', 'suicides', 'stolen', 'returned', 'lost'] as $c) {
                $out[$c] += $g['log'][$c];
            }
            $out['frags'] += $g['frags'];
            $out['flags'] += $g['flags'];
            foreach ($g['log']['weapons'] as $w => $n) {
                $out['weapons'][$w] = ($out['weapons'][$w] ?? 0) + (int)$n;
                $out['kills'] += (int)$n;
            }
            if ($g['log']['streak'] > 0 && ($out['streak'] === null || $g['log']['streak'] > $out['streak'][0])) {
                $out['streak'] = [$g['log']['streak'], $g];
            }
        }
        arsort($out['weapons']);

        $ids = array_column($with, 'id');
        $in = implode(',', array_fill(0, count($ids), '?'));
        $duels = [];
        foreach ($this->conn->execute(
            "SELECT killer_key, victim_key, SUM(kills) n FROM comp_kills
             WHERE comp_game_id IN ($in) AND teamkill = 0 AND (killer_key = ? OR victim_key = ?) GROUP BY killer_key, victim_key",
            [...$ids, $key, $key])->fetchAll('assoc') as $k) {
            $other = $k['killer_key'] === $key ? $k['victim_key'] : $k['killer_key'];
            if ($other === $key) {
                continue;
            }
            $duels[$other] ??= ['key' => $other, 'kills' => 0, 'deaths' => 0];
            $duels[$other][$k['killer_key'] === $key ? 'kills' : 'deaths'] += (int)$k['n'];
        }
        if ($duels) {
            // names of the others, and who may be shown (as in people())
            $keys = array_keys($duels);
            $kin = implode(',', array_fill(0, count($keys), '?'));
            foreach ($this->conn->execute(
                "SELECT s.player_key, s.player_id, COALESCE(p.name, s.name) display, p.country, p.track, p.cheater,
                        EXISTS (SELECT 1 FROM comp_hidden h WHERE h.player_key = s.player_key) hidden,
                        EXISTS (SELECT 1 FROM comp_ratings r WHERE r.player_key = s.player_key) rated
                 FROM comp_player_stats s LEFT JOIN players p ON p.id = s.player_id
                 WHERE s.comp_game_id IN ($in) AND s.player_key IN ($kin) ORDER BY s.id", [...$ids, ...$keys])->fetchAll('assoc') as $r) {
                $shown = !$r['hidden'] && !($r['player_id'] !== null && $r['track'] !== null && ((int)$r['track'] !== 1 || (int)$r['cheater'] !== 0));
                $duels[$r['player_key']] += ['name' => (string)$r['display'], 'country' => $r['country'], 'shown' => $shown, 'profile' => (bool)$r['rated']];
            }
            $duels = array_values(array_filter($duels, fn($d) => !empty($d['shown'])));
            usort($duels, fn($a, $b) => [$b['kills'] + $b['deaths'], $b['kills']] <=> [$a['kills'] + $a['deaths'], $a['kills']]);
            $out['duels'] = $duels;
        }

        return $out;
    }

    /** The clan the player wears now, as CompetitiveClans reads it: the last clan tag in their names (a protected tag needs the admin's tick) */
    private function clan(array $rows, ?string $memberOf): ?string
    {
        $protected = array_map('strtolower', ClanTags::tags());
        $clan = null;
        foreach ($rows as $r) {
            $tag = CompetitiveClans::tagOf((string)$r['name']);
            if ($tag !== null && in_array(strtolower($tag), $protected, true) && strcasecmp((string)$memberOf, $tag) !== 0) {
                $tag = null;
            }
            $clan = $tag ?? $clan;
        }

        return $clan;
    }

    /**
     * Where the player stands, by the rules of the ranking page (CompetitiveController::index).
     *
     * @return array{status: string, rank: ?int, of: int, above: ?array, top_pct: ?int}
     */
    private function standing(array $me): array
    {
        $active = $this->conn->execute(
            'SELECT r.player_key, r.rating, r.games, COALESCE(p.name, r.name) name FROM comp_ratings r
             LEFT JOIN players p ON p.id = r.player_id
             WHERE r.last_game_at >= ? AND COALESCE(p.cheater, 0) = 0 AND COALESCE(p.track, 1) = 1
               AND NOT EXISTS (SELECT 1 FROM comp_hidden h WHERE h.player_key = r.player_key)
             ORDER BY r.rating DESC', [date('Y-m-d H:i:s', strtotime('-' . CompetitiveController::ACTIVE_DAYS . ' days'))])->fetchAll('assoc');
        $ranked = array_values(array_filter($active, fn($r) => (int)$r['games'] >= CompetitiveController::MIN_GAMES));
        $out = ['status' => 'inactive', 'rank' => null, 'of' => count($ranked), 'above' => null, 'top_pct' => null];
        if ($me['hidden']) {
            $out['status'] = 'hidden';

            return $out;
        }
        foreach ($ranked as $i => $r) {
            if ($r['player_key'] === $me['player_key']) {
                $out['status'] = 'ranked';
                $out['rank'] = $i + 1;
                $out['top_pct'] = max(1, (int)ceil(($i + 1) / count($ranked) * 100));
                if ($i > 0) {
                    $out['above'] = ['name' => $ranked[$i - 1]['name'], 'key' => $ranked[$i - 1]['player_key'],
                        'gap' => max(1, (int)ceil((float)$ranked[$i - 1]['rating'] - (float)$r['rating']))];
                }

                return $out;
            }
        }
        if (in_array($me['player_key'], array_column($active, 'player_key'), true)) {
            $out['status'] = 'provisional';
        }

        return $out;
    }

    private function peakAt(array $rated): ?array
    {
        $best = null;
        foreach ($rated as $g) {
            if ($best === null || $g['after'] > $best['after']) {
                $best = $g;
            }
        }

        return $best && $best['after'] > CompetitiveRatings::START ? ['at' => $best['ended_at'], 'id' => $best['id']] : null;
    }

    /** Elo change and games of the last 30 days */
    private function monthChange(array $rated, float $now): array
    {
        $since = date('Y-m-d H:i:s', strtotime('-30 days'));
        $recent = array_values(array_filter($rated, fn($g) => $g['ended_at'] >= $since));

        return ['games' => count($recent), 'delta' => $recent ? $now - $recent[0]['before'] : 0.0];
    }

    /** Last results, the running streak and the longest ones */
    private function form(array $rated): array
    {
        $results = array_column($rated, 'result');
        $longest = ['W' => 0, 'L' => 0, 'unbeaten' => 0];
        $run = ['W' => 0, 'L' => 0, 'unbeaten' => 0];
        foreach ($results as $res) {
            $run['W'] = $res === 'W' ? $run['W'] + 1 : 0;
            $run['L'] = $res === 'L' ? $run['L'] + 1 : 0;
            $run['unbeaten'] = $res !== 'L' ? $run['unbeaten'] + 1 : 0;
            foreach ($run as $k => $v) {
                $longest[$k] = max($longest[$k], $v);
            }
        }
        $last = end($results);
        $streak = 0;
        for ($i = count($results) - 1; $i >= 0 && $results[$i] === $last; $i--) {
            $streak++;
        }

        return ['last' => array_slice($rated, -12), 'streak' => [$last, $streak], 'longest' => $longest];
    }

    private function totals(array $rated, array $games): array
    {
        $n = count($rated);
        $sum = fn(string $k) => array_sum(array_column($rated, $k));
        $flagGames = array_values(array_filter($rated, fn($g) => $g['flag_mode']));
        $opp = array_values(array_filter(array_column($rated, 'opp_rating'), fn($v) => $v !== null));
        $ind = array_values(array_filter(array_column($rated, 'ind'), fn($v) => $v !== null));
        // games left: as on the ranking (not there at the end of a game played to its end, after a real part of it)
        $joined = array_values(array_filter($games, fn($g) => ($g['counted'] || str_starts_with((string)$g['reason'], CompetitiveTracker::LEFT_REASON))
            && $g['share'] >= CompetitiveTracker::LEFT_SHARE));

        return [
            'games' => $n,
            'frags' => $sum('frags'), 'deaths' => $sum('deaths'), 'flags' => array_sum(array_column($flagGames, 'flags')),
            'teamkills' => $sum('teamkills'),
            'kd' => $sum('frags') / max(1, $sum('deaths')),
            'frags_per_game' => $sum('frags') / $n,
            'flags_per_game' => $flagGames ? array_sum(array_column($flagGames, 'flags')) / count($flagGames) : null,
            'dmg' => $sum('shot') > 0 ? $sum('damage') / $sum('shot') * 100 : null,
            'opp' => $opp ? array_sum($opp) / count($opp) : null,
            'best_ind' => $ind ? max($ind) : null,
            'left' => count(array_filter($joined, fn($g) => !$g['at_end'])),
            'joined' => count($joined),
            'all_games' => count($games),
        ];
    }

    /** Against the win chance: score and expected, as favourite and as underdog, close games, the biggest upsets */
    private function odds(array $rated): array
    {
        $rec = fn(array $list) => [
            'games' => count($list),
            'W' => count(array_filter($list, fn($g) => $g['result'] === 'W')),
            'D' => count(array_filter($list, fn($g) => $g['result'] === 'D')),
            'L' => count(array_filter($list, fn($g) => $g['result'] === 'L')),
        ];
        $score = 0.0;
        $upset = null;
        $shock = null;
        foreach ($rated as $g) {
            $score += $g['result'] === 'W' ? 1 : ($g['result'] === 'D' ? 0.5 : 0);
            if ($g['result'] === 'W' && $g['expected'] < 0.5 && ($upset === null || $g['expected'] < $upset['expected'])) {
                $upset = $g;
            }
            if ($g['result'] === 'L' && $g['expected'] > 0.5 && ($shock === null || $g['expected'] > $shock['expected'])) {
                $shock = $g;
            }
        }

        return [
            'score' => $score,
            'expected' => array_sum(array_column($rated, 'expected')),
            'favourite' => $rec(array_values(array_filter($rated, fn($g) => $g['expected'] >= 0.5))),
            'underdog' => $rec(array_values(array_filter($rated, fn($g) => $g['expected'] < 0.5))),
            'close' => $rec(array_values(array_filter($rated, fn($g) => $g['flag_mode'] && abs($g['own'] - $g['opp']) <= self::CLOSE_FLAGS))),
            'upset' => $upset,
            'shock' => $shock,
        ];
    }

    /**
     * Rated games grouped (map, team size, side, server), most games first.
     *
     * @return list<array{key: string, games: int, W: int, D: int, L: int, win_pct: float, elo: float, kd: float, flags: int}>
     */
    private function group(array $rated, callable $by): array
    {
        $out = [];
        foreach ($rated as $g) {
            $k = (string)$by($g);
            $out[$k] ??= ['key' => $k, 'games' => 0, 'W' => 0, 'D' => 0, 'L' => 0, 'elo' => 0.0, 'frags' => 0, 'deaths' => 0, 'flags' => 0];
            $out[$k]['games']++;
            $out[$k][$g['result']]++;
            $out[$k]['elo'] += $g['delta'];
            $out[$k]['frags'] += $g['frags'];
            $out[$k]['deaths'] += $g['deaths'];
            $out[$k]['flags'] += $g['flags'];
        }
        foreach ($out as &$o) {
            $o['win_pct'] = $o['W'] / $o['games'] * 100;
            $o['kd'] = $o['frags'] / max(1, $o['deaths']);
        }
        unset($o);
        usort($out, fn($a, $b) => [$b['games'], $b['W']] <=> [$a['games'], $a['W']]);

        return $out;
    }

    /**
     * Team mates and opponents of the rated games (themselves rated in that game).
     *
     * @return array{mates: list<array>, rivals: list<array>}
     */
    private function people(string $key, array $rated): array
    {
        $mine = array_column($rated, null, 'id');
        $ids = array_keys($mine);
        $rows = $this->conn->execute(
            'SELECT s.comp_game_id, s.player_key, s.player_id, s.name, s.team, COALESCE(p.name, s.name) display, p.country, p.picture, p.track, p.cheater
             FROM comp_player_stats s LEFT JOIN players p ON p.id = s.player_id
             WHERE s.comp_game_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ') AND s.player_key <> ? AND s.expected IS NOT NULL
               AND NOT EXISTS (SELECT 1 FROM comp_hidden h WHERE h.player_key = s.player_key)
             ORDER BY s.id', [...$ids, $key])->fetchAll('assoc');
        $out = ['mates' => [], 'rivals' => []];
        foreach ($rows as $r) {
            if ($r['player_id'] !== null && $r['track'] !== null && ((int)$r['track'] !== 1 || (int)$r['cheater'] !== 0)) {
                continue;
            }
            $g = $mine[$r['comp_game_id']];
            $list = $r['team'] === $g['team'] ? 'mates' : 'rivals';
            $k = (string)$r['player_key'];
            $out[$list][$k] ??= ['key' => $k, 'games' => 0, 'W' => 0, 'D' => 0, 'L' => 0, 'elo' => 0.0];
            // the latest name and picture
            $out[$list][$k] = ['name' => (string)$r['display'], 'country' => $r['country'], 'picture' => $r['picture'],
                'player_id' => $r['player_id']] + $out[$list][$k];
            $out[$list][$k]['games']++;
            $out[$list][$k][$g['result']]++;
            $out[$list][$k]['elo'] += $g['delta'];
        }
        foreach ($out as &$list) {
            foreach ($list as &$p) {
                $p['win_pct'] = $p['W'] / $p['games'] * 100;
            }
            unset($p);
            $list = array_values($list);
            usort($list, fn($a, $b) => [$b['games'], $b['W']] <=> [$a['games'], $a['W']]);
        }
        unset($list);

        return $out;
    }

    /** The player's best single games */
    private function records(array $rated): array
    {
        $best = function (callable $value) use ($rated): ?array {
            $top = null;
            foreach ($rated as $g) {
                $v = $value($g);
                if ($v !== null && ($top === null || $v > $top[0])) {
                    $top = [$v, $g];
                }
            }

            return $top;
        };

        return array_filter([
            'frags' => $best(fn($g) => $g['frags'] > 0 ? $g['frags'] : null),
            'flags' => $best(fn($g) => $g['flag_mode'] && $g['flags'] > 0 ? $g['flags'] : null),
            'kd' => $best(fn($g) => $g['frags'] >= 10 ? $g['frags'] / max(1, $g['deaths']) : null),
            'dmg' => $best(fn($g) => $g['shot'] >= 1000 ? $g['damage'] / $g['shot'] * 100 : null),
            'gain' => $best(fn($g) => $g['delta'] > 0 ? $g['delta'] : null),
            'ind' => $best(fn($g) => $g['ind']),
            'margin' => $best(fn($g) => $g['flag_mode'] && $g['result'] === 'W' ? $g['own'] - $g['opp'] : null),
        ]);
    }

    /** Rated games a week (Monday to Sunday), the last WEEKS weeks, oldest first */
    private function weeks(array $rated): array
    {
        $monday = strtotime('monday this week 00:00:00');
        $weeks = [];
        for ($i = self::WEEKS - 1; $i >= 0; $i--) {
            $weeks[date('Y-m-d', $monday - $i * 7 * 86400)] = ['games' => 0, 'W' => 0, 'D' => 0, 'L' => 0];
        }
        foreach ($rated as $g) {
            $w = date('Y-m-d', strtotime('monday this week 00:00:00', strtotime($g['ended_at'])));
            if (isset($weeks[$w])) {
                $weeks[$w]['games']++;
                $weeks[$w][$g['result']]++;
            }
        }

        return $weeks;
    }
}
